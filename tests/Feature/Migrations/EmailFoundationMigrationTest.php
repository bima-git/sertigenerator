<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class EmailFoundationMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_EMAIL = '2026_11_27_000001_add_email_to_users_table.php';

    private const MIGRATION_BACKFILL = '2026_11_27_000002_backfill_user_emails.php';

    private const MIGRATION_PASSWORD_RESET = '2026_11_27_000003_create_password_reset_tokens_table.php';

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function insertUser(array $attributes = []): void
    {
        static $counter = 0;
        $counter++;

        DB::table('users')->insert(array_merge([
            'username' => 'user'.$counter.'_'.Str::lower(Str::random(8)),
            'password' => bcrypt('password'),
            'nama' => 'Pengguna Uji '.$counter,
            'peran' => 'operator',
            'aktif' => true,
            'gagal_login' => 0,
            'terkunci_sampai' => null,
            'email' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function emailColumn(): ?array
    {
        return collect(Schema::getColumns('users'))->firstWhere('name', 'email');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function emailUniqueIndex(): ?array
    {
        return collect(Schema::getIndexes('users'))
            ->first(function (array $index): bool {
                return (bool) ($index['unique'] ?? false)
                    && array_map('strtolower', $index['columns'] ?? []) === ['email'];
            });
    }

    public function test_kolom_email_tersedia_nullable_dan_unique(): void
    {
        $column = $this->emailColumn();

        $this->assertNotNull($column);
        $this->assertTrue((bool) $column['nullable']);
        $this->assertNotNull($this->emailUniqueIndex());
    }

    public function test_unique_email_berjalan_dan_null_boleh_berulang(): void
    {
        $this->insertUser(['username' => 'null1', 'email' => null]);
        $this->insertUser(['username' => 'null2', 'email' => null]);

        $this->assertSame(2, DB::table('users')->whereNull('email')->count());

        $this->expectException(QueryException::class);
        $this->insertUser(['username' => 'email1', 'email' => 'sama@example.test']);
        $this->insertUser(['username' => 'email2', 'email' => 'sama@example.test']);
    }

    public function test_unique_username_tetap_berjalan(): void
    {
        $this->insertUser(['username' => 'username-sama', 'email' => 'a@example.test']);

        $this->expectException(QueryException::class);
        $this->insertUser(['username' => 'username-sama', 'email' => 'b@example.test']);
    }

    public function test_migration_email_idempotent_dan_tidak_menggandakan_index(): void
    {
        $this->migration(self::MIGRATION_EMAIL)->up();
        $this->migration(self::MIGRATION_EMAIL)->up();

        $jumlah = collect(Schema::getIndexes('users'))
            ->filter(function (array $index): bool {
                return (bool) ($index['unique'] ?? false)
                    && array_map('strtolower', $index['columns'] ?? []) === ['email'];
            })
            ->count();

        $this->assertSame(1, $jumlah);
    }

    public function test_migration_email_gagal_jelas_saat_ada_duplikat(): void
    {
        $index = $this->emailUniqueIndex();
        $this->assertNotNull($index);

        Schema::table('users', function (Blueprint $table) use ($index) {
            $table->dropUnique($index['name']);
        });

        $this->insertUser(['username' => 'duplikat1', 'email' => 'duplikat@example.test']);
        $this->insertUser(['username' => 'duplikat2', 'email' => 'duplikat@example.test']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('duplikat');

        $this->migration(self::MIGRATION_EMAIL)->up();
    }

    public function test_password_reset_tokens_tersedia(): void
    {
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));

        $kolom = array_map(
            'strtolower',
            array_column(Schema::getColumns('password_reset_tokens'), 'name')
        );

        $this->assertContains('email', $kolom);
        $this->assertContains('token', $kolom);
        $this->assertContains('created_at', $kolom);
    }

    public function test_password_reset_tokens_yang_sudah_ada_tidak_dibuat_ulang_atau_diubah(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->string('penanda_lokal')->nullable();
        });

        DB::table('password_reset_tokens')->insert([
            'email' => 'lama@example.test',
            'token' => 'token-lama',
            'created_at' => now(),
            'penanda_lokal' => 'tetap',
        ]);

        $migration = $this->migration(self::MIGRATION_PASSWORD_RESET);
        $migration->up();

        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'penanda_lokal'));
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'lama@example.test',
            'penanda_lokal' => 'tetap',
        ]);

        $migration->down();

        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'penanda_lokal'));
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'lama@example.test',
            'penanda_lokal' => 'tetap',
        ]);
    }

    public function test_password_reset_tokens_dibuat_jika_belum_ada_dan_idempotent(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));

        $this->migration(self::MIGRATION_PASSWORD_RESET)->up();
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));

        $this->migration(self::MIGRATION_PASSWORD_RESET)->up();
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
    }

    public function test_backfill_aman_pada_database_tanpa_user(): void
    {
        $this->assertSame(0, DB::table('users')->count());

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_backfill_mengisi_username_yang_valid_sebagai_email(): void
    {
        $this->insertUser([
            'username' => 'Budi@Example.TEST',
            'email' => null,
        ]);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertDatabaseHas('users', [
            'username' => 'Budi@Example.TEST',
            'email' => 'budi@example.test',
        ]);
    }

    public function test_backfill_tidak_mengarang_email(): void
    {
        $this->insertUser(['username' => 'budi', 'email' => null]);
        $this->insertUser(['username' => 'budi@', 'email' => null]);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertSame(2, DB::table('users')->whereNull('email')->count());
    }

    public function test_backfill_tidak_menimpa_email_yang_sudah_terisi(): void
    {
        $this->insertUser([
            'username' => 'lama@example.test',
            'email' => 'sudah@example.test',
        ]);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertDatabaseHas('users', [
            'username' => 'lama@example.test',
            'email' => 'sudah@example.test',
        ]);
    }

    public function test_backfill_tidak_memaksa_email_yang_sudah_dipakai_user_lain(): void
    {
        $this->insertUser(['username' => 'kandidat@example.test', 'email' => null]);
        $this->insertUser(['username' => 'pemilik-email', 'email' => 'kandidat@example.test']);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertDatabaseHas('users', [
            'username' => 'kandidat@example.test',
            'email' => null,
        ]);
    }

    public function test_backfill_tidak_menghasilkan_email_duplikat(): void
    {
        $this->insertUser(['username' => 'sama@example.test', 'email' => null]);
        $this->insertUser(['username' => 'SAMA@example.test', 'email' => null]);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertSame(1, DB::table('users')
            ->whereRaw('LOWER(email) = ?', ['sama@example.test'])
            ->count());
        $this->assertSame(1, DB::table('users')->whereNull('email')->count());
    }

    public function test_rollback_backfill_tidak_mengosongkan_email(): void
    {
        $this->insertUser(['username' => 'budi@example.test', 'email' => null]);

        $migration = $this->migration(self::MIGRATION_BACKFILL);
        $migration->up();
        $migration->down();

        $this->assertDatabaseHas('users', [
            'username' => 'budi@example.test',
            'email' => 'budi@example.test',
        ]);
    }
}
