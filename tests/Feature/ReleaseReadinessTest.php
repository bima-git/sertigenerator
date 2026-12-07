<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Pdf\CertificateRenderer;
use App\Services\PdfRenderer;
use App\Services\SampleCertificateData;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Butir Design System dan kebutuhan non-fungsional PRD yang dilengkapi pada audit akhir. */
class ReleaseReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->operator()->create();
    }

    private function seminar(): Event
    {
        return Event::create([
            'kode' => '35', 'judul' => 'Koding Laravel', 'jenis' => 'seminar',
            'penerbit' => 'Xcodetraining', 'bernomor' => true, 'pakai_qr' => true, 'aktif' => true,
        ]);
    }

    public function test_unduh_ulang_menghasilkan_isi_yang_sama_termasuk_qr(): void
    {
        $renderer = app(CertificateRenderer::class);
        $data = app(SampleCertificateData::class)->samples(new DateTimeImmutable('2026-10-24'))[0]['data'];

        // Isi halaman (bukan metadata waktu) harus identik di setiap render.
        $halaman = function () use ($renderer, $data): string {
            preg_match_all('/stream\n(.*?)\nendstream/s', $renderer->render('seminar', $data), $m);

            return collect($m[1])->map(fn ($s) => (string) @gzuncompress($s))
                ->filter(fn ($s) => str_contains($s, ' re '))->implode('');
        };

        $pertama = $halaman();
        $this->assertNotSame('', $pertama);
        for ($i = 0; $i < 4; $i++) {
            mt_srand(1000 + $i); // Keadaan acak berbeda tidak boleh memengaruhi QR.
            $this->assertSame($pertama, $halaman());
        }
    }

    public function test_penerbitan_dan_pratinjau_dibatasi_30_per_menit(): void
    {
        $this->actingAs($this->operator);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson($i % 2 ? route('issue.preview') : route('issue.store'), [])->assertStatus(422);
        }

        $this->postJson(route('issue.store'), [])->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_batas_percobaan_masuk_tidak_menghabiskan_jatah_lupa_sandi(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/masuk', ['username' => 'tidak-ada', 'password' => 'salah-sekali']);
        }

        $this->post('/masuk', ['username' => 'tidak-ada', 'password' => 'salah-sekali'])
            ->assertStatus(429)->assertSee('Coba lagi dalam');
        $this->post('/lupa-sandi', ['email' => 'siapa@contoh.test'])->assertRedirect();
    }

    public function test_akun_terkunci_menonaktifkan_tombol_masuk_dengan_sisa_waktu(): void
    {
        $isian = ['username' => $this->operator->username, 'password' => 'salah-sekali'];
        for ($i = 0; $i < 5; $i++) {
            $respons = $this->post('/masuk', $isian);
        }

        $respons->assertSessionHas('locked_seconds', 600);
        $this->get('/masuk')->assertSee('data-unlock-after', false);
    }

    public function test_operator_dapat_melihat_layout_contoh_bertanda_air(): void
    {
        $this->actingAs($this->operator);

        $this->get(route('layout.sample', 'seminar'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('layout.sample', 'bootcamp'))->assertOk();
        $this->get('/layout-contoh/lain')->assertNotFound();
        $this->get(route('issue.form'))->assertSee('Lihat Layout Contoh');
    }

    public function test_admin_menonaktifkan_dan_mengaktifkan_pengguna_dari_daftar(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.users.index'))->assertSee('Nonaktifkan');
        $this->post(route('admin.users.toggle', $this->operator->id))->assertSessionHas('success');
        $this->assertFalse($this->operator->fresh()->aktif);
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'ubah_user', 'target_id' => $this->operator->id]);

        $this->post(route('admin.users.toggle', $this->operator->id));
        $this->assertTrue($this->operator->fresh()->aktif);

        $this->post(route('admin.users.toggle', $this->admin->id))->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->aktif);
    }

    public function test_operator_tidak_bisa_menonaktifkan_pengguna(): void
    {
        $this->actingAs($this->operator)->post(route('admin.users.toggle', $this->admin->id))->assertForbidden();
        $this->assertTrue($this->admin->fresh()->aktif);
    }

    public function test_uji_layout_menerima_nama_contoh_dan_menjelaskan_bila_tidak_muat(): void
    {
        $this->actingAs($this->admin);

        $this->get('/pratinjau?nama=Nama+Uji+Panjang')->assertOk()->assertSee('Nama Uji Panjang')->assertSee('70 karakter');
        $this->get('/pratinjau/pdf?nama=Nama+Uji+Panjang')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/pratinjau/pdf?nama='.urlencode(trim(str_repeat('Wwwwwwwww ', 10))))
            ->assertStatus(422)->assertSee('tidak muat');
    }

    public function test_saran_nomor_menyebut_pemegang_nomor_yang_sudah_dipakai(): void
    {
        $event = $this->seminar();
        $this->actingAs($this->operator);
        $this->post(route('issue.store'), [
            'jenis' => 'seminar', 'event_id' => $event->id, 'nama_peserta' => 'Rina Kartika', 'tanggal_terbit' => '2026-10-24', 'seri' => 1,
        ])->assertOk();

        $this->getJson("/api/nomor?event_id={$event->id}&seri=1&tanggal_terbit=2026-10-24&urut=1")
            ->assertOk()->assertJsonPath('is_available', false)->assertJsonPath('dipakai_oleh', 'Rina Kartika');
    }

    public function test_galat_render_pada_form_menyertakan_kode_rujukan(): void
    {
        config(['app.debug' => false]);
        $event = $this->seminar();
        $this->mock(PdfRenderer::class, fn ($m) => $m->shouldReceive('render')->andThrow(new \RuntimeException('gagal render')));

        $respons = $this->actingAs($this->operator)->postJson(route('issue.store'), [
            'jenis' => 'seminar', 'event_id' => $event->id, 'nama_peserta' => 'Rina Kartika', 'tanggal_terbit' => '2026-10-24', 'seri' => 1,
        ])->assertStatus(500);

        $this->assertNotEmpty($respons->json('ref'));
        $this->assertDatabaseCount('certificates', 0);
    }
}
