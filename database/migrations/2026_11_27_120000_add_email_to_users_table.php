<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login dengan email dan reset kata sandi lewat email (rencana tim 2026-11-27).
 * Email boleh kosong supaya akun lama tetap bisa masuk dengan username sampai emailnya diisi Admin.
 *
 * Migrasi ini juga menjadi compatibility shim untuk database yang sudah
 * menjalankan migrasi lokal 2026_11_27_000001 sampai 2026_11_27_000003.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            throw new RuntimeException(
                'Tabel users belum tersedia. Jalankan migrasi awal users sebelum migrasi email.'
            );
        }

        $resetTableExists = Schema::hasTable('password_reset_tokens');

        if ($resetTableExists) {
            $this->pastikanStrukturPasswordResetValid();
        }

        $emailExists = Schema::hasColumn('users', 'email');

        if ($emailExists) {
            $this->pastikanEmailNullable();
        }

        $uniqueIndexExists = $this->emailUniqueIndex() !== null;

        if ($emailExists && ! $uniqueIndexExists) {
            $this->pastikanTidakAdaEmailDuplikat();
        }

        if (! $emailExists) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email', 255)->nullable();
            });
        }

        if (! $uniqueIndexExists) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('email');
            });
        }

        if (! $resetTableExists) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    /**
     * Sengaja no-op.
     *
     * Migrasi ini bisa menjadi no-op pada database yang sudah menjalankan
     * migrasi lokal, atau menjadi pemilik objek pada database yang hanya
     * menjalankan main. Tanpa penanda ownership, down() tidak dapat mengetahui
     * siapa yang membuat users.email, unique index, dan password_reset_tokens.
     * Karena itu rollback bersifat forward-only dan pemulihan skema dilakukan
     * lewat backup, bukan penghapusan objek di sini.
     */
    public function down(): void
    {
        //
    }

    private function pastikanStrukturPasswordResetValid(): void
    {
        $kolom = array_map(
            'strtolower',
            array_column(Schema::getColumns('password_reset_tokens'), 'name')
        );

        $hilang = array_diff(['email', 'token', 'created_at'], $kolom);

        if ($hilang !== []) {
            throw new RuntimeException(
                'Tabel password_reset_tokens sudah ada, tetapi kolom berikut tidak ditemukan: '
                .implode(', ', $hilang)
                .'. Perbaiki struktur tabel secara manual; migrasi tidak mengubah tabel yang sudah ada.'
            );
        }
    }

    private function pastikanEmailNullable(): void
    {
        $kolom = collect(Schema::getColumns('users'))->firstWhere('name', 'email');

        if ($kolom === null || ! (bool) ($kolom['nullable'] ?? false)) {
            throw new RuntimeException(
                'Kolom users.email sudah ada tetapi tidak nullable. '
                .'Ubah kolom tersebut menjadi nullable secara manual sebelum menjalankan migrasi ini.'
            );
        }
    }

    /**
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
                .' nilai email duplikat. Bersihkan duplikat terlebih dahulu, lalu jalankan ulang migrasi.'
            );
        }
    }
};
