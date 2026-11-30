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

class EmailMigrationReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_LOCAL_EMAIL = '2026_11_27_000001_add_email_to_users_table.php';

    private const MIGRATION_BACKFILL = '2026_11_27_000002_backfill_user_emails.php';

    private const MIGRATION_PASSWORD_RESET = '2026_11_27_000003_create_password_reset_tokens_table.php';

    private const MIGRATION_MAIN_EMAIL = '2026_11_27_120000_add_email_to_users_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function insertUser(array $attributes = []): void
    {
        static $counter = 0;
        $counter++;

        $data = [
            'username' => 'user'.$counter.'_'.Str::lower(Str::random(8)),
            'password' => bcrypt('password'),
            'nama' => 'Pengguna Uji '.$counter,
            'peran' => 'operator',
            'aktif' => true,
            'gagal_login' => 0,
            'terkunci_sampai' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (array_key_exists('email', $attributes)) {
            $data['email'] = $attributes['email'];
            unset($attributes['email']);
        }

        DB::table('users')->insert(array_merge($data, $attributes));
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

    private function countEmailUniqueIndexes(): int
    {
        return collect(Schema::getIndexes('users'))
            ->filter(function (array $index): bool {
                return (bool) ($index['unique'] ?? false)
                    && array_map('strtolower', $index['columns'] ?? []) === ['email'];
            })
            ->count();
    }

    private function countEmailColumns(): int
    {
        return collect(Schema::getColumns('users'))
            ->filter(fn (array $column): bool => strtolower($column['name']) === 'email')
            ->count();
    }

    private function dropEmailUniqueIndex(): void
    {
        $index = $this->emailUniqueIndex();

        if ($index !== null) {
            Schema::table('users', function (Blueprint $table) use ($index) {
                $table->dropUnique($index['name']);
            });
        }
    }

    private function dropEmailColumnAndIndex(): void
    {
        $this->dropEmailUniqueIndex();

        if (Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email');
            });
        }
    }

    private function dropEmailInfrastructure(): void
    {
        $this->dropEmailColumnAndIndex();

        Schema::dropIfExists('password_reset_tokens');
    }

    private function assertEmailSchema(): void
    {
        $column = $this->emailColumn();

        $this->assertNotNull($column);
        $this->assertTrue((bool) $column['nullable']);
        $this->assertSame(1, $this->countEmailColumns());
        $this->assertSame(1, $this->countEmailUniqueIndexes());
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));

        $resetColumns = array_map(
            'strtolower',
            array_column(Schema::getColumns('password_reset_tokens'), 'name')
        );

        $this->assertContains('email', $resetColumns);
        $this->assertContains('token', $resetColumns);
        $this->assertContains('created_at', $resetColumns);
    }

    public function test_migrasi_fresh_menghasilkan_skema_email_dan_password_reset(): void
    {
        $this->assertEmailSchema();
    }

    public function test_120000_setelah_migrasi_lokal_tidak_menduplikasi_skema(): void
    {
        $this->dropEmailInfrastructure();

        $this->migration(self::MIGRATION_LOCAL_EMAIL)->up();
        $this->migration(self::MIGRATION_BACKFILL)->up();
        $this->migration(self::MIGRATION_PASSWORD_RESET)->up();

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertEmailSchema();
    }

    public function test_120000_idempotent_saat_dijalankan_ulang(): void
    {
        $this->dropEmailInfrastructure();

        $migration = $this->migration(self::MIGRATION_MAIN_EMAIL);
        $migration->up();
        $migration->up();

        $this->assertEmailSchema();
    }

    public function test_120000_mempertahankan_data_saat_dijalankan_ulang(): void
    {
        $this->insertUser(['email' => 'tetap@example.test']);

        DB::table('password_reset_tokens')->insert([
            'email' => 'tetap@example.test',
            'token' => 'token-tetap',
            'created_at' => now(),
        ]);

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertEmailSchema();
        $this->assertDatabaseHas('users', ['email' => 'tetap@example.test']);
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'tetap@example.test',
            'token' => 'token-tetap',
        ]);
    }

    public function test_migrasi_lokal_setelah_120000_tetap_kompatibel(): void
    {
        $this->dropEmailInfrastructure();

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
        $this->insertUser(['username' => 'lama@example.test', 'email' => null]);

        $this->migration(self::MIGRATION_LOCAL_EMAIL)->up();
        $this->migration(self::MIGRATION_BACKFILL)->up();
        $this->migration(self::MIGRATION_PASSWORD_RESET)->up();

        $this->assertEmailSchema();
        $this->assertDatabaseHas('users', [
            'username' => 'lama@example.test',
            'email' => 'lama@example.test',
        ]);
    }

    public function test_120000_tidak_melakukan_backfill(): void
    {
        $this->insertUser(['username' => 'baru@example.test', 'email' => null]);

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertDatabaseHas('users', [
            'username' => 'baru@example.test',
            'email' => null,
        ]);

        $this->migration(self::MIGRATION_BACKFILL)->up();

        $this->assertDatabaseHas('users', [
            'username' => 'baru@example.test',
            'email' => 'baru@example.test',
        ]);
    }

    public function test_backfill_tidak_menimpa_email_existing(): void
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

    public function test_email_null_tetap_diizinkan_dan_tidak_duplikat(): void
    {
        $this->insertUser(['email' => null]);
        $this->insertUser(['email' => null]);
        $this->insertUser(['email' => null]);

        $this->assertSame(3, DB::table('users')->whereNull('email')->count());
        $this->assertSame(1, $this->countEmailUniqueIndexes());
    }

    public function test_120000_menolak_duplikat_identik_tanpa_membuat_unique_index(): void
    {
        $this->dropEmailInfrastructure();
        $this->migration(self::MIGRATION_LOCAL_EMAIL)->up();
        $this->dropEmailUniqueIndex();

        $this->insertUser(['email' => 'sama@example.test']);
        $this->insertUser(['email' => 'sama@example.test']);

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak email duplikat.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('duplikat', $exception->getMessage());
        }

        $this->assertNull($this->emailUniqueIndex());
        $this->assertSame(1, $this->countEmailColumns());
    }

    public function test_120000_menolak_duplikat_case_insensitive(): void
    {
        $this->dropEmailInfrastructure();
        $this->migration(self::MIGRATION_LOCAL_EMAIL)->up();
        $this->dropEmailUniqueIndex();

        $this->insertUser(['email' => 'Sama@Example.test']);
        $this->insertUser(['email' => 'sama@example.test']);

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak email duplikat case-insensitive.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('duplikat', $exception->getMessage());
        }

        $this->assertNull($this->emailUniqueIndex());
    }

    public function test_120000_menambahkan_unique_index_saat_email_ada_tanpa_index_dan_tanpa_duplikat(): void
    {
        $this->dropEmailUniqueIndex();

        $this->insertUser(['email' => 'satu@example.test']);
        $this->insertUser(['email' => 'dua@example.test']);

        $this->assertNull($this->emailUniqueIndex());

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertSame(1, $this->countEmailUniqueIndexes());
        $this->assertSame(1, $this->countEmailColumns());
    }

    public function test_120000_mengabaikan_unique_komposit_dan_menambah_unique_email(): void
    {
        $this->dropEmailUniqueIndex();

        Schema::table('users', function (Blueprint $table) {
            $table->unique(['email', 'username'], 'users_email_username_unique');
        });

        $this->insertUser(['email' => 'komposit1@example.test']);
        $this->insertUser(['email' => 'komposit2@example.test']);

        $this->assertNull($this->emailUniqueIndex());

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertSame(1, $this->countEmailUniqueIndexes());
    }

    public function test_120000_menolak_email_non_nullable(): void
    {
        $this->dropEmailInfrastructure();

        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)->default('');
        });

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak kolom email non-nullable.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('nullable', $exception->getMessage());
        }

        $column = $this->emailColumn();
        $this->assertNotNull($column);
        $this->assertFalse((bool) $column['nullable']);
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }

    public function test_120000_mempertahankan_reset_table_valid_dan_datanya(): void
    {
        DB::table('password_reset_tokens')->insert([
            'email' => 'lama@example.test',
            'token' => 'token-lama',
            'created_at' => now(),
        ]);

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'lama@example.test',
            'token' => 'token-lama',
        ]);
    }

    public function test_120000_menolak_reset_table_malformed_sebelum_ddl_users(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->timestamp('created_at')->nullable();
        });

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak tabel reset yang malformed.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('token', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertFalse(Schema::hasColumn('password_reset_tokens', 'token'));
        $this->assertTrue(Schema::hasColumn('users', 'email'));
    }

    public function test_120000_menolak_reset_table_malformed_tanpa_membuat_kolom_email(): void
    {
        $this->dropEmailColumnAndIndex();
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->timestamp('created_at')->nullable();
        });

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak tabel reset yang malformed sebelum DDL users.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('token', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasColumn('users', 'email'));
        $this->assertSame(0, $this->countEmailColumns());
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertFalse(Schema::hasColumn('password_reset_tokens', 'token'));
    }

    public function test_120000_tidak_menjalankan_ddl_users_sebelum_preflight_reset_gagal(): void
    {
        $this->dropEmailColumnAndIndex();
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->timestamp('created_at')->nullable();
        });

        $pernyataanDdl = [];

        DB::listen(function ($query) use (&$pernyataanDdl): void {
            $sql = strtolower($query->sql);

            if (preg_match('/\b(alter|create|drop)\b/', $sql) === 1
                && str_contains($sql, 'users')
                && ! str_contains($sql, 'password_reset_tokens')) {
                $pernyataanDdl[] = $sql;
            }
        });

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak tabel reset yang malformed.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('token', $exception->getMessage());
        }

        // Preflight harus gagal sebelum ada DDL apa pun terhadap users,
        // bukan sekadar sebelum kolom email sempat dibuat.
        $this->assertSame([], $pernyataanDdl);
        $this->assertFalse(Schema::hasColumn('users', 'email'));
    }

    public function test_120000_menolak_ketika_tabel_users_tidak_tersedia(): void
    {
        config(['database.connections.tanpa_users' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        $koneksiAwal = config('database.default');
        config(['database.default' => 'tanpa_users']);
        DB::purge('tanpa_users');

        try {
            $this->migration(self::MIGRATION_MAIN_EMAIL)->up();
            $this->fail('Migrasi seharusnya menolak bila tabel users tidak ada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Tabel users belum tersedia', $exception->getMessage());
        } finally {
            config(['database.default' => $koneksiAwal]);
            DB::purge('tanpa_users');
        }
    }

    public function test_unique_index_dari_120000_menolak_email_duplikat(): void
    {
        $this->dropEmailInfrastructure();

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->insertUser(['email' => 'unik@example.test']);

        $this->expectException(QueryException::class);
        $this->insertUser(['email' => 'unik@example.test']);
    }

    public function test_120000_mempertahankan_kolom_tambahan_reset_table(): void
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

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'penanda_lokal'));
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'lama@example.test',
            'penanda_lokal' => 'tetap',
        ]);
    }

    public function test_120000_mendeteksi_unique_index_dengan_nama_kustom(): void
    {
        $this->dropEmailUniqueIndex();

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email', 'custom_users_email_unique');
        });

        $this->migration(self::MIGRATION_MAIN_EMAIL)->up();

        $this->assertSame(1, $this->countEmailUniqueIndexes());
    }

    public function test_120000_down_tidak_menghapus_skema_atau_data(): void
    {
        $this->insertUser(['email' => 'tetap@example.test']);

        DB::table('password_reset_tokens')->insert([
            'email' => 'tetap@example.test',
            'token' => 'token-tetap',
            'created_at' => now(),
        ]);

        $this->migration(self::MIGRATION_MAIN_EMAIL)->down();

        $this->assertEmailSchema();
        $this->assertDatabaseHas('users', ['email' => 'tetap@example.test']);
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'tetap@example.test',
            'token' => 'token-tetap',
        ]);
    }

    public function test_000001_down_tidak_menghapus_skema_atau_data(): void
    {
        $this->insertUser(['email' => 'tetap@example.test']);

        $this->migration(self::MIGRATION_LOCAL_EMAIL)->down();

        $this->assertEmailSchema();
        $this->assertDatabaseHas('users', ['email' => 'tetap@example.test']);
    }
}
