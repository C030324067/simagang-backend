<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Evaluation;
use App\Models\InstitutionEvaluationRubric;
use App\Models\InternApplication;
use App\Models\Logbook;
use App\Models\Task;
use App\Models\User;
use App\Services\EffectiveWorkingDaysCalculator;
use App\Services\EvaluationScoring;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class EvaluationController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Evaluation::with(['intern.division', 'mentor', 'internApplication.certificate'])->latest();

        $activeRole = $user->activeRole();
        if ($user->role === 'kabid' && $activeRole !== 'mentor') {
            return $this->errorResponse('Pilih mode Mentor untuk mengakses data bimbingan.', 403);
        }
        if ($activeRole === 'intern') {
            $query->whereHas('internApplication', fn ($q) => $q->where('user_id', $user->id));
        } elseif ($activeRole === 'mentor') {
            abort_unless($user->isMentorContext(), 403, 'Akun ini tidak memiliki akses pembimbing.');
            $query->where('mentor_id', $user->id)
                ->whereHas('internApplication', fn ($applications) => $applications->forMentor((int) $user->id));
        }

        return $this->successResponse($query->paginate($request->input('per_page', 15)), 'Daftar evaluasi akhir berhasil dimuat.');
    }

    public function show(Request $request, User $intern): JsonResponse
    {
        $actor = $request->user();
        if ($actor->role === 'kabid' && $actor->activeRole() !== 'mentor') {
            return $this->errorResponse('Pilih mode Mentor untuk mengakses data bimbingan.', 403);
        }
        if ($actor->activeRole() === 'mentor' && ! $this->mentorCanReview($actor, $intern)) {
            return $this->errorResponse('Anda tidak berhak melihat evaluasi peserta ini.', 403);
        }

        if ($actor->activeRole() === 'intern' && (int) $intern->id !== (int) $actor->id) {
            return $this->errorResponse('Anda tidak berhak melihat evaluasi peserta lain.', 403);
        }

        $evaluation = Evaluation::with(['intern.division', 'mentor', 'internApplication.certificate'])
            ->whereHas('internApplication', function ($query) use ($intern, $actor): void {
                $query->where('user_id', $intern->id);
                if ($actor->activeRole() === 'mentor') {
                    $query->forMentor((int) $actor->id);
                }
            })
            ->when($actor->activeRole() === 'mentor', fn ($query) => $query->where('mentor_id', $actor->id))
            ->latest('id')
            ->first();
        if (! $evaluation) {
            return $this->errorResponse('Evaluasi akhir peserta belum tersedia.', 404);
        }

        return $this->successResponse($evaluation, 'Detail evaluasi akhir peserta.');
    }

    public function metrics(Request $request, User $intern, EffectiveWorkingDaysCalculator $workingDays): JsonResponse
    {
        $actor = $request->user();
        if ($actor->role === 'kabid' && $actor->activeRole() !== 'mentor') {
            return $this->errorResponse('Pilih mode Mentor untuk mengakses data bimbingan.', 403);
        }
        $canViewMetrics = $actor->activeRole() === 'intern'
            ? (int) $actor->id === (int) $intern->id
            : $this->mentorCanReview($actor, $intern);
        if (! $canViewMetrics) {
            return $this->errorResponse('Anda tidak berhak melihat metrik peserta ini.', 403);
        }

        try {
            $application = $this->applicationForMentor($actor, $intern);

            return $this->successResponse(
                $this->buildMetrics($intern, $workingDays, $application, $actor->activeRole() === 'mentor' ? $actor : null),
                'Metrik perkembangan peserta berhasil dihitung.',
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal menghitung metrik evaluasi akhir.', [
                'intern_id' => $intern->id,
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('Metrik hari kerja belum dapat dihitung. Coba lagi nanti.', 503);
        }
    }

    public function rubric(Request $request, InternApplication $application): JsonResponse
    {
        $mentor = $request->user();
        $intern = $application->user;
        $isAssignedApplication = InternApplication::query()
            ->forMentor((int) $mentor->id)
            ->whereKey($application->id)
            ->exists();
        if (! $mentor->isMentorContext() || ! $intern || ! $isAssignedApplication) {
            return $this->errorResponse('Anda tidak berhak melihat standar penilaian institusi ini.', 403);
        }

        $rubric = InstitutionEvaluationRubric::query()
            ->where('institution_key', InstitutionEvaluationRubric::keyFor($application->institution_name))
            ->first();

        if ($rubric) {
            $rubric->setAttribute('criteria', Evaluation::withoutDefaultCriteriaWhenInstitutionCriteriaExist($rubric->criteria ?? []));
        }

        return $this->successResponse($rubric, 'Standar penilaian institusi berhasil dimuat.');
    }

    public function store(Request $request, EffectiveWorkingDaysCalculator $workingDays, EvaluationScoring $scoring): JsonResponse
    {
        $validated = $request->validate([
            'intern_id' => ['required', 'integer', 'exists:users,id'],
            'criteria_scores' => ['sometimes', 'array', 'min:1', 'max:30'],
            'criteria_scores.*.criteria' => ['required', 'string', 'max:255'],
            'criteria_scores.*.score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'criteria_scores.*.weight' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'criteria_scores.*.max_score' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'score_discipline' => ['required_without:criteria_scores', 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_quality' => ['required_without:criteria_scores', 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_initiative' => ['required_without:criteria_scores', 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_teamwork' => ['required_without:criteria_scores', 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_softskill' => ['required_without:criteria_scores', 'nullable', 'numeric', 'min:0', 'max:100'],
            'technical_scores' => ['nullable', 'array', 'max:7'],
            'technical_scores.*.criteria' => ['required', 'string', 'max:255', 'distinct'],
            'technical_scores.*.score' => ['required', 'numeric', 'min:0', 'max:100'],
            'grade_scale' => ['sometimes', 'array', 'min:1', 'max:10'],
            'grade_scale.*.grade' => ['required', 'string', 'max:10', 'distinct'],
            'grade_scale.*.min_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'grade_scale.*.description' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $mentor = $request->user();
        $intern = User::query()->where('role', 'intern')->find($validated['intern_id']);
        if (! $intern) {
            return $this->errorResponse('Peserta magang tidak ditemukan.', 422);
        }
        if (! $this->mentorCanReview($mentor, $intern)) {
            return $this->errorResponse('Anda tidak berhak menilai peserta ini.', 403);
        }

        $application = $this->applicationForMentor($mentor, $intern);
        if (! $application) {
            return $this->errorResponse('Peserta belum memiliki periode magang yang disetujui.', 422);
        }

        $technicalScores = $validated['technical_scores'] ?? [];
        $criteriaScores = $validated['criteria_scores'] ?? [];
        if ($criteriaScores === []) {
            if ($technicalScores === []) {
                throw ValidationException::withMessages([
                    'technical_scores' => 'Isi kriteria penilaian institusi sebelum menyimpan evaluasi.',
                    'criteria_scores' => 'Isi kriteria penilaian institusi sebelum menyimpan evaluasi.',
                ]);
            }
            foreach (['score_discipline', 'score_quality', 'score_initiative', 'score_teamwork', 'score_softskill'] as $field) {
                $criteriaScores[] = [
                    'criteria' => match ($field) {
                        'score_discipline' => 'Disiplin',
                        'score_quality' => 'Perilaku dan Sopan Santun',
                        'score_initiative' => 'Inisiatif',
                        'score_teamwork' => 'Motivasi',
                        default => 'Komunikasi dan Kerja Sama',
                    },
                    'score' => $validated[$field],
                    'weight' => 1,
                    'max_score' => 100,
                ];
            }
            foreach ($technicalScores as $item) {
                $criteriaScores[] = ['criteria' => $item['criteria'], 'score' => $item['score'], 'weight' => 1, 'max_score' => 100];
            }
        }

        $criteriaScores = array_map(static function (array $item): array {
            return [
                'criteria' => trim($item['criteria']),
                'score' => (float) $item['score'],
                'weight' => (float) ($item['weight'] ?? 1),
                'max_score' => (float) ($item['max_score'] ?? 100),
            ];
        }, $criteriaScores);
        if (collect($criteriaScores)->contains(static fn (array $item): bool => $item['criteria'] === '' || $item['score'] > $item['max_score'])) {
            throw ValidationException::withMessages([
                'criteria_scores' => 'Nama kriteria harus diisi dan nilai tidak boleh melebihi nilai maksimum kriterianya.',
            ]);
        }
        $normalizedCriteria = array_map(static fn (array $item): string => mb_strtolower($item['criteria']), $criteriaScores);
        if (count(array_unique($normalizedCriteria)) !== count($normalizedCriteria)) {
            throw ValidationException::withMessages([
                'criteria_scores' => 'Nama kriteria penilaian tidak boleh duplikat.',
            ]);
        }

        $rubricKey = InstitutionEvaluationRubric::keyFor($application->institution_name);
        $institutionRubric = InstitutionEvaluationRubric::query()->where('institution_key', $rubricKey)->first();
        $gradeScale = $validated['grade_scale'] ?? $institutionRubric?->grade_scale ?? $scoring->defaultGradeScale();
        $gradeThresholds = array_map(static fn (array $item): float => (float) $item['min_score'], $gradeScale);
        if (! in_array(0.0, $gradeThresholds, true) || count(array_unique($gradeThresholds)) !== count($gradeThresholds)) {
            throw ValidationException::withMessages([
                'grade_scale' => 'Skala predikat harus memiliki batas nilai 0 dan setiap batas harus berbeda.',
            ]);
        }
        $gradeScale = array_map(static fn (array $item): array => [
            'grade' => trim($item['grade']),
            'min_score' => (float) $item['min_score'],
            'description' => trim($item['description']),
        ], $gradeScale);

        $endDateStr = Carbon::parse($application->end_date)->toDateString();
        if (now()->toDateString() < $endDateStr) {
            return $this->errorResponse('Evaluasi akhir baru dapat diberikan setelah periode magang selesai.', 422);
        }

        try {
            $metrics = $this->buildMetrics($intern, $workingDays, $application, $mentor);
        } catch (Throwable $exception) {
            Log::warning('Evaluasi akhir gagal menghitung metrik peserta.', [
                'intern_id' => $intern->id,
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('Metrik hari kerja belum dapat dihitung. Evaluasi belum disimpan.', 503);
        }

        $scoreSummary = $scoring->weightedAverage($criteriaScores);
        $finalScore = $scoreSummary['final_score'];
        $grade = $scoring->gradeFor($finalScore, $gradeScale);
        $legacyFields = array_intersect_key($validated, array_flip([
            'score_discipline', 'score_quality', 'score_initiative', 'score_teamwork', 'score_softskill',
        ]));

        $evaluation = DB::transaction(function () use ($application, $mentor, $validated, $metrics, $finalScore, $grade, $criteriaScores, $gradeScale, $legacyFields, $technicalScores, $rubricKey): Evaluation {
            $legacyValues = array_fill_keys([
                'score_discipline', 'score_quality', 'score_initiative', 'score_teamwork', 'score_softskill',
            ], null);
            $evaluation = Evaluation::updateOrCreate(
                ['intern_application_id' => $application->id],
                array_merge($legacyValues, $legacyFields, [
                    'mentor_id' => $mentor->id,
                    'technical_scores' => array_key_exists('criteria_scores', $validated) ? null : $technicalScores,
                    'criteria_scores' => $criteriaScores,
                    'grade_scale' => $gradeScale,
                    'task_average' => 0,
                    'attendance_percentage' => $metrics['attendance_percentage'],
                    'final_score' => $finalScore,
                    'grade_letter' => $grade['grade'],
                    'notes' => $validated['notes'] ?? null,
                    'remarks' => $validated['notes'] ?? null,
                    'evaluated_at' => now(),
                ]),
            );

            InstitutionEvaluationRubric::updateOrCreate(
                ['institution_key' => $rubricKey],
                [
                    'institution_name' => $application->institution_name,
                    'criteria' => array_map(static fn (array $item): array => [
                        'criteria' => $item['criteria'],
                        'weight' => $item['weight'],
                        'max_score' => $item['max_score'],
                    ], $criteriaScores),
                    'grade_scale' => $gradeScale,
                ],
            );

            $application->update(['internship_status' => 'completed']);

            return $evaluation;
        });

        $evaluation->load(['intern.division', 'mentor', 'internApplication.certificate']);
        $evaluation->setAttribute('evaluation_summary', sprintf(
            'Nilai akhir %s (%s), berdasarkan %d kriteria institusi dengan total bobot %s.',
            number_format($finalScore, 2),
            $grade['grade'],
            count($criteriaScores),
            number_format($scoreSummary['total_weight'], 2),
        ));
        $evaluation->setAttribute('grade_description', $grade['description']);
        $evaluation->setAttribute('criteria_scores', $criteriaScores);
        $evaluation->setAttribute('grade_scale', $gradeScale);
        $evaluation->setAttribute('education_level', $application->educationLevel());
        $evaluation->setAttribute('metrics', $metrics);

        return $this->successResponse($evaluation, 'Evaluasi akhir berhasil disimpan. Ringkasan nilai tersedia untuk penerbitan sertifikat.', 201);
    }

    private function mentorCanReview(User $mentor, User $intern): bool
    {
        return $mentor->isMentorContext()
            && $intern->role === 'intern'
            && InternApplication::query()
                ->forMentor((int) $mentor->id)
                ->where('user_id', $intern->id)
                ->exists();
    }

    private function applicationForMentor(User $mentor, User $intern): ?InternApplication
    {
        return InternApplication::query()
            ->forMentor((int) $mentor->id)
            ->where('user_id', $intern->id)
            ->latest('id')
            ->first();
    }

    /** @return array<string, int|float|string> */
    private function buildMetrics(
        User $intern,
        EffectiveWorkingDaysCalculator $workingDays,
        ?InternApplication $application = null,
        ?User $mentor = null,
    ): array {
        $application ??= InternApplication::query()
            ->where('user_id', $intern->id)
            ->where('final_status', 'accepted')
            ->latest('id')
            ->first();
        if (! $application) {
            throw new \RuntimeException('Peserta belum memiliki periode magang yang disetujui.');
        }

        $startDate = Carbon::parse($application->start_date)->toDateString();
        $endDate = Carbon::parse($application->end_date)->toDateString();
        $today = now()->toDateString();

        if ($today < $startDate) {
            $workingDates = [];
            $endDateForCalculation = $startDate;
        } else {
            $endDateForCalculation = $endDate < $today ? $endDate : $today;
            $workingDates = $workingDays->getEffectiveWorkingDates($startDate, $endDateForCalculation);
        }

        $totalWorkingDays = count($workingDates);
        $filledDays = $totalWorkingDays === 0 ? 0 : Logbook::query()
            ->where('intern_application_id', $application->id)
            ->whereIn('date', $workingDates)
            ->distinct()
            ->count('date');

        $tasks = Task::query()->where('assigned_to', $intern->id);
        if ($mentor) {
            $tasks->where('created_by', $mentor->id);
        }
        $totalTasks = (clone $tasks)->count();
        $completedTasks = (clone $tasks)->where('status', 'completed')->count();
        $inProgressTasks = (clone $tasks)->where('status', 'in_progress')->count();
        $revisionTasks = (clone $tasks)->where('status', 'revision_needed')->count();
        $taskPercentage = $totalTasks === 0 ? 100 : round(($completedTasks / $totalTasks) * 100, 2);

        $attendanceTotal = $totalWorkingDays === 0 ? 0 : Attendance::query()
            ->where('intern_application_id', $application->id)
            ->whereBetween('date', [$startDate, $endDateForCalculation])
            ->whereIn('date', $workingDates)
            ->whereIn('status', ['present', 'late'])
            ->where('approval_status', 'approved')
            ->count();

        return [
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'in_progress_tasks' => $inProgressTasks,
            'revision_tasks' => $revisionTasks,
            'task_completion_percentage' => $taskPercentage,
            'logbook_completion_percentage' => $totalWorkingDays === 0 ? 0 : round(($filledDays / $totalWorkingDays) * 100, 2),
            'filled_working_days' => $filledDays,
            'total_working_days' => $totalWorkingDays,
            'attendance_percentage' => $totalWorkingDays === 0 ? 0 : round(($attendanceTotal / $totalWorkingDays) * 100, 2),
        ];
    }
}
