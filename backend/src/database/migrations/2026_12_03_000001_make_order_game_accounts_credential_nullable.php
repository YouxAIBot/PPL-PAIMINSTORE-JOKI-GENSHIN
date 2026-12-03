<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_game_accounts', function (Blueprint $table) {
            $table->binary('credential_encrypted')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_game_accounts', function (Blueprint $table) {
            $table->binary('credential_encrypted')->nullable(false)->change();
        });
    }
};
