<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveKabidRequest;
use App\Mail\OfficialAcceptanceLetter;
use App\Models\Division;
use App\Models\InternApplication;
use App\Models\InternApplicationHistory;
use App\Models\InternshipPeriod;
use App\Models\SuratBalasan;
use App\Models\User;
use App\Traits\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    use ApiResponse;

    /**
     * List all applications with filtering.
     */
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $activeRole = $actor->activeRole();
        $query = InternApplication::with([
            'user',
            'division',
            'verifierKepegawaian',
            'verifierKabid',
            'verifierKadis',
            'histories.actor:id,name,role',
        ])
            ->latest();

        if ($activeRole === 'kabid') {
            if (! $actor->division_id) {
                return $this->errorResponse('Akun Kepala Bidang belum terhubung dengan bidang.', 403);
            }

            $query->forKabidDivision((int) $actor->division_id)
                ->whereIn('status', ['pending_kadis', 'approved_by_kadis', 'accepted', 'rejected_by_kabid']);
        }

        if ($request->filled('final_status')) {
            $query->where('final_status', $request->input('final_status'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->input('division_id'));
        }

        if ($request->filled('application_type')) {
            $query->where('application_type', $request->input('application_type'));
        }

        if ($activeRole === 'mentor') {
            if (! $actor->isMentorContext()) {
                return $this->errorResponse('Akun ini tidak memiliki akses pembimbing.', 403);
            }

            $query->forMentor((int) $actor->id)
                ->activeInternships();
        }

        $applications = $query->paginate($this->perPage($request));

        return $this->successResponse($applications, 'Daftar pengajuan magang berhasil dimuat');
    }

    /**
     * Get single application details.
     */
    public function show(Request $request, InternApplication $application): JsonResponse
    {
        $actor = $request->user();
        $activeRole = $actor->activeRole();
        abort_unless($activeRole !== 'intern' || (int) $application->user_id === (int) $actor->id, 403);

        if ($activeRole === 'kabid') {
            abort_unless(
                $actor->division_id
                    && (int) $application->division_id === (int) $actor->division_id,
                403,
            );
        }

        if ($activeRole === 'mentor') {
            abort_unless($actor->canMentorApplication($application), 404);
        }

        $application->load(['user', 'division', 'verifierKepegawaian', 'verifierKabid', 'verifierKadis']);

        return $this->successResponse($application, 'Detail pengajuan magang berhasil dimuat');
    }

    public function document(Request $request, InternApplication $application, string $document): BinaryFileResponse
    {
        if ($request->user()->role === 'kabid') {
            abort_unless(
                $request->user()->division_id
                    && (int) $application->division_id === (int) $request->user()->division_id,
                403,
                'Aplikasi ini berada di luar bidang Anda.',
            );
        }

        $filePath = match ($document) {
            'proposal' => $application->cover_letter_path ?: $application->file_proposal,
            'cv' => $application->file_cv,
            'transcript' => $application->transcript_path ?: $application->file_recommendation_letter,
            'student-card' => $application->student_card_path,
            default => null,
        };

        abort_if(! $filePath || ! Storage::disk('public')->exists($filePath), 404, 'Berkas tidak ditemukan.');

        $mimeType = Storage::disk('public')->mimeType($filePath) ?: 'application/octet-stream';

        return response()->file(Storage::disk('public')->path($filePath), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Submit a new internship application (Intern role).
     */
    public function submit(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = [
            'application_type' => ['required', Rule::in(['mandiri', 'rekomendasi_kampus'])],
            'institution_name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'file_proposal' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'file_cv' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'file_recommendation_letter' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'recommendation_letter_number' => ['nullable', 'string', 'max:255'],
        ];

        if ($request->input('application_type') === 'mandiri') {
            $rules['file_cv'] = ['required', 'file', 'mimes:pdf', 'max:5120'];
            $rules['file_proposal'] = ['required', 'file', 'mimes:pdf', 'max:10240'];
        } else {
            $rules['recommendation_letter_number'] = ['required', 'string', 'max:255'];
            $rules['file_recommendation_letter'] = ['required', 'file', 'mimes:pdf', 'max:5120'];
            $rules['file_proposal'] = ['required', 'file', 'mimes:pdf', 'max:10240'];
        }

        $validated = $request->validate($rules);

        $proposalPath = null;
        if ($request->hasFile('file_proposal')) {
            $proposalPath = $request->file('file_proposal')->store('applications/proposals', 'public');
        }

        $cvPath = null;
        if ($request->hasFile('file_cv')) {
            $cvPath = $request->file('file_cv')->store('applications/cvs', 'public');
        }

        $recLetterPath = null;
        if ($request->hasFile('file_recommendation_letter')) {
            $recLetterPath = $request->file('file_recommendation_letter')->store('applications/recommendations', 'public');
        }

        $application = InternApplication::create([
            'user_id' => $user->id,
            'application_type' => $validated['application_type'],
            'institution_name' => $validated['institution_name'],
            'recommendation_letter_number' => $validated['recommendation_letter_number'] ?? null,
            'file_proposal' => $proposalPath,
            'file_cv' => $cvPath,
            'file_recommendation_letter' => $recLetterPath,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'division_id' => $validated['division_id'] ?? null,
            'status_kepegawaian' => 'pending',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
            'internship_status' => 'pending',
            'status' => 'pending_kepegawaian',
        ]);

        $application->load(['user', 'division']);

        return $this->successResponse($application, 'Pengajuan magang berhasil dikirim dan masuk ke antrean verifikasi', 201);
    }

    /**
     * Get current user's active internship application.
     */
    public function myApplication(Request $request): JsonResponse
    {
        $application = InternApplication::with(['division', 'verifierKepegawaian', 'verifierKabid', 'verifierKadis'])
            ->with('mentor:id,name,role')
            ->where('user_id', $request->user()->id)
            ->orderByRaw("CASE WHEN final_status = 'accepted' OR status IN ('active', 'accepted', 'approved_kadis', 'approved_by_kadis', 'diterima') THEN 0 ELSE 1 END")
            ->latest()
            ->first();

        if (! $application) {
            return $this->successResponse(null, 'Belum ada pengajuan magang yang diajukan');
        }

        $application->setAttribute('is_active', in_array($application->final_status, ['accepted'], true)
            || in_array($application->status, ['active', 'accepted', 'approved_kadis', 'approved_by_kadis', 'diterima'], true));

        return $this->successResponse($application, 'Data pengajuan magang Anda');
    }

    /** Return the limited public status view authorized by an applicant tracking code. */
    public function track(string $code): JsonResponse
    {
        $application = InternApplication::query()
            ->where('tracking_code', $code)
            ->first();

        if (! $application) {
            return response()->json([
                'message' => 'Kode tracking tidak ditemukan. Silakan periksa kembali kode Anda.',
            ], 404);
        }

        $rejectedStage = match (true) {
            $application->rejection_stage !== null => $application->rejection_stage,
            $application->rejection_note === InternApplication::AUTO_EXPIRATION_REJECTION_REASON => 'kepegawaian',
            $application->status_kepegawaian === 'rejected' => 'kepegawaian',
            $application->status_kabid === 'rejected' => 'kabid',
            $application->status_kadis === 'rejected' => 'kadis',
            default => null,
        };

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $application->status === 'rejected_by_kabid' ? 'rejected' : $application->status,
                'rejected_at_stage' => $rejectedStage,
                'rejection_reason' => $application->rejection_note,
                'auto_rejected' => $application->rejection_note === InternApplication::AUTO_EXPIRATION_REJECTION_REASON,
                'verification_deadline' => $application->created_at?->copy()->addDays(7)->toIso8601String(),
                'acceptance_letter_url' => $application->status === 'accepted' && $application->official_letter_path
                    ? URL::temporarySignedRoute('applications.tracking-letter', now()->addDays(30), ['trackingCode' => $code])
                    : null,
            ],
        ]);
    }

    /** Download an accepted applicant's letter using its expiring signed tracking URL. */
    public function downloadTrackingLetter(string $trackingCode): StreamedResponse
    {
        $application = InternApplication::query()
            ->where('tracking_code', $trackingCode)
            ->where('status', 'accepted')
            ->firstOrFail();

        abort_unless($application->official_letter_path, 404);

        return Storage::disk('public')->download($application->official_letter_path, 'surat-penerimaan-magang.pdf');
    }

    public function kepegawaian(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division'])
            ->whereIn('status', ['pending_kepegawaian', 'approved_by_kadis', 'approved_kadis'])
            ->latest()->get();

        return $this->successResponse($applications, 'Antrean Kepegawaian berhasil dimuat.');
    }

    public function kabid(Request $request): JsonResponse
    {
        return $this->pendingKabid($request);
    }

    public function kabidInterns(Request $request): JsonResponse
    {
        $kabid = $request->user();
        if (! $kabid->division_id) {
            return $this->errorResponse('Akun Kepala Bidang belum terhubung dengan bidang.', 403);
        }

        $applications = InternApplication::query()
            ->activeInternships()
            ->forKabidDivision((int) $kabid->division_id)
            ->with([
                'division:id,name',
                'user:id,name,email,no_hp,division_id,is_active',
                'mentor:id,name,role',
            ])
            ->latest()
            ->paginate($this->perPage($request));

        $applications->getCollection()->transform(function (InternApplication $application): InternApplication {
            if ($application->user) {
                $application->user->setAttribute('phone', $application->user->no_hp);
            }
            $application->setAttribute('department', $application->major);

            return $application;
        });

        return $this->successResponse($applications, 'Daftar pemagang aktif bidang berhasil dimuat.');
    }

    public function kadisActiveInterns(Request $request): JsonResponse
    {
        $applications = InternApplication::query()
            ->activeInternships()
            ->with([
                'division:id,name',
                'user:id,name,email,no_hp,division_id,is_active,status_akun',
            ])
            ->latest()
            ->paginate($this->perPage($request));

        return $this->successResponse($applications, 'Daftar pemagang aktif dinas berhasil dimuat.');
    }

    public function mentors(Request $request, InternApplication $application): JsonResponse
    {
        $kabid = $request->user();
        if (! $kabid->division_id || (int) $application->division_id !== (int) $kabid->division_id) {
            return $this->errorResponse('Aplikasi ini berada di luar bidang Anda.', 403);
        }

        if ($application->status !== 'pending_kabid'
            || ! $application->user()
                ->whereIn('role', ['applicant', 'intern'])
                ->exists()) {
            return $this->errorResponse('Pengajuan tidak tersedia untuk penunjukan pembimbing.', 404);
        }

        $mentors = User::query()
            ->where('division_id', $kabid->division_id)
            ->whereIn('role', ['mentor', 'kabid'])
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN role = 'kabid' THEN 1 ELSE 2 END")
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'email', 'role'])
            ->values()
            ->map(fn (User $mentor): array => $mentor->only(['id', 'name', 'role']));

        return $this->successResponse($mentors, 'Daftar pembimbing bidang berhasil dimuat.');
    }

    public function kadis(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division', 'mentor:id,name'])
            ->whereIn('status', ['review_kadis', 'pending_kadis'])->latest()->get();

        return $this->successResponse($applications, 'Antrean persetujuan Kadis berhasil dimuat.');
    }

    public function updateStatus(Request $request, InternApplication $application): JsonResponse
    {
        $user = $request->user();
        $actorRole = $user->activeRole();
        $approvingAsKabid = $actorRole === 'kabid'
            && in_array($request->input('status'), ['pending_kadis', 'review_kadis'], true);
        $mentorRule = Rule::exists('users', 'id')->where(function ($query) use ($user): void {
            $query->where('division_id', $user->division_id)
                ->where('status_akun', 'approved')
                ->whereIn('role', ['mentor', 'kabid']);
        });

        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending_kabid', 'review_kabid', 'pending_kadis', 'review_kadis', 'approved_by_kadis', 'approved_kadis', 'rejected'])],
            'rejection_note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'mentor_id' => [
                Rule::requiredIf($approvingAsKabid),
                Rule::prohibitedIf($actorRole !== 'kabid'),
                'nullable',
                'integer',
                $mentorRule,
            ],
        ]);

        $nextStatus = match ($validated['status']) {
            'review_kabid' => 'pending_kabid',
            'review_kadis' => 'pending_kadis',
            'approved_kadis' => 'approved_by_kadis',
            default => $validated['status'],
        };
        $isRejection = $nextStatus === 'rejected';
        $expectedTransition = match ($actorRole) {
            'admin_kepegawaian' => $application->status === 'pending_kepegawaian'
                && ($isRejection || ($nextStatus === 'pending_kabid' && ! empty($validated['division_id']))),
            'kabid' => in_array($application->status, ['pending_kabid', 'review_kabid'], true)
                && ($isRejection || $nextStatus === 'pending_kadis'),
            'kadis' => in_array($application->status, ['pending_kadis', 'review_kadis'], true)
                && ($isRejection || $nextStatus === 'approved_by_kadis'),
            default => false,
        };

        if (! $expectedTransition) {
            return $this->errorResponse('Transisi status tidak diizinkan untuk peran atau status aplikasi saat ini.', 422);
        }

        if ($actorRole === 'kabid'
            && (! $user->division_id || (int) $application->division_id !== (int) $user->division_id)) {
            return $this->errorResponse('Aplikasi ini berada di luar bidang Anda.', 403);
        }

        if ($actorRole === 'kabid'
            && ! $application->user()
                ->whereIn('role', ['applicant', 'intern'])
                ->where('division_id', $user->division_id)
                ->exists()) {
            return $this->errorResponse('Pengajuan pemohon tidak ditemukan.', 404);
        }

        if (($actorRole === 'admin_kepegawaian' && $nextStatus === 'pending_kabid')
            || ($actorRole === 'kabid' && $nextStatus === 'pending_kadis')) {
            $divisionId = $actorRole === 'admin_kepegawaian'
                ? (int) $validated['division_id']
                : (int) $application->division_id;

            if (! $this->divisionHasRemainingQuota($divisionId)) {
                return $this->errorResponse('Kuota untuk bidang ini sudah penuh.', 422);
            }
        }

        DB::transaction(function () use ($application, $user, $actorRole, $validated, $nextStatus, $isRejection): void {
            $lockedApplication = InternApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($lockedApplication->status !== $application->status) {
                abort(409, 'Status aplikasi telah berubah. Muat ulang antrean.');
            }

            $stageIsReady = match ($actorRole) {
                'admin_kepegawaian' => $lockedApplication->status_kepegawaian === 'pending',
                'kabid' => $lockedApplication->status_kepegawaian === 'approved'
                    && $lockedApplication->status_kabid === 'pending',
                'kadis' => $lockedApplication->status_kepegawaian === 'approved'
                    && $lockedApplication->status_kabid === 'approved'
                    && $lockedApplication->status_kadis === 'pending',
                default => false,
            };
            abort_unless($stageIsReady, 422, 'Status verifikasi antar-tahap tidak konsisten.');

            $fromStatus = $lockedApplication->status;
            $notes = $validated['notes'] ?? $validated['rejection_note'] ?? null;
            $decidedAt = now();
            $changes = [
                'status' => $nextStatus,
                'final_status' => $isRejection ? 'rejected' : 'in_review',
                'internship_status' => $isRejection ? 'rejected' : 'pending',
                'rejection_stage' => $isRejection ? match ($actorRole) {
                    'admin_kepegawaian' => 'kepegawaian',
                    'kabid' => 'kabid',
                    'kadis' => 'kadis',
                    default => null,
                } : null,
            ];
            if ($isRejection) {
                $changes['rejection_note'] = $validated['rejection_note'] ?? $notes;
                $changes += match ($actorRole) {
                    'admin_kepegawaian' => [
                        'status_kepegawaian' => 'rejected',
                        'verified_by_kepegawaian' => $user->id,
                        'notes_kepegawaian' => $notes ?? 'Pengajuan ditolak oleh Kepegawaian.',
                    ],
                    'kabid' => [
                        'status_kabid' => 'rejected',
                        'verified_by_kabid' => $user->id,
                        'notes_kabid' => $notes ?? 'Pengajuan ditolak oleh peninjau bidang.',
                    ],
                    'kadis' => [
                        'status_kadis' => 'rejected',
                        'verified_by_kadis' => $user->id,
                        'notes_kadis' => $notes ?? 'Pengajuan ditolak oleh Kadis.',
                    ],
                    default => [],
                };
            } elseif ($nextStatus === 'pending_kabid') {
                $changes += [
                    'division_id' => $validated['division_id'],
                    'status_kepegawaian' => 'approved',
                    'verified_by_kepegawaian' => $user->id,
                    'notes_kepegawaian' => $notes ?? 'Berkas diteruskan ke peninjauan bidang.',
                ];
                $lockedApplication->user()->update(['division_id' => $validated['division_id']]);
            } elseif ($nextStatus === 'pending_kadis') {
                $changes += [
                    'status_kabid' => 'approved',
                    'verified_by_kabid' => $user->id,
                    'notes_kabid' => $notes ?? 'Permohonan diteruskan kepada Kadis.',
                    'mentor_id' => $validated['mentor_id'],
                ];
            } elseif ($nextStatus === 'approved_by_kadis') {
                $changes += [
                    'status_kadis' => 'approved',
                    'verified_by_kadis' => $user->id,
                    'notes_kadis' => $notes ?? 'Permohonan diotorisasi Kadis; menunggu penerbitan surat oleh Kepegawaian.',
                ];
                $lockedApplication->user()->update(['division_id' => $lockedApplication->division_id]);
            }

            $lockedApplication->update($changes);
            $this->recordDecisionHistory(
                $lockedApplication,
                $user,
                $actorRole,
                $fromStatus,
                $nextStatus,
                $isRejection ? 'rejected' : 'approved',
                $notes,
                $decidedAt,
            );
        });

        return $this->successResponse($application->fresh(['user', 'division', 'mentor']), 'Status permohonan berhasil diperbarui.');
    }

    /**
     * Tier 1: Admin Kepegawaian pending queue.
     */
    public function pendingKepegawaian(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division'])
            ->where('status', 'pending_kepegawaian')
            ->where('status_kepegawaian', 'pending')
            ->latest()
            ->get();

        return $this->successResponse($applications, 'Daftar pengajuan menunggu verifikasi kepegawaian');
    }

    /**
     * Tier 1: Admin Kepegawaian Approve or Reject.
     */
    public function approveKepegawaian(Request $request, InternApplication $application): JsonResponse
    {
        $isApproval = in_array($request->input('status'), ['approved', 'review_kabid'], true);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'review_kabid', 'rejected'])],
            'division_id' => ['nullable', 'exists:divisions,id', Rule::requiredIf($isApproval)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $isApproval = in_array($validated['status'], ['approved', 'review_kabid'], true);
        $kepegawaian = $request->user();
        $result = DB::transaction(function () use ($application, $validated, $isApproval, $kepegawaian): InternApplication|JsonResponse {
            $lockedApplication = InternApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedApplication->status !== 'pending_kepegawaian'
                || $lockedApplication->status_kepegawaian !== 'pending') {
                return $this->errorResponse('Pengajuan tidak lagi menunggu verifikasi kepegawaian.', 422);
            }

            if ($isApproval && ! $this->divisionHasRemainingQuota((int) $validated['division_id'], true)) {
                return $this->errorResponse('Kuota untuk bidang ini sudah penuh.', 422);
            }

            $fromStatus = $lockedApplication->status;
            $toStatus = $isApproval ? 'pending_kabid' : 'rejected';
            $notes = $validated['notes'] ?? ($isApproval
                ? 'Dokumen lengkap dan terverifikasi oleh Kepegawaian.'
                : 'Pengajuan ditolak oleh Kepegawaian.');
            $decidedAt = now();

            $lockedApplication->update([
                'status_kepegawaian' => $isApproval ? 'approved' : 'rejected',
                'status' => $toStatus,
                'rejection_note' => $isApproval ? $lockedApplication->rejection_note : ($validated['notes'] ?? null),
                'rejection_stage' => $isApproval ? null : 'kepegawaian',
                'verified_by_kepegawaian' => $kepegawaian->id,
                'notes_kepegawaian' => $notes,
                'division_id' => $isApproval ? $validated['division_id'] : $lockedApplication->division_id,
                'final_status' => $isApproval ? 'in_review' : 'rejected',
                'internship_status' => $isApproval ? 'pending' : 'rejected',
            ]);

            if ($isApproval) {
                $lockedApplication->user()->update(['division_id' => $validated['division_id']]);
            }

            $this->recordDecisionHistory($lockedApplication, $kepegawaian, 'admin_kepegawaian', $fromStatus, $toStatus, $isApproval ? 'approved' : 'rejected', $notes, $decidedAt);

            return $lockedApplication->fresh(['user', 'division', 'verifierKepegawaian', 'histories.actor:id,name,role']);
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $message = $isApproval
            ? 'Pengajuan berhasil disetujui oleh Kepegawaian dan diteruskan ke Kepala Bidang.'
            : 'Pengajuan ditolak oleh Kepegawaian.';

        return $this->successResponse($result, $message);
    }

    /**
     * Tier 2: Kabid pending queue.
     */
    public function pendingKabid(Request $request): JsonResponse
    {
        if (! $request->user()->division_id) {
            return $this->errorResponse('Akun Kepala Bidang belum terhubung dengan bidang.', 403);
        }

        $applications = InternApplication::query()
            ->with(['user:id,name,email,no_hp', 'division:id,name', 'mentor:id,name'])
            ->where('status', 'pending_kabid')
            ->where('status_kepegawaian', 'approved')
            ->forKabidDivision((int) $request->user()->division_id)
            ->whereHas('user', fn ($query) => $query
                ->whereIn('role', ['applicant', 'intern']))
            ->latest()
            ->paginate($this->perPage($request));

        return $this->successResponse($applications, 'Daftar pengajuan menunggu verifikasi teknis Kepala Bidang');
    }

    public function approveKabid(ApproveKabidRequest $request, InternApplication $application): JsonResponse
    {
        $kabid = $request->user();
        abort_unless((int) $application->division_id === (int) $kabid->division_id, 403, 'Aplikasi ini berada di luar bidang Anda.');

        $validated = $request->validated();
        if (! $application->user()
            ->whereIn('role', ['applicant', 'intern'])
            ->exists()) {
            return $this->errorResponse('Pengajuan pemohon tidak ditemukan.', 404);
        }

        if ($application->status !== 'pending_kabid'
            || $application->status_kepegawaian !== 'approved'
            || $application->status_kabid !== 'pending') {
            return $this->errorResponse('Pengajuan tidak lagi menunggu tinjauan Kepala Bidang.', 422);
        }

        if ($validated['status'] === 'approved'
            && ! $this->divisionHasRemainingQuota((int) $kabid->division_id)) {
            return $this->errorResponse('Kuota untuk bidang ini sudah penuh.', 422);
        }

        $application = DB::transaction(function () use ($application, $kabid, $validated): InternApplication {
            $lockedApplication = InternApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $lockedApplication->division_id === (int) $kabid->division_id,
                403,
                'Aplikasi ini berada di luar bidang Anda.',
            );
            abort_unless(
                $lockedApplication->status === 'pending_kabid'
                    && $lockedApplication->status_kepegawaian === 'approved'
                    && $lockedApplication->status_kabid === 'pending',
                422,
                'Pengajuan tidak lagi menunggu tinjauan Kepala Bidang.',
            );

            $decidedAt = now();
            $approved = $validated['status'] === 'approved';
            abort_unless(
                $lockedApplication->user()
                    ->whereIn('role', ['applicant', 'intern'])
                    ->exists(),
                422,
                'Status pemohon telah berubah dan pengajuan tidak dapat diproses.',
            );
            if ($approved) {
                $mentorIsActiveInDivision = User::query()
                    ->whereKey($validated['mentor_id'])
                    ->whereIn('role', ['mentor', 'kabid'])
                    ->where('is_active', true)
                    ->where('division_id', $kabid->division_id)
                    ->lockForUpdate()
                    ->first(['id', 'email', 'name', 'role']);
                $mentorIsActiveInDivision = $mentorIsActiveInDivision !== null
                    && ($mentorIsActiveInDivision->role === 'kabid'
                        ? ! str_starts_with(mb_strtolower(trim($mentorIsActiveInDivision->name)), 'kabid ')
                        : (! str_starts_with(mb_strtolower(trim($mentorIsActiveInDivision->name)), 'mentor ')
                            && preg_match('/^mentor\d+\.[a-z0-9_-]+@/i', $mentorIsActiveInDivision->email) !== 1));
                abort_unless($mentorIsActiveInDivision, 422, 'Mentor tidak lagi aktif pada divisi ini.');
            }

            $nextStatus = $approved ? 'pending_kadis' : 'rejected_by_kabid';
            $notes = $validated['notes'] ?? null;

            $lockedApplication->forceFill([
                'status' => $nextStatus,
                'status_kabid' => $approved ? 'approved' : 'rejected',
                'notes_kabid' => $notes,
                'verified_by_kabid' => $kabid->id,
                'mentor_id' => $approved ? $validated['mentor_id'] : null,
                'kabid_decided_at' => $decidedAt,
                'kabid_rejected_at' => $approved ? null : $decidedAt,
                'rejection_stage' => $approved ? null : 'kabid',
                'rejection_note' => $approved ? $lockedApplication->rejection_note : $notes,
                'final_status' => $approved ? 'in_review' : 'rejected',
                'internship_status' => $approved ? 'pending' : 'rejected',
            ])->save();

            InternApplicationHistory::query()->create([
                'intern_application_id' => $lockedApplication->id,
                'actor_id' => $kabid->id,
                'actor_role' => 'kabid',
                'from_status' => 'pending_kabid',
                'to_status' => $nextStatus,
                'decision' => $validated['status'],
                'notes' => $notes,
                'decided_at' => $decidedAt,
            ]);

            return $lockedApplication->fresh([
                'user',
                'division',
                'mentor',
                'verifierKabid',
                'histories.actor:id,name,role',
            ]);
        });

        $message = $validated['status'] === 'approved'
            ? 'Pengajuan berhasil disetujui oleh Kabid dan diteruskan ke Kepala Dinas.'
            : 'Pengajuan ditolak oleh Kepala Bidang.';

        return $this->successResponse($application, $message);
    }

    /**
     * Tier 3: Kadis pending queue.
     */
    public function pendingKadis(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division', 'verifierKepegawaian', 'verifierKabid'])
            ->whereIn('status', ['pending_kadis', 'review_kadis'])
            ->where('status_kepegawaian', 'approved')
            ->where('status_kabid', 'approved')
            ->where('status_kadis', 'pending')
            ->latest()
            ->get();

        return $this->successResponse($applications, 'Daftar pengajuan menunggu otorisasi akhir Kepala Dinas');
    }

    /**
     * Tier 3: Riwayat keputusan Kepala Dinas.
     */
    public function kadisHistory(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division', 'verifierKadis'])
            ->where(function ($query): void {
                $query->whereIn('status_kadis', ['approved', 'rejected'])
                    ->orWhereIn('status', ['approved_by_kadis', 'accepted']);
            })
            ->latest()
            ->get();

        return $this->successResponse($applications, 'Riwayat keputusan Kadis berhasil dimuat.');
    }

    /**
     * Tier 3: Kadis final authorization only. Letter issuance is handled by Kepegawaian.
     */
    public function approveKadis(Request $request, InternApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $kadis = $request->user();
        $approved = $validated['status'] === 'approved';
        $result = DB::transaction(function () use ($application, $kadis, $validated, $approved): InternApplication|JsonResponse {
            $lockedApplication = InternApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedApplication->status, ['pending_kadis', 'review_kadis'], true)
                || $lockedApplication->status_kepegawaian !== 'approved'
                || $lockedApplication->status_kabid !== 'approved') {
                return $this->errorResponse('Pengajuan belum memenuhi tahap verifikasi untuk otorisasi Kepala Dinas.', 422);
            }

            if ($lockedApplication->status_kadis !== 'pending') {
                return $this->errorResponse('Pengajuan ini telah diproses oleh Kepala Dinas sebelumnya.', 422);
            }

            $fromStatus = $lockedApplication->status;
            $toStatus = $approved ? 'approved_by_kadis' : 'rejected';
            $notes = $validated['notes'] ?? ($approved
                ? 'Permohonan diotorisasi Kadis; menunggu penerbitan surat oleh Kepegawaian.'
                : 'Pengajuan ditolak oleh Kepala Dinas.');
            $decidedAt = now();

            $lockedApplication->update([
                'status_kadis' => $approved ? 'approved' : 'rejected',
                'status' => $toStatus,
                'rejection_note' => $approved ? $lockedApplication->rejection_note : ($validated['notes'] ?? null),
                'rejection_stage' => $approved ? null : 'kadis',
                'verified_by_kadis' => $kadis->id,
                'notes_kadis' => $notes,
                'final_status' => $approved ? 'in_review' : 'rejected',
                'internship_status' => $approved ? 'pending' : 'rejected',
            ]);

            if ($approved) {
                $lockedApplication->user()->update([
                    'division_id' => $lockedApplication->division_id,
                ]);
            }

            $this->recordDecisionHistory($lockedApplication, $kadis, 'kadis', $fromStatus, $toStatus, $validated['status'], $notes, $decidedAt);

            return $lockedApplication->fresh(['user', 'division', 'verifierKadis', 'histories.actor:id,name,role']);
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $message = $approved
            ? 'Permohonan disetujui oleh Kepala Dinas dan menunggu unggahan surat resmi.'
            : 'Pengajuan ditolak oleh Kepala Dinas.';

        return $this->successResponse($result, $message);
    }

    public function pendingLetters(): JsonResponse
    {
        $applications = InternApplication::with(['user', 'division'])
            ->whereIn('status', ['approved_by_kadis', 'approved_kadis'])->latest()->get();

        return $this->successResponse($applications, 'Daftar surat penerimaan yang perlu diunggah.');
    }

    public function uploadOfficialLetter(Request $request, InternApplication $application): JsonResponse
    {
        if (! in_array($application->status, ['approved_by_kadis', 'approved_kadis'], true)) {
            return $this->errorResponse('Surat hanya dapat diunggah setelah persetujuan Kadis.', 422);
        }

        if (! $application->division_id) {
            return $this->errorResponse('Permohonan belum memiliki divisi penempatan.', 422);
        }

        if (! $this->divisionHasRemainingQuota((int) $application->division_id)) {
            return $this->errorResponse('Kuota untuk bidang ini sudah penuh.', 422);
        }

        if (! $request->filled('official_letter_number') && $request->filled('letter_number')) {
            $request->merge(['official_letter_number' => $request->input('letter_number')]);
        }

        if (preg_match('/^SIMAGANG\/(\d{1,6})\/(\d{4})$/', (string) $request->input('official_letter_number'), $matches) === 1) {
            $request->merge([
                'official_letter_number' => sprintf('SIMAGANG/%s/%06d', $matches[2], (int) $matches[1]),
            ]);
        }

        if (! $request->hasFile('official_letter_file') && $request->hasFile('file')) {
            $request->files->set('official_letter_file', $request->file('file'));
        }

        $validated = $request->validate([
            'official_letter_number' => ['required', 'string', 'max:255', Rule::unique('intern_applications', 'official_letter_number')->ignore($application->id)],
            'official_letter_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $application->official_letter_number = $validated['official_letter_number'];
        $application->acceptance_letter_number = $validated['official_letter_number'];
        $newPath = $validated['official_letter_file']->store('letters', 'public');
        $oldPath = $application->official_letter_path;

        $application->loadMissing(['user', 'division']);
        try {
            $quotaAvailable = DB::transaction(function () use ($application, $newPath, $validated): bool {
                $division = Division::query()->lockForUpdate()->findOrFail($application->division_id);
                $registrationDate = now(config('app.timezone'));
                $hasOpenPeriod = InternshipPeriod::query()
                    ->where('division_id', $division->id)
                    ->where('is_active', true)
                    ->whereDate('start_date', '<=', $registrationDate->toDateString())
                    ->whereDate('end_date', '>=', $registrationDate->toDateString())
                    ->exists();

                if (! $hasOpenPeriod && $division->remainingQuota() <= 0) {
                    return false;
                }

                $application->update([
                    'official_letter_path' => $newPath,
                    'official_letter_number' => $validated['official_letter_number'],
                    'acceptance_letter_number' => $validated['official_letter_number'],
                    'status' => 'accepted',
                    'final_status' => 'accepted',
                    'internship_status' => 'in_progress',
                ]);

                $application->user()->update([
                    'role' => 'intern',
                    'status_akun' => 'approved',
                    'is_active' => true,
                    'tanggal_disetujui' => now(),
                    'division_id' => $application->division_id,
                ]);

                return true;
            });

            if (! $quotaAvailable) {
                Storage::disk('public')->delete($newPath);

                return $this->errorResponse('Kuota untuk bidang ini sudah penuh.', 422);
            }
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newPath);
            report($exception);

            return $this->errorResponse('Surat gagal diproses. Silakan unggah kembali.', 500);
        }

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        $emailSent = false;
        if (! in_array(config('mail.default'), ['log', 'array'], true)) {
            try {
                Mail::to($application->user->email)->send(new OfficialAcceptanceLetter($application->fresh(['user', 'division']), $newPath));
                $emailSent = true;
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $message = $emailSent
            ? 'Nomor surat dan surat penerimaan berhasil diterbitkan, dikirim melalui email, dan akun peserta telah diaktifkan.'
            : 'Nomor surat dan surat penerimaan berhasil diterbitkan dan akun peserta telah diaktifkan. Peserta dapat mengunduh surat melalui pelacak status.';

        return $this->successResponse($application->fresh(['user', 'division']), $message);
    }

    public function issueLetter(Request $request, InternApplication $application): JsonResponse
    {
        return $this->uploadOfficialLetter($request, $application);
    }

    /**
     * Generate PDF Surat Balasan & Otomatis ubah status pemohon menjadi accepted.
     */
    public function generateSuratBalasan(Request $request, string $id): JsonResponse
    {
        if (! $request->filled('official_letter_number') && $request->filled('letter_number')) {
            $request->merge(['official_letter_number' => $request->input('letter_number')]);
        }

        if (preg_match('/^SIMAGANG\/(\d{1,6})\/(\d{4})$/', (string) $request->input('official_letter_number'), $matches) === 1) {
            $request->merge([
                'official_letter_number' => sprintf('SIMAGANG/%s/%06d', $matches[2], (int) $matches[1]),
            ]);
        }

        $validated = $request->validate([
            'official_letter_number' => ['required', 'string', 'max:255', Rule::unique('surat_balasan', 'nomor_surat')],
            'application_ids' => ['sometimes', 'array', 'min:1'],
            'application_ids.*' => ['integer', 'exists:intern_applications,id'],
        ]);

        $ids = collect($validated['application_ids'] ?? [$id])->push((int) $id)->unique()->values();
        $applications = InternApplication::with(['user', 'division', 'verifierKadis'])->whereIn('id', $ids)->get();
        abort_unless($applications->count() === $ids->count(), 422, 'Sebagian peserta tidak ditemukan.');
        $application = $applications->firstWhere('id', (int) $id);

        abort_unless($applications->every(fn (InternApplication $participant): bool => $participant->institution_name === $application->institution_name
            && (int) $participant->division_id === (int) $application->division_id
            && $participant->start_date?->toDateString() === $application->start_date?->toDateString()
            && $participant->end_date?->toDateString() === $application->end_date?->toDateString()
        ), 422, 'Peserta dalam satu surat harus berasal dari institusi, bidang, dan periode magang yang sama.');

        if (! $application->division_id) {
            return $this->errorResponse('Permohonan belum memiliki divisi penempatan.', 422);
        }

        $letter = SuratBalasan::create([
            'nomor_surat' => $validated['official_letter_number'],
            'tanggal_terbit' => now(),
        ]);
        $path = "letters/surat_balasan_{$letter->id}.pdf";
        $oldPath = $application->official_letter_path;

        $pdf = Pdf::loadView('pdf.surat_balasan', [
            'application' => $application,
            'applications' => $applications,
            'durasiMagang' => $this->formatInternshipDuration($application->start_date, $application->end_date),
            'nomorSurat' => $validated['official_letter_number'],
            'pendaftar' => $application,
            'tanggalPenerbitan' => now()->locale('id'),
        ])->setPaper('a4', 'portrait');

        if (! Storage::disk('public')->put($path, $pdf->output())) {
            return $this->errorResponse('Surat balasan gagal disimpan.', 500);
        }

        try {
            DB::transaction(function () use ($applications, $validated, $path, $letter): void {
                $letter->update(['file_path' => $path]);
                foreach ($applications as $participant) {
                    $participant->update([
                        'surat_balasan_id' => $letter->id,
                        'official_letter_number' => $validated['official_letter_number'],
                        'acceptance_letter_number' => $validated['official_letter_number'],
                        'official_letter_path' => $path,
                        'status' => 'accepted',
                        'final_status' => 'accepted',
                        'internship_status' => 'in_progress',
                    ]);
                    $participant->user?->update([
                        'role' => 'intern', 'status_akun' => 'approved', 'is_active' => true,
                        'tanggal_disetujui' => now(), 'division_id' => $participant->division_id,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            if ($oldPath !== $path) {
                Storage::disk('public')->delete($path);
            }
            report($exception);

            return $this->errorResponse('Surat balasan gagal diproses. Silakan coba lagi.', 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Surat balasan berhasil diterbitkan dan pemohon resmi diterima!',
            'pdf_url' => "/storage/{$path}",
            'data' => ['surat_balasan' => $letter->fresh(), 'peserta' => $applications->load(['user', 'division'])],
        ]);
    }

    public function downloadOfficialLetter(Request $request, InternApplication $application): StreamedResponse
    {
        abort_unless((int) $application->user_id === (int) $request->user()->id, 403);
        abort_unless($application->status === 'accepted' && $application->official_letter_path, 404);

        return Storage::disk('public')->download($application->official_letter_path, 'surat-penerimaan-magang.pdf');
    }

    public function cetakSuratBalasan(Request $request, InternApplication $application): Response
    {
        $application->load(['user', 'division', 'verifierKadis']);

        abort_unless(
            $application->status === 'accepted' && $application->final_status === 'accepted',
            404,
            'Surat hanya tersedia untuk permohonan yang telah diterima.',
        );

        if ($request->user()->role === 'kabid') {
            abort_unless(
                $request->user()->division_id
                    && (int) $application->division_id === (int) $request->user()->division_id
                    && $application->user?->role === 'intern',
                404,
            );
        }

        abort_if(! $application->user || ! $application->division, 422, 'Data pendaftar atau divisi penempatan tidak lengkap.');

        if (! $application->acceptance_letter_number) {
            $application->acceptance_letter_number = $application->official_letter_number
                ?: sprintf('SIMAGANG/%04d/%06d', now()->year, $application->id);
            $application->save();
        }

        $filename = 'Surat-Balasan-'.(Str::slug($application->user->name) ?: 'pendaftar').'.pdf';

        return Pdf::loadView('pdf.surat_balasan', [
            'application' => $application,
            'applications' => $application->suratBalasan?->pendaftaran()->with(['user', 'division'])->get() ?? collect([$application]),
            'durasiMagang' => $this->formatInternshipDuration($application->start_date, $application->end_date),
            'nomorSurat' => $application->suratBalasan?->nomor_surat ?? $application->official_letter_number ?? $application->acceptance_letter_number,
            'pendaftar' => $application,
            'tanggalPenerbitan' => now()->locale('id'),
        ])->setPaper('a4', 'portrait')->download($filename);
    }

    private function recordDecisionHistory(
        InternApplication $application,
        User $actor,
        string $actorRole,
        string $fromStatus,
        string $toStatus,
        string $decision,
        ?string $notes,
        Carbon $decidedAt,
    ): void {
        InternApplicationHistory::query()->create([
            'intern_application_id' => $application->id,
            'actor_id' => $actor->id,
            'actor_role' => $actorRole,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'decision' => $decision,
            'notes' => $notes,
            'decided_at' => $decidedAt,
        ]);
    }

    private function divisionHasRemainingQuota(int $divisionId, bool $lockForUpdate = false): bool
    {
        $query = Division::query();
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $division = $query->find($divisionId);

        return $division !== null && $division->remainingQuota() > 0;
    }

    private function formatInternshipDuration(mixed $startDate, mixed $endDate): string
    {
        $days = Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate));

        if ($days < 28) {
            return "{$days} hari";
        }

        $months = rtrim(rtrim(number_format($days / 30, 1, '.', ''), '0'), '.');

        return str_replace('.', ',', $months).' bulan';
    }

    private function perPage(Request $request, int $default = 15): int
    {
        return min(100, max(1, (int) $request->input('per_page', $default)));
    }
}
