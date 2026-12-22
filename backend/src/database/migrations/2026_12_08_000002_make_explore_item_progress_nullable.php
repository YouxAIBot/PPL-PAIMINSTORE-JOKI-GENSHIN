<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Joki per daerah tidak lagi meminta progres, jadi kolom progres boleh kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_explore_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('progress')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_explore_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('progress')->nullable(false)->change();
        });
    }
};
