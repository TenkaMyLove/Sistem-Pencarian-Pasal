<button
    type="button"
    class="btn-icon"
    style="color: var(--danger);"
    aria-haspopup="dialog"
    aria-controls="jadwal-hapus"
    data-objek="{{ $item->jenis_rancangan }} — {{ $item->tentang }}"
    data-keterangan="{{ $item->tanggal->locale('id')->translatedFormat('l, j F Y') }} · {{ $item->jamTampil() }} WITA"
    hx-post="/jadwal/{{ $item->id }}/delete"
    hx-trigger="konfirmasiHapus"
    hx-target="#jadwal-table-container"
    hx-disabled-elt="this"
    title="Hapus Jadwal"
    aria-label="Hapus Jadwal"
>
    {!! \App\Support\TeksHelper::ikon('trash') !!}
</button>
