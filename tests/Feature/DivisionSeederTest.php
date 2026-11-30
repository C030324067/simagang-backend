<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\User;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\MentorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DivisionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_division_list_contains_the_four_seeded_divisions_and_leaders(): void
    {
        $this->seed([
            DivisionSeeder::class,
            MentorSeeder::class,
        ]);

        $this->assertDatabaseCount('divisions', 4);

        $this->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'ikp',
                'name' => 'Bidang Informasi dan Komunikasi Publik',
            ])
            ->assertJsonFragment([
                'code' => 'statistik',
                'name' => 'Bidang Statistik dan Persandian',
            ])
            ->assertJsonFragment([
                'code' => 'aptika',
                'name' => 'Bidang Aplikasi Informatika',
            ])
            ->assertJsonFragment([
                'code' => 'tki',
                'name' => 'Bidang Telekomunikasi dan Keamanan Informasi',
            ])
            ->assertJsonFragment([
                'name' => 'Mahdiani Fauzi, S.Sos',
                'position' => 'Kepala Bidang Telekomunikasi dan Keamanan Informasi',
            ]);

        $this->assertSame(4, Division::query()->count());
    }

    public function test_division_api_returns_formal_positions_for_legacy_kabid_records(): void
    {
        $legacyPositions = [
            'ikp' => ['Bidang Informasi dan Komunikasi Publik', 'Kabid IKP', 'Kepala Bidang Informasi dan Komunikasi Publik'],
            'statistik' => ['Bidang Statistik', 'Kabid Statistik', 'Kepala Bidang Statistik'],
            'aptika' => ['Bidang Aplikasi Informatika', 'Kabid Aptika', 'Kepala Bidang Aplikasi Informatika'],
            'tki' => ['Bidang Telekomunikasi dan Keamanan Informasi', 'Kabid TKI', 'Kepala Bidang Telekomunikasi dan Keamanan Informasi'],
        ];

        foreach ($legacyPositions as $code => [$name, $legacyPosition]) {
            $division = Division::create([
                'name' => $name,
                'code' => $code,
                'quota' => 5,
            ]);
            User::factory()->create([
                'role' => 'kabid',
                'status_akun' => 'approved',
                'division_id' => $division->id,
                'position' => $legacyPosition,
            ]);
        }

        $response = $this->getJson('/api/divisions')->assertOk();

        foreach ($legacyPositions as [, , $formalPosition]) {
            $response->assertJsonFragment(['position' => $formalPosition]);
        }
    }
}
