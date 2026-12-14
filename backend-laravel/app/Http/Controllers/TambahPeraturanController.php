<?php

namespace App\Http\Controllers;

use App\Models\Peraturan;
use App\Services\UrlCrawler;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Tambah Peraturan via URL (Khusus Pengelola). */
class TambahPeraturanController extends Controller
{
    public function __construct(private UrlCrawler $crawler) {}

    /** GET /tambah-peraturan */
    public function form(Request $request): View
    {
        $id = $request->session()->pull('peraturan_tersimpan');

        return view('peraturan.tambah', $id ? $this->hasil(Peraturan::find($id)) : []);
    }

    private function hasil(?Peraturan $peraturan): array
    {
        return [
            'hasil' => $peraturan,
            'jumlahPasal' => $peraturan?->pasalBernomor()->count() ?? 0,
            'formValues' => $peraturan?->only(['jenis_peraturan', 'tahun', 'wilayah', 'sektor']) ?? [],
        ];
    }

    /** POST /tambah-peraturan */
    public function simpan(Request $request): RedirectResponse|Response
    {
        // Beri waktu cukup saat mengunduh & mengekstrak PDF peraturan dari portal JDIH/BPK
        @set_time_limit(90);

        $url = trim((string) $request->input('url'));
        $jenis = trim((string) $request->input('jenis_peraturan'));
        $nomor = trim((string) $request->input('nomor'));
        $tahun = (int) $request->input('tahun');
        $judul = trim((string) $request->input('judul'));
        $wilayah = trim((string) $request->input('wilayah', 'Nasional')) ?: 'Nasional';
        $sektor = trim((string) $request->input('sektor', 'Lainnya')) ?: 'Lainnya';
        $teksManual = trim((string) $request->input('teks_pasal_manual'));

        // Isian yang dikembalikan ke form bila ada masalah
        $formValues = [
            'url' => $url, 'jenis_peraturan' => $jenis, 'nomor' => $nomor, 'tahun' => (string) $tahun,
            'judul' => $judul, 'wilayah' => $wilayah, 'sektor' => $sektor, 'teks_pasal_manual' => $teksManual,
        ];

        if ($url === '') {
            return response()->view('peraturan.tambah', ['formValues' => $formValues, 'error' => 'URL peraturan wajib diisi.'], 400);
        }

        if ($jenis === '' || $nomor === '' || $tahun < 1900) {
            return response()->view('peraturan.tambah', ['formValues' => $formValues, 'error' => 'Jenis peraturan, nomor, dan tahun wajib diisi dengan benar.'], 400);
        }

        try {
            $result = $this->crawler->crawl([
                'url' => $url,
                'jenis_peraturan' => $jenis,
                'nomor' => $nomor,
                'tahun' => $tahun,
                'judul' => $judul,
                'wilayah' => $wilayah,
                'sektor' => $sektor,
                'teks_manual' => $teksManual,
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        if (empty($result['ok'])) {
            return response()->view('peraturan.tambah', [
                'formValues' => $formValues,
                'error' => 'Peraturan belum tersimpan. Periksa tautan dan coba lagi.',
            ], 500);
        }

        if ($teksManual !== '' && ! collect($result['parsedPasal'])->contains('nomor_pasal', '!=', 'Materi Pokok')) {
            return $this->teksBelumTerbaca(Peraturan::findOrFail($result['peraturan_id']), $teksManual);
        }

        // Hanya simpan ID sekali pakai. Teks peraturan bisa melebihi kapasitas cookie sesi.
        return redirect('/tambah-peraturan', 303)->with('peraturan_tersimpan', $result['peraturan_id']);
    }

    /** Lengkapi peraturan yang tersimpan tanpa pasal, tanpa mengunduh ulang sumber. */
    public function lengkapiPasal(Request $request, Peraturan $peraturan): RedirectResponse|Response
    {
        $teks = trim((string) $request->input('teks_pasal_manual'));
        $pasal = $this->crawler->ekstrakPasalDariTeks($teks);

        if ($pasal === []) {
            return $this->teksBelumTerbaca($peraturan, $teks);
        }

        try {
            DB::transaction(function () use ($peraturan, $pasal): void {
                $terkunci = Peraturan::lockForUpdate()->findOrFail($peraturan->id);
                if (! $terkunci->pasalBernomor()->exists()) {
                    $terkunci->pasal()->createMany($pasal);
                }
            });
        } catch (QueryException $e) {
            report($e);

            return response()->view('peraturan.tambah', [
                'hasil' => $peraturan,
                'jumlahPasal' => 0,
                'teksManual' => $teks,
                'errorPasal' => 'Teks pasal belum tersimpan. Coba simpan lagi.',
            ], 500);
        }

        return redirect('/tambah-peraturan', 303)->with('peraturan_tersimpan', $peraturan->id);
    }

    private function teksBelumTerbaca(Peraturan $peraturan, string $teks): Response
    {
        return response()->view('peraturan.tambah', $this->hasil($peraturan) + [
            'teksManual' => $teks,
            'errorPasal' => 'Pasal belum terbaca. Tulis “Pasal 1” pada baris tersendiri, lalu isi pasalnya di baris berikutnya.',
        ], 422);
    }
}
