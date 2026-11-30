<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel password_reset_tokens hanya bila belum tersedia.
     *
     * Tabel ini sudah ada di beberapa database lokal tetapi belum pernah
     * dikelola migration project. Migration ini tidak boleh membuat duplikat
     * atau mengubah struktur tabel yang sudah ada.
     */
    public function up(): void
    {
        if (Schema::hasTable('password_reset_tokens')) {
            $kolom = array_map(
                'strtolower',
                array_column(Schema::getColumns('password_reset_tokens'), 'name')
            );

            $hilang = array_diff(['email', 'token', 'created_at'], $kolom);

            if ($hilang !== []) {
                throw new RuntimeException(
                    'Tabel password_reset_tokens sudah ada, tetapi kolom berikut tidak ditemukan: '
                    .implode(', ', $hilang)
                    .'. Periksa struktur tabel secara manual; migration tidak mengubah tabel yang sudah ada.'
                );
            }

            return;
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Sengaja no-op.
     *
     * Migration tidak dapat mengetahui secara pasti apakah tabel dibuat oleh
     * migration ini atau sudah ada sebelumnya. Menghapusnya saat rollback
     * berisiko menghapus tabel yang sudah ada sebelum migration ini.
     */
    public function down(): void
    {
        //
    }
};
