<?php

namespace Tests\Feature;

use App\Models\JadwalRapat;
use App\Models\Pasal;
use App\Models\Peraturan;
use App\Services\UrlCrawler;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengujian otomatis (Feature Test) untuk aplikasi P3H Kemenkum Kalsel.
 * Jalankan dengan: php artisan test
 * Catatan: pengujian ini memakai database sementara di memori (lihat phpunit.xml),
 * sehingga data asli di MySQL tidak pernah tersentuh.
 */
class ExampleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $perda = Peraturan::create([
            'jenis_peraturan' => 'Perda',
            'nomor' => '6',
            'tahun' => 2023,
            'judul' => 'Peraturan Daerah Provinsi Kalimantan Selatan Nomor 6 Tahun 2023 tentang Rencana Tata Ruang Wilayah',
            'status' => 'berlaku',
            'status_detail' => 'mencabut: 1 peraturan',
            'status_detail_json' => [
                'mencabut' => [[
                    'label' => 'Perda Prov. Kalimantan Selatan No. 9 Tahun 2015',
                    'judul' => 'Perda No. 9 Tahun 2015 tentang RTRW',
                    'url' => 'https://peraturan.bpk.go.id',
                ]],
            ],
            'wilayah' => 'Kalimantan Selatan',
            'sektor' => 'Tata Ruang',
            'url_dokumen_asli' => 'https://peraturan.bpk.go.id',
            'status_tautan' => 'normal',
        ]);

        Pasal::create([
            'peraturan_id' => $perda->id,
            'nomor_pasal' => 'Pasal 1',
            'nomor_ayat' => 'Ayat (1)',
            'teks_pasal' => 'Dalam Peraturan Daerah ini yang dimaksud dengan tata ruang adalah wujud struktur ruang.',
        ]);

        JadwalRapat::create([
            'jenis_rancangan' => 'Ranperda',
            'tentang' => 'Rencana Tata Ruang Wilayah',
            'tanggal' => '2026-11-15',
            'jam' => '09:00:00',
            'nama_kompilator' => 'Eryck, Kiki',
            'tim_pokja' => 'Pokja 1',
            'dibuat_oleh' => 'Pengelola',
        ]);
    }

    public function test_halaman_utama_mengarahkan_ke_pencarian(): void
    {
        $this->get('/')->assertRedirect('/pencarian');
    }

    public function test_tamu_bisa_membuka_pencarian_dan_status_modal(): void
    {
        $peraturan = Peraturan::first();

        $this->get('/pencarian')
            ->assertOk()
            ->assertSee('Pencarian Pasal Peraturan')
            ->assertDontSee('Rapat harmonisasi hari ini')
            ->assertDontSee('id="notif-agenda-chip"', false)
            ->assertDontSee('Hapus peraturan?')
            ->assertSee('Rencana Tata Ruang Wilayah');

        $this->get('/search-results?q=tata+ruang')
            ->assertOk()
            ->assertSee('<mark>tata</mark>', false);

        $this->get("/pencarian/status-modal/{$peraturan->id}")
            ->assertOk()
            ->assertSee('Detil Status Peraturan')
            ->assertSee('Perda No. 9 Tahun 2015 tentang RTRW');
    }

    public function test_hak_akses_peran_berfungsi(): void
    {
        // Tamu tidak boleh membuka jadwal, tambah peraturan, atau kelola akun
        $this->get('/jadwal')->assertRedirect('/pencarian');
        $this->get('/tambah-peraturan')->assertRedirect('/login');
        $this->get('/kelola-akun')->assertRedirect('/login');

        // Pengelola boleh membuka jadwal, tambah peraturan, dan kelola akun (reset kata sandi)
        $sesiPengelola = ['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']];
        $this->withSession($sesiPengelola)->get('/jadwal')->assertOk()->assertSee('Agenda Rapat Harmonisasi');
        $this->withSession($sesiPengelola)->get('/tambah-peraturan')->assertOk()
            ->assertSee('Metadata Peraturan')
            ->assertDontSee('Tambah Peraturan via Tautan')
            ->assertDontSee('Indeks peraturan dan pasal baru')
            ->assertDontSee('Ketentuan Pengisian')
            ->assertDontSee('id="hasil-peraturan"', false);
        $this->withSession($sesiPengelola)->get('/kelola-akun')->assertOk()->assertSee('Kelola Akun Pengguna');

        // Perancang boleh membuka jadwal, tetapi ditolak di tambah peraturan & kelola akun
        $sesiPerancang = ['user' => ['id' => 2, 'username' => 'Perancang', 'peran' => 'Perancang']];
        $this->withSession($sesiPerancang)->get('/jadwal')->assertOk()->assertSee('Agenda Rapat Harmonisasi');
        $this->withSession($sesiPerancang)->get('/tambah-peraturan')->assertStatus(403);
        $this->withSession($sesiPerancang)->get('/kelola-akun')->assertStatus(403);
    }

    public function test_pilihan_metadata_tetap_terpilih_saat_form_tambah_peraturan_belum_lengkap(): void
    {
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);

        $this->post('/tambah-peraturan', [
            'jenis_peraturan' => 'Perda',
            'wilayah' => 'Kabupaten Hulu Sungai Tengah',
            'sektor' => 'Sosial dan Kesejahteraan',
            'teks_pasal_manual' => 'Teks manual & catatan',
        ])->assertBadRequest()
            ->assertSee('URL peraturan wajib diisi.')
            ->assertSee('Teks manual & catatan')
            ->assertDontSee('id="hasil-peraturan"', false)
            ->assertSee('value="Perda" selected', false)
            ->assertSee('value="Kabupaten Hulu Sungai Tengah" selected', false)
            ->assertSee('value="Sosial dan Kesejahteraan" selected', false);
    }

    public function test_dialog_hasil_menampilkan_judul_dan_jumlah_pasal_sekali_setelah_disimpan(): void
    {
        Http::fake(['*' => Http::response('<html><body></body></html>')]);
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);
        $judul = 'Peraturan Uji & Tata Ruang <contoh>';

        $this->post('/tambah-peraturan', [
            'url' => 'https://example.org/peraturan/42',
            'jenis_peraturan' => 'UU', 'nomor' => '42', 'tahun' => 2025,
            'judul' => $judul,
            'teks_pasal_manual' => "Pasal 1\nKetentuan umum dalam peraturan daerah ini.\nPasal 2\nPemerintah daerah menyusun rencana tata ruang.",
        ])->assertRedirect('/tambah-peraturan');

        $this->get('/tambah-peraturan')->assertOk()
            ->assertSee('<dialog id="hasil-peraturan"', false)
            ->assertSee('Peraturan tersimpan')
            ->assertSee($judul)->assertDontSee('<contoh>', false)
            ->assertSee('2 pasal')
            ->assertSee('/pencarian?q='.rawurlencode($judul), false)
            ->assertSee('Tambah lagi')->assertDontSee('Lengkapi pasal');
        $this->get('/tambah-peraturan')->assertOk()->assertDontSee('Peraturan tersimpan');
        $this->assertSame(2, Peraturan::where('judul', $judul)->sole()->pasal()->count());
    }

    public function test_pengelola_melengkapi_pasal_dari_dialog_tanpa_menggandakan_peraturan_atau_menghapus_abstrak(): void
    {
        Http::fake(['*' => Http::response('<div class="card-body">MATERI POKOK PERATURAN Ringkasan mengenai pengelolaan lingkungan hidup daerah.</div>')]);
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);
        $this->post('/tambah-peraturan', [
            'url' => 'https://example.org/peraturan/45',
            'jenis_peraturan' => 'UU', 'nomor' => '45', 'tahun' => 2025,
            'judul' => 'Peraturan lingkungan hidup',
        ])->assertRedirect('/tambah-peraturan');
        $peraturan = Peraturan::where('nomor', '45')->sole();
        $url = "/tambah-peraturan/{$peraturan->id}/pasal";

        $this->get('/tambah-peraturan')->assertOk()
            ->assertSee('Isi pasal belum terbaca')->assertSee('Lengkapi pasal')
            ->assertSee($url, false);
        $this->post($url, ['teks_pasal_manual' => 'Teks tanpa nomor pasal'])
            ->assertUnprocessable()->assertSee('Teks tanpa nomor pasal')->assertSee('baris tersendiri');
        $this->post($url, ['teks_pasal_manual' => "Pasal 1\nWilayah pengelolaan meliputi seluruh kabupaten."])
            ->assertRedirect('/tambah-peraturan');
        $this->get('/tambah-peraturan')->assertOk()->assertSee('1 pasal')->assertDontSee('Lengkapi pasal');
        $this->post($url, ['teks_pasal_manual' => "Pasal 2\nPengiriman ulang tidak boleh mengganti pasal yang ada."])
            ->assertRedirect('/tambah-peraturan');

        $this->assertSame(1, Peraturan::where('nomor', '45')->count());
        $this->assertSame(['Materi Pokok', 'Pasal 1'], $peraturan->pasal()->orderBy('id')->pluck('nomor_pasal')->all());
    }

    public function test_hanya_pengelola_dapat_melengkapi_pasal(): void
    {
        $peraturan = Peraturan::firstOrFail();
        $peraturan->pasal()->delete();
        $url = "/tambah-peraturan/{$peraturan->id}/pasal";
        $data = ['teks_pasal_manual' => "Pasal 1\nWilayah pengelolaan meliputi seluruh kabupaten."];

        $this->post($url, $data)->assertRedirect('/login');
        $this->withSession(['user' => ['id' => 2, 'username' => 'Perancang', 'peran' => 'Perancang']])
            ->post($url, $data)->assertForbidden();
        $this->assertFalse($peraturan->pasal()->exists());
    }

    public function test_teks_manual_yang_belum_terbaca_bisa_diperbaiki_tanpa_mengisi_ulang_metadata(): void
    {
        Http::fake(['*' => Http::response('Halaman tanpa teks pasal')]);
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);
        $teks = 'Teks tanpa format </textarea><contoh>';
        $response = $this->post('/tambah-peraturan', [
            'url' => 'https://example.org/peraturan/46',
            'jenis_peraturan' => 'UU', 'nomor' => '46', 'tahun' => 2025,
            'judul' => 'Peraturan baru', 'teks_pasal_manual' => $teks,
        ]);

        $peraturan = Peraturan::where('nomor', '46')->sole();
        $response->assertUnprocessable()
            ->assertSee('baris tersendiri')
            ->assertSee($teks)->assertDontSee($teks, false)
            ->assertSee("/tambah-peraturan/{$peraturan->id}/pasal", false);
        $this->assertFalse($peraturan->pasal()->exists());
    }

    public function test_kegagalan_penyimpanan_mempertahankan_form_tanpa_menampilkan_pesan_database(): void
    {
        $this->mock(UrlCrawler::class)->shouldReceive('crawl')->once()
            ->andReturn(['ok' => false, 'error' => 'SQLSTATE detail internal']);
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);

        $this->post('/tambah-peraturan', [
            'url' => 'https://example.org/peraturan/47',
            'jenis_peraturan' => 'UU', 'nomor' => '47', 'tahun' => 2025,
            'teks_pasal_manual' => 'Simpan teks ini jika gagal.',
        ])->assertStatus(500)
            ->assertSee('Peraturan belum tersimpan')
            ->assertSee('https://example.org/peraturan/47')
            ->assertSee('Simpan teks ini jika gagal.')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('id="hasil-peraturan"', false);
    }

    public function test_pengelola_mengonfirmasi_penghapusan_peraturan_beserta_pasalnya(): void
    {
        $peraturan = Peraturan::firstOrFail();
        $pasal = $peraturan->pasal()->firstOrFail();
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);

        $this->get('/pencarian')->assertOk()
            ->assertSee('Hapus peraturan?')
            ->assertSee('seluruh pasalnya akan dihapus')
            ->assertSee('Hapus pasal?')
            ->assertDontSee('hx-confirm=', false);
        $this->get('/search-results?q=ruang')->assertOk()
            ->assertSee('Hapus Peraturan')
            ->assertSee('Hapus Pasal')
            ->assertDontSee('hx-confirm=', false);
        $this->assertModelExists($peraturan);
        $this->assertModelExists($pasal);

        $this->post("/pencarian/hapus-peraturan/{$peraturan->id}")
            ->assertOk()->assertHeader('HX-Trigger', 'refreshResults');
        $this->assertModelMissing($peraturan);
        $this->assertModelMissing($pasal);
    }

    public function test_hapus_pasal_tetap_menyimpan_peraturan(): void
    {
        $pasal = Pasal::firstOrFail();
        $peraturan = $pasal->peraturan;
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);

        $this->post("/pencarian/hapus-pasal/{$pasal->id}")
            ->assertOk()->assertHeader('HX-Trigger', 'refreshResults');
        $this->assertModelMissing($pasal);
        $this->assertModelExists($peraturan);
        $this->get('/search-results')->assertOk()
            ->assertSee('Hapus Peraturan')->assertDontSee('Hapus Pasal');
    }

    public function test_agenda_lonceng_mengikuti_pergantian_hari_wita_sebelum_jam_kerja(): void
    {
        $url = '/jadwal/notifikasi-hari-ini';
        $this->getJson($url)->assertRedirect('/pencarian');
        $this->withSession(['user' => ['id' => 2, 'username' => 'Perancang', 'peran' => 'Perancang']]);
        $this->get('/pencarian')->assertOk()
            ->assertSee('Rapat harmonisasi hari ini')
            ->assertSee('id="notif-agenda-chip"', false)
            ->assertDontSee('jadwal-notif-banner', false);

        $this->travelTo('2026-11-14 15:59:00 UTC');
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');

        $this->travelTo('2026-11-14 16:00:00 UTC');
        $this->getJson($url)->assertOk()
            ->assertJsonPath('tanggal', '2026-11-15')
            ->assertJsonPath('jam_server', '00:00:00')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tentang', 'Rencana Tata Ruang Wilayah');

        $this->travelTo('2026-11-15 16:00:00 UTC');
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_konfirmasi_hapus_jadwal_memperbarui_agenda_hari_ini(): void
    {
        $this->travelTo('2026-11-15 08:30:00 Asia/Makassar');
        $rapat = JadwalRapat::firstOrFail();
        $this->withSession(['user' => ['id' => 1, 'username' => 'Pengelola', 'peran' => 'Pengelola']]);

        $this->get('/jadwal')->assertOk()
            ->assertSee('Hapus jadwal rapat?')
            ->assertSee('Batal')
            ->assertSee('Hapus jadwal')
            ->assertDontSee('hx-confirm=', false);
        $this->assertModelExists($rapat);

        $this->post("/jadwal/{$rapat->id}/delete")->assertOk()->assertDontSee($rapat->tentang);
        $this->assertModelMissing($rapat);
        $this->getJson('/jadwal/notifikasi-hari-ini')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_endpoint_api_utama_merespon_json_sesuai_kontrak(): void
    {
        $this->travelTo('2026-11-15 08:30:00 Asia/Makassar');

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'ok');

        $this->postJson('/api/auth/login', ['username' => 'Pengelola', 'kata_sandi' => 'pengelola123'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.peran', 'Pengelola');

        $this->getJson('/api/search?q=ruang')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.totalCount', 1);

        $this->getJson('/api/jadwal')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');
    }

    public function test_crawler_melengkapi_status_relasi_dari_db_lokal_saat_akses_bpk_diblokir_cloud(): void
    {
        Http::fake(['*' => Http::response('Forbidden', 403)]);

        Peraturan::create([
            'jenis_peraturan' => 'UU',
            'nomor' => '23',
            'tahun' => 2014,
            'judul' => 'Undang-Undang Nomor 23 Tahun 2014 tentang Pemerintahan Daerah',
            'status' => 'berlaku',
            'status_detail' => 'mencabut: 3 peraturan',
            'status_detail_json' => [
                'mencabut' => [
                    [
                        'url' => 'https://peraturan.bpk.go.id/Details/39043/uu-no-12-tahun-2008',
                        'judul' => 'UU No. 12 Tahun 2008 tentang Perubahan Kedua atas Undang-Undang Nomor 32 Tahun 2004 tentang Pemerintahan Daerah',
                        'label' => 'UU No. 12 Tahun 2008',
                    ],
                    [
                        'url' => 'https://peraturan.bpk.go.id/Details/40250/uu-no-8-tahun-2005',
                        'judul' => 'UU No. 8 Tahun 2005 tentang Penetapan Peraturan Pemerintah Pengganti Undang-Undang Nomor 3 Tahun 2005 tentang Perubahan atas Undang-Undang Nomor 32 Tahun 2004 tentang Pemerintahan Daerah Menjadi Undang-Undang',
                        'label' => 'UU No. 8 Tahun 2005',
                    ],
                    [
                        'url' => 'https://peraturan.bpk.go.id/Details/40768/uu-no-32-tahun-2004',
                        'judul' => 'UU No. 32 Tahun 2004 tentang Pemerintahan Daerah',
                        'label' => 'UU No. 32 Tahun 2004',
                    ],
                ],
            ],
            'wilayah' => 'Nasional',
            'sektor' => 'Otonomi Daerah',
            'url_dokumen_asli' => 'https://peraturan.bpk.go.id/Details/38685/uu-no-23-tahun-2014',
            'status_tautan' => 'normal',
        ]);

        Peraturan::create([
            'jenis_peraturan' => 'UU',
            'nomor' => '6',
            'tahun' => 2014,
            'judul' => 'Undang-Undang Nomor 6 Tahun 2014 tentang Desa',
            'status' => 'berlaku',
            'status_detail' => 'mencabut sebagian: 1 peraturan',
            'status_detail_json' => [
                'mencabut_sebagian' => [[
                    'url' => 'https://peraturan.bpk.go.id/Details/40768/uu-no-32-tahun-2004',
                    'judul' => 'UU No. 32 Tahun 2004 tentang Pemerintahan Daerah',
                    'label' => 'UU No. 32 Tahun 2004',
                    'keterangan' => 'Pasal 200 sampai dengan Pasal 216 Undang-Undang Nomor 32 Tahun 2004 tentang Pemerintahan Daerah dicabut.',
                ]],
            ],
            'wilayah' => 'Nasional',
            'sektor' => 'Otonomi Daerah',
            'url_dokumen_asli' => 'https://peraturan.bpk.go.id/Details/38582/uu-no-6-tahun-2014',
            'status_tautan' => 'normal',
        ]);

        $hasil = app(UrlCrawler::class)->crawl([
            'url' => 'https://peraturan.bpk.go.id/Details/40768/uu-no-32-tahun-2004',
            'jenis_peraturan' => 'UU',
            'nomor' => '32',
            'tahun' => 2004,
            'judul' => '',
            'wilayah' => 'Nasional',
            'sektor' => 'Otonomi Daerah',
        ]);

        $this->assertTrue($hasil['ok']);
        $uu32 = Peraturan::findOrFail($hasil['peraturan_id']);
        $this->assertSame('Undang-Undang Nomor 32 Tahun 2004 tentang Pemerintahan Daerah', $uu32->judul);
        $this->assertSame('dicabut', $uu32->status);
        $this->assertNotEmpty($uu32->status_detail_json['dicabut_dengan'] ?? []);
        $this->assertNotEmpty($uu32->status_detail_json['dicabut_sebagian_dengan'] ?? []);
        $this->assertCount(2, $uu32->status_detail_json['diubah_dengan'] ?? []);
        $this->assertNotEmpty($uu32->status_detail_json['mencabut'] ?? []);
    }
}
