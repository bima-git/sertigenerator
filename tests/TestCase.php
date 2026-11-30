<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Harus diperiksa sebelum parent::setUp(): RefreshDatabase menjalankan
        // migrate:fresh dari dalam parent::setUp(). Guard setelah parent hanya
        // mendeteksi kerusakan setelah database aktif terlanjur disentuh.
        $this->pastikanEnvironmentTestTerisolasi();

        parent::setUp();

        $this->withoutVite();

        $this->pastikanKoneksiTestTerisolasi();
    }

    private function pastikanEnvironmentTestTerisolasi(): void
    {
        $connection = $this->environmentValue('DB_CONNECTION');
        $database = $this->environmentValue('DB_DATABASE');

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                'Test suite hanya boleh berjalan pada SQLite in-memory. '
                .'Ditemukan DB_CONNECTION='.var_export($connection, true)
                .' dan DB_DATABASE='.var_export($database, true)
                .'. Periksa phpunit.xml (force="true") sebelum menjalankan test.'
            );
        }
    }

    private function pastikanKoneksiTestTerisolasi(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new RuntimeException(
                'Koneksi database test tidak terisolasi: driver='
                .$connection->getDriverName().', database='.$connection->getDatabaseName().'.'
            );
        }
    }

    private function environmentValue(string $name): ?string
    {
        $value = getenv($name);

        if ($value === false) {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }

        return is_string($value) ? $value : null;
    }
}
