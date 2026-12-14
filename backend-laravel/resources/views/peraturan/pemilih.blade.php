@use('App\Support\TeksHelper')

{{-- Satu panel untuk ketiga kolom. Nilai formulir tetap berasal dari select. --}}
<template id="pemilih-tombol">
    <button type="button" class="select pemilih-tombol" aria-haspopup="dialog" aria-controls="pemilih-peraturan">
        <span></span>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
            <path d="m6 9 6 6 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </button>
</template>
<template id="pemilih-opsi">
    <button type="button" class="pemilih-opsi">
        <span></span>
        {!! TeksHelper::ikon('check', 20) !!}
    </button>
</template>

<dialog id="pemilih-peraturan" aria-labelledby="pemilih-judul">
    <div class="pemilih-isi">
        <div class="pemilih-kepala">
            <h3 id="pemilih-judul"></h3>
            <button type="button" class="modal-close-btn" aria-label="Tutup pilihan" autofocus>
                {!! TeksHelper::ikon('close', 20) !!}
            </button>
        </div>
        <div class="search-field">
            {!! TeksHelper::ikon('search', 18) !!}
            <input type="search" class="input" autocomplete="off" spellcheck="false" aria-controls="pemilih-daftar">
        </div>
        <div id="pemilih-daftar" role="group" aria-labelledby="pemilih-judul"></div>
        <p id="pemilih-kosong" role="status" hidden>Tidak ada pilihan yang cocok.</p>
    </div>
</dialog>

<style>
    .pemilih-tombol:not([hidden]), .pemilih-opsi:not([hidden]), .pemilih-kepala {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        text-align: left;
    }
    .pemilih-tombol {
        min-height: 46px;
        height: auto;
        padding-block: 10px;
    }
    .pemilih-tombol svg, .pemilih-opsi svg { flex-shrink: 0; }
    .pemilih-tombol svg { color: var(--muted); }
    html:has(#pemilih-peraturan[open]) { overflow: hidden; }
    #pemilih-peraturan {
        position: fixed;
        inset: auto 0 0;
        margin: 0 auto;
        width: 100%;
        max-width: 540px;
        max-height: none;
        padding: 0;
        border: 0;
        border-radius: 18px 18px 0 0;
        font-family: var(--font);
        color: var(--text);
        background: var(--surface);
    }
    #pemilih-peraturan::backdrop { background: rgba(11, 25, 44, 0.45); }
    .pemilih-isi {
        display: flex;
        flex-direction: column;
        height: min(76dvh, 620px);
        padding: 8px 0 env(safe-area-inset-bottom, 0px);
    }
    .pemilih-kepala { padding: 0 10px 6px 18px; }
    .pemilih-kepala h3 { font-size: 17px; font-weight: 700; color: var(--navy); }
    .pemilih-kepala .modal-close-btn { width: 44px; height: 44px; }
    .pemilih-isi .search-field { flex: none; margin: 0 16px 14px; }
    .pemilih-isi .search-field svg { top: 13px; }
    .pemilih-isi .input { height: 44px; font-size: 16px; border-radius: var(--radius-lg); }
    .pemilih-isi .input::placeholder { color: var(--muted); }
    #pemilih-daftar {
        overflow-y: auto;
        overscroll-behavior: contain;
        border-top: 1px solid var(--border);
    }
    .pemilih-opsi {
        width: 100%;
        min-height: 50px;
        padding: 12px 18px;
        font-size: 15px;
        line-height: 1.45;
        border-bottom: 1px solid var(--border);
    }
    .pemilih-opsi:focus-visible { outline-offset: -3px; }
    .pemilih-opsi:active { background: var(--hover-fill); }
    .pemilih-opsi[aria-pressed="true"] {
        background: #eff6ff;
        color: var(--blue);
        font-weight: 600;
    }
    .pemilih-opsi[aria-pressed="false"] svg { visibility: hidden; }
    #pemilih-kosong { color: var(--muted); text-align: center; padding: 24px 16px; }
</style>
<script src="/js/pemilih-peraturan.js?v=1" defer></script>
