@extends('layouts.app', ['title' => 'Tambah Peraturan', 'activeNav' => 'tambah-peraturan'])

@section('content')
    @php($v = $formValues ?? [])

    @if (!empty($error))
        <div class="alert alert-danger" role="alert">{{ $error }}</div>
    @endif

    <form class="panel" action="/tambah-peraturan" method="post">
        @csrf

        <div class="panel-head">
            <h3>Metadata Peraturan</h3>
        </div>

        <div class="panel-pad">
            <div class="field">
                <label for="url">URL Peraturan <span class="req">*</span></label>
                <input
                    type="url"
                    id="url"
                    name="url"
                    class="input"
                    value="{{ $v['url'] ?? '' }}"
                    placeholder="https://peraturan.bpk.go.id/Details/12345/..."
                    required
                >
            </div>

            <div class="grid grid-cols-2 gap-x-4 md:grid-cols-3">
                <div class="field col-span-2 md:col-span-1">
                    <label for="jenis_peraturan">Jenis Peraturan <span class="req">*</span></label>
                    <select id="jenis_peraturan" name="jenis_peraturan" class="select" data-pemilih="jenis peraturan" required>
                        @foreach (config('p3h.jenis') as $j)
                            <option value="{{ $j }}" @selected(($v['jenis_peraturan'] ?? '') === $j)>{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="nomor">Nomor <span class="req">*</span></label>
                    <input type="text" id="nomor" name="nomor" class="input" value="{{ $v['nomor'] ?? '' }}" placeholder="23" required>
                </div>
                <div class="field">
                    <label for="tahun">Tahun <span class="req">*</span></label>
                    <input
                        type="number"
                        id="tahun"
                        name="tahun"
                        class="input"
                        value="{{ !empty($v['tahun']) ? $v['tahun'] : now()->year }}"
                        min="1900"
                        max="{{ now()->year + 1 }}"
                        required
                    >
                </div>
            </div>

            <div class="field">
                <label for="judul">Judul Peraturan <span class="label-hint">(opsional)</span></label>
                <input
                    type="text"
                    id="judul"
                    name="judul"
                    class="input"
                    value="{{ $v['judul'] ?? '' }}"
                    placeholder="Diambil dari halaman sumber jika dikosongkan"
                >
            </div>

            <div class="grid gap-x-4 md:grid-cols-2">
                <div class="field">
                    <label for="wilayah">Wilayah <span class="req">*</span></label>
                    <select id="wilayah" name="wilayah" class="select" data-pemilih="wilayah" required>
                        @foreach (config('p3h.wilayah') as $w)
                            {{-- Jika belum ada pilihan sebelumnya, "Nasional" terpilih --}}
                            <option value="{{ $w }}" @selected(($v['wilayah'] ?? '') === $w || (empty($v['wilayah']) && $w === 'Nasional'))>{{ $w }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="sektor">Sektor <span class="req">*</span></label>
                    <select id="sektor" name="sektor" class="select" data-pemilih="sektor" required>
                        @foreach (config('p3h.sektor') as $s)
                            <option value="{{ $s }}" @selected(($v['sektor'] ?? '') === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Teks manual: dipakai jika halaman sumber (mis. PDF) tidak bisa diurai otomatis --}}
            <div class="field">
                <label for="teks_pasal_manual">Teks Isi Peraturan <span class="label-hint">(opsional)</span></label>
                <textarea
                    id="teks_pasal_manual"
                    name="teks_pasal_manual"
                    class="textarea textarea-mono"
                    rows="10"
                    placeholder="Tempel seluruh halaman detail JDIH (Ctrl+A, Ctrl+C, lalu Ctrl+V di sini) atau teks lengkap pasal."
                >{{ $v['teks_pasal_manual'] ?? '' }}</textarea>
            </div>

            <div class="form-actions">
                <a href="/pencarian" class="btn">Batal</a>
                <button type="submit" class="btn btn-primary">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                    </svg>
                    Tambahkan
                </button>
            </div>
        </div>
    </form>

    @include('peraturan.pemilih')
    @isset($hasil)
        @include('peraturan.hasil')
    @endisset
@endsection
