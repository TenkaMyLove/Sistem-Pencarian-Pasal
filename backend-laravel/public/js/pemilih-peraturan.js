(function () {
  'use strict';

  const dialog = document.getElementById('pemilih-peraturan');
  if (!dialog || !dialog.showModal) return;

  const mobile = window.matchMedia('(max-width: 1023px), (pointer: coarse)');
  const title = document.getElementById('pemilih-judul');
  const search = dialog.querySelector('input');
  const list = document.getElementById('pemilih-daftar');
  const empty = document.getElementById('pemilih-kosong');
  const triggerTemplate = document.getElementById('pemilih-tombol').content.firstElementChild;
  const optionTemplate = document.getElementById('pemilih-opsi').content.firstElementChild;

  function openPicker(select) {
    const field = select.dataset.pemilih;
    title.textContent = 'Pilih ' + field;
    search.placeholder = 'Cari ' + field;
    search.setAttribute('aria-label', search.placeholder);
    search.value = '';
    empty.hidden = true;

    const rows = Array.from(select.options, function (option) {
      const row = optionTemplate.cloneNode(true);
      row.querySelector('span').textContent = option.label;
      row.setAttribute('aria-pressed', String(option.selected));
      row.addEventListener('click', function () {
        if (!option.selected) {
          select.value = option.value;
          select.dispatchEvent(new Event('input', { bubbles: true }));
          select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        dialog.close();
      });
      return row;
    });

    list.replaceChildren(...rows);
    dialog.showModal();
    fitViewport();
    rows[select.selectedIndex]?.scrollIntoView({ block: 'center' });
  }

  // Sisakan ruang untuk keyboard layar ketika pengguna mencari pilihan.
  function fitViewport() {
    const viewport = window.visualViewport;
    if (!dialog.open || !viewport) return;
    dialog.style.bottom = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) + 'px';
    dialog.querySelector('.pemilih-isi').style.maxHeight = viewport.height + 'px';
  }

  window.visualViewport?.addEventListener('resize', fitViewport);
  search.addEventListener('input', function () {
    const query = search.value.trim().toLowerCase();
    let matches = 0;
    for (const row of list.children) {
      row.hidden = !row.textContent.toLowerCase().includes(query);
      if (!row.hidden) matches++;
    }
    empty.hidden = matches > 0;
    list.scrollTop = 0;
  });

  dialog.querySelector('.modal-close-btn').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', function (event) {
    if (event.target === dialog) dialog.close();
  });

  const fields = Array.from(document.querySelectorAll('select[data-pemilih]'), function (select) {
    const label = select.labels[0];
    const button = triggerTemplate.cloneNode(true);
    const value = button.querySelector('span');
    button.id = select.id + '-tombol';
    label.id = select.id + '-label';
    value.id = select.id + '-nilai';
    button.setAttribute('aria-labelledby', label.id + ' ' + value.id);
    button.addEventListener('click', () => openPicker(select));
    select.addEventListener('change', () => { value.textContent = select.selectedOptions[0].label; });
    select.after(button);
    return { select, label, button, value };
  });

  // Pertahankan select asli untuk desktop, validasi, dan pengiriman formulir.
  function syncFields() {
    if (!mobile.matches && dialog.open) dialog.close();
    for (const { select, label, button, value } of fields) {
      select.hidden = mobile.matches;
      button.hidden = !mobile.matches;
      label.htmlFor = mobile.matches ? button.id : select.id;
      value.textContent = select.selectedOptions[0].label;
    }
  }

  mobile.addEventListener('change', syncFields);
  window.addEventListener('pageshow', syncFields);
  syncFields();
})();
