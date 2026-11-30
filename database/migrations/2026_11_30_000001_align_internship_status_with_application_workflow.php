<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('intern_applications')
            ->where('status', 'completed')
            ->where('final_status', 'accepted')
            ->update(['internship_status' => 'completed']);

        DB::table('intern_applications')
            ->where('final_status', 'rejected')
            ->update(['internship_status' => 'rejected']);

        DB::table('intern_applications')
            ->where('final_status', 'in_review')
            ->update(['internship_status' => 'pending']);

        DB::table('intern_applications')
            ->where('final_status', 'accepted')
            ->where('status', '!=', 'completed')
            ->whereIn('internship_status', ['pending', 'rejected'])
            ->update(['internship_status' => 'in_progress']);
    }

    public function down(): void
    {
        // Existing workflow statuses cannot be safely reconstructed after normalization.
    }
};
