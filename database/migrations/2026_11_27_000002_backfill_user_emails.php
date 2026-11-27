<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi email hanya untuk user yang benar-benar dapat diidentifikasi.
     *
     * Aturan:
     * - Hanya username yang sudah berbentuk alamat email valid yang menjadi kandidat.
     * - Tidak membuat email dari pola apa pun.
     * - Tidak menimpa email yang sudah terisi.
     * - Tidak memaksa pengisian bila email kandidat sudah dipakai user lain.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email')) {
            return;
        }

        DB::table('users')
            ->select(['id', 'username', 'email'])
            ->whereNull('email')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    $kandidat = strtolower(trim((string) $user->username));

                    if (! filter_var($kandidat, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }

                    $sudahDipakai = DB::table('users')
                        ->where('id', '!=', $user->id)
                        ->whereRaw('LOWER(email) = ?', [$kandidat])
                        ->exists();

                    if ($sudahDipakai) {
                        continue;
                    }

                    DB::table('users')
                        ->where('id', $user->id)
                        ->whereNull('email')
                        ->update([
                            'email' => $kandidat,
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    /**
     * Backfill tidak boleh menghapus email yang sudah terisi.
     */
    public function down(): void
    {
        // Sengaja no-op: rollback tidak mengosongkan email hasil backfill.
    }
};
