<?php
declare(strict_types=1);

$out = __DIR__ . '/../seed/sample';
if (!is_dir($out)) {
    mkdir($out, 0770, true);
}
$font = __DIR__ . '/../seed/fonts/DejaVuSans.ttf';
$bold = __DIR__ . '/../seed/fonts/DejaVuSans-Bold.ttf';
$colors = [
    'DS' => [47, 109, 181],
    'DB' => [192, 86, 42],
    'NW' => [46, 139, 87],
    'MA' => [138, 91, 168],
    'SE' => [168, 122, 0],
];

$items = [];
$add = function (string $subject, string $code, string $week, string $day, string $date, ?string $time, string $kind, string $title, string $body) use (&$items) {
    $items[] = compact('subject', 'code', 'week', 'day', 'date', 'time', 'kind', 'title', 'body');
};

// Data Structures — 12 (10 timed, 2 read by ILMU)
foreach ([
    ['2026-11-09', '09:18', 'Arrays and lists', 'Contiguous memory, index arithmetic, amortised append.'],
    ['2026-11-09', '09:47', 'Stacks and queues', 'LIFO and FIFO; array and linked implementations.'],
    ['2026-11-09', '10:24', 'Hash tables', 'Hash functions, collisions, open addressing, chaining.'],
    ['2026-11-16', '09:12', 'Trees', 'Root, leaf, height, binary search tree invariants.'],
    ['2026-11-16', '10:31', 'Tree traversals', 'Pre-order, in-order, post-order, level-order.'],
    ['2026-11-23', '09:06', 'Balanced trees', 'AVL rotations and red-black properties.'],
    ['2026-11-30', '09:26', 'Heaps', 'Complete tree, heapify, priority queue operations.'],
    ['2026-12-07', '09:31', 'Graphs', 'Adjacency list, adjacency matrix, BFS and DFS.'],
    ['2026-12-07', '10:16', 'Shortest paths', 'Dijkstra, edge relaxation, priority queue.'],
    ['2026-12-07', '10:44', 'Revision checklist', 'Complexities, invariants, common exam mistakes.'],
] as $i => $row) {
    $add('Data Structures', 'CSC2103', 'Week ' . (11 + intdiv($i, 3)), 'Monday', $row[0], $row[1], 'time', $row[2], $row[3]);
}
$add('Data Structures', 'CSC2103', 'Week 12', 'Monday', '2026-11-16', null, 'ai', 'Graph representations', 'CSC2103 Data Structures — adjacency list vs matrix.');
$add('Data Structures', 'CSC2103', 'Week 13', 'Monday', '2026-11-23', null, 'ai', 'Complexity table', 'CSC2103 Data Structures — best, average and worst case.');

// Database Systems — 8 (6 timed, 2 AI)
foreach ([
    ['2026-11-09', '11:14', 'Relational model', 'Relations, tuples, attributes, keys.'],
    ['2026-11-09', '11:46', 'SQL joins', 'Inner, left, right, full outer joins.'],
    ['2026-11-09', '12:21', 'Normalisation', '1NF, 2NF, 3NF, BCNF with examples.'],
    ['2026-11-23', '11:32', 'Transactions', 'ACID, isolation levels, anomalies.'],
    ['2026-11-30', '12:06', 'Indexes', 'B+ tree indexes and query plans.'],
    ['2026-12-07', '12:02', 'Revision', 'ER diagrams, normalisation and SQL practice.'],
] as $i => $row) {
    $add('Database Systems', 'CSC2201', 'Week ' . (11 + intdiv($i, 2)), 'Monday', $row[0], $row[1], 'time', $row[2], $row[3]);
}
$add('Database Systems', 'CSC2201', 'Week 12', 'Monday', '2026-11-16', null, 'ai', 'Entity relationship model', 'CSC2201 Database Systems — entities and relationships.');
$add('Database Systems', 'CSC2201', 'Week 13', 'Monday', '2026-11-23', null, 'ai', 'SQL practice', 'CSC2201 Database Systems — SELECT, WHERE, GROUP BY.');

// Networks — 5 (4 timed, 1 AI)
foreach ([
    ['2026-11-09', '14:12', 'OSI model', 'Seven layers and their responsibilities.'],
    ['2026-11-09', '14:41', 'TCP handshake', 'SYN, SYN-ACK, ACK and connection teardown.'],
    ['2026-11-16', '14:27', 'IP addressing', 'Subnets, masks and CIDR notation.'],
    ['2026-11-30', '14:08', 'Routing', 'Distance vector and link state routing.'],
] as $i => $row) {
    $add('Computer Networks', 'CSC2301', 'Week ' . (11 + intdiv($i, 2)), 'Monday', $row[0], $row[1], 'time', $row[2], $row[3]);
}
$add('Computer Networks', 'CSC2301', 'Week 12', 'Monday', '2026-11-16', null, 'ai', 'Subnetting worked example', 'CSC2301 Computer Networks — 192.168.10.0/26.');

// Mathematics — 4 timed
foreach ([
    ['2026-11-09', '15:16', 'Matrices', 'Matrix multiplication and determinants.'],
    ['2026-11-09', '15:42', 'Eigenvalues', 'Characteristic equation and eigenvectors.'],
    ['2026-11-23', '15:21', 'Probability', 'Conditional probability and Bayes theorem.'],
    ['2026-11-30', '15:33', 'Revision', 'Worked problems for the final exam.'],
] as $i => $row) {
    $add('Mathematics', 'MA2101', 'Week ' . (11 + $i), 'Monday', $row[0], $row[1], 'time', $row[2], $row[3]);
}

// Software Engineering — 5 (4 timed, 1 AI)
foreach ([
    ['2026-11-11', '10:12', 'Requirements', 'Functional and non-functional requirements.'],
    ['2026-11-11', '10:52', 'User stories', 'Acceptance criteria and INVEST principles.'],
    ['2026-11-11', '11:31', 'Testing pyramid', 'Unit, integration and end-to-end tests.'],
    ['2026-11-25', '10:22', 'Agile ceremonies', 'Sprint planning, review and retrospective.'],
] as $i => $row) {
    $add('Software Engineering', 'CSC2401', 'Week ' . (11 + $i), 'Wednesday', $row[0], $row[1], 'time', $row[2], $row[3]);
}
$add('Software Engineering', 'CSC2401', 'Week 13', 'Wednesday', '2026-11-25', null, 'ai', 'Sprint board', 'CSC2401 Software Engineering — backlog and sprint board.');

// Personal — 3
$add('Personal', '', '', 'Tuesday', '2026-11-10', '10:05', 'personal', 'Lunch with the study group', 'A photo outside class hours.');
$add('Personal', '', '', 'Saturday', '2026-11-14', '16:20', 'personal', 'Library desk', 'A photo taken during the weekend.');
$add('Personal', '', '', 'Monday', '2026-12-21', '10:00', 'personal', 'After the semester', 'A photo after the semester ended.');

// Needs review — 3
$add('Needs review', '', '', '', '2026-11-18', null, 'review', 'Unreadable whiteboard', 'The text could not be read.');
$add('Needs review', '', '', '', '2026-11-19', null, 'review', 'No timestamp', 'This photo has no timestamp.');
$add('Needs review', '', '', '', '2026-11-20', null, 'review', 'Two classes could fit', 'Two classes could fit this time.');

$num = 1;
foreach ($items as $item) {
    $w = 1000;
    $h = 750;
    $im = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefilledrectangle($im, 0, 0, $w, $h, $white);
    $rgb = $colors[$item['code']] ?? [47, 109, 181];
    $accent = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    $dark = imagecolorallocate($im, 24, 32, 43);
    $mid = imagecolorallocate($im, 70, 81, 98);
    $light = imagecolorallocate($im, 238, 240, 243);
    imagefilledrectangle($im, 0, 0, $w, 84, $accent);
    imagefilledrectangle($im, 0, 84, $w, 90, $light);

    if ($item['kind'] === 'personal') {
        // A simple photographic-looking scene instead of a slide.
        $bg = imagecolorallocate($im, 232, 236, 241);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        $sun = imagecolorallocate($im, 240, 196, 92);
        imagefilledellipse($im, 720, 220, 260, 260, $sun);
        $hill = imagecolorallocate($im, 67, 122, 89);
        imagefilledpolygon($im, [0, 620, 260, 420, 520, 620, 760, 390, 1000, 640, 1000, 750, 0, 750], $hill);
        $text = $item['title'];
        imagettftext($im, 28, 0, 48, 690, $dark, $bold, $text);
        imagettftext($im, 18, 0, 48, 720, $mid, $font, 'Taken outside class hours');
    } else {
        $code = $item['code'];
        $week = $item['week'];
        imagettftext($im, 22, 0, 40, 53, $white, $bold, $code ?: 'ILMU');
        $subject = $item['subject'];
        imagettftext($im, 16, 0, 40, 76, $white, $font, $subject . ' · ' . $week);
        // Title wrapped
        $title = $item['title'];
        $lines = [];
        $words = explode(' ', $title);
        $line = '';
        foreach ($words as $word) {
            $test = trim($line . ' ' . $word);
            if (strlen($test) > 30) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $test;
            }
        }
        $lines[] = $line;
        $y = 190;
        foreach ($lines as $ln) {
            imagettftext($im, 40, 0, 48, $y, $dark, $bold, $ln);
            $y += 54;
        }
        $y += 16;
        $body = $item['body'];
        $words = explode(' ', $body);
        $line = '';
        $bodyLines = [];
        foreach ($words as $word) {
            $test = trim($line . ' ' . $word);
            if (strlen($test) > 64) {
                $bodyLines[] = $line;
                $line = $word;
            } else {
                $line = $test;
            }
        }
        $bodyLines[] = $line;
        foreach ($bodyLines as $ln) {
            imagettftext($im, 22, 0, 48, $y, $mid, $font, $ln);
            $y += 34;
        }
        $y += 16;
        foreach (['Key idea for the exam', 'Work through the example before the tutorial', 'Ask if the invariant is unclear'] as $bullet) {
            imagefilledellipse($im, 54, $y - 8, 10, 10, $accent);
            imagettftext($im, 20, 0, 72, $y, $mid, $font, $bullet);
            $y += 32;
        }
        imagettftext($im, 16, 0, 48, 710, $mid, $font, 'CSC2103 · Week 12 · Lecture slide');
        $footer = $item['date'] . ($item['time'] ? ' · ' . $item['time'] : ' · no reliable time');
        imagettftext($im, 14, 0, 48, 732, $mid, $font, $footer);
    }
    $file = sprintf('%s/s%02d.jpg', $out, $num);
    imagejpeg($im, $file, 86);
    imagedestroy($im);
    $num++;
}
foreach ($items as $i => &$item) {
    $item['file'] = sprintf('s%02d.jpg', $i + 1);
}
unset($item);
file_put_contents($out . '/manifest.json', json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "Generated " . ($num - 1) . " sample images in $out\n";
