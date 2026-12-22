<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Joki Explore Map per daerah dan per persen.
 *
 * Wilayah (Mondstadt, Liyue, ...) punya harga per daerah dan per persen.
 * Order Explore tidak memakai paket, perlu persetujuan admin sebelum dibayar,
 * dan rinciannya disimpan per daerah di order_explore_items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('explore_regions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('price_per_area', 12, 2);
            $table->decimal('price_per_percent', 12, 2);
            $table->integer('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('explore_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('explore_regions')->cascadeOnDelete();
            $table->string('name');
            $table->integer('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('package_id')->nullable()->change();
            $table->string('service_name')->nullable();
            $table->foreignId('region_id')->nullable()->constrained('explore_regions')->nullOnDelete();
            $table->string('explore_mode', 10)->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->timestampTz('approved_at')->nullable();
        });

        Schema::create('order_explore_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('explore_areas')->nullOnDelete();
            $table->string('area_name');
            $table->unsignedSmallInteger('progress');
            $table->string('mode', 10);
            $table->decimal('price', 12, 2);
            $table->timestamps();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->string('type', 20)->default('text');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('type');
        });
        Schema::dropIfExists('order_explore_items');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('region_id');
            $table->dropColumn(['service_name', 'explore_mode', 'requires_approval', 'approved_at']);
        });
        Schema::dropIfExists('explore_areas');
        Schema::dropIfExists('explore_regions');
    }
};
