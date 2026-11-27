<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom email yang nullable dan unik ke tabel users.
     *
     * Migration ini sengaja tidak memakai ->after() agar tetap kompatibel
     * dengan SQLite yang dipakai test. Unique index hanya dibuat setelah
     * dipastikan tidak ada email duplikat.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email', 255)->nullable();
            });
        }

        if ($this->emailUniqueIndex() !== null) {
            return;
        }

        $this->pastikanTidakAdaEmailDuplikat();

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
        });
    }

    /**
     * Hapus index dan kolom email.
     *
     * Rollback ini menghapus data email. Jangan dijalankan tanpa backup
     * pada database yang sudah berisi email pengguna.
     */
    public function down(): void
    {
        $index = $this->emailUniqueIndex();

        if ($index !== null) {
            Schema::table('users', function (Blueprint $table) use ($index) {
                $table->dropUnique($index['name']);
            });
        }

        if (Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email');
            });
        }
    }

    /**
     * Cari unique index satu kolom pada users.email, apa pun nama index-nya.
     *
     * @return array<string, mixed>|null
     */
    private function emailUniqueIndex(): ?array
    {
        return collect(Schema::getIndexes('users'))
            ->first(function (array $index): bool {
                $columns = array_map('strtolower', $index['columns'] ?? []);

                return (bool) ($index['unique'] ?? false) && $columns === ['email'];
            });
    }

    /**
     * Gagalkan migration dengan pesan jelas bila email duplikat ditemukan.
     *
     * Perbandingan memakai LOWER(email) agar perilakunya konsisten di MySQL
     * (collation case-insensitive) dan SQLite (case-sensitive).
     */
    private function pastikanTidakAdaEmailDuplikat(): void
    {
        $duplikat = DB::table('users')
            ->selectRaw('LOWER(email) as email_lower')
            ->whereNotNull('email')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplikat->isNotEmpty()) {
            throw new RuntimeException(
                'Tidak dapat membuat unique index users.email: ditemukan '
                .$duplikat->count()
                .' nilai email duplikat. Bersihkan duplikat terlebih dahulu, lalu jalankan ulang migration.'
            );
        }
    }
};
