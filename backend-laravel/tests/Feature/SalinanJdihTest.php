<?php

namespace Tests\Feature;

use App\Models\Peraturan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SalinanJdihTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = [
        'url' => 'https://example.org/uu-35-2009',
        'jenis_peraturan' => 'UU',
        'nomor' => '35',
        'tahun' => 2009,
        'wilayah' => 'Nasional',
        'sektor' => 'Hukum Pidana',
    ];

    private const HALAMAN = <<<'JDIH'
Logo
Beranda
Subjek
Jenis
Tahun
Glosarium
Tematik
Perwakilan
svg
Undang-undang (UU) No. 35 Tahun 2009Narkotika
MATERI POKOK PERATURAN
1. KETENTUAN UMUM 2. DASAR, ASAS, DAN TUJUAN 3. RUANG LINGKUP 4. PENGADAAN
METADATA PERATURAN
Tipe Dokumen
Peraturan Perundang-undangan
Judul
Undang-undang (UU) Nomor 35 Tahun 2009 tentang Narkotika
T.E.U.
Indonesia, Pemerintah Pusat
Nomor
35
Tahun
2009
Status
Berlaku
UJI MATERI
Belum Tersedia
FILE-FILE PERATURAN
UU Nomor 35 Tahun 2009.pdf
STATUS PERATURAN
Dicabut sebagian dengan :
1. UU No. 1 Tahun 2023 tentang Kitab Undang-Undang Hukum Pidana Pasal 111 sampai dengan Pasal 126 Undang-Undang Nomor 35 Tahun 2009
Diubah dengan :
1. UU No. 6 Tahun 2023 tentang Penetapan Peraturan Pemerintah Pengganti Undang-Undang Nomor 2 Tahun 2022 tentang Cipta Kerja menjadi Undang-Undang
2. PERPU No. 2 Tahun 2022 tentang Cipta Kerja
3. UU No. 11 Tahun 2020 tentang Cipta Kerja
Mencabut :
1. UU No. 22 Tahun 1997 tentang Narkotika
TENTANG DATABASE PERATURAN
Database Peraturan BPK
KONTAK
SITEMAP
JDIH;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response('Challenge', 403)]);
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);
    }

    public function test_salinan_halaman_utuh_bisa_dicari_tanpa_unduhan_atau_pasal_bernomor(): void
    {
        $form = self::FORM + ['teks_pasal_manual' => str_replace("\n", "\r\n", self::HALAMAN)];
        $this->post('/tambah-peraturan', $form)->assertRedirect('/tambah-peraturan');
        $this->get('/tambah-peraturan')->assertOk()
            ->assertSee('Peraturan tersimpan')->assertSee('Materi pokok tersimpan')
            ->assertDontSee('id="hasil-error"', false);

        $peraturan = Peraturan::sole();
        $this->assertSame('Undang-undang Nomor 35 Tahun 2009 tentang Narkotika', $peraturan->judul);
        $materi = $peraturan->pasal()->sole();
        $this->assertSame('Materi Pokok', $materi->nomor_pasal);
        $this->assertSame('1. KETENTUAN UMUM 2. DASAR, ASAS, DAN TUJUAN 3. RUANG LINGKUP 4. PENGADAAN', $materi->teks_pasal);
        $relasi = $peraturan->status_detail_json;
        $this->assertCount(3, $relasi['diubah_dengan']);
        $this->assertCount(1, $relasi['dicabut_sebagian_dengan']);
        $this->assertSame('Pasal 111 sampai dengan Pasal 126 Undang-Undang Nomor 35 Tahun 2009', $relasi['dicabut_sebagian_dengan'][0]['keterangan']);
        $this->assertCount(1, $relasi['mencabut']);
        $this->assertArrayNotHasKey('keterangan', $relasi['mencabut'][0]);
        $this->get('/search-results?q=pengadaan')->assertOk()->assertSee('Narkotika')->assertDontSee('METADATA PERATURAN');
        Http::assertNothingSent();
    }

    public function test_salinan_di_dialog_dan_pengiriman_ulang_tidak_menggandakan_data_atau_menghapus_pasal(): void
    {
        $peraturan = Peraturan::create([
            'jenis_peraturan' => 'UU', 'nomor' => '35', 'tahun' => 2009, 'wilayah' => 'Nasional',
            'judul' => 'Undang-Undang Nomor 35 Tahun 2009', 'url_dokumen_asli' => self::FORM['url'],
        ]);
        $url = "/tambah-peraturan/{$peraturan->id}/pasal";
        $teks = str_replace('Pidana Pasal 111', "Pidana\nPasal 111", self::HALAMAN);
        $teks = str_replace('UU No. 22 Tahun 1997', '[UU No. 22 Tahun 1997](https://peraturan.bpk.go.id/Details/46016/uu-no-22-tahun-1997)', $teks);
        $this->post($url, ['teks_pasal_manual' => $teks])->assertRedirect('/tambah-peraturan');
        $this->get('/tambah-peraturan')->assertOk()->assertSee('Materi pokok tersimpan')->assertSee('Narkotika');
        $this->assertSame('https://peraturan.bpk.go.id/Details/46016/uu-no-22-tahun-1997', $peraturan->refresh()->status_detail_json['mencabut'][0]['url']);
        $this->assertStringStartsWith('Pasal 111 sampai dengan Pasal 126', $peraturan->status_detail_json['dicabut_sebagian_dengan'][0]['keterangan']);
        $this->post($url, ['teks_pasal_manual' => "Pasal 1\nKetentuan umum yang ditambahkan secara manual."])->assertRedirect('/tambah-peraturan');
        $this->post('/tambah-peraturan', self::FORM + ['teks_pasal_manual' => self::HALAMAN])->assertRedirect('/tambah-peraturan');
        $this->assertSame($peraturan->id, Peraturan::sole()->id);
        $this->assertCount(3, $peraturan->refresh()->status_detail_json['diubah_dengan']);
        $this->assertSame(['Materi Pokok', 'Pasal 1'], $peraturan->pasal()->orderBy('id')->pluck('nomor_pasal')->all());
        Http::assertNothingSent();
    }

    public function test_halaman_hanya_metadata_diterima_tanpa_menganggap_menu_sebagai_pasal(): void
    {
        $this->post('/tambah-peraturan', self::FORM + [
            'teks_pasal_manual' => "Logo\nBeranda\nMETADATA PERATURAN\nJudul\tPeraturan tentang Kesehatan\nStatus\nTidak Berlaku\nKONTAK\nSITEMAP",
        ])->assertRedirect('/tambah-peraturan');
        $this->get('/tambah-peraturan')->assertOk()->assertSee('Peraturan tersimpan')
            ->assertSee('Peraturan tentang Kesehatan')->assertDontSee('id="hasil-error"', false);
        $this->assertSame('dicabut', Peraturan::sole()->status);
        $this->assertDatabaseCount('pasal', 0);
        Http::assertNothingSent();
    }

    public function test_hasil_lama_menyembunyikan_metadata_dan_footer_tanpa_mengubah_data(): void
    {
        $peraturan = Peraturan::create([
            'jenis_peraturan' => 'UU', 'nomor' => '35', 'tahun' => 2009, 'wilayah' => 'Nasional',
            'judul' => 'Peraturan tentang Narkotika', 'url_dokumen_asli' => self::FORM['url'],
            'status_detail_json' => ['mencabut' => [[
                'judul' => 'UU No. 22 Tahun 1997', 'keterangan' => 'Pasal 111 TENTANG DATABASE PERATURAN KONTAK',
            ]]],
        ]);
        $teks = '17. KETENTUAN PENUTUP METADATA PERATURAN Tipe Dokumen Peraturan Perundang-undangan';
        $materi = $peraturan->pasal()->create(['nomor_pasal' => 'Materi Pokok', 'teks_pasal' => $teks]);

        $this->get('/pencarian?q=Narkotika')->assertOk()->assertSee('KETENTUAN PENUTUP')->assertDontSee('METADATA PERATURAN');
        $this->get("/pencarian/status-modal/{$peraturan->id}")->assertOk()->assertSee('Pasal 111')->assertDontSee('TENTANG DATABASE PERATURAN');
        $this->assertSame($teks, $materi->refresh()->teks_pasal);
    }
}
