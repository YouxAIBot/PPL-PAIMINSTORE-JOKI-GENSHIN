<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sebelum koneksi PostgreSQL diberi zona waktu, jam lokal tersimpan di kolom timestamptz seolah-olah UTC.
 * Migrasi ini membetulkan data lama satu kali. Kolom timestamp biasa (created_at) tidak terdampak.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->shift('UTC', (string) config('app.timezone'));
    }

    public function down(): void
    {
        $this->shift((string) config('app.timezone'), 'UTC');
    }

    private function shift(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'pgsql' || $from === $to) {
            return;
        }

        $columns = DB::select("select c.table_name, c.column_name from information_schema.columns c
            join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name
            where c.table_schema = 'public' and t.table_type = 'BASE TABLE' and c.data_type = 'timestamp with time zone'");

        foreach ($columns as $column) {
            DB::statement(sprintf(
                'update "%1$s" set "%2$s" = ("%2$s" at time zone ?) at time zone ? where "%2$s" is not null',
                $column->table_name,
                $column->column_name,
            ), [$from, $to]);
        }
    }
};
