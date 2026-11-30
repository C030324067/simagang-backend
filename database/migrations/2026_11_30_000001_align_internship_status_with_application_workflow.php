<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intern_applications', function (Blueprint $table): void {
            $table->string('internship_status')->default('pending')->change();
        });

        DB::table('intern_applications')
            ->where('final_status', 'rejected')
            ->update(['internship_status' => 'rejected']);

        DB::table('intern_applications')
            ->where('final_status', 'in_review')
            ->update(['internship_status' => 'pending']);

        DB::table('intern_applications')
            ->where('final_status', 'accepted')
            ->whereIn('internship_status', ['pending', 'rejected'])
            ->update(['internship_status' => 'in_progress']);
    }

    public function down(): void
    {
        DB::table('intern_applications')
            ->whereIn('internship_status', ['pending', 'rejected'])
            ->update(['internship_status' => 'in_progress']);

        Schema::table('intern_applications', function (Blueprint $table): void {
            $table->string('internship_status')->default('in_progress')->change();
        });
    }
};
