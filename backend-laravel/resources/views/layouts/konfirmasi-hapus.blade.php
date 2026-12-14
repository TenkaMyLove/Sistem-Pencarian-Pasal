@use('App\Support\TeksHelper')

<dialog id="{{ $id }}" class="modal-content konfirmasi-hapus" aria-labelledby="{{ $id }}-judul" aria-describedby="{{ $id }}-detail">
    <form method="dialog">
        <div class="modal-header">
            <h3 id="{{ $id }}-judul">{{ $judul }}</h3>
            <button type="submit" value="batal" class="modal-close-btn" aria-label="Tutup">
                {!! TeksHelper::ikon('close', 18) !!}
            </button>
        </div>
        <div id="{{ $id }}-detail">
            <p class="cell-strong" data-objek></p>
            <p class="cell-mute" data-keterangan></p>
            <p class="mt-3">{{ $peringatan }}</p>
        </div>
        <div class="form-actions">
            <button type="submit" value="batal" class="btn" autofocus>Batal</button>
            <button type="submit" value="hapus" class="btn btn-danger">
                {!! TeksHelper::ikon('trash') !!}
                {{ $aksi }}
            </button>
        </div>
    </form>
</dialog>

@once
    <style>
        dialog.konfirmasi-hapus {
            position: fixed;
            margin: auto;
            width: min(440px, 100% - 2rem);
            font-family: var(--font);
            color: var(--text);
            overflow-wrap: anywhere;
        }
        .konfirmasi-hapus::backdrop { background: rgba(11, 25, 44, 0.45); }
        .konfirmasi-hapus .modal-header { align-items: center; }
    </style>
    <script>
        // Tombol bisa diganti HTMX saat pencarian, pergantian halaman, atau perubahan jadwal.
        document.addEventListener('click', function (event) {
            const button = event.target.closest('button[hx-trigger="konfirmasiHapus"]');
            if (!button || button.disabled) return;

            const dialog = document.getElementById(button.getAttribute('aria-controls'));
            dialog.querySelector('[data-objek]').textContent = button.dataset.objek;
            dialog.querySelector('[data-keterangan]').textContent = button.dataset.keterangan;
            dialog.returnValue = '';
            dialog.addEventListener('close', function () {
                if (dialog.returnValue === 'hapus' && button.isConnected) {
                    htmx.trigger(button, 'konfirmasiHapus');
                }
            }, { once: true });
            dialog.showModal();
        });
    </script>
@endonce
