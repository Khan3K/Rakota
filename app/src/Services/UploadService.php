<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Config;
use Ilmu\Domain\Image\ImageFlags;
use Ilmu\Domain\Image\ImageTools;
use Ilmu\Domain\Files\FileGuard;
use Ilmu\Domain\Sort\SourceClassifier;
use Ilmu\Domain\Sort\TimestampTrust;
use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Domain\Sort\WeekCalculator;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Files\FileStore;
use Ilmu\Infra\Files\DocumentText;
use Ilmu\Infra\Files\DocumentDates;

final class UploadService
{
    private ?\Ilmu\Infra\Dbx\DropboxClient $dbx = null;
    private ?string $dbxWorkspace = null;
    private ?\Ilmu\Services\AttendanceService $attendance = null;

    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files,
        private readonly SortService $sorter
    ) {
    }

    public function useAttendance(\Ilmu\Services\AttendanceService $attendance): void
    {
        $this->attendance = $attendance;
    }

    /** Enable Dropbox-primary storage for this workspace (full files go to the user's Dropbox). */
    public function useDropboxStorage(\Ilmu\Infra\Dbx\DropboxClient $client, string $workspaceId): void
    {
        $this->dbx = $client;
        $this->dbxWorkspace = $workspaceId;
    }

    private function dropboxStore(string $sessionId, string $bytes, array $photo, string $semesterName = '', string $ext = 'jpg', bool $isDocument = false): ?string
    {
        if ($this->dbx === null || $this->dbxWorkspace === null) {
            return null;
        }
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower($ext)) ?: 'jpg';
        // human-readable folder: /ILMU/<Semester Name> — what the user sees on their phone
        $clean = preg_replace('/[^\p{L}\p{N} _-]+/u', '', $semesterName) ?? '';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        $folder = '/ILMU/' . ($clean !== '' ? mb_substr($clean, 0, 50) : substr($sessionId, 0, 8));
        $name = ($isDocument ? 'document-' : 'photo-') . $photo['id'] . '.' . $ext;
        try {
            $this->dbx->createFolder($this->dbxWorkspace, $folder);
            $res = $this->dbx->uploadFile($this->dbxWorkspace, $folder . '/' . $name, $bytes);
            return (string) ($res['path_lower'] ?? ($folder . '/' . $name));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{uploaded:array<int,array<string,mixed>>,duplicates:int,errors:array<int,array<string,string>>,counts:array<string,int>}
     */
    public function handle(string $sessionId, array $uploadedFiles, string $metaJson, ?string $target = null): array
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            return ['uploaded' => [], 'duplicates' => 0, 'errors' => [['code' => 'E_SESSION_EXPIRED', 'message' => 'Your session expired. Start again.']], 'counts' => []];
        }
        $meta = json_decode($metaJson, true);
        if (!is_array($meta)) {
            $meta = [];
        }
        $maxPhotos = max(1, Config::int('MAX_PHOTOS_PER_SESSION', 150));
        $count = $this->repo->photoCount($sessionId);
        $maxBytes = max(1, Config::int('MAX_UPLOAD_MB', 15)) * 1024 * 1024;

        $results = [];
        $errors = [];
        $duplicates = 0;
        $files = $uploadedFiles['photos'] ?? null;
        if (!is_array($files)) {
            $files = $uploadedFiles;
        }
        $names = is_array($files['name'] ?? null) ? $files['name'] : [$files['name'] ?? ''];
        $tmpNames = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [$files['tmp_name'] ?? ''];
        $sizes = is_array($files['size'] ?? null) ? $files['size'] : [$files['size'] ?? 0];
        $fileErrors = is_array($files['error'] ?? null) ? $files['error'] : [$files['error'] ?? UPLOAD_ERR_NO_FILE];
        $total = count($tmpNames);
        if ($total > 10) {
            return ['uploaded' => [], 'duplicates' => 0, 'errors' => [['code' => 'E_UPLOAD_LIMIT', 'message' => 'Upload at most 10 files at a time.']], 'counts' => []];
        }

        $isImageCheck = fn (string $m): bool => in_array($m, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], true);
        for ($i = 0; $i < $total; $i++) {
            $m = is_array($meta[$i] ?? null) ? $meta[$i] : [];
            // The client may send the index from the whole selection, not just
            // this HTTP batch, so cards and errors stay aligned.
            $resultIndex = isset($m['client_index']) ? (int) $m['client_index'] : $i;
            $tmp = (string) $tmpNames[$i];
            $err = (int) $fileErrors[$i];
            if ($err !== UPLOAD_ERR_OK || $tmp === '' || (!is_uploaded_file($tmp) && !is_file($tmp))) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TYPE', 'message' => 'One file could not be read. Try again.'];
                continue;
            }
            if ($count >= $maxPhotos) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_LIMIT', 'message' => 'This session has reached ' . $maxPhotos . ' photos.'];
                break;
            }
            $bytes = (int) ($sizes[$i] ?? 0);
            $pathMode = ($m['path'] ?? 'a') === 'b' ? 'b' : 'a';
            if ($pathMode === 'a' && $bytes > 4 * 1024 * 1024) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TOO_LARGE', 'message' => 'A compressed photo was larger than 4 MB. Try again or use the original upload path.'];
                continue;
            }
            if ($bytes > $maxBytes) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TOO_LARGE', 'message' => 'One photo is larger than ' . Config::int('MAX_UPLOAD_MB', 15) . ' MB.'];
                continue;
            }
            $raw = file_get_contents($tmp);
            if ($raw === false) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TYPE', 'message' => 'One file could not be read.'];
                continue;
            }
            // The multipart name may be a safe internal name; the original name
            // is what users see and what classification should use.
            $origName = (string) ($m['orig_name'] ?? ($names[$i] ?? 'file'));
            $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext === '') {
                $ext = strtolower((string) pathinfo((string) ($names[$i] ?? ''), PATHINFO_EXTENSION));
            }
            $ext = (string) preg_replace('/[^a-z0-9]/', '', $ext);
            // Compressed images are sent as photo-N.jpg even when the user's
            // original name was .png/.heic. Validate the bytes against the
            // multipart name the server actually received, not the display name.
            $incomingName = (string) ($names[$i] ?? '');
            // If the host WAF rejects an Office/document filename, the client
            // retries with a neutral upload-N.bin name. Validate the real
            // original name/bytes then; compressed images still use their
            // neutral .jpg multipart name.
            $neutral = preg_match('/^upload-\d+\.(bin|dat|jpg)$/i', $incomingName) === 1;
            if ($neutral && $pathMode !== 'a' && $origName !== '') {
                $guardName = $origName;
            } else {
                $guardName = $incomingName !== '' ? $incomingName : ($origName !== '' ? $origName : 'photo.jpg');
            }
            // Hard allowlist guard: extension + magic bytes + script markers.
            $guard = FileGuard::check($guardName, $raw);
            if (!$guard['ok']) {
                $this->logBlocked($sessionId, $origName !== '' ? $origName : $guardName, $guard['reason'], strlen($raw));
                $safe = htmlspecialchars($origName !== '' ? $origName : ($guardName !== '' ? $guardName : 'file'), ENT_QUOTES, 'UTF-8');
                $errors[] = ['index' => $resultIndex, 'code' => 'E_FILE_BLOCKED', 'message' => $safe . ' was blocked: this file type isn\'t allowed for safety.'];
                continue;
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
            $allowed = [
                'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif',
                'application/pdf', 'application/zip', 'application/x-zip-compressed',
                'text/plain', 'text/csv', 'text/markdown', 'text/x-markdown',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'video/mp4', 'video/webm', 'video/quicktime', 'video/x-m4v',
            ];
            if (!in_array($mime, $allowed, true)) {
                $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TYPE', 'message' => 'Only photos, PDF, slides, Word, Excel, text, ZIP or video files can be added.'];
                continue;
            }
            if ($isImageCheck($mime)) {
                try {
                    [$w, $h, $actualMime] = ImageTools::info($raw);
                } catch (\Throwable $e) {
                    $errors[] = ['index' => $resultIndex, 'code' => 'E_IMAGE_BOMB', 'message' => 'One photo could not be read. It may be too large or damaged.'];
                    continue;
                }
            } else {
                $w = null; $h = null; $actualMime = $mime;
            }
            $sha1 = isset($m['sha1']) && preg_match('/^[a-f0-9]{40}$/', (string) $m['sha1']) ? (string) $m['sha1'] : hash('sha1', $raw);
            $st = $this->repo->pdo()->prepare('SELECT id, set_aside FROM photos WHERE session_id = ? AND sha1 = ?');
            $st->execute([$sessionId, $sha1]);
            $existing = $st->fetch();
            if ($existing !== false) {
                $existingId = (int) $existing['id'];
                if ((int) ($existing['set_aside'] ?? 0) === 1) {
                    // Re-uploading something you deleted restores it instead of
                    // silently doing nothing. Reset placement so the reader
                    // sorts it again from the image content.
                    $this->repo->pdo()->prepare("UPDATE photos SET set_aside = 0, trashed_at = NULL, bucket = 'review', subject_id = NULL, method = 'name', confidence = NULL, verify_state = 'pending', evidence = NULL, title = NULL, text_preview = NULL, text_chars = 0, meta_json = NULL, pages_read = NULL, pages_total = NULL, ai_status = NULL, ai_model = NULL, reasons_json = ? WHERE id = ?")
                        ->execute([json_encode(['Restored from the Recycle Bin because you uploaded it again.'], JSON_UNESCAPED_UNICODE), $existingId]);
                    $results[] = ['index' => $resultIndex, 'id' => $existingId, 'status' => 'uploaded', 'restored' => true];
                    continue;
                }
                $duplicates++;
                $results[] = ['index' => $resultIndex, 'id' => $existingId, 'status' => 'duplicate'];
                continue;
            }

            $exif = [];
            if ($pathMode === 'b') {
                $exif = ImageTools::exif($tmp);
                $orientation = (int) (ImageTools::exifValue($exif, 'IFD0', 'Orientation') ?? 1);
                if ($orientation > 1) {
                    $raw = ImageTools::applyOrientation($raw, $orientation);
                }
                if (isset($m['exif_local'], $m['offset_min']) === false) {
                    $dt = ImageTools::exifValue($exif, 'EXIF', 'DateTimeOriginal');
                    if ($dt !== null) {
                        $m['exif_local'] = str_replace(':', '-', substr($dt, 0, 10)) . 'T' . substr($dt, 11, 8);
                        $m['offset_min'] = 480;
                    }
                    $make = ImageTools::exifValue($exif, 'IFD0', 'Make');
                    $model = ImageTools::exifValue($exif, 'IFD0', 'Model');
                    if ($make !== null) {
                        $m['make'] = $make;
                    }
                    if ($model !== null) {
                        $m['model'] = $model;
                    }
                    $software = ImageTools::exifValue($exif, 'IFD0', 'Software');
                    if ($software !== null) {
                        $m['software'] = $software;
                    }
                }
            }

            $isImage = $isImageCheck($mime);
            $nameMeta = $this->parseNameMeta($origName . ' ' . (string) ($m['folder'] ?? ''));
            $weekSource = ($nameMeta['week'] ?? null) !== null ? 'filename_or_folder' : null;
            $dateSource = null;
            $storeExt = 'jpg';
            if (!$isImage) {
                $storeExt = $this->documentExtension($mime, $ext, $origName);
                // finfo often reports Office files as application/zip. Store the
                // real MIME so viewing and category badges are correct.
                if ($mime === 'application/zip') {
                    $mime = match ($storeExt) {
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        default => 'application/zip',
                    };
                }
                if (($nameMeta['kind'] ?? null) === null) {
                    $nameMeta['kind'] = match ($storeExt) {
                        'pptx' => 'slides',
                        'xlsx', 'csv' => 'sheet',
                        'txt', 'md' => 'notes',
                        'zip' => 'archive',
                        'mp4', 'm4v', 'webm', 'mov' => 'video',
                        'pdf', 'docx' => 'document',
                        default => null,
                    };
                }
            }
            $docDate = null;
            $docText = '';
            if ($isImage) {
                $docText = trim((string) ($m['ocr_text'] ?? ''));
                if (mb_strlen($docText) > 2000) {
                    $docText = mb_substr($docText, 0, 2000);
                }
            }
            $weekConflict = null;
            $docPagesTotal = null;
            $docPagesRead = null;
            if (!$isImage) {
                $docDate = DocumentDates::extract($tmp, $origName);
                if ($docDate !== null) {
                    $dateSource = 'document_meta';
                }
                if ($docDate === null && !empty($m['last_modified'])) {
                    $lastTs = (int) $m['last_modified'];
                    if ($lastTs > 100000000000) {
                        $lastTs = intdiv($lastTs, 1000);
                    }
                    if ($lastTs > 0) {
                        $docDate = gmdate('Y-m-d', $lastTs);
                        $dateSource = 'modified';
                    }
                }
                // Keep the text even when the full file goes to Dropbox.
                $docInfo = DocumentText::extractRange($tmp, $origName, 1, 10000, 5);
                $docText = (string) ($docInfo['text'] ?? '');
                $docPagesTotal = isset($docInfo['total_pages']) ? (int) $docInfo['total_pages'] : null;
                $docPagesRead = isset($docInfo['pages_read']) ? (int) $docInfo['pages_read'] : null;
                // Week written inside the slides/PDF/ZIP text is stronger
                // evidence than a filename that may have been renamed. If the
                // two disagree, use the content and mark it for confirmation.
                if ($docText !== ''
                    && preg_match('/(?<![a-z])(?:week|wk|w|minggu)\s*(?:no\.?|#)?\s*[._-]?\s*(\d{1,2})(?!\d)/iu', $docText, $wm)) {
                    $n = (int) $wm[1];
                    if ($n >= 1 && $n <= 52) {
                        $nameWeek = $nameMeta['week'] ?? null;
                        if ($nameWeek !== null && (int) $nameWeek !== $n) {
                            $weekConflict = ['name' => (int) $nameWeek, 'content' => $n];
                        }
                        $nameMeta['week'] = $n;
                        $weekSource = 'document_text';
                    }
                }
                if ($docText !== '') {
                    $isTimetableDoc = $this->looksLikeTimetableDocument($origName, $docText);
                    $contentDate = DocumentDates::fromText(
                        $docText,
                        !empty($session['semester_start']) ? substr((string) $session['semester_start'], 0, 4) : null
                    );
                    if ($contentDate !== null) {
                        $docDate = $contentDate;
                        $dateSource = 'document_text';
                    }
                    // No explicit "Week 4"? Lecture/Topic/Chapter numbers are
                    // a useful week signal, but mark the source so it is open
                    // to a quick check.
                    if (!$isTimetableDoc && ($nameMeta['week'] ?? null) === null
                        && preg_match('/(?:lecture|lec|topic|chapter|module|lab|laboratory|tutorial|practical|workshop)[^\S\r\n]*[._-]?[^\S\r\n]*(\d{1,2})(?!\d)(?!\s*(?:am|pm)\b)(?![:.]\d{2})/iu', $docText, $lm)) {
                        $n = (int) $lm[1];
                        if ($n >= 1 && $n <= 52) {
                            $nameMeta['week'] = $n;
                            $weekSource = 'document_text_number';
                        }
                    }
                    if (($nameMeta['week'] ?? null) === null && $contentDate !== null && !empty($session['semester_start'])) {
                        $w = WeekCalculator::week((string) $session['semester_start'], $contentDate);
                        if ($w !== null && $w >= 1 && $w <= 60) {
                            $nameMeta['week'] = $w;
                            $weekSource = 'document_text_date';
                        }
                    }
                }
            }
            if ($isImage) {
                try {
                    $jpeg = ImageTools::toJpeg($raw, 2200, 88);
                    $thumb = ImageTools::thumbnail($raw, 320);
                } catch (\Throwable $e) {
                    $errors[] = ['index' => $resultIndex, 'code' => 'E_UPLOAD_TYPE', 'message' => 'This photo format is not supported by the server. On iPhone, share it as Most Compatible and try again.'];
                    continue;
                }
            } else {
                // Document (pdf/docx/pptx/xlsx/txt/md/csv/zip): store the raw bytes
                // and generate a type-icon placeholder instead of a photo thumbnail.
                $jpeg = ['bytes' => $raw, 'w' => null, 'h' => null];
                $thumb = ['bytes' => $this->docPlaceholder($storeExt, $origName, $docText), 'w' => 320, 'h' => 240];
                // documents have no embedded timestamp: trust the client meta
                $m['name_class'] = 'document';
            }

            $makeModel = trim(((string) ($m['make'] ?? '')) . ' ' . ((string) ($m['model'] ?? ''))) !== '';
            $software = trim((string) ($m['software'] ?? ''));
            $nameClass = (string) ($m['name_class'] ?? 'unknown');
            $sourceKind = $isImage ? SourceClassifier::classify($nameClass, $makeModel, $software !== '', $mime) : 'document';

            $exifLocal = $this->normaliseLocal($m['exif_local'] ?? null);
            $nameLocal = $this->normaliseLocal($m['name_local'] ?? null);
            $offset = max(-840, min(840, (int) ($m['offset_min'] ?? 480)));
            $trust = TimestampTrust::resolve([
                'source_kind' => $sourceKind,
                'exif_local' => $exifLocal,
                'name_local' => $nameLocal,
                'offset_min' => $offset,
                'last_modified' => isset($m['last_modified']) && (int) $m['last_modified'] > 0 ? (int) $m['last_modified'] : null,
            ]);

            $takenUtc = null;
            if ($trust['local'] !== null) {
                $takenUtc = TimeUtil::utcFromLocal(str_replace('T', ' ', $trust['local']), $offset);
                if ($takenUtc !== null) {
                    $minValid = strtotime('2015-01-01 00:00:00 UTC');
                    $maxValid = strtotime('tomorrow 23:59:59 UTC');
                    if ($takenUtc < $minValid || $takenUtc > $maxValid) {
                        $takenUtc = null;
                        $trust['trust'] = 'low';
                    }
                }
            }

            if ($weekSource === null && $isImage && $takenUtc !== null) {
                $weekSource = 'photo_time';
                $dateSource = 'exif';
            }
            $photoPath = null;
            $thumbPath = $this->files->storeThumb($sessionId, $thumb['bytes']); // small thumb stays local for fast grids
            $phash = ImageFlags::dhash($thumb['bytes']);
            $blurScore = ImageFlags::blurScore($thumb['bytes']);
            $dupGroup = null;
            if ($phash !== null) {
                $st = $this->repo->pdo()->prepare('SELECT id, phash, dup_group FROM photos WHERE session_id = ? AND phash IS NOT NULL');
                $st->execute([$sessionId]);
                foreach ($st->fetchAll() as $other) {
                    if (ImageFlags::hamming($phash, (string) $other['phash']) <= 6) {
                        if ($other['dup_group'] !== null) {
                            $dupGroup = (int) $other['dup_group'];
                        } else {
                            $max = $this->repo->pdo()->prepare('SELECT COALESCE(MAX(dup_group),0) FROM photos WHERE session_id = ?');
                            $max->execute([$sessionId]);
                            $dupGroup = (int) $max->fetchColumn() + 1;
                            $this->repo->pdo()->prepare('UPDATE photos SET dup_group = ? WHERE id = ?')->execute([$dupGroup, (int) $other['id']]);
                        }
                        break;
                    }
                }
            }
            $photoId = $this->repo->insertPhoto([
                'session_id' => $sessionId,
                'sha1' => $sha1,
                'bytes' => $bytes,
                // Every uploaded image is re-encoded to JPEG on disk, even HEIC/PNG.
                'mime' => $isImage ? 'image/jpeg' : $mime,
                'w' => $jpeg['w'],
                'h' => $jpeg['h'],
                'file_path' => $photoPath,
                'thumb_path' => $thumbPath,
                'phash' => $phash,
                'blur_score' => $blurScore,
                'taken_utc' => $takenUtc,
                'tz_offset_min' => $offset,
                'time_trust' => $trust['trust'],
                'source_kind' => $sourceKind,
                'bucket' => 'review',
                'subject_id' => null,
                'method' => 'ai',
                'confidence' => null,
                'near_edge' => 0,
                'reasons' => [],
                'evidence' => null,
                // For a photo with a real timestamp, the timestamp wins. Otherwise
                // a WeekNN in the filename is useful (documents and untimed images).
                'week_no' => ($isImage && $takenUtc !== null) ? null : ($nameMeta['week'] ?? null),
                'doc_kind' => $isImage ? null : ($nameMeta['kind'] ?? null),
                'doc_date' => $docDate,
                'orig_name' => $origName,
                'created_at' => time(),
            ]);
            // Dropbox-primary: full file lives in the USER's Dropbox (server keeps
            // only the thumbnail + metadata). Falls back to server storage when the
            // user has no write-enabled Dropbox connection.
            $dbxPath = $this->dropboxStore($sessionId, $jpeg['bytes'], ['id' => $photoId], (string) ($session['name'] ?? ''), $storeExt, !$isImage);
            $provider = 'server';
            $sourcePath = '';
            if ($dbxPath !== null) {
                $provider = 'dropbox';
                $sourcePath = $dbxPath;
                $this->repo->updatePhoto($photoId, ['file_path' => 'dropbox:' . $dbxPath]);
            } else {
                $diskPath = $this->files->storePhoto($sessionId, $jpeg['bytes'], $storeExt);
                $sourcePath = $diskPath;
                $this->repo->updatePhoto($photoId, ['file_path' => $diskPath]);
            }
            $category = $this->categoryOf($sourceKind, $isImage ? 'image/jpeg' : $mime);
            $extension = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
            $textChars = mb_strlen($docText);
            $fileMeta = [
                'name_base' => pathinfo($origName, PATHINFO_FILENAME),
                'extension' => $extension,
                'category' => $category,
                'week_source' => $weekSource,
                'date_source' => $dateSource,
                'text_chars' => $textChars,
                'folder' => (string) ($m['folder'] ?? ''),
                'mime' => $isImage ? 'image/jpeg' : $mime,
            ];
            $this->repo->updatePhoto($photoId, [
                'name_base' => $fileMeta['name_base'],
                'extension' => $extension,
                'category' => $category,
                'week_source' => $weekSource,
                'date_source' => $dateSource,
                'subject_source' => 'auto',
                'source_provider' => $provider,
                'source_path' => $sourcePath,
                'text_chars' => $textChars,
                'text_preview' => $docText !== '' ? mb_substr($docText, 0, 2000) : null,
                'pages_total' => $docPagesTotal,
                'pages_read' => $docPagesRead,
                'meta_json' => json_encode($fileMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            try {
                $loc = $this->repo->pdo()->prepare('INSERT OR IGNORE INTO asset_locations(asset_id, provider, path, last_seen) VALUES(?,?,?,?)');
                $loc->execute([$photoId, $provider, $sourcePath, time()]);
            } catch (\Throwable) {
            }
            $photo = $this->repo->photo($sessionId, $photoId);
            if ($photo !== null) {
                $this->sorter->applyToPhoto($session, $photo, $this->attendance);
                // Personal content wins over a class-time EXIF stamp. A selfie
                // or lunch photo taken during class must never become a course
                // folder just because the clock matched the timetable.
                $photo = $this->repo->photo($sessionId, $photoId);
                if ($photo !== null && $photo['bucket'] === 'subject' && $this->looksPersonal($docText, $origName, $jpeg['bytes'])) {
                    $this->repo->updatePhoto($photoId, [
                        'bucket' => 'personal',
                        'subject_id' => null,
                        'method' => 'content',
                        'confidence' => 0.90,
                        'reasons_json' => json_encode(['Personal-looking photo, even though the time matched a class.'], JSON_UNESCAPED_UNICODE),
                    ]);
                }
                // Filename/course-code classification for whatever the timetable
                // could not place (documents, slides, no-timestamp photos).
                $photo = $this->repo->photo($sessionId, $photoId);
                $isDoc = !$isImageCheck($mime);
                // Documents always get filename classification (no camera time).
                // Photos: when unclassified (review) OR when placed by a weak
                // file-date guess (low trust) — the filename is better evidence
                // than a guessed date.
                $weakGuess = $photo !== null && $photo['bucket'] === 'personal' && in_array($photo['time_trust'], ['low', 'none'], true);
                if ($photo !== null && ($isDoc || $photo['bucket'] === 'review' || $weakGuess)) {
                    // the REAL filename: client-compressed photos arrive as photo-N.jpg,
                    // so use the original name the client preserved in meta
                    $realName = (string) ($m['orig_name'] ?? ($names[$i] ?? ''));
                    if ($realName !== '' && $realName !== 'photo.jpg') {
                        $this->classifyByName($session, $photo, $realName, (string) ($m['folder'] ?? ''), $docText);
                        $photo = $this->repo->photo($sessionId, $photoId);
                    }
                }
                if ($target !== null && $target !== '') {
                    $this->applyTarget($sessionId, $photoId, $target);
                }
                if ($weekConflict !== null) {
                    $conflict = $this->repo->photo($sessionId, $photoId);
                    $reasons = json_decode((string) ($conflict['reasons_json'] ?? '[]'), true) ?: [];
                    $reasons[] = 'Filename said Week ' . str_pad((string) $weekConflict['name'], 2, '0', STR_PAD_LEFT)
                        . ', but the document says Week ' . str_pad((string) $weekConflict['content'], 2, '0', STR_PAD_LEFT)
                        . '. Using the document; please confirm.';
                    $this->repo->updatePhoto($photoId, [
                        'week_no' => $weekConflict['content'],
                        'week_source' => 'document_text',
                        'verify_state' => 'pending',
                        'reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE),
                    ]);
                }
                $photo = $this->repo->photo($sessionId, $photoId);
            }
            if ($photo !== null) {
                try {
                    $as = $this->repo->pdo()->prepare('INSERT OR REPLACE INTO asset_subjects(asset_id, subject_id, role, confidence, created_at) VALUES(?,?,?,?,?)');
                    if (!empty($photo['subject_id'])) {
                        $as->execute([$photoId, (int) $photo['subject_id'], 'primary', $photo['confidence'] ?? null, time()]);
                    }
                    // A shared handout can mention several course codes. Keep
                    // secondary links without duplicating the file.
                    $hay = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $origName . ' ' . $docText) ?? '');
                    if ($hay !== '') {
                        foreach ($this->repo->subjects($sessionId) as $sub) {
                            $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($sub['code'] ?? '')));
                            if ($code === '' || (int) $sub['id'] === (int) ($photo['subject_id'] ?? 0)) {
                                continue;
                            }
                            if (str_contains($hay, $code)) {
                                $as->execute([$photoId, (int) $sub['id'], 'secondary', 0.6, time()]);
                            }
                        }
                    }
                } catch (\Throwable) {
                }
            }
            if ($photo !== null) {
                (new SortCascade($this->repo, $this->sorter))->recordFromPhoto($sessionId, $photo);
            }
            $count++;
            $results[] = ['index' => $resultIndex] + $this->publicPhoto($sessionId, $photo ?? [], $session);
        }

        return ['uploaded' => $results, 'duplicates' => $duplicates, 'errors' => $errors, 'counts' => $this->repo->counts($sessionId)];
    }

    private function applyTarget(string $sessionId, int $photoId, string $target): void
    {
        if ($target === 'personal') {
            $this->repo->updatePhoto($photoId, ['bucket' => 'personal', 'subject_id' => null, 'method' => 'manual', 'reasons_json' => json_encode(['Added to Personal manually.'])]);
            return;
        }
        if ($target === 'review') {
            $this->repo->updatePhoto($photoId, ['bucket' => 'review', 'subject_id' => null, 'method' => 'manual', 'reasons_json' => json_encode(['Added to Unclassified manually.'])]);
            return;
        }
        if ($target === 'documents') {
            $this->repo->updatePhoto($photoId, ['bucket' => 'documents', 'subject_id' => null, 'method' => 'manual', 'reasons_json' => json_encode(['Added to Documents & notes manually.'])]);
            return;
        }
        if (str_starts_with($target, 'subject-')) {
            $id = (int) substr($target, 8);
            foreach ($this->repo->subjects($sessionId) as $s) {
                if ((int) $s['id'] === $id) {
                    $this->repo->updatePhoto($photoId, ['bucket' => 'subject', 'subject_id' => $id, 'method' => 'manual', 'reasons_json' => json_encode(['Added to ' . $s['name'] . ' manually.'])]);
                    return;
                }
            }
        }
    }

    public function publicPhoto(string $sessionId, array $photo, ?array $session = null): array
    {
        if ($photo === []) {
            return [];
        }
        $reasons = json_decode((string) ($photo['reasons_json'] ?? '[]'), true);
        $taken = null;
        if ($photo['taken_utc'] !== null) {
            $local = TimeUtil::localFromUtc((int) $photo['taken_utc'], (int) ($photo['tz_offset_min'] ?? 480));
            $taken = $local['date'] . ' ' . $local['time'];
        }
        $week = !empty($photo['week_no']) ? (int) $photo['week_no'] : null;
        if ($week === null && $session !== null && !empty($session['semester_start'])) {
            $dateForWeek = null;
            if ($photo['taken_utc'] !== null) {
                $dateForWeek = TimeUtil::localFromUtc((int) $photo['taken_utc'], (int) ($photo['tz_offset_min'] ?? 480))['date'];
            } elseif (!empty($photo['doc_date'])) {
                $dateForWeek = (string) $photo['doc_date'];
            }
            if ($dateForWeek !== null) {
                $week = WeekCalculator::week((string) $session['semester_start'], $dateForWeek);
            }
        }
        return [
            'id' => (int) $photo['id'],
            'thumb' => '/photo/' . (int) $photo['id'] . '/thumb',
            'full' => '/photo/' . (int) $photo['id'] . '/full',
            'bucket' => $photo['bucket'],
            'subject_id' => $photo['subject_id'] !== null ? (int) $photo['subject_id'] : null,
            'subject_name' => $photo['subject_name'] ?? null,
            'subject_code' => $photo['subject_code'] ?? null,
            'method' => $photo['method'],
            'confidence' => $photo['confidence'] !== null ? round((float) $photo['confidence'], 2) : null,
            'near_edge' => (bool) $photo['near_edge'],
            'reasons' => is_array($reasons) ? $reasons : [],
            'taken_local' => $taken,
            'evidence' => $photo['evidence'],
            'time_trust' => $photo['time_trust'],
            'source_kind' => $photo['source_kind'],
            'week' => $week,
            'doc_kind' => $photo['doc_kind'] ?? null,
            'doc_date' => $photo['doc_date'] ?? null,
            'name' => $photo['orig_name'] ?? null,
            'name_base' => $photo['orig_name'] ? pathinfo((string) $photo['orig_name'], PATHINFO_FILENAME) : null,
            'extension' => $photo['orig_name'] ? strtolower((string) pathinfo((string) $photo['orig_name'], PATHINFO_EXTENSION)) : null,
            'week_label' => $week !== null ? 'Week ' . str_pad((string) $week, 2, '0', STR_PAD_LEFT) : null,
            'kind_label' => !empty($photo['doc_kind']) ? ucfirst((string) $photo['doc_kind']) : null,
            'date' => $taken !== null ? substr((string) $taken, 0, 10) : (!empty($photo['doc_date']) ? (string) $photo['doc_date'] : null),
            'verify_state' => $photo['verify_state'] ?? null,
            'category' => $photo['category'] ?: $this->categoryOf((string) $photo['source_kind'], $photo['mime'] ?? null),
            'week_source' => $photo['week_source'] ?? null,
            'date_source' => $photo['date_source'] ?? null,
            'source_provider' => $photo['source_provider'] ?? null,
            'source_path' => $photo['source_path'] ?? null,
            'pages_total' => isset($photo['pages_total']) ? (int) $photo['pages_total'] : null,
            'pages_read' => isset($photo['pages_read']) ? (int) $photo['pages_read'] : null,
            'text_chars' => isset($photo['text_chars']) ? (int) $photo['text_chars'] : null,
        ];
    }

    /** Simple colored SVG placeholder for document files (saved as .jpg path but actually SVG-free PNG-like bytes). */
    private function classifyByName(array $session, array $photo, string $fileName, string $folder = '', string $contentText = ''): void
    {
        $sessionId = (string) $session['id'];
        $subjects = $this->repo->subjects($sessionId);
        // Prefer text read from the upload temp file (works for Dropbox-primary
        // storage too); fall back to the stored local file.
        if ($contentText === '') {
            $filePath = (string) ($photo['file_path'] ?? '');
            if (str_starts_with($filePath, '/') && is_file($filePath)) {
                $contentText = DocumentText::extract($filePath, $fileName, 6000);
            }
        }
        $haystack = trim($fileName . ' ' . $folder . ' ' . $contentText);
        $low = mb_strtolower($haystack, 'UTF-8');
        // A class timetable is not one lecture. Do not file it under a single
        // course just because one course code appears in the text.
        if ($contentText !== '' && $this->looksLikeTimetableDocument($fileName, $contentText)) {
            $this->repo->updatePhoto((int) $photo['id'], [
                'bucket' => 'review',
                'subject_id' => null,
                'method' => 'name',
                'verify_state' => 'pending',
                'reasons_json' => json_encode([
                    'This looks like a class timetable, not a single lecture.',
                    'Open Timetable → Import timetable to add all classes at once.',
                    'It was not filed under one course.',
                ], JSON_UNESCAPED_UNICODE),
            ]);
            return;
        }
        // Content wins when it clearly names exactly one course. This prevents
        // a badly renamed file from overruling clear slide/PDF/Word text.
        $contentSubject = null;
        $contentCode = '';
        if ($contentText !== '' && $subjects !== []
            && preg_match_all('/(?<![A-Za-z])([A-Z]{2,4})[^A-Za-z0-9]?([0-9]{3,4})(?![0-9])/i', $contentText, $cm, PREG_SET_ORDER)) {
            $seen = [];
            foreach ($cm as $hit) {
                $code = strtoupper($hit[1] . $hit[2]);
                if ($code !== '') $seen[$code] = true;
            }
            $matches = [];
            foreach (array_keys($seen) as $candidateCode) {
                $sub = $this->findSubjectByCode($candidateCode, $subjects);
                if ($sub !== null) {
                    $matches[(int) $sub['id']] = $sub;
                }
            }
            if (count($matches) === 1) {
                $contentSubject = reset($matches);
                $contentCode = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($contentSubject['code'] ?? '')));
            }
        }
        if ($contentSubject !== null) {
            $nameCode = '';
            if (preg_match('/(?<![A-Za-z])([A-Z]{2,4})[^A-Za-z0-9]?([0-9]{3,4})(?![0-9])/i', trim($fileName . ' ' . $folder), $fm)) {
                $nameCode = strtoupper($fm[1] . $fm[2]);
            }
            $this->applyNamed($photo, (int) $contentSubject['id'], 'course code ' . $contentCode . ' in the file contents', 0.9);
            $saved = $this->repo->photo($sessionId, (int) $photo['id']);
            $reasons = json_decode((string) ($saved['reasons_json'] ?? '[]'), true) ?: [];
            if (($reasons[0] ?? '') === 'Sorted by filename.') {
                $reasons[0] = 'Sorted by file contents.';
            }
            $changes = ['reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE)];
            if ($nameCode !== '' && $nameCode !== $contentCode) {
                $reasons[] = 'Filename said ' . $nameCode . ', but the file contents mention ' . $contentCode . '. Using the contents; please confirm.';
                $changes['reasons_json'] = json_encode($reasons, JSON_UNESCAPED_UNICODE);
                $changes['verify_state'] = 'pending';
            }
            $this->repo->updatePhoto((int) $photo['id'], $changes);
            return;
        }
        if (preg_match('/(?<![A-Za-z])([A-Z]{2,4})[\\s._-]?(\\d{3,4})(?!\\d)/i', $haystack, $m)) {
            $code = strtoupper($m[1] . $m[2]);
            foreach ($subjects as $sub) {
                $subCode = strtoupper((string) preg_replace('/\\s+/', '', (string) ($sub['code'] ?? '')));
                if ($subCode !== '' && $subCode === $code) {
                    $this->applyNamed($photo, (int) $sub['id'], 'course code ' . $code . ' in the filename', 0.95);
                    return;
                }
            }
            $ws = $this->repo->pdo()->prepare('SELECT workspace_id FROM sessions WHERE id = ?');
            $ws->execute([$sessionId]);
            $workspace = (string) ($ws->fetchColumn() ?: '');
            $cm = $this->repo->pdo()->prepare('SELECT subject_id FROM course_map WHERE workspace_id = ? AND code = ?');
            $cm->execute([$workspace, $code]);
            $mapped = $cm->fetchColumn();
            if ($mapped !== false) {
                foreach ($subjects as $sub) {
                    if ((int) $sub['id'] === (int) $mapped) {
                        $this->applyNamed($photo, (int) $sub['id'], 'course code ' . $code . ' (remembered)', 0.95);
                        return;
                    }
                }
            }
        }
        $nameBest = null;
        $bestScore = 0;
        foreach ($subjects as $sub) {
            $words = array_values(array_filter(preg_split('/\\W+/u', mb_strtolower((string) $sub['name'], 'UTF-8')) ?: [], fn ($w) => mb_strlen($w) > 2));
            $hits = 0;
            foreach ($words as $w) {
                if (str_contains($low, $w)) {
                    $hits++;
                }
            }
            $score = $words === [] ? 0 : $hits / count($words);
            if ($score > $bestScore) {
                $bestScore = $score;
                $nameBest = $sub;
            }
        }
        if ($nameBest !== null && $bestScore >= 0.5) {
            $conf = round(min(0.9, 0.55 + $bestScore * 0.4) * 0.85, 2);
            $src = $contentText !== '' ? 'the file contents and filename' : 'the filename';
            $this->applyNamed($photo, (int) $nameBest['id'], 'matched ' . $nameBest['name'] . ' from ' . $src, $conf);
            return;
        }
        // A code-only timetable still has course initials, e.g. DS6213 ->
        // "Data Structures". Use them when exactly one course fits.
        $acronyms = $this->acronymMatches($haystack, $subjects);
        if (count($acronyms) === 1) {
            $this->applyNamed($photo, (int) $acronyms[0]['id'], 'matched the course initials for ' . $acronyms[0]['name'], 0.72);
            return;
        }
        // No confident match: a document or slide must not disappear into
        // Unclassified. Course code/name matching above has already had its
        // chance; put the file in Documents & notes where the student can find
        // it. Only untimed photos go to Unclassified.
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        $category = (string) ($photo['category'] ?? '');
        $mime = strtolower((string) ($photo['mime'] ?? ''));
        $isImageFile = str_starts_with($mime, 'image/')
            || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'gif', 'bmp', 'tif', 'tiff'], true);
        $isDocument = !$isImageFile && (
            in_array($category, ['pdf', 'slides', 'doc', 'sheet', 'zip', 'video'], true)
            || in_array($ext, ['pdf', 'docx', 'pptx', 'xlsx', 'txt', 'md', 'csv', 'zip', 'mp4', 'm4v', 'webm', 'mov'], true)
        );
        if ($isDocument) {
            $reasons = ['This is a document or slide deck.', 'No class time matched and no course code was found.'];
            $reasons[] = 'Saved in Documents & notes. Move it to a course folder if it belongs there.';
            if ($ext === 'zip') {
                $reasons[] = 'ZIP contents are not opened for safety; only the file names inside were used.';
            } elseif ($ext === 'pdf' && $contentText === '') {
                $reasons[] = 'This PDF has no text layer. Use Read text if it is a scan.';
            }
            $this->repo->updatePhoto((int) $photo['id'], [
                'bucket' => 'documents',
                'subject_id' => null,
                'method' => 'name',
                'verify_state' => null,
                'reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE),
            ]);
            return;
        }
        $reasons = ['No class time matched and no course code was found.', 'Pick a folder to finish sorting this file.'];
        $this->repo->updatePhoto((int) $photo['id'], [
            'bucket' => 'review',
            'subject_id' => null,
            'method' => 'name',
            'verify_state' => 'pending',
            'reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function applyNamed(array $photo, int $subjectId, string $reason, float $confidence): void
    {
        $subject = null;
        foreach ($this->repo->subjects((string) $photo['session_id']) as $sub) {
            if ((int) $sub['id'] === $subjectId) { $subject = $sub; break; }
        }
        if ($subject === null) {
            return;
        }
        $this->repo->updatePhoto((int) $photo['id'], [
            'bucket' => 'subject',
            'subject_id' => $subjectId,
            'method' => 'name',
            'confidence' => $confidence,
            'verify_state' => $confidence >= 0.9 ? 'auto' : 'pending',
            'reasons_json' => json_encode(['Sorted by filename.', $reason, 'Placed in ' . $subject['name'] . '.'], JSON_UNESCAPED_UNICODE),
        ]);
    }


    /** Detect a timetable from document text instead of forcing it into one course. */
    private function looksLikeTimetableDocument(string $fileName, string $contentText): bool
    {
        $low = mb_strtolower($fileName . ' ' . $contentText, 'UTF-8');
        $codes = [];
        if (preg_match_all('/\b([A-Z]{2,6})\s?-?\s?(\d{3,5})([A-Z]?)\b/i', $contentText, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $codes[strtoupper($hit[1] . $hit[2] . (string) ($hit[3] ?? ''))] = true;
            }
        }
        $days = preg_match_all('/\b(mon|monday|tue|tuesday|wed|wednesday|thu|thursday|fri|friday|sat|saturday|sun|sunday|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad)\b/iu', $low);
        $ranges = preg_match_all('/\b(?:[01]?\d|2[0-3])[:.][0-5]\d\s*(?:-|–|—|to|until|hingga|\|)\s*(?:[01]?\d|2[0-3])[:.][0-5]\d\b/iu', $low);
        $keyword = (bool) preg_match('/\b(timetable|class schedule|view my classes|jadual)\b/iu', $low);
        return count($codes) >= 3 && ($days >= 2 || $ranges >= 2 || $keyword);
    }

    private function findSubjectByCode(string $code, array $subjects): ?array
    {
        $clean = static fn (string $v): string => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $v));
        $candidate = $clean($code);
        if ($candidate === '') {
            return null;
        }
        $variants = [$candidate];
        // OCR sometimes prefixes a section marker, e.g. TOS6113 -> OS6113.
        if (preg_match('/^[A-Z]{1,2}([A-Z]{2,6}\d{3,5}[A-Z]?)$/', $candidate, $m)) {
            $variants[] = $m[1];
        }
        foreach ($subjects as $subject) {
            $subCode = $clean((string) ($subject['code'] ?? ''));
            if ($subCode !== '' && in_array($subCode, $variants, true)) {
                return $subject;
            }
        }
        return null;
    }

    /** @param array<int,array<string,mixed>> $subjects @return array<int,array<string,mixed>> */
    private function acronymMatches(string $text, array $subjects): array
    {
        $out = [];
        if (trim($text) === '') {
            return $out;
        }
        foreach ($subjects as $subject) {
            $code = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) ($subject['code'] ?? '')));
            if (strlen($code) < 2 || strlen($code) > 4) {
                continue;
            }
            $parts = [];
            foreach (str_split($code) as $letter) {
                $parts[] = preg_quote($letter, '/') . '[A-Za-z]*';
            }
            if (preg_match('/\b' . implode('\s+', $parts) . '\b/iu', $text)) {
                $out[] = $subject;
            }
        }
        return $out;
    }

    /** Week/doc-type signals from names like "CSC2103_Week04_Lecture1.pdf". */
    private function parseNameMeta(string $text): array
    {
        $week = null;
        if (preg_match('/(?<![a-z])(?:week|wk|w|minggu)\s*(?:no\.?|#)?\s*[._-]?\s*(\d{1,2})(?!\d)/i', $text, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 52) {
                $week = $n;
            }
        }
        $low = mb_strtolower($text, 'UTF-8');
        $kind = null;
        $rules = [
            'past-paper' => ['past year', 'past paper', 'past-year', 'pyq'],
            'assignment' => ['assignment', 'homework'],
            'lab' => ['lab', 'practical'],
            'tutorial' => ['tutorial'],
            'slides' => ['slide', 'lecture', 'presentation'],
            'notes' => ['note', 'summary', 'revision'],
            'report' => ['report', 'proposal', 'fyp'],
            'reference' => ['formula', 'cheat sheet', 'cheatsheet', 'reference'],
        ];
        foreach ($rules as $candidate => $words) {
            foreach ($words as $word) {
                if (str_contains($low, $word)) {
                    $kind = $candidate;
                    break 2;
                }
            }
        }
        return ['week' => $week, 'kind' => $kind];
    }

    private function documentExtension(string $mime, string $ext, string $origName): string
    {
        $ext = strtolower($ext);
        $allowed = ['pdf', 'docx', 'pptx', 'xlsx', 'txt', 'md', 'csv', 'zip', 'mp4', 'm4v', 'webm', 'mov'];
        if (in_array($ext, $allowed, true)) {
            return $ext;
        }
        $map = [
            'application/pdf' => 'pdf',
            'wordprocessingml' => 'docx',
            'presentationml' => 'pptx',
            'spreadsheetml' => 'xlsx',
            'application/zip' => 'zip',
            'text/csv' => 'csv',
            'text/markdown' => 'md',
            'text/plain' => 'txt',
            'video/mp4' => 'mp4',
            'video/x-m4v' => 'm4v',
            'video/webm' => 'webm',
            'video/quicktime' => 'mov',
        ];
        foreach ($map as $needle => $candidate) {
            if (str_contains($mime, $needle)) {
                return $candidate;
            }
        }
        return 'bin';
    }

    /** Human category for UI badges: photo / screenshot / document / slides / archive. */
    private function categoryOf(string $sourceKind, ?string $mime): string
    {
        if ($sourceKind === 'document') {
            $m = (string) $mime;
            if (str_starts_with($m, 'video/')) return 'video';
            if (str_contains($m, 'pdf')) return 'pdf';
            if (str_contains($m, 'presentation')) return 'slides';
            if (str_contains($m, 'wordprocessing')) return 'doc';
            if (str_contains($m, 'spreadsheet')) return 'sheet';
            if (str_contains($m, 'zip')) return 'zip';
            return 'doc';
        }
        if ($sourceKind === 'screenshot') return 'screenshot';
        if ($sourceKind === 'messaging') return 'chat';
        return 'photo';
    }

    private function docPlaceholder(string $ext, string $fileName = '', string $text = ''): string
    {
        $colors = ['pdf' => '#b8322a', 'docx' => '#2b579a', 'pptx' => '#d24726', 'xlsx' => '#217346', 'txt' => '#555', 'md' => '#555', 'csv' => '#217346', 'zip' => '#8e44ad', 'mp4' => '#111827', 'm4v' => '#111827', 'webm' => '#111827', 'mov' => '#111827'];
        $color = $colors[$ext] ?? '#555';
        $r = (int) hexdec(substr($color, 1, 2));
        $g = (int) hexdec(substr($color, 3, 2));
        $b = (int) hexdec(substr($color, 5, 2));
        $img = imagecreatetruecolor(320, 240);
        $paper = imagecolorallocate($img, 250, 249, 246);
        $ink = imagecolorallocate($img, 42, 45, 52);
        $muted = imagecolorallocate($img, 125, 128, 136);
        $line = imagecolorallocate($img, 224, 222, 216);
        $accent = imagecolorallocate($img, $r, $g, $b);
        $white = imagecolorallocate($img, 255, 255, 255);
        imagefill($img, 0, 0, $paper);
        // page shadow + accent edge
        imagefilledrectangle($img, 14, 12, 306, 228, imagecolorallocate($img, 229, 227, 221));
        imagefilledrectangle($img, 12, 10, 304, 226, $white);
        imagefilledrectangle($img, 12, 10, 22, 226, $accent);
        imagefilledrectangle($img, 12, 10, 304, 34, $accent);
        $label = strtoupper($ext);
        imagestring($img, 5, 30, 16, $label . '  -  FIRST PAGE', $white);
        $clean = preg_replace('/[^ -~]+/u', ' ', $fileName . ' ' . $text) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
        if ($clean === '') {
            $clean = $label . ' document preview';
        }
        $words = preg_split('/\s+/', $clean) ?: [];
        $lines = [];
        $cur = '';
        $font = 2; // 6x12 built-in font
        $max = 43;
        foreach ($words as $word) {
            $word = mb_substr($word, 0, 60);
            if ($cur === '') {
                $cur = $word;
            } elseif (strlen($cur . ' ' . $word) <= $max) {
                $cur .= ' ' . $word;
            } else {
                $lines[] = $cur;
                $cur = $word;
            }
            if (count($lines) >= 7) break;
        }
        if ($cur !== '' && count($lines) < 7) $lines[] = $cur;
        $y = 48;
        foreach ($lines as $lineText) {
            imagestring($img, $font, 31, $y, $lineText, $ink);
            $y += 18;
            if ($y > 190) break;
        }
        imageline($img, 31, 206, 285, 206, $line);
        imagestring($img, 2, 31, 212, 'Preview from first pages - ' . $label, $muted);
        ob_start();
        imagejpeg($img, null, 86);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        return $out;
    }

    private function logBlocked(string $sessionId, string $filename, string $reason, int $bytes): void
    {
        try {
            $ws = $this->repo->pdo()->prepare('SELECT workspace_id FROM sessions WHERE id = ?');
            $ws->execute([$sessionId]);
            $workspace = (string) ($ws->fetchColumn() ?: '');
            $st = $this->repo->pdo()->prepare('INSERT INTO blocked_files(session_id, workspace_id, filename, reason, bytes, created_at) VALUES(?,?,?,?,?,?)');
            $st->execute([$sessionId, $workspace, mb_substr($filename, 0, 200), mb_substr($reason, 0, 100), $bytes, time()]);
        } catch (\Throwable) {
        }
    }

    /** Cheap personal-content check used before any AI call. */
    private function looksPersonal(string $text, string $name, string $imageBytes): bool
    {
        $hay = mb_strtolower($text . ' ' . $name, 'UTF-8');
        if (preg_match('/\b(food|lunch|dinner|breakfast|selfie|friends|meal|coffee|snack|makan|nasi|teh tarik|kawan|keluarga|pantai|vacation|holiday)\b/u', $hay)) {
            return true;
        }
        if (trim($text) === '' && $imageBytes !== '') {
            $signal = ImageFlags::personalSignal($imageBytes);
            return $signal['skin'] >= 0.30 || $signal['green'] >= 0.45 || $signal['sat'] >= 0.45;
        }
        return false;
    }

    private function normaliseLocal(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value)
            ?: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value)
            ?: \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        if ($dt === false) {
            return null;
        }
        return $dt->format('Y-m-d\TH:i:s');
    }
}
