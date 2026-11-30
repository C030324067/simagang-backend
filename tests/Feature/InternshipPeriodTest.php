<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\InternApplication;
use App\Models\InternshipPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InternshipPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-12 12:00:00');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_current_status_reports_quarter_month_quota_and_full_state(): void
    {
        $division = $this->createDivision();
        $period = InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 1,
        ]);
        $this->createTestApplication($division);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.month', 10)
            ->assertJsonPath('data.quarter', 4)
            ->assertJsonPath('data.divisions.0.configured', true)
            ->assertJsonPath('data.divisions.0.monthly_quota', 1)
            ->assertJsonPath('data.divisions.0.registered_count', 1)
            ->assertJsonPath('data.divisions.0.remaining_quota', 0)
            ->assertJsonPath('data.divisions.0.is_closed', true)
            ->assertJsonPath('data.divisions.0.availability_status', 'full')
            ->assertJsonPath('data.divisions.0.can_register', false);

        $this->assertTrue($period->isClosed());
    }

    public function test_current_status_respects_registration_dates_and_active_flag(): void
    {
        $division = $this->createDivision();
        $period = InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 6,
            'start_date' => '2026-10-13',
            'end_date' => '2026-10-31',
            'is_active' => true,
        ]);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.availability_status', 'before_start')
            ->assertJsonPath('data.divisions.0.can_register', false)
            ->assertJsonPath('data.divisions.0.start_date', '2026-10-13');

        $period->update(['is_active' => false]);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.availability_status', 'inactive')
            ->assertJsonPath('data.divisions.0.is_active', false)
            ->assertJsonPath('data.divisions.0.can_register', false);
    }

    public function test_monthly_application_count_uses_the_configured_timezone_boundary(): void
    {
        $division = $this->createDivision();
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 6,
        ]);
        $application = $this->createTestApplication($division);
        $application->forceFill([
            'created_at' => Carbon::parse('2026-10-31 23:59:59', 'Asia/Makassar'),
        ])->save();

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.registered_count', 1)
            ->assertJsonPath('data.divisions.0.remaining_quota', 5);
    }

    public function test_period_application_count_uses_registration_date_range_in_settings_and_current_status(): void
    {
        $division = $this->createDivision();
        $period = InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 6,
            'start_date' => '2026-10-20',
            'end_date' => '2026-11-05',
            'is_active' => true,
        ]);

        $outsideStart = $this->createTestApplication($division);
        $outsideStart->forceFill([
            'status' => 'rejected',
            'created_at' => Carbon::parse('2026-10-19 23:59:59', 'Asia/Makassar'),
        ])->save();
        $insideStart = $this->createTestApplication($division);
        $insideStart->forceFill([
            'status' => 'pending_kepegawaian',
            'created_at' => Carbon::parse('2026-10-20 00:00:00', 'Asia/Makassar'),
        ])->save();
        $insideEnd = $this->createTestApplication($division);
        $insideEnd->forceFill([
            'status' => 'completed',
            'created_at' => Carbon::parse('2026-11-05 23:59:59', 'Asia/Makassar'),
        ])->save();
        $outsideEnd = $this->createTestApplication($division);
        $outsideEnd->forceFill([
            'status' => 'accepted',
            'created_at' => Carbon::parse('2026-11-06 00:00:00', 'Asia/Makassar'),
        ])->save();

        $this->assertSame(2, $period->applicationsCount());

        $this->actingAs(User::factory()->create(['role' => 'admin_kepegawaian']), 'sanctum')
            ->getJson('/api/internship-periods')
            ->assertOk()
            ->assertJsonPath('data.0.registered_count', 2);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.registered_count', 2)
            ->assertJsonPath('data.divisions.0.remaining_quota', 4);
    }

    public function test_period_registration_quota_is_separate_from_active_division_quota(): void
    {
        $division = $this->createDivision();
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 10,
        ]);

        $activeApplication = $this->createTestApplication($division);
        $activeApplication->update([
            'status' => 'accepted',
            'final_status' => 'accepted',
            'internship_status' => 'in_progress',
        ]);
        $activeApplication->user->update([
            'role' => 'intern',
            'status_akun' => 'approved',
            'is_active' => true,
        ]);
        $this->createTestApplication($division)->update([
            'status' => 'rejected',
            'final_status' => 'rejected',
            'internship_status' => 'rejected',
        ]);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.registered_count', 2)
            ->assertJsonPath('data.divisions.0.remaining_quota', 8)
            ->assertJsonPath('data.divisions.0.active_interns_count', 1)
            ->assertJsonPath('data.divisions.0.division_quota', 5)
            ->assertJsonPath('data.divisions.0.division_remaining_quota', 4);

        $this->actingAs(User::factory()->create(['role' => 'kadis']), 'sanctum')
            ->getJson('/api/applications/active')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }

    public function test_current_status_marks_active_capacity_full_and_reopens_after_internship_completion(): void
    {
        $division = $this->createDivision();
        $division->update(['quota' => 1]);
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 10,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'is_active' => true,
        ]);
        $application = $this->createTestApplication($division);
        $application->update([
            'status' => 'accepted',
            'final_status' => 'accepted',
            'internship_status' => 'in_progress',
        ]);
        $application->user->update([
            'role' => 'intern',
            'status_akun' => 'approved',
            'is_active' => true,
        ]);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.availability_status', 'division_full')
            ->assertJsonPath('data.divisions.0.is_closed', true)
            ->assertJsonPath('data.divisions.0.remaining_quota', 9)
            ->assertJsonPath('data.divisions.0.division_remaining_quota', 0)
            ->assertJsonPath('data.divisions.0.can_register', false);

        $this->actingAs(User::factory()->create(['role' => 'admin_kepegawaian']), 'sanctum')
            ->getJson('/api/internship-periods')
            ->assertOk()
            ->assertJsonPath('data.0.availability_status', 'division_full')
            ->assertJsonPath('data.0.is_closed', true)
            ->assertJsonPath('data.0.division_remaining_quota', 0);

        $application->update(['internship_status' => 'completed']);

        $this->getJson('/api/internship-periods/current-status')
            ->assertOk()
            ->assertJsonPath('data.divisions.0.availability_status', 'open')
            ->assertJsonPath('data.divisions.0.is_closed', false)
            ->assertJsonPath('data.divisions.0.remaining_quota', 9)
            ->assertJsonPath('data.divisions.0.division_remaining_quota', 1)
            ->assertJsonPath('data.divisions.0.can_register', true);

        $this->actingAs(User::factory()->create(['role' => 'admin_kepegawaian']), 'sanctum')
            ->getJson('/api/internship-periods')
            ->assertOk()
            ->assertJsonPath('data.0.availability_status', 'open')
            ->assertJsonPath('data.0.is_closed', false)
            ->assertJsonPath('data.0.division_remaining_quota', 1);
    }

    public function test_registration_is_rejected_when_monthly_period_quota_is_full(): void
    {
        $division = $this->createDivision();
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 0,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'is_active' => true,
        ]);

        $this->postJson('/api/applications/register', [
            'application_type' => 'mandiri',
            'nama' => 'Pendaftar Baru',
            'email' => 'pendaftar@example.test',
            'nim_nisn' => '1234567890',
            'bidang' => $division->code,
            'institusi' => 'SMK Tabalong',
            'jenjang' => 'SMK',
            'jurusan' => 'Rekayasa Perangkat Lunak',
            'hp' => '081234567890',
            'tgl_mulai' => now()->addDays(7)->toDateString(),
            'tgl_selesai' => now()->addDays(60)->toDateString(),
            'pw' => 'password123',
            'pw2' => 'password123',
            'b1' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
            'b2' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
            'b3' => UploadedFile::fake()->create('transkrip.pdf', 100, 'application/pdf'),
            'b4' => UploadedFile::fake()->image('kartu.png'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bidang']);

        $this->assertDatabaseMissing('users', ['email' => 'pendaftar@example.test']);
    }

    public function test_kepegawaian_can_set_quota_and_other_roles_cannot_manage_periods(): void
    {
        $division = $this->createDivision();
        $admin = User::factory()->create(['role' => 'admin_kepegawaian']);
        $applicant = User::factory()->create(['role' => 'applicant']);
        $payload = [
            'division_id' => $division->id,
            'year' => 2026,
            'quarter' => 4,
            'month' => 10,
            'monthly_quota' => 12,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'is_active' => true,
        ];

        $this->actingAs($applicant, 'sanctum')
            ->putJson('/api/internship-periods', $payload)
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/internship-periods', $payload)
            ->assertOk()
            ->assertJsonPath('data.monthly_quota', 12)
            ->assertJsonPath('data.quarter', 4)
            ->assertJsonPath('data.start_date', '2026-10-01')
            ->assertJsonPath('data.end_date', '2026-10-31')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('internship_periods', [
            'division_id' => $division->id,
            'year' => 2026,
            'month' => 10,
            'monthly_quota' => 12,
        ]);
    }

    private function createDivision(): Division
    {
        return Division::create([
            'name' => 'Bidang Aplikasi Informatika',
            'code' => 'aptika',
            'quota' => 5,
        ]);
    }

    private function createTestApplication(Division $division): InternApplication
    {
        $user = User::factory()->create([
            'role' => 'applicant',
            'division_id' => $division->id,
        ]);

        return InternApplication::create([
            'user_id' => $user->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Tabalong',
            'start_date' => '2026-11-01',
            'end_date' => '2027-01-31',
            'division_id' => $division->id,
        ]);
    }
}
