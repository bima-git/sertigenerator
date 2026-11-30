<?php

namespace Tests\Feature\Seeders;

use App\Models\Certificate;
use App\Models\User;
use App\Services\PdfRenderer;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\EventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoDataSeederEmailTest extends TestCase
{
    use RefreshDatabase;

    private function siapkanDemo(): void
    {
        // Render PDF sungguhan sudah diuji di tempat lain; cukup PDF tiruan supaya cepat.
        $this->mock(PdfRenderer::class, fn ($m) => $m->shouldReceive('render')->andReturn('%PDF-1.4'));
        User::factory()->admin()->create();
        $this->seed(EventSeeder::class);
    }

    public function test_operator_demo_memiliki_email_deterministik_berdomain_test(): void
    {
        $this->siapkanDemo();

        $this->seed(DemoDataSeeder::class);

        $operator1 = User::query()->where('username', 'operator1')->firstOrFail();
        $operator2 = User::query()->where('username', 'operator2')->firstOrFail();

        $this->assertSame('operator1@example.test', $operator1->email);
        $this->assertSame('operator2@example.test', $operator2->email);
        $this->assertStringEndsWith('.test', $operator1->email);
        $this->assertStringEndsWith('.test', $operator2->email);
        $this->assertSame(2, User::query()->where('peran', 'operator')->count());
    }

    public function test_operator_demo_existing_dengan_email_null_diisi_tanpa_mengubah_kredensial(): void
    {
        $this->siapkanDemo();

        $operator1 = User::factory()->create([
            'username' => 'operator1',
            'email' => null,
            'nama' => 'Rina Wulandari',
            'password' => Hash::make('sandi-lama'),
            'peran' => 'operator',
            'aktif' => true,
        ]);

        $this->seed(DemoDataSeeder::class);

        $operator1->refresh();

        $this->assertSame('operator1@example.test', $operator1->email);
        $this->assertSame('Rina Wulandari', $operator1->nama);
        $this->assertSame('operator', $operator1->peran);
        $this->assertTrue($operator1->aktif);
        $this->assertTrue(Hash::check('sandi-lama', $operator1->password));
    }

    public function test_email_operator_demo_existing_tidak_ditimpa(): void
    {
        $this->siapkanDemo();

        $operator1 = User::factory()->create([
            'username' => 'operator1',
            'email' => 'khusus@example.test',
        ]);

        $this->seed(DemoDataSeeder::class);

        $this->assertSame('khusus@example.test', $operator1->fresh()->email);
        $this->assertSame('operator2@example.test', User::query()->where('username', 'operator2')->value('email'));
    }

    public function test_email_operator_tetap_disinkronkan_saat_sertifikat_sudah_ada(): void
    {
        $this->siapkanDemo();
        $this->seed(DemoDataSeeder::class);

        $jumlahSertifikat = Certificate::count();

        User::query()
            ->whereIn('username', ['operator1', 'operator2'])
            ->update(['email' => null]);

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($jumlahSertifikat, Certificate::count());
        $this->assertSame('operator1@example.test', User::query()->where('username', 'operator1')->value('email'));
        $this->assertSame('operator2@example.test', User::query()->where('username', 'operator2')->value('email'));
    }

    public function test_konflik_email_operator_demo_tidak_memaksa_perubahan(): void
    {
        $this->siapkanDemo();

        $lain = User::factory()->create([
            'email' => 'operator1@example.test',
        ]);

        $operator1 = User::factory()->create([
            'username' => 'operator1',
            'email' => null,
        ]);

        $this->seed(DemoDataSeeder::class);

        $this->assertNull($operator1->fresh()->email);
        $this->assertSame('operator1@example.test', $lain->fresh()->email);
        $this->assertSame('operator2@example.test', User::query()->where('username', 'operator2')->value('email'));
        $this->assertSame(24, Certificate::count());
    }

    public function test_seeder_tetap_idempotent_dan_tidak_mengubah_data_demo(): void
    {
        $this->siapkanDemo();
        $this->seed(DemoDataSeeder::class);

        $operator1 = User::query()->where('username', 'operator1')->firstOrFail();
        $atributSebelumnya = $operator1->only(['email', 'nama', 'peran', 'aktif', 'password']);
        $jumlahSertifikat = Certificate::count();

        $this->seed(DemoDataSeeder::class);

        $operator1->refresh();

        $this->assertSame($atributSebelumnya, $operator1->only(['email', 'nama', 'peran', 'aktif', 'password']));
        $this->assertSame($jumlahSertifikat, Certificate::count());
    }

    public function test_production_skip_tetap_berjalan(): void
    {
        $this->app['env'] = 'production';

        // Panggil langsung agar tidak memicu konfirmasi "Application In Production" dari db:seed.
        (new DemoDataSeeder)->setContainer($this->app)->__invoke();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Certificate::count());
    }
}
