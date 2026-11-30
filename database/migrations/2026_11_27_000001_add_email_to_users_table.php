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
     * Sengaja no-op.
     *
     * Migrasi ini bisa menjadi no-op pada database yang sudah menjalankan
     * 2026_11_27_120000_add_email_to_users_table.php. Karena ownership kolom
     * dan index tidak dapat dipastikan, rollback di sini berisiko menghapus
     * objek yang dibuat migrasi lain. Kebijakan rollback bersifat forward-only;
     * pemulihan skema dilakukan lewat backup, bukan down().
     */
    public function down(): void
    {
        //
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
