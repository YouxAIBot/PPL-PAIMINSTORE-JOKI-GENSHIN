<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Di migrasi awal unique() ditulis setelah constrained(), sehingga index unik tidak pernah dibuat.
 * ERD: satu review per order dan satu percakapan per pengguna. Data ganda dirapikan dulu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $latest = DB::table('reviews')->selectRaw('max(id) as id')->groupBy('order_id')->pluck('id');
            DB::table('reviews')->whereNotIn('id', $latest)->delete();

            $duplicates = DB::table('conversations')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->pluck('user_id');
            foreach ($duplicates as $userId) {
                $rows = DB::table('conversations')->where('user_id', $userId)->orderBy('id')->get();
                $keep = $rows->first()->id;
                $others = $rows->pluck('id')->reject(fn ($id): bool => $id === $keep)->all();

                DB::table('messages')->whereIn('conversation_id', $others)->update(['conversation_id' => $keep]);
                DB::table('conversations')->where('id', $keep)->update([
                    'admin_unread' => $rows->sum('admin_unread'),
                    'user_unread' => $rows->sum('user_unread'),
                    'last_message_at' => $rows->max('last_message_at'),
                ]);
                DB::table('conversations')->whereIn('id', $others)->delete();
            }
        });

        Schema::table('reviews', fn (Blueprint $table) => $table->unique('order_id'));
        Schema::table('conversations', fn (Blueprint $table) => $table->unique('user_id'));
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropUnique(['order_id']));
        Schema::table('conversations', fn (Blueprint $table) => $table->dropUnique(['user_id']));
    }
};
