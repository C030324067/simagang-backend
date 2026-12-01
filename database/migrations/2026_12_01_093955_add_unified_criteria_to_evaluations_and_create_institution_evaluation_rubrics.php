<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->json('criteria_scores')->nullable();
            $table->json('grade_scale')->nullable();
        });

        Schema::create('institution_evaluation_rubrics', function (Blueprint $table): void {
            $table->id();
            $table->string('institution_key')->unique();
            $table->string('institution_name');
            $table->json('criteria');
            $table->json('grade_scale');
            $table->timestamps();
        });

        $legacyCriteria = [
            'score_discipline' => 'Disiplin',
            'score_quality' => 'Perilaku dan Sopan Santun',
            'score_initiative' => 'Inisiatif',
            'score_teamwork' => 'Motivasi',
            'score_softskill' => 'Komunikasi dan Kerja Sama',
            'score_responsibility' => 'Tanggung Jawab',
        ];

        foreach (DB::table('evaluations')->whereNull('criteria_scores')->orderBy('id')->lazyById() as $evaluation) {
            $criteria = [];
            foreach ($legacyCriteria as $column => $label) {
                if ($evaluation->{$column} !== null) {
                    $criteria[] = ['criteria' => $label, 'score' => (float) $evaluation->{$column}, 'weight' => 1, 'max_score' => 100];
                }
            }

            $technicalScores = json_decode((string) ($evaluation->technical_scores ?? '[]'), true) ?: [];
            foreach ($technicalScores as $item) {
                if (is_array($item) && isset($item['criteria'], $item['score'])) {
                    $criteria[] = ['criteria' => (string) $item['criteria'], 'score' => (float) $item['score'], 'weight' => 1, 'max_score' => 100];
                }
            }

            $application = null;
            if ($evaluation->intern_application_id) {
                $application = DB::table('intern_applications')
                    ->where('id', $evaluation->intern_application_id)
                    ->first(['jenjang', 'institution_name']);
                $level = mb_strtolower((string) ($application->jenjang ?? ''));
                $institution = mb_strtolower((string) ($application->institution_name ?? ''));
                $tableName = str_contains($level, 'smk') || str_contains($institution, 'smk') ? 'penilaian_smk' : 'penilaian_kuliah';
                if (Schema::hasTable($tableName)) {
                    foreach (DB::table($tableName)->where('intern_application_id', $evaluation->intern_application_id)->orderBy('id')->get(['aspek', 'nilai']) as $item) {
                        $criteria[] = ['criteria' => (string) $item->aspek, 'score' => (float) $item->nilai, 'weight' => 1, 'max_score' => 100];
                    }
                }
            }

            $criteria = $this->removeDuplicateCriteria($criteria);
            if ($criteria !== []) {
                $gradeScale = $this->defaultGradeScale();
                DB::table('evaluations')->where('id', $evaluation->id)->update([
                    'criteria_scores' => json_encode($criteria, JSON_THROW_ON_ERROR),
                    'grade_scale' => json_encode($gradeScale, JSON_THROW_ON_ERROR),
                ]);

                $institutionName = (string) ($application->institution_name ?? '');
                if ($institutionName !== '') {
                    $now = now();
                    DB::table('institution_evaluation_rubrics')->updateOrInsert(
                        ['institution_key' => Str::lower(Str::squish($institutionName))],
                        [
                            'institution_name' => $institutionName,
                            'criteria' => json_encode(array_map(static fn (array $item): array => [
                                'criteria' => $item['criteria'],
                                'weight' => $item['weight'],
                                'max_score' => $item['max_score'],
                            ], $criteria), JSON_THROW_ON_ERROR),
                            'grade_scale' => json_encode($gradeScale, JSON_THROW_ON_ERROR),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                    );
                }
            }
        }

        foreach (['penilaian_smk', 'penilaian_kuliah'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            DB::table($tableName)
                ->join('intern_applications', 'intern_applications.id', '=', $tableName.'.intern_application_id')
                ->select([
                    $tableName.'.id as score_row_id',
                    'intern_applications.institution_name',
                    $tableName.'.aspek',
                ])
                ->orderBy($tableName.'.id')
                ->chunkById(500, function ($rows): void {
                    foreach ($rows as $row) {
                        $institutionName = (string) $row->institution_name;
                        if ($institutionName === '') {
                            continue;
                        }

                        $institutionKey = Str::lower(Str::squish($institutionName));
                        $rubric = DB::table('institution_evaluation_rubrics')
                            ->where('institution_key', $institutionKey)
                            ->first(['criteria', 'grade_scale']);
                        $criteria = json_decode((string) ($rubric->criteria ?? '[]'), true) ?: [];
                        $criterionName = trim((string) $row->aspek);
                        $criterionExists = collect($criteria)->contains(
                            static fn (array $item): bool => mb_strtolower(trim((string) ($item['criteria'] ?? ''))) === mb_strtolower($criterionName),
                        );
                        if ($criterionName === '' || $criterionExists) {
                            continue;
                        }

                        $criteria[] = ['criteria' => $criterionName, 'weight' => 1, 'max_score' => 100];
                        $now = now();
                        DB::table('institution_evaluation_rubrics')->updateOrInsert(
                            ['institution_key' => $institutionKey],
                            [
                                'institution_name' => $institutionName,
                                'criteria' => json_encode($criteria, JSON_THROW_ON_ERROR),
                                'grade_scale' => $rubric->grade_scale ?? json_encode($this->defaultGradeScale(), JSON_THROW_ON_ERROR),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ],
                        );
                    }
                }, $tableName.'.id', 'score_row_id');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback ditolak agar kriteria, bobot, dan skala nilai institusi yang sudah tersimpan tidak terhapus. Gunakan backup tervalidasi atau migrasi forward untuk perubahan skema.');
    }

    /** @param array<int, array{criteria: string, score: float, weight: int, max_score: int}> $criteria */
    private function removeDuplicateCriteria(array $criteria): array
    {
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

    /** @return array<int, array{grade: string, min_score: int, description: string}> */
    private function defaultGradeScale(): array
    {
        return [
            ['grade' => 'A', 'min_score' => 90, 'description' => 'SANGAT BAIK'],
            ['grade' => 'B', 'min_score' => 75, 'description' => 'BAIK'],
            ['grade' => 'C', 'min_score' => 60, 'description' => 'CUKUP'],
            ['grade' => 'D', 'min_score' => 0, 'description' => 'KURANG'],
        ];
    }
};
