<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Naming\NameSanitizer;
use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Domain\Sort\WeekCalculator;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Dbx\DropboxClient;
use Ilmu\Infra\Files\FileStore;
use Ilmu\Infra\Pdf\PdfBuilder;

final class ExportService
{
    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files
    ) {
    }

    /** @return array{pages:int,bytes:int,subjects:int,photos:int} */
    public function estimate(string $sessionId, array $options): array
    {
        $groups = $this->groupPhotos($sessionId, $options);
        $photos = 0;
        $bytes = 0;
        $subjects = 0;
        foreach ($groups as $group) {
            if ($group['photos'] === []) {
                continue;
            }
            $photos += count($group['photos']);
            $subjects++;
            foreach ($group['photos'] as $p) {
                $bytes += (int) ($p['bytes'] ?? 250000);
            }
            $pages = count($group['photos']) + 2;
            $bytes += $pages * 90000;
        }
        return ['pages' => $photos + 2 * $subjects, 'bytes' => $bytes, 'subjects' => $subjects, 'photos' => $photos];
    }

    /** @return string[] */
    public function tree(string $sessionId, array $options): array
    {
        $lines = [];
        $groups = $this->groupPhotos($sessionId, $options);
        $depth = max(1, min(3, (int) ($options['depth'] ?? 2)));
        foreach ($groups as $group) {
            if ($group['photos'] === []) {
                continue;
            }
            $lines[] = $group['folder'] . '/';
            $byWeek = [];
            foreach ($group['photos'] as $p) {
                $byWeek[(string) ($p['week'] ?? 0)][] = $p;
            }
            $treeExt = $group['photos'] !== [] ? $this->extensionFor($group['photos'][0]) : 'jpg';
            if ($depth === 1) {
                $lines[] = '  ' . $this->shortName($group) . '_Wk.._date_01.' . $treeExt;
            } else {
                foreach ($byWeek as $week => $list) {
                    $lines[] = '  Week ' . str_pad((string) $week, 2, '0', STR_PAD_LEFT) . '/';
                    if ($depth === 2) {
                        $lines[] = '    ' . $this->shortName($group) . '_Wk.._date_01.' . $treeExt;
                    } else {
                        foreach ($list as $p) {
                            $lines[] = '    ' . ($p['date'] ?? 'undated') . '/';
                        }
                    }
                }
            }
            if ($group['bucket'] === 'subject') {
                $lines[] = '  ' . $group['folder'] . '.pdf';
            }
        }
        return $lines;
    }

    /** Build ONE PDF when the export contains exactly one folder. */
    public function buildSinglePdf(string $sessionId, array $options): ?array
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            throw new \RuntimeException('Session expired');
        }
        $groups = array_values(array_filter($this->groupPhotos($sessionId, $options), static fn ($g) => $g['photos'] !== []));
        if (count($groups) !== 1) {
            return null;
        }
        $group = $groups[0];
        $photos = [];
        foreach ($group['photos'] as $p) {
            if (!$this->isImage($p)) {
                continue;
            }
            $local = null;
            if ($p['taken_utc'] !== null) {
                $t = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480));
                $local = $t['date'] . ' ' . $t['time'];
            }
            $photos[] = [
                'path' => (string) $p['file_path'],
                'bytes' => $this->dropboxBytes($p, (string) ($session['workspace_id'] ?? '')),
                'taken_local' => $local,
                'week' => $p['week'],
                'date' => $p['date'] ?? 'undated',
                'title' => $p['title'] ?? $p['evidence'] ?? null,
            ];
        }
        if ($photos === []) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $path = $this->files->exportPath('ilmu-' . $token . '.pdf');
        $builder = new PdfBuilder();
        if (!$builder->build(['name' => $group['name'], 'code' => $group['code']], $photos, [
            'include_titles' => !empty($options['include_titles']),
            'include_contents' => false,
            'range_label' => $options['range_label'] ?? '',
        ], $path)) {
            return null;
        }
        $bytes = is_file($path) ? (filesize($path) ?: 0) : 0;
        if ($bytes <= 0) {
            return null;
        }
        $seen = [];
        $safe = NameSanitizer::sanitize((string) $group['name'], $seen);
        $filename = 'Rakota-' . $safe . '-' . date('Y-m-d-Hi') . '.pdf';
        $st = $this->repo->pdo()->prepare('INSERT INTO exports(token, session_id, path, filename, mime, bytes, created_at) VALUES(?,?,?,?,?,?,?)');
        $st->execute([$token, $sessionId, $path, $filename, 'application/pdf', $bytes, time()]);
        $this->repo->updateSession($sessionId, ['exported_at' => time()]);
        return ['token' => $token, 'path' => $path, 'filename' => $filename, 'mime' => 'application/pdf', 'bytes' => $bytes];
    }

    private function dropboxBytes(array $photo, string $workspace): ?string
    {
        $path = (string) ($photo['file_path'] ?? '');
        if (!str_starts_with($path, 'dropbox:') || $workspace === '') {
            return null;
        }
        try {
            return (new DropboxClient($this->repo->pdo()))->downloadByPath($workspace, substr($path, 8));
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{token:string,path:string,filename:string,mime:string,bytes:int} */
    public function build(string $sessionId, array $options): array
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            throw new \RuntimeException('Session expired');
        }
        $groups = $this->groupPhotos($sessionId, $options);
        $token = bin2hex(random_bytes(32));
        $tmpZip = $this->files->exportPath('ilmu-' . $token . '.zip');
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create ZIP');
        }

        $pdfBuilder = new PdfBuilder();
        $includeTitles = !empty($options['include_titles']);
        $onlyPdfs = ($options['kind'] ?? 'zip') === 'pdfs';
        $targetNames = [];
        $usedFolders = [];
        $libraryItems = [];

        foreach ($groups as $group) {
            if ($group['photos'] === []) {
                continue;
            }
            $folder = NameSanitizer::sanitize($group['folder'], $usedFolders);
            $short = $this->shortName($group);
            $photoByDate = [];
            foreach ($group['photos'] as $p) {
                $photoByDate[$p['date'] ?? 'undated'][] = $p;
            }
            $counters = [];
            $zipPhotos = [];
            foreach ($group['photos'] as $p) {
                $date = $p['date'] ?? 'undated';
                $counters[$date] = ($counters[$date] ?? 0) + 1;
                $nn = str_pad((string) $counters[$date], 2, '0', STR_PAD_LEFT);
                $file = $short . '_Wk' . str_pad((string) ($p['week'] ?? 0), 2, '0', STR_PAD_LEFT) . '_' . $date . '_' . $nn . '.' . $this->extensionFor($p);
                $depth = max(1, min(3, (int) ($options['depth'] ?? 2)));
                $parts = [$folder];
                if ($depth >= 2) {
                    $parts[] = 'Week ' . str_pad((string) ($p['week'] ?? 0), 2, '0', STR_PAD_LEFT);
                }
                if ($depth >= 3) {
                    $parts[] = $date;
                }
                $localPath = implode('/', $parts) . '/' . $file;
                $zipPhotos[] = ['path' => (string) $p['file_path'], 'local' => $localPath, 'photo' => $p];
                $libraryItems[] = ['file' => $localPath, 'subject' => $group['name'], 'week' => $p['week'], 'date' => $p['date'], 'text' => (string) ($p['evidence'] ?? '')];
            }
            if (!$onlyPdfs) {
                foreach ($zipPhotos as $zp) {
                    if ($zp['path'] !== '' && is_file($zp['path'])) {
                        $zip->addFile($zp['path'], $zp['local']);
                    }
                }
            }
            if ($group['bucket'] === 'subject') {
                $pdfName = $folder . '.pdf';
                $pdfTmp = $this->files->tmpPath('pdf-' . $token . '-' . $group['subject_id'] . '.pdf');
                $pdfPhotos = array_map(function ($p) use ($session) {
                    $local = null;
                    if ($p['taken_utc'] !== null) {
                        $t = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480));
                        $local = $t['date'] . ' ' . $t['time'];
                    }
                    return [
                        'path' => (string) $p['file_path'],
                        'bytes' => $this->dropboxBytes($p, (string) ($session['workspace_id'] ?? '')),
                        'taken_local' => $local,
                        'week' => $p['week'],
                        'date' => $p['date'] ?? 'undated',
                        'title' => $p['title'] ?? $p['evidence'] ?? null,
                    ];
                }, array_values(array_filter($group['photos'], fn ($p) => $this->isImage($p))));
                if ($pdfBuilder->build(['name' => $group['name'], 'code' => $group['code']], $pdfPhotos, [
                    'include_titles' => $includeTitles,
                    'range_label' => $options['range_label'] ?? '',
                ], $pdfTmp)) {
                    $zip->addFile($pdfTmp, $folder . '/' . $pdfName);
                    $targetNames[] = $pdfTmp;
                }
            }
        }
        if (!empty($options['include_combined'])) {
            $sections = [];
            foreach ($groups as $group) {
                if ($group['bucket'] !== 'subject' || $group['photos'] === []) {
                    continue;
                }
                $sections[] = [
                    'name' => $group['name'],
                    'code' => $group['code'],
                    'photos' => array_map(function ($p) {
                        $local = null;
                        if ($p['taken_utc'] !== null) {
                            $t = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480));
                            $local = $t['date'] . ' ' . $t['time'];
                        }
                        return [
                            'path' => (string) $p['file_path'],
                            'taken_local' => $local,
                            'week' => $p['week'],
                            'date' => $p['date'] ?? 'undated',
                            'title' => $p['title'] ?? $p['evidence'] ?? null,
                        ];
                    }, array_values(array_filter($group['photos'], fn ($p) => $this->isImage($p)))),
                ];
            }
            if ($sections !== []) {
                $combinedTmp = $this->files->tmpPath('revision-' . $token . '.pdf');
                if ($pdfBuilder->buildCombined($sections, ['include_titles' => $includeTitles, 'range_label' => $options['range_label'] ?? ''], $combinedTmp)) {
                    $zip->addFile($combinedTmp, 'Revision pack.pdf');
                    $targetNames[] = $combinedTmp;
                }
            }
        }
        if (!empty($options['include_library']) && $libraryItems !== []) {
            $zip->addFromString('index.html', $this->libraryHtml($libraryItems));
        }
        if ($zip->numFiles === 0) {
            $zip->addFromString('README.txt', "Rakota could not add any local files to this export.\n\nIf your files are stored in Dropbox, open the folder in Rakota and download them, or enable Dropbox file write access in Account.\n");
        }
        if (!$zip->close()) {
            throw new \RuntimeException('Export failed: ' . $zip->getStatusString());
        }
        foreach ($targetNames as $tmp) {
            @unlink($tmp);
        }
        if (!is_file($tmpZip)) {
            throw new \RuntimeException('Export failed: ZIP file was not created.');
        }
        $size = filesize($tmpZip) ?: 0;
        $filename = 'Rakota-export-' . date('Y-m-d-Hi') . '.zip';
        $st = $this->repo->pdo()->prepare('INSERT INTO exports(token, session_id, path, filename, mime, bytes, created_at) VALUES(?,?,?,?,?,?,?)');
        $st->execute([$token, $sessionId, $tmpZip, $filename, 'application/zip', $size, time()]);
        $this->repo->updateSession($sessionId, ['exported_at' => time()]);
        return ['token' => $token, 'path' => $tmpZip, 'filename' => $filename, 'mime' => 'application/zip', 'bytes' => $size];
    }

    public function cleanupOldExports(): void
    {
        $st = $this->repo->pdo()->query('SELECT id, path FROM exports WHERE created_at < ' . (time() - 3600));
        foreach ($st->fetchAll() ?: [] as $row) {
            if (is_file((string) $row['path'])) {
                @unlink((string) $row['path']);
            }
            $del = $this->repo->pdo()->prepare('DELETE FROM exports WHERE id = ?');
            $del->execute([(int) $row['id']]);
        }
    }

    /** @return array<int,array{bucket:string,subject_id:?int,name:string,code:?string,folder:string,photos:array}> */
    private function groupPhotos(string $sessionId, array $options): array
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            return [];
        }
        $subjects = $this->repo->subjects($sessionId);
        $selected = isset($options['subjects']) && is_array($options['subjects']) && $options['subjects'] !== []
            ? array_map('intval', $options['subjects'])
            : null;
        $includePersonal = !empty($options['include_personal']);
        $includeReview = !empty($options['include_review']);
        $weekFrom = isset($options['week_from']) && $options['week_from'] !== '' ? (int) $options['week_from'] : null;
        $weekTo = isset($options['week_to']) && $options['week_to'] !== '' ? (int) $options['week_to'] : null;
        $depth = max(1, min(3, (int) ($options['depth'] ?? 2)));

        $groups = [];
        $subjectById = [];
        $includeSubjects = !array_key_exists('include_subjects', $options) || !empty($options['include_subjects']);
        foreach ($subjects as $s) {
            if (!$includeSubjects) {
                break;
            }
            $subjectById[(int) $s['id']] = $s;
            $groups['subject:' . $s['id']] = [
                'bucket' => 'subject',
                'subject_id' => (int) $s['id'],
                'name' => (string) $s['name'],
                'code' => $s['code'] !== null ? (string) $s['code'] : null,
                'folder' => (string) $s['name'] . ($s['code'] ? ' (' . $s['code'] . ')' : ''),
                'photos' => [],
            ];
        }
        if ($includePersonal) {
            $groups['personal'] = ['bucket' => 'personal', 'subject_id' => null, 'name' => 'Personal', 'code' => null, 'folder' => 'Personal', 'photos' => []];
        }
        if ($includeReview) {
            $groups['review'] = ['bucket' => 'review', 'subject_id' => null, 'name' => 'Needs review', 'code' => null, 'folder' => 'Needs review', 'photos' => []];
        }
        $includeDocuments = !array_key_exists('include_documents', $options) || !empty($options['include_documents']);
        if ($includeDocuments) {
            $groups['documents'] = ['bucket' => 'documents', 'subject_id' => null, 'name' => 'Documents & notes', 'code' => null, 'folder' => 'Documents & notes', 'photos' => []];
        }

        foreach ($this->repo->photos($sessionId, null, null, 1000) as $p) {
            if ((int) ($p['set_aside'] ?? 0) === 1) {
                continue;
            }
            $week = $this->weekFor($p, $session['semester_start'] ?? null);
            if ($weekFrom !== null && ($week === null || $week < $weekFrom)) {
                continue;
            }
            if ($weekTo !== null && ($week === null || $week > $weekTo)) {
                continue;
            }
            $date = null;
            if ($p['taken_utc'] !== null) {
                $date = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480))['date'];
            }
            $p['week'] = $week;
            $p['date'] = $date ?? (!empty($p['doc_date']) ? (string) $p['doc_date'] : 'undated');
            if ($p['bucket'] === 'subject' && $p['subject_id'] !== null && isset($groups['subject:' . $p['subject_id']])) {
                if ($selected !== null && !in_array((int) $p['subject_id'], $selected, true)) {
                    continue;
                }
                $groups['subject:' . $p['subject_id']]['photos'][] = $p;
            } elseif ($p['bucket'] === 'personal' && $includePersonal) {
                $groups['personal']['photos'][] = $p;
            } elseif ($p['bucket'] === 'review' && $includeReview) {
                $groups['review']['photos'][] = $p;
            } elseif ($p['bucket'] === 'documents' && $includeDocuments) {
                $groups['documents']['photos'][] = $p;
            }
        }
        if (isset($groups['documents']) && $groups['documents']['photos'] === []) {
            unset($groups['documents']);
        }
        foreach ($groups as &$g) {
            usort($g['photos'], function ($a, $b) {
                $at = $a['taken_utc'] !== null ? (int) $a['taken_utc'] : PHP_INT_MAX;
                $bt = $b['taken_utc'] !== null ? (int) $b['taken_utc'] : PHP_INT_MAX;
                if ($at === $bt) {
                    return (int) $a['id'] <=> (int) $b['id'];
                }
                return $at <=> $bt;
            });
            $g['folder'] = $g['folder'];
        }
        return array_values($groups);
    }

    private function shortName(array $group): string
    {
        if ($group['code'] !== null && trim($group['code']) !== '') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $group['code']) ?? '');
            if ($code !== '') {
                return substr($code, 0, 12);
            }
        }
        $words = preg_split('/\s+/', trim($group['name'])) ?: [];
        $initials = '';
        foreach ($words as $w) {
            if ($w === '') {
                continue;
            }
            if (mb_strlen($w) <= 2 && strtoupper($w) === $w) {
                $initials .= $w;
            } else {
                $initials .= mb_substr($w, 0, 1);
            }
        }
        $initials = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $initials) ?? '');
        return $initials !== '' ? substr($initials, 0, 10) : 'SUBJ';
    }

    /** @param array<int,array<string,mixed>> $items */
    private function libraryHtml(array $items): string
    {
        $json = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Rakota offline study library</title><style>body{font-family:system-ui,sans-serif;margin:0;background:#f5f6f8;color:#18202b}'
            . 'header{padding:20px;background:#fff;border-bottom:1px solid #d5dae1}h1{font-size:20px;margin:0 0 8px}'
            . 'main{padding:20px;max-width:1200px;margin:0 auto}.card{display:inline-block;width:240px;vertical-align:top;margin:0 12px 12px 0;background:#fff;border:1px solid #d5dae1;border-radius:8px;overflow:hidden}'
            . '.card img{width:100%;height:180px;object-fit:cover;display:block}.meta{padding:8px;font-size:12px;color:#465162}'
            . 'input{font:inherit;padding:8px;border:1px solid #8791a0;border-radius:6px;min-width:260px}</style></head><body>'
            . '<header><h1>Rakota offline study library</h1><input id="q" type="search" placeholder="Search slide text or subject"></header>'
            . '<main><div id="grid"></div></main><script>const items=' . $json . ';'
            . 'const grid=document.getElementById("grid");const q=document.getElementById("q");'
            . 'function render(){const s=q.value.toLowerCase();grid.innerHTML="";items.filter(x=>!s||(x.subject+" "+x.text+" "+x.week+" "+x.date).toLowerCase().includes(s)).forEach(x=>{const d=document.createElement("div");d.className="card";d.innerHTML="<img loading=\"lazy\" src=\""+x.file.replace(/"/g,"%22")+"\" alt=\"\"><div class=\"meta\"><strong>"+x.subject+"</strong><br>Week "+x.week+" · "+x.date+"<br>"+x.text.slice(0,140)+"</div>";grid.appendChild(d);});}'
            . 'q.addEventListener("input",render);render();</script></body></html>';
    }

    private function weekFor(array $photo, ?string $semesterStart): ?int
    {
        if (isset($photo['week_no']) && $photo['week_no'] !== null && $photo['week_no'] !== '') {
            return (int) $photo['week_no'];
        }
        $date = null;
        if (($photo['taken_utc'] ?? null) !== null) {
            $date = TimeUtil::localFromUtc((int) $photo['taken_utc'], (int) ($photo['tz_offset_min'] ?? 480))['date'];
        } elseif (!empty($photo['doc_date'])) {
            $date = (string) $photo['doc_date'];
        }
        if ($date === null || $semesterStart === null) {
            return null;
        }
        return WeekCalculator::week($semesterStart, $date);
    }

    private function isImage(array $photo): bool
    {
        return str_starts_with((string) ($photo['mime'] ?? ''), 'image/') || preg_match('/\.jpe?g$/i', (string) ($photo['file_path'] ?? '')) === 1;
    }

    private function extensionFor(array $photo): string
    {
        $path = (string) ($photo['file_path'] ?? '');
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'docx', 'pptx', 'xlsx', 'txt', 'md', 'csv', 'zip', 'mp4', 'm4v', 'webm', 'mov'], true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }
        $mime = (string) ($photo['mime'] ?? '');
        if (str_contains($mime, 'pdf')) return 'pdf';
        if (str_contains($mime, 'wordprocessingml')) return 'docx';
        if (str_contains($mime, 'presentationml')) return 'pptx';
        if (str_contains($mime, 'spreadsheetml')) return 'xlsx';
        if (str_contains($mime, 'zip')) return 'zip';
        if (str_contains($mime, 'video/mp4')) return 'mp4';
        if (str_contains($mime, 'video/webm')) return 'webm';
        if (str_contains($mime, 'video/quicktime')) return 'mov';
        if (str_contains($mime, 'csv')) return 'csv';
        if (str_contains($mime, 'markdown')) return 'md';
        if (str_starts_with($mime, 'text/')) return 'txt';
        return 'jpg';
    }

    public function humanBytes(int $bytes): string
    {
        if ($bytes < 1024 * 1024) {
            return max(1, (int) round($bytes / 1024)) . ' KB';
        }
        return number_format($bytes / (1024 * 1024), 1) . ' MB';
    }
}
