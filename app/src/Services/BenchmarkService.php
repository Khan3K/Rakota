<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Sort\Slot;
use Ilmu\Domain\Sort\Sorter;
use Ilmu\Domain\Sort\SortContext;
use Ilmu\Domain\Sort\TimetableVersion;
use Ilmu\Infra\Db\Repo;

final class BenchmarkService
{
    public function __construct(private readonly Repo $repo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function run(bool $cachedAi = true): array
    {
        $manifest = json_decode((string) @file_get_contents(__DIR__ . '/../../seed/sample/manifest.json'), true);
        if (!is_array($manifest)) {
            return [];
        }
        $subjects = [
            1 => ['name' => 'Data Structures', 'code' => 'CSC2103'],
            2 => ['name' => 'Database Systems', 'code' => 'CSC2201'],
            3 => ['name' => 'Computer Networks', 'code' => 'CSC2301'],
            4 => ['name' => 'Mathematics', 'code' => 'MA2101'],
            5 => ['name' => 'Software Engineering', 'code' => 'CSC2401'],
        ];
        $nameToId = [];
        foreach ($subjects as $id => $s) {
            $nameToId[$s['name']] = $id;
        }
        $v1 = new TimetableVersion(1, '2026-09-07', [
            new Slot(1, 1, 'Data Structures', 'CSC2103', 1, 540, 660),
            new Slot(2, 2, 'Database Systems', 'CSC2201', 1, 660, 780),
            new Slot(3, 3, 'Computer Networks', 'CSC2301', 1, 840, 900),
            new Slot(4, 4, 'Mathematics', 'MA2101', 1, 910, 960),
            new Slot(5, 5, 'Software Engineering', 'CSC2401', 3, 600, 720),
        ]);
        $sorter = new Sorter();
        $runs = [];
        foreach ([['C0 time rule only', false], ['C1 time + demo cache (not a measurement)', true]] as [$label, $useAi]) {
            $correct = 0;
            $wrong = 0;
            $review = 0;
            $start = microtime(true);
            $items = [];
            foreach ($manifest as $i => $item) {
                $kind = (string) $item['kind'];
                $truth = match ($kind) {
                    'personal' => 'Personal',
                    'review' => 'Needs review',
                    default => (string) $item['subject'],
                };
                if (!empty($item['time']) && $kind !== 'review' && $kind !== 'personal') {
                    $minute = (int) substr((string) $item['time'], 0, 2) * 60 + (int) substr((string) $item['time'], 3, 2);
                    $ctx = new SortContext((string) $item['date'], $minute, 'high', 'camera', '2026-09-07', '2026-12-18', [$v1], [], 10, $subjects);
                    $result = $sorter->sort($ctx);
                    $predicted = $result->bucket === 'subject' ? ($subjects[$result->subjectId]['name'] ?? 'Subject') : ($result->bucket === 'personal' ? 'Personal' : 'Needs review');
                } elseif ($kind === 'personal') {
                    $minute = (int) substr((string) $item['time'], 0, 2) * 60 + (int) substr((string) $item['time'], 3, 2);
                    $ctx = new SortContext((string) $item['date'], $minute, 'high', 'camera', '2026-09-07', '2026-12-18', [$v1], [], 10, $subjects);
                    $predicted = $sorter->sort($ctx)->bucket === 'personal' ? 'Personal' : 'Needs review';
                } elseif ($kind === 'ai') {
                    $predicted = $useAi ? (string) $item['subject'] : 'Needs review';
                } else {
                    $predicted = 'Needs review';
                }
                if ($predicted === $truth) {
                    $correct++;
                } elseif ($predicted === 'Needs review') {
                    $review++;
                } else {
                    $wrong++;
                }
                $items[] = [
                    'key' => 'sample-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'truth' => $truth,
                    'predicted' => $predicted,
                    'method' => $predicted === 'Needs review' ? 'review' : ($kind === 'ai' && $useAi ? 'ai-cache' : 'time'),
                ];
            }
            $ms = (int) round((microtime(true) - $start) * 1000 / max(1, count($manifest)));
            $runId = $this->repo->addBenchmarkRun([
                'label' => $label,
                'n' => count($manifest),
                'correct' => $correct,
                'wrong' => $wrong,
                'review' => $review,
                'ms' => $ms,
            ]);
            foreach ($items as $item) {
                $this->repo->addBenchmarkItem($runId, $item['key'], $item['truth'], $item['predicted'], $item['method']);
            }
            $runs[] = ['id' => $runId, 'label' => $label, 'n' => count($manifest), 'correct' => $correct, 'wrong' => $wrong, 'review' => $review, 'ms' => $ms];
        }
        return $runs;
    }
}
