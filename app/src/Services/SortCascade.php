<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Image\ImageFlags;
use Ilmu\Infra\Db\Repo;

/**
 * Cost-saving sorting cascade. Personal check -> L0 memory -> L1 time -> L2 text -> L5.
 * The paid vision layer (L4) stays in AiService when this returns L5.
 *
 * Accuracy rule: a wrong auto-sort is worse than Unsorted. Every layer below
 * therefore requires strong evidence before it returns a course folder.
 */
final class SortCascade
{
    public const PERSONAL_CONF = 0.92;
    public const L0_CONF = 0.95;
    public const L1_CONF = 0.95;
    public const L2_CODE_CONF = 0.97;
    public const L2_TOPIC_CONF = 0.90;
    public const L2_COMBINED_CONF = 0.94;

    /** Generic words that must never become learned content rules. */
    private const LEARN_IGNORE = [
        'screenshot' => 1, 'screenshots' => 1, 'image' => 1, 'images' => 1, 'photo' => 1, 'photos' => 1,
        'whatsapp' => 1, 'android' => 1, 'chrome' => 1, 'youtube' => 1, 'google' => 1, 'online' => 1,
        'https' => 1, 'http' => 1, 'www' => 1, 'com' => 1, 'png' => 1, 'jpg' => 1, 'jpeg' => 1, 'pdf' => 1,
        'file' => 1, 'files' => 1, 'lecture' => 1, 'lectures' => 1, 'slide' => 1, 'slides' => 1,
        'week' => 1, 'page' => 1, 'chapter' => 1, 'university' => 1, 'student' => 1, 'students' => 1,
        'class' => 1, 'notes' => 1, 'note' => 1, 'topic' => 1, 'content' => 1, 'screen' => 1,
    ];

    public function __construct(
        private readonly Repo $repo,
        private readonly SortService $sorter
    ) {
    }

    /** @return array{layer:string,bucket:string,subject_id:?int,confidence:float,reason:string} */
    public function decide(array $session, array $photo, string $text = ''): array
    {
        $sessionId = (string) ($session['id'] ?? '');
        $name = (string) ($photo['orig_name'] ?? '');
        $lowerName = mb_strtolower($name, 'UTF-8');
        $text = trim($text);
        $lowerText = mb_strtolower($text, 'UTF-8');
        $folder = mb_strtolower((string) ($photo['folder'] ?? ''), 'UTF-8');
        $source = (string) ($photo['source_kind'] ?? '');
        // A screenshot is never a personal camera photo, even when the
        // filename was not classified (older uploads).
        $looksLikeScreenshot = in_array($source, ['screenshot', 'chat', 'messaging'], true)
            || (string) ($photo['category'] ?? '') === 'screenshot'
            || preg_match('/screen[\s_-]?shot|screenshot|whatsapp[\s_-]?image|img-\d{8}-wa/i', $name) === 1;
        $textAndName = trim($text . ' ' . $name);
        $currentCodes = self::courseCodes($textAndName);

        // Personal content must beat class time and duplicate memory. This is
        // deliberately checked before L0/L1 so a selfie taken in class never
        // lands in a course folder.
        if (preg_match('/\b(food|lunch|dinner|breakfast|selfie|friends|meal|coffee|snack|makan|nasi|teh tarik|kawan|keluarga|pantai|vacation|holiday)\b/u', $lowerText . ' ' . $lowerName)) {
            return ['layer' => 'L2', 'bucket' => 'personal', 'subject_id' => null, 'confidence' => self::PERSONAL_CONF, 'reason' => 'Personal-looking photo (food, friends or selfie).'];
        }
        if (preg_match('/\b(invoice|receipt|tax form|bank statement|invois|resit|bil|payment slip)\b/u', $lowerText . ' ' . $lowerName)) {
            return ['layer' => 'L2', 'bucket' => 'documents', 'subject_id' => null, 'confidence' => 0.92, 'reason' => 'Generic document (invoice, receipt or form).'];
        }

        // No OCR text at all: use a cheap colour/skin check so a real personal
        // photo is never filed into the class that was running at the time.
        // Screenshots and chat images are excluded: a colourful slide or code
        // screenshot must go to the vision reader, not to Personal.
        if ($text === '' && !$looksLikeScreenshot && $this->imageLooksPersonal($photo)) {
            return ['layer' => 'L2', 'bucket' => 'personal', 'subject_id' => null, 'confidence' => 0.90, 'reason' => 'Personal-looking photo (skin tones, warm colour or outdoor scene).'];
        }

        // L0 memory: exact duplicate reuses an earlier confident placement.
        $sha1 = (string) ($photo['sha1'] ?? '');
        if ($sha1 !== '') {
            $st = $this->repo->pdo()->prepare("SELECT id, bucket, subject_id FROM photos WHERE session_id = ? AND sha1 = ? AND id <> ? AND set_aside = 0 AND bucket IN ('subject','documents','personal') ORDER BY id LIMIT 1");
            $st->execute([$sessionId, $sha1, (int) ($photo['id'] ?? 0)]);
            $dup = $st->fetch();
            if ($dup) {
                return ['layer' => 'L0', 'bucket' => (string) $dup['bucket'], 'subject_id' => $dup['subject_id'] !== null ? (int) $dup['subject_id'] : null, 'confidence' => 0.99, 'reason' => 'Same file as photo #' . (int) $dup['id'] . '; reused that decision.'];
            }
        }

        // L0 near-duplicate: only a very close image hash plus a text or
        // capture-time signal. Shared slide templates must never match on the
        // image hash alone, and different course codes always block reuse.
        $phash = (string) ($photo['phash'] ?? '');
        if ($phash !== '') {
            $st = $this->repo->pdo()->prepare("SELECT id, bucket, subject_id, phash, text_preview, evidence, taken_utc, source_kind, doc_kind FROM photos WHERE session_id = ? AND id <> ? AND set_aside = 0 AND phash IS NOT NULL AND bucket IN ('subject','documents','personal') ORDER BY id DESC LIMIT 80");
            $st->execute([$sessionId, (int) ($photo['id'] ?? 0)]);
            $currentNorm = self::normaliseText($text);
            $currentHash = $currentNorm !== '' ? sha1($currentNorm) : '';
            foreach ($st->fetchAll() as $near) {
                $dist = ImageFlags::hamming($phash, (string) $near['phash']);
                if ($dist > 3) {
                    continue;
                }
                $nearText = trim((string) ($near['text_preview'] ?? '') . ' ' . (string) ($near['evidence'] ?? ''));
                $nearNorm = self::normaliseText($nearText);
                $nearHash = $nearNorm !== '' ? sha1($nearNorm) : '';
                $nearCodes = self::courseCodes($nearText);
                if ($currentCodes !== [] && $nearCodes !== [] && array_intersect($currentCodes, $nearCodes) === []) {
                    continue; // different courses in the text: never reuse
                }
                $sameText = $currentNorm !== '' && $nearNorm !== ''
                    && ($currentHash === $nearHash || self::textSimilarity($currentNorm, $nearNorm) >= 0.90);
                $closeTime = !empty($photo['taken_utc']) && !empty($near['taken_utc'])
                    && abs((int) $photo['taken_utc'] - (int) $near['taken_utc']) <= 600;
                $nearIsTemplate = in_array((string) ($near['source_kind'] ?? ''), ['screenshot', 'chat'], true)
                    || (string) ($near['doc_kind'] ?? '') === 'slides'
                    || in_array($source, ['screenshot', 'chat'], true)
                    || (string) ($photo['doc_kind'] ?? '') === 'slides';
                if ($nearIsTemplate) {
                    if (!$sameText) {
                        continue; // slides/screenshots need matching text, not just a template
                    }
                } elseif (!$sameText && !$closeTime) {
                    continue;
                }
                return ['layer' => 'L0', 'bucket' => (string) $near['bucket'], 'subject_id' => $near['subject_id'] !== null ? (int) $near['subject_id'] : null, 'confidence' => self::L0_CONF, 'reason' => 'Near-duplicate of photo #' . (int) $near['id'] . '; reused that decision.'];
            }
        }

        $rule = $this->bestRule($sessionId, $lowerName, $lowerText, $folder, $source);
        if ($rule !== null) {
            return ['layer' => 'L0', 'bucket' => 'subject', 'subject_id' => (int) $rule['subject_id'], 'confidence' => min(0.95, 0.7 + ((int) $rule['weight']) * 0.05), 'reason' => 'Learned from your corrections (' . (string) $rule['kind'] . ').'];
        }

        // L1 time: trustworthy EXIF camera time. If the text names a different
        // course, the text wins and time is not allowed to override it.
        if (!empty($photo['taken_utc'])
            && $source === 'camera'
            && (string) ($photo['time_trust'] ?? '') === 'high'
            && !in_array($source, ['screenshot', 'chat'], true)) {
            $copy = $photo;
            $copy['time_trust'] = 'high';
            $res = $this->sorter->sortPhoto($session, $copy, false);
            if ($res->bucket === 'subject' && $res->subjectId !== null) {
                $timeSubject = null;
                foreach ($this->repo->subjects($sessionId) as $subject) {
                    if ((int) $subject['id'] === (int) $res->subjectId) {
                        $timeSubject = $subject;
                        break;
                    }
                }
                $timeCode = $timeSubject !== null ? self::canonicalCode((string) ($timeSubject['code'] ?? '')) : '';
                if ($currentCodes !== [] && ($timeCode === '' || !in_array($timeCode, $currentCodes, true))) {
                    // Text contradicts the timetable slot: fall through to L2.
                } else {
                    return ['layer' => 'L1', 'bucket' => 'subject', 'subject_id' => (int) $res->subjectId, 'confidence' => self::L1_CONF, 'reason' => 'Taken during a timetable slot (EXIF camera time).'];
                }
            }
        }

        // L2 text: exact course code first, then unique topic/name evidence.
        // A timetable containing several course codes plus days/times is a
        // timetable to import, not one lecture. Check this before the generic
        // "course not in this timetable" branch below.
        $ttHay = $text . ' ' . $name;
        $ttCodes = preg_match_all('/\b([A-Z]{2,4})\s?-?\s?(\d{3,4})\b/i', $ttHay);
        $ttDays = preg_match_all('/\b(mon|tue|wed|thu|fri|sat|sun|monday|tuesday|wednesday|thursday|friday|saturday|sunday|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad)\b/i', $ttHay);
        $ttTimes = preg_match_all('/\b(?:[01]?\d|2[0-3])[:.][0-5]\d\s*(?:-|to|until|hingga)\s*(?:[01]?\d|2[0-3])[:.][0-5]\d\b/i', $ttHay);
        if ($ttCodes >= 3 && ($ttDays >= 2 || $ttTimes >= 2)) {
            return ['layer' => 'L2', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.95, 'reason' => 'Looks like a timetable with several courses; kept in Unsorted. Import it on the Timetable page.'];
        }
        $subjects = $this->repo->subjects($sessionId);
        $codeMatches = [];
        foreach ($subjects as $subject) {
            $code = self::canonicalCode((string) ($subject['code'] ?? ''));
            if ($code !== '' && in_array($code, $currentCodes, true)) {
                $codeMatches[] = $subject;
            }
        }
        if (count($codeMatches) === 1) {
            return ['layer' => 'L2', 'bucket' => 'subject', 'subject_id' => (int) $codeMatches[0]['id'], 'confidence' => self::L2_CODE_CONF, 'reason' => 'Course code in the file text.'];
        }
        if (count($codeMatches) > 1) {
            return ['layer' => 'L2', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.95, 'reason' => 'Several course codes are visible; this is ambiguous, so it stays in Unsorted.'];
        }
        if ($currentCodes !== []) {
            // A course code was read but it is not one of this semester's
            // courses. Do not guess from a topic instead.
            return ['layer' => 'L2', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.92, 'reason' => 'The file names a course that is not in this timetable.'];
        }

        // Language or soft-skill material must not be matched to a technical
        // course by a coincidental word (French "classe" contains "class").
        if (preg_match('/(french|français|francais|english|grammar|vocabulary|compréhension|comprehension|essay|sentence|email|letter|wellbeing|wellness)/iu', $text . ' ' . $name)) {
            return ['layer' => 'L5', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.0, 'reason' => 'Language/soft-skills content; needs the vision reader.'];
        }

        $hay = $lowerName . ' ' . $lowerText . ' ' . $folder;
        $scores = [];
        $topicHits = [];
        $nameHits = [];
        foreach ($subjects as $subject) {
            $id = (int) $subject['id'];
            $score = 0;
            $topics = 0;
            $names = 0;
            $words = preg_split('/[^a-z0-9]+/i', mb_strtolower((string) ($subject['name'] ?? ''), 'UTF-8')) ?: [];
            foreach ($words as $word) {
                if (mb_strlen($word) >= 4 && self::containsWord($hay, $word)) {
                    $score++;
                    $names++;
                }
            }
            foreach (self::subjectTopicWords($subject) as $topic) {
                if (self::containsWord($hay, $topic)) {
                    $score += 2;
                    $topics++;
                }
            }
            $scores[$id] = $score;
            $topicHits[$id] = $topics;
            $nameHits[$id] = $names;
        }
        arsort($scores);
        $ids = array_keys($scores);
        if ($ids !== []) {
            $topId = (int) $ids[0];
            $top = (int) $scores[$topId];
            $second = isset($ids[1]) ? (int) $scores[$ids[1]] : 0;
            if ($top >= 4 && ($top - $second) >= 3) {
                return ['layer' => 'L2', 'bucket' => 'subject', 'subject_id' => $topId, 'confidence' => self::L2_COMBINED_CONF, 'reason' => 'Course name/topic words in the file text.'];
            }
            $topicLeaders = array_values(array_filter($ids, fn ($id) => ((int) ($topicHits[$id] ?? 0)) > 0));
            if (count($topicLeaders) === 1 && (int) $topicHits[$topId] >= 1 && ($top - $second) >= 2) {
                return ['layer' => 'L2', 'bucket' => 'subject', 'subject_id' => $topId, 'confidence' => self::L2_TOPIC_CONF, 'reason' => 'Unique course topic in the file text.'];
            }
            $nameLeaders = array_values(array_filter($ids, fn ($id) => ((int) ($nameHits[$id] ?? 0)) >= 2));
            if (count($nameLeaders) === 1 && (int) $nameHits[$topId] >= 2 && ($top - $second) >= 2) {
                return ['layer' => 'L2', 'bucket' => 'subject', 'subject_id' => $topId, 'confidence' => 0.88, 'reason' => 'Course name in the file text.'];
            }
        }

        // Timetable-looking text: many codes plus days/times. Keep it in
        // Unsorted and tell the student to import it on the Timetable page.
        $codes = preg_match_all('/\b([A-Z]{2,4})\s?-?\s?(\d{3,4})\b/i', $text . ' ' . $name, $cm);
        $days = preg_match_all('/\b(mon|tue|wed|thu|fri|sat|sun|monday|tuesday|wednesday|thursday|friday|saturday|sunday|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad)\b/i', $text);
        $times = preg_match_all('/\b(?:[01]?\d|2[0-3])[:.][0-5]\d\s*(?:-|to|until|hingga)\s*(?:[01]?\d|2[0-3])[:.][0-5]\d\b/i', $text);
        if ($codes >= 3 && ($days >= 2 || $times >= 2)) {
            return ['layer' => 'L2', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.95, 'reason' => 'Looks like a timetable with several courses; kept in Unsorted.'];
        }
        return ['layer' => 'L5', 'bucket' => 'review', 'subject_id' => null, 'confidence' => 0.0, 'reason' => 'Not enough free signals; needs review.'];
    }

    /** Cheap colour/skin/outdoor check for photos with no OCR text. */
    private function imageLooksPersonal(array $photo): bool
    {
        $path = (string) ($photo['thumb_path'] ?? '');
        if ($path === '' || !is_file($path)) {
            $path = (string) ($photo['file_path'] ?? '');
        }
        if ($path === '' || !is_file($path)) {
            return false;
        }
        $bytes = @file_get_contents($path);
        if (!is_string($bytes) || $bytes === '') {
            return false;
        }
        $signal = ImageFlags::personalSignal($bytes);
        return $signal['skin'] >= 0.30 || $signal['green'] >= 0.45 || $signal['sat'] >= 0.45;
    }

    /** @return string[] canonical course codes found in a text */
    public static function courseCodes(string $text): array
    {
        if (!preg_match_all('/\b([A-Za-z]{2,6})\s?-?\s?(\d{3,5})([A-Za-z]?)\b/u', $text, $matches, PREG_SET_ORDER)) {
            return [];
        }
        // Filename/platform words followed by a year or number are not course
        // codes ("WhatsApp Image 2026...", "IMG-20261206-WA0003").
        $ignore = [
            'image' => 1, 'images' => 1, 'img' => 1, 'photo' => 1, 'photos' => 1,
            'screenshot' => 1, 'screenshots' => 1, 'whatsapp' => 1, 'wa' => 1,
            'file' => 1, 'files' => 1, 'video' => 1, 'vid' => 1, 'pxl' => 1,
            'dsc' => 1, 'mvimg' => 1, 'page' => 1, 'pages' => 1, 'week' => 1,
            'wk' => 1, 'lec' => 1, 'lecture' => 1, 'lab' => 1, 'room' => 1,
            'nov' => 1, 'dec' => 1, 'jan' => 1, 'feb' => 1, 'mar' => 1, 'apr' => 1,
            'may' => 1, 'jun' => 1, 'jul' => 1, 'aug' => 1, 'sep' => 1, 'oct' => 1,
        ];
        $out = [];
        foreach ($matches as $m) {
            if (isset($ignore[strtolower((string) $m[1])])) {
                continue;
            }
            $code = self::canonicalCode($m[1] . $m[2] . (string) ($m[3] ?? ''));
            if ($code !== '') {
                $out[$code] = true;
            }
        }
        // PHP turns numeric string array keys into integers. Keep every code a
        // string so strict in_array() matches subject codes with all-digit
        // canonical forms (for example AI6213).
        return array_map('strval', array_keys($out));
    }

    /** Compare OCR-confused characters (I/l/1, O/0, S/5, B/8, ...). */
    public static function canonicalCode(string $code): string
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
        if ($code === '') {
            return '';
        }
        return strtr($code, [
            'I' => '1', 'L' => '1', '1' => '1',
            'O' => '0', '0' => '0',
            'S' => '5', '5' => '5',
            'B' => '8', '8' => '8',
            'Z' => '2', '2' => '2',
            'G' => '6', '6' => '6',
            'T' => '7', '7' => '7',
            'A' => '4', '4' => '4',
            'E' => '3', '3' => '3',
        ]);
    }

    public static function normaliseText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;
        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    private static function textSimilarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        similar_text($a, $b, $pct);
        return $pct / 100.0;
    }

    /**
     * Word/phrase match that does not match inside another word.
     * Prevents "classe" (French) matching the C++ topic "class".
     */
    public static function containsWord(string $haystack, string $needle): bool
    {
        $needle = trim($needle);
        if ($needle === '' || $haystack === '') {
            return false;
        }
        return (bool) preg_match('/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}])/iu', $haystack);
    }

    /** @return string[] */
    public static function topicWords(string $code, string $name): array
    {
        // Shared subject vocabulary. A course code maps to one vocabulary set;
        // the prefix map covers a different numeric code in another semester.
        $vocab = [
            'ds' => ['binary tree', 'linked list', 'stack', 'queue', 'graph', 'sorting', 'array', 'data structure', 'heap', 'hash table', 'complexity', 'big o', 'tree', 'traversal', 'bfs', 'dfs', 'recursion'],
            'cn' => ['subnet mask', 'ip address', 'routing', 'tcp', 'udp', 'ethernet', 'network', 'vlan', 'switch', 'router', 'packet tracer', 'cisco', 'gateway', 'dhcp', 'dns', 'osi', 'lan', 'wan', 'packet', 'bandwidth', 'ipv4', 'ipv6', 'wireless', 'firewall'],
            'db' => ['sql', 'join', 'normalization', 'primary key', 'foreign key', 'transaction', 'index', 'schema', 'database', 'erd', 'query', 'view', 'stored procedure', 'varchar', 'acid'],
            'pl' => ['syntax', 'parser', 'compiler', 'recursion', 'semantics', 'lambda', 'programming language', 'identifier', 'reserved word', 'keyword', 'binding', 'scope', 'type system', 'grammar', 'interpreter'],
            'ai' => ['neural network', 'machine learning', 'regression', 'classifier', 'gradient', 'artificial intelligence', 'agent', 'percept', 'search', 'minimax', 'bayes', 'training', 'inference', 'reinforcement', 'heuristic', 'knowledge representation'],
            'sf' => ['agile', 'testing', 'uml', 'requirements', 'scrum', 'maintenance', 'software engineering', 'test case', 'sprint', 'backlog', 'use case'],
            'da' => ['data mining', 'visualization', 'clustering', 'statistics', 'analytics', 'regression', 'dashboard', 'prediction'],
            'cp' => ['c++', 'cpp', 'programming', 'iostream', 'cout', 'cin', 'pointer', 'class', 'object', 'inheritance', 'polymorphism', 'function', 'loop', 'array', 'compiler', 'syntax', 'variable', 'recursion', 'memory leak', 'nullptr', 'delete', 'reference', 'stack', 'heap', 'syntax error', 'compilation', 'debugging'],
            'os' => ['operating system', 'process', 'thread', 'scheduling', 'deadlock', 'semaphore', 'mutex', 'paging', 'memory management', 'file system', 'kernel', 'linux', 'shell', 'virtual memory', 'interrupt', 'dma', 'i/o', 'io', 'cpu', 'multiprogramming', 'system call', 'cache', 'segmentation', 'concurrency', 'synchronization', 'producer consumer', 'context switch', 'batch processing', 'time sharing', 'boot', 'bios'],
            'sa' => ['system analysis', 'requirements', 'use case', 'uml', 'dfd', 'erd', 'sdlc', 'agile', 'design', 'stakeholder', 'feasibility', 'waterfall', 'system design', 'business process', 'data flow', 'context diagram', 'entity relationship', 'project plan'],
        ];
        $map = [
            'DS6213' => 'ds', 'CN6213' => 'cn', 'DB8113' => 'db', 'DB6113' => 'db', 'PL6213' => 'pl',
            'AI6213' => 'ai', 'SF6463' => 'sf', 'DA6313' => 'da', 'CP8114' => 'cp', 'OS8113' => 'os', 'SA8113' => 'sa',
        ];
        $prefixMap = [
            'CP' => 'cp', 'OS' => 'os', 'SA' => 'sa', 'DB' => 'db', 'DS' => 'ds', 'CN' => 'cn',
            'PL' => 'pl', 'AI' => 'ai', 'SF' => 'sf', 'DA' => 'da',
        ];
        $clean = (string) preg_replace('/[^A-Za-z0-9]/', '', strtoupper($code));
        if (isset($map[$clean])) {
            return $vocab[$map[$clean]];
        }
        $prefix = substr($clean, 0, 2);
        if (isset($prefixMap[$prefix])) {
            return $vocab[$prefixMap[$prefix]];
        }
        $name = mb_strtolower($name, 'UTF-8');
        foreach ($vocab as $words) {
            foreach ($words as $word) {
                if (mb_strlen($word) >= 4 && self::containsWord($name, $word)) {
                    return $words;
                }
            }
        }
        return [];
    }

    /**
     * Topic words for one subject row, merging the built-in vocabulary with
     * the user's own "topics" text field. @return string[]
     */
    public static function subjectTopicWords(array $subject): array
    {
        $out = self::topicWords((string) ($subject['code'] ?? ''), (string) ($subject['name'] ?? ''));
        $custom = trim((string) ($subject['topics'] ?? ''));
        if ($custom !== '') {
            foreach (preg_split('/[,;|\n]+/', $custom) ?: [] as $topic) {
                $topic = mb_strtolower(trim($topic), 'UTF-8');
                if ($topic !== '' && mb_strlen($topic) <= 80 && !in_array($topic, $out, true)) {
                    $out[] = $topic;
                }
            }
        }
        return $out;
    }

    /**
     * Subject learned from earlier manual corrections, matched against the
     * file text (vision/OCR) and filename. Content keywords make this work for
     * generically named screenshots.
     */
    public function learnedSubject(string $sessionId, string $name, string $text, string $folder = '', string $source = ''): ?int
    {
        $rule = $this->bestRule(
            $sessionId,
            mb_strtolower($name, 'UTF-8'),
            mb_strtolower($text, 'UTF-8'),
            mb_strtolower($folder, 'UTF-8'),
            mb_strtolower($source, 'UTF-8')
        );
        if ($rule !== null) {
            return (int) $rule['subject_id'];
        }
        // Reuse what was learned for the same course code in another semester.
        $subjects = $this->repo->subjects($sessionId);
        if ($subjects === []) {
            return null;
        }
        $targetByCode = [];
        foreach ($subjects as $s) {
            $code = self::canonicalCode((string) ($s['code'] ?? ''));
            if ($code !== '') {
                $targetByCode[$code] = (int) $s['id'];
            }
        }
        if ($targetByCode === []) {
            return null;
        }
        try {
            $st = $this->repo->pdo()->prepare('SELECT lr.kind, lr.pattern, lr.weight, s.code FROM learned_rules lr JOIN subjects s ON s.id = lr.subject_id WHERE lr.session_id <> ? AND lr.weight >= 2 ORDER BY lr.weight DESC, lr.updated_at DESC LIMIT 200');
            $st->execute([$sessionId]);
        } catch (\Throwable) {
            return null;
        }
        $lowerName = mb_strtolower($name, 'UTF-8');
        $lowerText = mb_strtolower($text, 'UTF-8');
        $lowerFolder = mb_strtolower($folder, 'UTF-8');
        $lowerSource = mb_strtolower($source, 'UTF-8');
        foreach ($st->fetchAll() as $row) {
            if ((string) ($row['kind'] ?? '') === 'source') {
                continue;
            }
            $target = $targetByCode[self::canonicalCode((string) ($row['code'] ?? ''))] ?? 0;
            if ($target <= 0) {
                continue;
            }
            $pattern = mb_strtolower((string) ($row['pattern'] ?? ''), 'UTF-8');
            if ($pattern === '') {
                continue;
            }
            $ok = match ((string) ($row['kind'] ?? '')) {
                'filename' => $lowerName !== '' && str_contains($lowerName, $pattern),
                'source' => $lowerSource !== '' && $lowerSource === $pattern,
                'folder' => $lowerFolder !== '' && str_contains($lowerFolder, $pattern),
                'keyword' => $lowerText !== '' && self::containsWord($lowerText, $pattern),
                default => false,
            };
            if ($ok) {
                return $target;
            }
        }
        return null;
    }

    /** @return array{kind:string,pattern:string,subject_id:int,weight:int}|null */
    private function bestRule(string $sessionId, string $name, string $text, string $folder, string $source): ?array
    {
        $st = $this->repo->pdo()->prepare('SELECT kind, pattern, subject_id, weight FROM learned_rules WHERE session_id = ? ORDER BY weight DESC, updated_at DESC LIMIT 80');
        $st->execute([$sessionId]);
        foreach ($st->fetchAll() as $rule) {
            if ((int) $rule['weight'] < 2) continue;
            // Source-only rules ("messaging", "screenshot") are too broad: a
            // single WhatsApp correction would hijack every future chat image.
            if ((string) $rule['kind'] === 'source') continue;
            $pat = mb_strtolower((string) $rule['pattern'], 'UTF-8');
            $ok = match ((string) $rule['kind']) {
                'filename' => $name !== '' && str_contains($name, $pat),
                'source' => $source !== '' && $source === $pat,
                'folder' => $folder !== '' && str_contains($folder, $pat),
                'keyword' => $text !== '' && self::containsWord($text, $pat),
                default => false,
            };
            if ($ok) return $rule;
        }
        return null;
    }

    public function record(string $sessionId, int $photoId, string $layer, string $bucket, ?int $subjectId, ?float $confidence, string $reason): void
    {
        try {
            $st = $this->repo->pdo()->prepare('INSERT INTO sort_decisions(session_id, photo_id, layer, bucket, subject_id, confidence, reason, created_at) VALUES(?,?,?,?,?,?,?,?)');
            $st->execute([$sessionId, $photoId, $layer, $bucket, $subjectId, $confidence, mb_substr($reason, 0, 500), time()]);
        } catch (\Throwable) {
        }
    }

    public function recordFromPhoto(string $sessionId, array $photo): void
    {
        $method = (string) ($photo['method'] ?? '');
        $layer = match ($method) {
            'time' => 'L1',
            'name', 'content', 'acronym', 'filename' => 'L2',
            'ai' => 'L4',
            'l3_text_ai' => 'L3',
            'cap' => 'L5',
            'cascade' => 'L0',
            default => 'L2',
        };
        $reasons = json_decode((string) ($photo['reasons_json'] ?? '[]'), true);
        $reason = is_array($reasons) && $reasons !== [] ? (string) $reasons[0] : $method;
        $this->record($sessionId, (int) ($photo['id'] ?? 0), $layer, (string) ($photo['bucket'] ?? 'review'), $photo['subject_id'] !== null ? (int) $photo['subject_id'] : null, $photo['confidence'] !== null ? (float) $photo['confidence'] : null, $reason);
    }

    public function learnCorrection(string $sessionId, array $photo, string $correctBucket, ?int $correctSubjectId): void
    {
        if ($correctBucket !== 'subject' || $correctSubjectId === null) return;
        try {
            $st = $this->repo->pdo()->prepare('INSERT INTO sort_corrections(session_id, photo_id, file_name, predicted_bucket, predicted_subject_id, correct_bucket, correct_subject_id, layer, created_at) VALUES(?,?,?,?,?,?,?,?,?)');
            $st->execute([$sessionId, (int) ($photo['id'] ?? 0), (string) ($photo['orig_name'] ?? ''), (string) ($photo['bucket'] ?? ''), $photo['subject_id'] !== null ? (int) $photo['subject_id'] : null, $correctBucket, $correctSubjectId, (string) ($photo['method'] ?? ''), time()]);
            $name = mb_strtolower((string) ($photo['orig_name'] ?? ''), 'UTF-8');
            $folder = mb_strtolower((string) ($photo['folder'] ?? ''), 'UTF-8');
            $meta = json_decode((string) ($photo['meta_json'] ?? ''), true);
            $content = mb_strtolower(trim(implode(' ', [
                (string) ($photo['title'] ?? ''),
                (string) ($photo['text_preview'] ?? ''),
                (string) ($photo['evidence'] ?? ''),
                is_array($meta) ? (string) ($meta['topic'] ?? '') : '',
            ])), 'UTF-8');
            $rules = [];
            foreach (self::courseCodes($name) as $code) {
                $rules[] = ['filename', mb_strtolower($code, 'UTF-8'), 3];
            }
            if ($folder !== '') $rules[] = ['folder', mb_substr($folder, 0, 80), 1];
            // Filename words are weak, but still useful when the name is
            // descriptive. Generic screenshot/WhatsApp words are ignored.
            foreach ($this->contentTokens($name) as $word) {
                $rules[] = ['keyword', $word, 1];
            }
            // This is the important part: learn the words that appear in the
            // image/document itself, so the next French worksheet or C++ slide
            // is recognised by its content instead of its filename.
            $freq = [];
            $bigrams = [];
            $prev = '';
            foreach ($this->contentTokens($content) as $word) {
                $freq[$word] = ($freq[$word] ?? 0) + 1;
                if ($prev !== '') {
                    $bigrams[$prev . ' ' . $word] = ($bigrams[$prev . ' ' . $word] ?? 0) + 1;
                }
                $prev = $word;
            }
            arsort($freq);
            arsort($bigrams);
            $added = 0;
            foreach ($bigrams as $phrase => $count) {
                $rules[] = ['keyword', mb_substr((string) $phrase, 0, 120), 3];
                if (++$added >= 5) break;
            }
            $added = 0;
            foreach ($freq as $word => $count) {
                $rules[] = ['keyword', mb_substr((string) $word, 0, 120), 2];
                if (++$added >= 8) break;
            }
            $up = $this->repo->pdo()->prepare('INSERT INTO learned_rules(session_id, kind, pattern, subject_id, weight, updated_at) VALUES(?,?,?,?,?,?) ON CONFLICT(session_id, kind, pattern, subject_id) DO UPDATE SET weight = weight + 1, updated_at = excluded.updated_at');
            foreach ($rules as [$kind, $pattern, $weight]) {
                $up->execute([$sessionId, $kind, mb_substr($pattern, 0, 120), $correctSubjectId, $weight, time()]);
            }
        } catch (\Throwable) {
        }
    }

    /** Words worth learning from a correction. @return string[] */
    private function contentTokens(string $text): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}+#]+/u', $text) ?: [] as $word) {
            $word = trim((string) $word);
            if ($word === '' || mb_strlen($word) < 4 || is_numeric($word) || isset(self::LEARN_IGNORE[$word])) {
                continue;
            }
            if (preg_match('/^(wa|img|pxl|dsc|mvimg|vid|screen|screenshot)\d+$/i', $word)) {
                continue;
            }
            $out[] = $word;
        }
        return $out;
    }
}
