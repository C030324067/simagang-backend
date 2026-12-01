<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Evaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'intern_application_id',
        'mentor_id',
        'task_average',
        'attendance_percentage',
        'final_score',
        'remarks',
        'score_discipline',
        'score_quality',
        'score_initiative',
        'score_teamwork',
        'score_softskill',
        'score_responsibility',
        'technical_scores',
        'criteria_scores',
        'grade_scale',
        'grade_letter',
        'notes',
        'evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'task_average' => 'decimal:2',
            'attendance_percentage' => 'decimal:2',
            'final_score' => 'decimal:2',
            'score_discipline' => 'decimal:2',
            'score_quality' => 'decimal:2',
            'score_initiative' => 'decimal:2',
            'score_teamwork' => 'decimal:2',
            'score_softskill' => 'decimal:2',
            'score_responsibility' => 'decimal:2',
            'technical_scores' => 'array',
            'criteria_scores' => 'array',
            'grade_scale' => 'array',
            'evaluated_at' => 'datetime',
        ];
    }

    public function intern(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, InternApplication::class, 'id', 'id', 'intern_application_id', 'user_id');
    }

    public function internApplication(): BelongsTo
    {
        return $this->belongsTo(InternApplication::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return array<int, array{criteria: string, score: float, weight: float, max_score: float}> */
    public function criteriaBreakdown(?InternApplication $application = null): array
    {
        if (is_array($this->criteria_scores) && $this->criteria_scores !== []) {
            return $this->criteria_scores;
        }

        $legacyFields = [
            'score_discipline' => 'Disiplin',
            'score_quality' => 'Perilaku dan Sopan Santun',
            'score_initiative' => 'Inisiatif',
            'score_teamwork' => 'Motivasi',
            'score_softskill' => 'Komunikasi dan Kerja Sama',
            'score_responsibility' => 'Tanggung Jawab',
        ];
        $criteria = [];
        foreach ($legacyFields as $field => $label) {
            if ($this->{$field} !== null) {
                $criteria[] = ['criteria' => $label, 'score' => (float) $this->{$field}, 'weight' => 1, 'max_score' => 100];
            }
        }
        foreach ($this->technical_scores ?? [] as $item) {
            if (isset($item['criteria'], $item['score'])) {
                $criteria[] = ['criteria' => (string) $item['criteria'], 'score' => (float) $item['score'], 'weight' => 1, 'max_score' => 100];
            }
        }

        $application ??= $this->internApplication;
        if ($application) {
            $legacyScores = $application->educationLevel() === 'SMK'
                ? $application->penilaianSmk
                : $application->penilaianKuliah;
            foreach ($legacyScores as $item) {
                $criteria[] = ['criteria' => (string) $item->aspek, 'score' => (float) $item->nilai, 'weight' => 1, 'max_score' => 100];
            }
        }

        $unique = [];
        $seen = [];
        foreach ($criteria as $item) {
            $key = mb_strtolower(trim($item['criteria']));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $item;
        }

        return $unique;
    }
}
