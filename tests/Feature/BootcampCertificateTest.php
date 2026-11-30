<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use App\Services\LayoutConfig;
use App\Services\PdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dua format sertifikat bootcamp, dipilih dari penomoran kegiatan. */
class BootcampCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        // Font inti agar teks di dalam PDF bisa dibaca tes.
        $layouts = [];
        foreach (['seminar', 'bootcamp', 'bootcamp_bernomor'] as $kunci) {
            $layout = require config_path("layout/{$kunci}.php");
            $layout['font'] = ['serif' => 'times', 'serif_bold' => 'times', 'fallback' => 'times'];
            $layouts[$kunci] = $layout;
        }
        $this->app->instance(LayoutConfig::class, new LayoutConfig($layouts));

        $this->operator = User::factory()->operator()->create();
    }

    private function bootcamp(bool $bernomor): Event
    {
        return Event::create([
            'kode' => '15', 'judul' => 'X-Code Bootcamp #15', 'jenis' => 'bootcamp', 'penerbit' => 'Bootcamp',
            'program_default' => 'Penetration Testing', 'bernomor' => $bernomor, 'pakai_qr' => $bernomor, 'aktif' => true,
        ]);
    }

    private function terbitkan(Event $event): Certificate
    {
        $this->actingAs($this->operator)->post(route('issue.store'), [
            'jenis' => 'bootcamp', 'event_id' => $event->id, 'nama_peserta' => 'Rina Kartika', 'program' => 'Penetration Testing',
            'tanggal_terbit' => '2026-11-13', 'tanggal_mulai' => '2026-09-15', 'tanggal_selesai' => '2026-11-18', 'seri' => 1,
        ])->assertOk();

        return Certificate::query()->latest('id')->firstOrFail();
    }

    private function teks(Certificate $certificate): string
    {
        preg_match_all('/stream\r?\n(.*?)endstream/s', app(PdfRenderer::class)->render($certificate->fresh()), $m);
        $isi = implode('', array_map(fn ($s) => (string) @gzuncompress($s), $m[1]));
        preg_match_all('/\((.*?)\)\]? T[jJ]/', $isi, $kata);

        return str_replace(['\(', '\)'], ['(', ')'], implode('', $kata[1]));
    }

    public function test_bootcamp_bernomor_mencetak_nomor_dan_masa_partisipasi(): void
    {
        $certificate = $this->terbitkan($this->bootcamp(true));
        $teks = $this->teks($certificate);

        $this->assertSame('15/001/001/Bootcamp/XI/2026', $certificate->nomor_lengkap);
        $this->assertSame('SERTIFIKAT BOOTCAMP', $certificate->data_cetak['judul_besar']);
        $this->assertSame(config('layout.bootcamp_bernomor.versi'), $certificate->versi_layout);
        foreach (['SERTIFIKAT BOOTCAMP', '15/001/001/Bootcamp/XI/2026', 'xcode.co.id/cekkodesertifikat',
            'X-Code Bootcamp #15', 'Penetration Testing', 'berpartisipasi sebagai ', 'Peserta',
            'terhitung dari 15 September 2026 hingga 18 November 2026.', 'Cynthia'] as $potongan) {
            $this->assertStringContainsString($potongan, $teks);
        }
    }

    public function test_bootcamp_tanpa_nomor_tetap_sertifikat_pencapaian_dan_perusahaan_opsional(): void
    {
        $certificate = $this->terbitkan($this->bootcamp(false));
        $teks = $this->teks($certificate);

        $this->assertNull($certificate->nomor_lengkap);
        $this->assertSame('SERTIFIKAT PENCAPAIAN', $certificate->data_cetak['judul_besar']);
        $this->assertStringContainsString('SERTIFIKAT PENCAPAIAN', $teks);
        $this->assertStringContainsString('Cantika', $teks);
        $this->assertStringNotContainsString('cekkodesertifikat', $teks);
    }

    public function test_qr_bootcamp_tanpa_nomor_ditolak_di_form_kegiatan(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.events.store'), [
            'jenis' => 'bootcamp', 'kode' => '15', 'judul' => 'Bootcamp', 'penerbit' => 'Bootcamp',
            'bernomor' => 0, 'pakai_qr' => 1, 'aktif' => 1,
        ])->assertSessionHasErrors('pakai_qr');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_layout_contoh_mengikuti_penomoran_kegiatan(): void
    {
        $this->actingAs($this->operator);

        foreach (['' => 'Bernomor', '?bernomor=0' => 'Akrom'] as $query => $berkas) {
            $respons = $this->get(route('layout.sample', 'bootcamp').$query)->assertOk();
            $this->assertStringContainsString($berkas, $respons->headers->get('Content-Disposition'));
        }
    }

    public function test_cek_teks_mengembalikan_baris_judul_seminar(): void
    {
        $event = Event::create([
            'kode' => '35', 'judul' => trim(str_repeat('Membangun Infrastruktur Server ', 4)), 'jenis' => 'seminar',
            'penerbit' => 'Xcodetraining', 'bernomor' => true, 'pakai_qr' => true, 'aktif' => true,
        ]);

        $baris = $this->actingAs($this->operator)->postJson(route('api.text-check'), [
            'jenis' => 'seminar', 'event_id' => $event->id, 'nama_peserta' => 'Rina Kartika', 'tanggal_terbit' => '2026-11-13',
        ])->assertOk()->assertJsonPath('muat', true)->json('judul');

        $this->assertCount(2, $baris);
        $this->assertSame($event->judul, implode(' ', $baris));
    }

    public function test_lupa_sandi_memberi_tahu_bila_email_belum_diatur(): void
    {
        config(['mail.default' => 'log']);
        $this->get('/lupa-sandi')->assertSee('belum diatur');

        config(['mail.default' => 'smtp']);
        $this->get('/lupa-sandi')->assertDontSee('belum diatur');
    }
}
