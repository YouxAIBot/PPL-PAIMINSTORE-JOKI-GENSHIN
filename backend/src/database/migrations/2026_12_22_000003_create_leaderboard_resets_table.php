<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Leaderboard dihitung dari order selesai. Reset hanya mencatat waktu mulai hitungan baru, data order tidak dihapus.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderboard_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reset_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaderboard_resets');
    }
};
