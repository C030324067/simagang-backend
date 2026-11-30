<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\InternApplication;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    private User $intern;

    private User $kepegawaian;

    private User $kabid;

    private User $mentor;

    private User $kadis;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->division = Division::create([
            'name' => 'Bidang Aplikasi Informatika',
            'code' => 'APTIKA',
        ]);

        $this->intern = User::factory()->create(['role' => 'intern']);
        $this->kepegawaian = User::factory()->create(['role' => 'admin_kepegawaian']);
        $this->kabid = User::factory()->create([
            'role' => 'kabid',
            'division_id' => $this->division->id,
            'status_akun' => 'approved',
        ]);
        $this->mentor = User::factory()->create([
            'role' => 'mentor',
            'division_id' => $this->division->id,
            'status_akun' => 'approved',
            'is_active' => true,
        ]);
        $this->kadis = User::factory()->create(['role' => 'kadis']);
    }

    public function test_intern_can_submit_mandiri_application(): void
    {
        $fileCv = UploadedFile::fake()->create('cv.pdf', 500, 'application/pdf');
        $fileProposal = UploadedFile::fake()->create('proposal.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($this->intern, 'sanctum')->postJson('/api/applications/submit', [
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Gadjah Mada',
            'start_date' => Carbon::today()->addDays(7)->toDateString(),
            'end_date' => Carbon::today()->addDays(90)->toDateString(),
            'file_cv' => $fileCv,
            'file_proposal' => $fileProposal,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.final_status', 'in_review')
            ->assertJsonPath('data.status_kepegawaian', 'pending');

        $this->assertDatabaseHas('intern_applications', [
            'user_id' => $this->intern->id,
            'application_type' => 'mandiri',
            'status_kepegawaian' => 'pending',
        ]);
    }

    public function test_3_tier_approval_waits_for_official_letter_after_kadis_approval(): void
    {
        // 1. Applicant has submitted an application
        $applicant = User::factory()->create([
            'role' => 'applicant',
            'division_id' => $this->division->id,
        ]);

        $application = InternApplication::create([
            'user_id' => $applicant->id,
            'application_type' => 'rekomendasi_kampus',
            'institution_name' => 'Universitas Indonesia',
            'recommendation_letter_number' => 'REC/2026/001',
            'start_date' => Carbon::today()->addDays(10)->toDateString(),
            'end_date' => Carbon::today()->addDays(100)->toDateString(),
            'status_kepegawaian' => 'pending',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
        ]);

        // Non-kepegawaian cannot access pending-kepegawaian
        $this->actingAs($this->intern, 'sanctum')
            ->getJson('/api/applications/pending-kepegawaian')
            ->assertStatus(403);

        // Step 2: Admin Kepegawaian verifies & approves, assigning division
        $responseStep2 = $this->actingAs($this->kepegawaian, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kepegawaian", [
                'status' => 'approved',
                'division_id' => $this->division->id,
                'notes' => 'Berkas terverifikasi lengkap.',
            ]);

        $responseStep2->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_kepegawaian', 'approved')
            ->assertJsonPath('data.division_id', $this->division->id)
            ->assertJsonPath('data.status', 'pending_kabid')
            ->assertJsonPath('data.internship_status', 'pending');

        $this->assertDatabaseHas('intern_application_histories', [
            'intern_application_id' => $application->id,
            'actor_id' => $this->kepegawaian->id,
            'from_status' => 'pending_kepegawaian',
            'to_status' => 'pending_kabid',
            'decision' => 'approved',
        ]);

        // Step 3: Kabid verifies technical placement & approves
        $responseStep3 = $this->actingAs($this->kabid, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kabid", [
                'status' => 'approved',
                'notes' => 'Penempatan bidang Aptika disetujui.',
                'mentor_id' => $this->mentor->id,
            ]);

        $responseStep3->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_kabid', 'approved')
            ->assertJsonPath('data.mentor_id', $this->mentor->id)
            ->assertJsonPath('data.status', 'pending_kadis')
            ->assertJsonPath('data.internship_status', 'pending');

        $this->actingAs($this->kadis, 'sanctum')
            ->getJson('/api/applications/kadis')
            ->assertOk()
            ->assertJsonPath('data.0.mentor.id', $this->mentor->id)
            ->assertJsonPath('data.0.mentor.name', $this->mentor->name);

        // Step 4: Kadis authorizes the application before the official letter is uploaded.
        $responseStep4 = $this->actingAs($this->kadis, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kadis", [
                'status' => 'approved',
                'notes' => 'Otorisasi resmi kepala dinas.',
            ]);

        $responseStep4->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_kadis', 'approved')
            ->assertJsonPath('data.status', 'approved_by_kadis')
            ->assertJsonPath('data.final_status', 'in_review')
            ->assertJsonPath('data.internship_status', 'pending');

        $this->assertDatabaseHas('intern_application_histories', [
            'intern_application_id' => $application->id,
            'actor_id' => $this->kadis->id,
            'from_status' => 'pending_kadis',
            'to_status' => 'approved_by_kadis',
            'decision' => 'approved',
        ]);

        // Check user division is updated
        $this->assertDatabaseHas('users', [
            'id' => $applicant->id,
            'division_id' => $this->division->id,
        ]);
    }

    public function test_rejection_at_kepegawaian_terminates_workflow(): void
    {
        $application = InternApplication::create([
            'user_id' => $this->intern->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Institut Teknologi Bandung',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'status_kepegawaian' => 'pending',
            'final_status' => 'in_review',
        ]);

        $this->actingAs($this->kepegawaian, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kepegawaian", [
                'status' => 'rejected',
                'notes' => 'Kuota magang bidang penuh.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_kepegawaian', 'rejected')
            ->assertJsonPath('data.final_status', 'rejected');

        $this->assertDatabaseHas('intern_applications', [
            'id' => $application->id,
            'final_status' => 'rejected',
            'internship_status' => 'rejected',
        ]);

        $this->assertDatabaseHas('intern_application_histories', [
            'intern_application_id' => $application->id,
            'actor_id' => $this->kepegawaian->id,
            'from_status' => 'pending_kepegawaian',
            'to_status' => 'rejected',
            'decision' => 'rejected',
        ]);
    }

    public function test_kepegawaian_can_forward_when_completed_internships_freed_division_quota(): void
    {
        $this->division->update(['quota' => 6]);

        foreach (['legacy_completed', 'legacy_completed', 'completed', 'completed', 'in_progress', 'in_progress'] as $internshipStatus) {
            $participant = User::factory()->create([
                'role' => 'intern',
                'status_akun' => 'approved',
                'is_active' => true,
                'division_id' => $this->division->id,
            ]);
            InternApplication::create([
                'user_id' => $participant->id,
                'application_type' => 'mandiri',
                'institution_name' => 'Universitas Contoh',
                'start_date' => Carbon::today()->subDays(10)->toDateString(),
                'end_date' => Carbon::today()->addDays(30)->toDateString(),
                'division_id' => $this->division->id,
                'status' => $internshipStatus === 'legacy_completed' ? 'completed' : 'accepted',
                'status_kepegawaian' => 'approved',
                'status_kabid' => 'approved',
                'status_kadis' => 'approved',
                'final_status' => 'accepted',
                'internship_status' => $internshipStatus === 'legacy_completed' ? 'in_progress' : $internshipStatus,
            ]);
        }

        $this->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonPath('data.0.quota', 6)
            ->assertJsonPath('data.0.active_applications_count', 2)
            ->assertJsonPath('data.0.remaining_quota', 4);

        $application = InternApplication::create([
            'user_id' => $this->intern->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Politeknik Contoh',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'status' => 'pending_kepegawaian',
            'status_kepegawaian' => 'pending',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
        ]);

        $this->actingAs($this->kepegawaian, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kepegawaian", [
                'status' => 'approved',
                'division_id' => $this->division->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_kabid')
            ->assertJsonPath('data.status_kepegawaian', 'approved');
    }

    public function test_kepegawaian_endpoint_accepts_review_kabid_and_records_a_single_transition(): void
    {
        $application = InternApplication::create([
            'user_id' => $this->intern->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Contoh',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'status' => 'pending_kepegawaian',
            'status_kepegawaian' => 'pending',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
        ]);

        $this->actingAs($this->kepegawaian, 'sanctum')
            ->putJson("/api/applications/{$application->id}/approve-kepegawaian", [
                'status' => 'review_kabid',
                'division_id' => $this->division->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_kabid')
            ->assertJsonPath('data.status_kepegawaian', 'approved')
            ->assertJsonPath('data.internship_status', 'pending');

        $this->assertDatabaseCount('intern_application_histories', 1);
        $this->assertDatabaseHas('intern_application_histories', [
            'intern_application_id' => $application->id,
            'actor_id' => $this->kepegawaian->id,
            'from_status' => 'pending_kepegawaian',
            'to_status' => 'pending_kabid',
            'decision' => 'approved',
        ]);
    }

    public function test_kepegawaian_dashboard_status_transition_keeps_notes_and_history(): void
    {
        $applicant = User::factory()->create(['role' => 'applicant']);
        $application = InternApplication::create([
            'user_id' => $applicant->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Dashboard',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'status' => 'pending_kepegawaian',
            'status_kepegawaian' => 'pending',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
        ]);

        $this->actingAs($this->kepegawaian, 'sanctum')
            ->putJson("/api/applications/{$application->id}/status", [
                'status' => 'review_kabid',
                'division_id' => $this->division->id,
                'notes' => 'Dokumen sudah lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_kabid')
            ->assertJsonPath('data.notes_kepegawaian', 'Dokumen sudah lengkap.');

        $this->assertDatabaseHas('intern_application_histories', [
            'intern_application_id' => $application->id,
            'actor_id' => $this->kepegawaian->id,
            'from_status' => 'pending_kepegawaian',
            'to_status' => 'pending_kabid',
            'decision' => 'approved',
            'notes' => 'Dokumen sudah lengkap.',
        ]);
    }

    public function test_intern_role_applications_are_visible_and_decidable_by_kabid(): void
    {
        $intern = User::factory()->create([
            'role' => 'intern',
            'division_id' => $this->division->id,
        ]);
        $application = InternApplication::create([
            'user_id' => $intern->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Politeknik Contoh',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'division_id' => $this->division->id,
            'status' => 'pending_kabid',
            'status_kepegawaian' => 'approved',
            'status_kabid' => 'pending',
            'status_kadis' => 'pending',
            'final_status' => 'in_review',
        ]);

        $this->actingAs($this->kabid, 'sanctum')
            ->getJson('/api/applications/pending-kabid')
            ->assertOk()
            ->assertJsonFragment(['id' => $application->id]);

        $this->putJson("/api/applications/{$application->id}/approve-kabid", [
            'status' => 'approved',
            'mentor_id' => $this->mentor->id,
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending_kadis');
    }

    public function test_kadis_history_lists_approved_and_rejected_kadis_decisions(): void
    {
        $approvedApplicant = User::factory()->create(['role' => 'applicant']);
        $rejectedApplicant = User::factory()->create(['role' => 'applicant']);
        $approved = InternApplication::create([
            'user_id' => $approvedApplicant->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Negeri',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'division_id' => $this->division->id,
            'status' => 'approved_by_kadis',
            'status_kadis' => 'approved',
            'status_kabid' => 'approved',
            'final_status' => 'in_review',
            'notes_kadis' => 'Disetujui.',
        ]);
        $rejected = InternApplication::create([
            'user_id' => $rejectedApplicant->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Institut Teknologi',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'division_id' => $this->division->id,
            'status' => 'rejected',
            'status_kadis' => 'rejected',
            'status_kabid' => 'approved',
            'final_status' => 'rejected',
            'notes_kadis' => 'Tidak disetujui.',
        ]);

        $this->actingAs($this->kadis, 'sanctum')
            ->getJson('/api/applications/history-kadis')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $approved->id, 'status_kadis' => 'approved'])
            ->assertJsonFragment(['id' => $rejected->id, 'status_kadis' => 'rejected']);
    }
}
