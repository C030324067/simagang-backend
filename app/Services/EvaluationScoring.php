<?php

namespace App\Services;

class EvaluationScoring
{
    /** @return array<int, array{grade: string, min_score: float, description: string}> */
    public function defaultGradeScale(): array
    {
        return [
            ['grade' => 'A', 'min_score' => 90, 'description' => 'SANGAT BAIK'],
            ['grade' => 'B', 'min_score' => 75, 'description' => 'BAIK'],
            ['grade' => 'C', 'min_score' => 60, 'description' => 'CUKUP'],
            ['grade' => 'D', 'min_score' => 0, 'description' => 'KURANG'],
        ];
    }

    /** @param array<int, array{score: int|float|string, weight?: int|float|string, max_score?: int|float|string}> $criteria
     * @return array{final_score: float, total_weight: float}
     */
    public function weightedAverage(array $criteria): array
    {
        $weightedTotal = 0.0;
        $totalWeight = 0.0;
        foreach ($criteria as $item) {
            $weight = (float) ($item['weight'] ?? 1);
            $maxScore = (float) ($item['max_score'] ?? 100);
            $score = (float) $item['score'];
            $weightedTotal += ($score / $maxScore) * 100 * $weight;
            $totalWeight += $weight;
        }

        return [
            'final_score' => round($weightedTotal / $totalWeight, 2),
            'total_weight' => round($totalWeight, 2),
        ];
    }

    /** @param array<int, array{grade: string, min_score: int|float|string, description: string}> $gradeScale
     * @return array{grade: string, description: string}
     */
    public function gradeFor(float $score, array $gradeScale): array
    {
        usort($gradeScale, static fn (array $left, array $right): int => (float) $right['min_score'] <=> (float) $left['min_score']);
        foreach ($gradeScale as $grade) {
            if ($score >= (float) $grade['min_score']) {
                return ['grade' => $grade['grade'], 'description' => $grade['description']];
            }
        }

        return ['grade' => '-', 'description' => 'Belum memiliki predikat'];
    }
}
