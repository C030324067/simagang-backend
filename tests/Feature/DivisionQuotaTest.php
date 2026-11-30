<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\InternApplication;
use App\Models\InternshipPeriod;
use App\Models\User;
use Database\Seeders\DivisionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DivisionQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_division_quota_and_active_count_exclude_completed_internships(): void
    {
        $division = Division::create([
            'name' => 'Bidang Aplikasi Informatika',
            'code' => 'aptika',
            'quota' => 6,
        ]);

        $activeApplication = $this->createTestApplication($division, 'accepted', 'in_progress');
        $this->createTestApplication($division, 'accepted', 'in_progress');
        $completedWithLegacyStatus = $this->createTestApplication($division, 'accepted', 'in_progress');
        $completedWithLegacyStatus->update(['status' => 'completed']);
        foreach (range(1, 3) as $index) {
            $this->createTestApplication($division, 'accepted', 'completed');
        }
        $this->createTestApplication($division, 'in_review', 'in_progress');
        User::factory()->create([
            'role' => 'intern',
            'status_akun' => 'approved',
            'division_id' => $division->id,
        ]);

        $this->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonPath('data.0.active_applications_count', 2)
            ->assertJsonPath('data.0.remaining_quota', 4);

        $activeApplication->user->update(['is_active' => false]);

        $this->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonPath('data.0.active_applications_count', 1)
            ->assertJsonPath('data.0.remaining_quota', 5);
    }

    public function test_registration_is_rejected_when_the_selected_division_has_no_remaining_quota(): void
    {
        $division = Division::create([
            'name' => 'Bidang Aplikasi Informatika',
            'code' => 'aptika',
            'quota' => 1,
        ]);
        $this->createTestApplication($division, 'accepted', 'in_progress');
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => now()->year,
            'quarter' => (int) ceil(now()->month / 3),
            'month' => now()->month,
            'monthly_quota' => 10,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'is_active' => true,
        ]);

        $this->postJson('/api/applications/register', [
            'application_type' => 'mandiri',
            'nama' => 'Pendaftar Baru',
            'email' => 'pendaftar@example.test',
            'nim_nisn' => '1234567890',
            'bidang' => 'Aptika',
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

    public function test_registration_accepts_a_division_when_only_completed_internships_remain(): void
    {
        $division = Division::create([
            'name' => 'Bidang Aplikasi Informatika',
            'code' => 'aptika',
            'quota' => 1,
        ]);
        $this->createTestApplication($division, 'accepted', 'completed');
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => now()->year,
            'quarter' => (int) ceil(now()->month / 3),
            'month' => now()->month,
            'monthly_quota' => 10,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'is_active' => true,
        ]);

        $this->postJson('/api/applications/register', [
            'application_type' => 'mandiri',
            'nama' => 'Pendaftar Baru',
            'email' => 'completed-capacity@example.test',
            'nim_nisn' => '1234567890',
            'bidang' => 'Aptika',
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
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('users', [
            'email' => 'completed-capacity@example.test',
            'division_id' => $division->id,
        ]);
    }

    public function test_registration_accepts_the_tki_division_code_and_persists_its_assignment(): void
    {
        $this->seed(DivisionSeeder::class);
        Storage::fake('public');

        $division = Division::query()->where('code', 'tki')->firstOrFail();
        InternshipPeriod::create([
            'division_id' => $division->id,
            'year' => now()->year,
            'quarter' => (int) ceil(now()->month / 3),
            'month' => now()->month,
            'monthly_quota' => 10,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'is_active' => true,
        ]);
        $response = $this->postJson('/api/applications/register', [
            'application_type' => 'mandiri',
            'nama' => 'Pendaftar TKI',
            'email' => 'pendaftar-tki@example.test',
            'nim_nisn' => '1234567890',
            'bidang' => 'tki',
            'institusi' => 'Universitas Tabalong',
            'jenjang' => 'Kuliah',
            'jurusan' => 'Teknik Informatika',
            'hp' => '081234567890',
            'tgl_mulai' => now()->addDays(7)->toDateString(),
            'tgl_selesai' => now()->addDays(60)->toDateString(),
            'pw' => 'password123',
            'pw2' => 'password123',
            'b1' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
            'b2' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
            'b3' => UploadedFile::fake()->create('transkrip.pdf', 100, 'application/pdf'),
            'b4' => UploadedFile::fake()->image('kartu.png'),
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('users', [
            'email' => 'pendaftar-tki@example.test',
            'division_id' => $division->id,
        ]);
        $this->assertDatabaseHas('intern_applications', [
            'division_id' => $division->id,
        ]);
    }

    private function createTestApplication(Division $division, string $finalStatus, string $internshipStatus): InternApplication
    {
        $user = User::factory()->create([
            'role' => $finalStatus === 'accepted' ? 'intern' : 'applicant',
            'status_akun' => $finalStatus === 'accepted' ? 'approved' : 'pending',
            'division_id' => $division->id,
        ]);

        return InternApplication::create([
            'user_id' => $user->id,
            'application_type' => 'mandiri',
            'institution_name' => 'Universitas Tabalong',
            'start_date' => now()->addDays(7)->toDateString(),
            'end_date' => now()->addDays(60)->toDateString(),
            'division_id' => $division->id,
            'final_status' => $finalStatus,
            'internship_status' => $internshipStatus,
        ]);
    }
}
