@use('App\Support\TeksHelper')

<dialog id="hasil-peraturan" class="modal-content" aria-labelledby="hasil-judul" aria-describedby="hasil-nama hasil-status">
    <div class="modal-header">
        <h2 id="hasil-judul" tabindex="-1" @unless(isset($errorPasal)) autofocus @endunless>
            <span class="hasil-sukses">{!! TeksHelper::ikon('check', 22) !!} Peraturan tersimpan</span>
            @if ($jumlahPasal === 0)
                <span class="hasil-edit">{!! TeksHelper::ikon('edit', 19) !!} Lengkapi pasal</span>
            @endif
        </h2>
        <button type="button" class="modal-close-btn" aria-label="Tutup hasil">
            {!! TeksHelper::ikon('close', 20) !!}
        </button>
    </div>

    <p id="hasil-nama">{{ $hasil->judul }}</p>
    <div id="hasil-ringkasan" @if (isset($errorPasal) && $jumlahPasal === 0) hidden @endif>
        <div id="hasil-status">
            {!! TeksHelper::ikon('find_in_page', 18) !!}
            @if ($jumlahPasal > 0)
                <p><strong>{{ $jumlahPasal }} pasal</strong> ditemukan dan siap dicari.</p>
            @elseif ($adaMateri ?? false)
                <p><strong>Materi pokok tersimpan.</strong> Peraturan ini bisa dicari lewat judul dan materi pokok.</p>
            @else
                <p>Peraturan ini bisa dicari berdasarkan judul. Teks per pasal dapat ditambahkan nanti.</p>
            @endif
        </div>
        <div class="form-actions">
            @if ($jumlahPasal > 0)
                <button type="button" class="btn" id="hasil-tambah">Tambah lagi</button>
            @else
                <button type="button" id="hasil-lengkapi" class="btn" aria-controls="hasil-form">
                    {!! TeksHelper::ikon('edit', 17) !!} Lengkapi pasal
                </button>
            @endif
            <a href="/pencarian?q={{ rawurlencode($hasil->judul) }}" class="btn btn-primary">
                {!! TeksHelper::ikon('search', 17) !!} Lihat di pencarian
            </a>
        </div>
    </div>
    @if ($jumlahPasal === 0)
        <form id="hasil-form" action="{{ route('peraturan.lengkapi-pasal', $hasil, false) }}" method="post" @unless(isset($errorPasal)) hidden @endunless>
            @csrf
            <div class="field">
                <label for="hasil-teks">Teks isi peraturan</label>
                <textarea id="hasil-teks" name="teks_pasal_manual" class="textarea textarea-mono" rows="7"
                    placeholder="Tempel seluruh halaman detail JDIH atau teks lengkap pasal."
                    @isset($errorPasal) aria-invalid="true" aria-describedby="hasil-error" autofocus @endisset
                    required>{{ $teksManual ?? '' }}</textarea>
                @isset($errorPasal)
                    <p role="alert" id="hasil-error">{{ $errorPasal }}</p>
                @endisset
            </div>
            <div class="form-actions">
                <button type="button" id="hasil-kembali" class="btn">Kembali</button>
                <button type="submit" class="btn btn-primary">Simpan pasal</button>
            </div>
        </form>
    @endif
</dialog>

<style>
    html:has(#hasil-peraturan[open]) { overflow: hidden; }
    #hasil-peraturan {
        position: fixed;
        margin: auto;
        width: min(500px, 100% - 2rem);
        max-height: calc(100dvh - 2rem);
        border: 1px solid var(--border);
        border-radius: 12px;
        box-shadow: 0 20px 60px rgba(11, 25, 44, 0.2);
        color: var(--text);
        font-family: var(--font);
        overflow-wrap: anywhere;
        overscroll-behavior: contain;
    }
    #hasil-peraturan::backdrop { background: rgba(11, 25, 44, 0.45); }
    #hasil-peraturan .modal-header { align-items: center; gap: 12px; }
    #hasil-judul .hasil-sukses, #hasil-peraturan:has(#hasil-ringkasan[hidden]) .hasil-edit {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .hasil-edit, #hasil-peraturan:has(#hasil-ringkasan[hidden]) .hasil-sukses { display: none; }
    #hasil-judul svg {
        flex: none;
        width: 36px;
        height: 36px;
        padding: 6px;
        border-radius: 50%;
    }
    .hasil-sukses svg { color: var(--ok); background: var(--ok-bg); border: 1px solid var(--ok-border); }
    .hasil-edit svg { color: var(--blue); background: var(--hover-fill); }
    #hasil-judul { flex: 1; font-size: 18px; line-height: 1.3; font-weight: 700; letter-spacing: -0.02em; }
    #hasil-judul:focus { outline: none; }
    #hasil-nama { font-weight: 600; line-height: 1.5; font-size: 16px; text-wrap: pretty; }
    #hasil-status { display: flex; gap: 8px; margin-top: 12px; }
    #hasil-status svg { flex: none; margin-top: 2px; color: var(--muted); }
    #hasil-status p { text-wrap: pretty; }
    #hasil-status strong { font-weight: 600; }
    #hasil-form { margin-top: 18px; }
    #hasil-error { color: var(--danger); }
    @media (max-width: 767px) {
        #hasil-judul { font-size: 16px; }
        #hasil-peraturan .modal-header { gap: 8px; }
        #hasil-peraturan .btn { min-height: 44px; }
        #hasil-teks { font-size: 16px; }
    }
    @media (max-height: 480px) and (min-width: 580px) {
        #hasil-peraturan { padding: 12px 18px; width: min(620px, 100% - 2rem); }
        #hasil-peraturan .modal-header { padding-bottom: 8px; margin-bottom: 8px; }
        #hasil-form { margin-top: 10px; }
        #hasil-teks { height: 25dvh; }
        #hasil-peraturan .form-actions { flex-direction: row; margin-top: 12px; padding-top: 12px; }
    }
</style>
<script>
    (() => {
        const dialog = document.getElementById('hasil-peraturan');
        const summary = document.getElementById('hasil-ringkasan');
        const form = document.getElementById('hasil-form');
        const edit = document.getElementById('hasil-lengkapi');

        function closeDialog() {
            if (dialog.close) dialog.close();
            else dialog.removeAttribute('open');
        }

        dialog.querySelector('.modal-close-btn').addEventListener('click', closeDialog);
        document.getElementById('hasil-tambah')?.addEventListener('click', () => {
            closeDialog();
            document.getElementById('url').focus();
        });

        if (form) {
            edit.addEventListener('click', () => {
                summary.hidden = true;
                form.hidden = false;
                document.getElementById('hasil-teks').focus();
            });
            document.getElementById('hasil-kembali').addEventListener('click', () => {
                form.hidden = true;
                summary.hidden = false;
                edit.focus();
            });
        }

        if (dialog.showModal) dialog.showModal();
        else dialog.setAttribute('open', '');
    })();
</script>
