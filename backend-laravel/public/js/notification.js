/**
 * P3H Kalsel — Notifikasi Jadwal Rapat Harmonisasi (web / PWA).
 *
 * 1. Web Push (utama): perangkat yang mengaktifkan notifikasi (tombol lonceng di header)
 *    didaftarkan ke server. Server mengirim notifikasi mulai 08:00 WITA walau browser/PWA
 *    sedang tertutup (lihat app/Services/JadwalPushService.php & public/sw.js).
 * 2. Chip di header menampilkan jumlah rapat hari ini (WITA). Klik untuk membuka agenda.
 * 3. Cadangan: bila Web Push tidak tersedia, notifikasi browser ditampilkan selama halaman terbuka.
 *
 * Ketika tanggal berganti, rapat kemarin hilang dari agenda dan notifikasinya ditutup otomatis.
 * Notifikasi aktif mulai pukul 08:00 WITA (jam server, bukan jam perangkat).
 */
(function () {
  'use strict';

  var ENDPOINT = '/jadwal/notifikasi-hari-ini';
  var POLL_INTERVAL_MS = 60 * 1000;
  var WORK_START = '08:00:00';
  var MUTED_KEY = 'jadwal_notif_muted';
  var TAG_PREFIX = 'jadwal-';

  var chip, toggleBtn, panel, switchBtn, permissionHelp;
  var vapidKey = '';
  var pushActive = false;
  var subscribing = null;
  var muted = false;
  var permissionRequest = null;
  var lastPermission;
  var lastCheck = 0;
  var lastAgenda = '';

  // ── Util ──

  function formatJam(jam) {
    var m = String(jam || '').match(/(\d{1,2})[:.](\d{2})/);
    return m ? (m[1].length === 1 ? '0' + m[1] : m[1]) + ':' + m[2] : String(jam || '');
  }

  function deskripsi(item) {
    return formatJam(item.jam) + ' WITA — ' + (item.jenis_rancangan || '') + ': ' + (item.tentang || '');
  }

  function csrfToken() {
    var el = document.querySelector('meta[name="csrf-token"]');
    return el ? el.content : '';
  }

  async function postJson(url, data) {
    var resp = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
      body: JSON.stringify(data),
    });
    if (resp.redirected || !resp.ok || !(await resp.json()).success) throw new Error();
  }

  function withTimeout(promise, ms) {
    return Promise.race([promise, new Promise(function (_, reject) {
      setTimeout(function () { reject(new Error('timeout')); }, ms);
    })]);
  }

  function notificationsSupported() {
    return typeof Notification !== 'undefined';
  }

  function pushSupported() {
    return !!vapidKey && notificationsSupported() && 'serviceWorker' in navigator && 'PushManager' in window;
  }

  function isIos() {
    return /iPad|iPhone|iPod/.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  }

  function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  }

  function urlBase64ToUint8Array(base64) {
    var padding = '='.repeat((4 - (base64.length % 4)) % 4);
    var raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }

  function swRegistration() {
    if (!('serviceWorker' in navigator)) return Promise.resolve(null);
    return navigator.serviceWorker.getRegistration().then(function (reg) {
      return reg && reg.active ? reg : null;
    }).catch(function () { return null; });
  }

  // ── Web Push ──

  function saveSubscription(sub) {
    var json = sub.toJSON();
    var encodings = (window.PushManager && PushManager.supportedContentEncodings) || ['aesgcm'];
    json.contentEncoding = encodings.indexOf('aes128gcm') !== -1 ? 'aes128gcm' : 'aesgcm';
    return postJson('/notifikasi/langganan', json);
  }

  async function subscribePush() {
    var reg = await withTimeout(navigator.serviceWorker.ready, 10000);
    var sub = await reg.pushManager.getSubscription();
    if (!sub) {
      sub = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(vapidKey),
      });
    }
    await saveSubscription(sub);
    pushActive = true;
  }

  // Bila pendaftaran gagal, pengingat lokal tetap berjalan selama halaman terbuka.
  function syncPush(retry) {
    if (!pushSupported() || !isEnabled()) return Promise.resolve();
    if (subscribing) return subscribing;
    pushActive = false;
    subscribing = subscribePush().catch(async function () {
      if (!retry) return;
      await new Promise(function (resolve) { setTimeout(resolve, 1500); });
      if (isEnabled()) await subscribePush();
    }).catch(function () {}).finally(function () {
      subscribing = null;
      updateUi();
      if (!pushActive && isEnabled()) check();
    });
    return subscribing;
  }

  /** Hapus langganan perangkat ini (server + browser). */
  function unsubscribePush() {
    return Promise.resolve(subscribing).catch(function () {}).then(swRegistration).then(function (reg) {
      if (!reg || !reg.pushManager) return null;
      return reg.pushManager.getSubscription();
    }).then(function (sub) {
      pushActive = false;
      if (!sub) return;
      return postJson('/notifikasi/berhenti', { endpoint: sub.endpoint })
        .catch(function () {})
        .then(function () { return sub.unsubscribe(); });
    });
  }

  // ── Panel lonceng dan izin notifikasi ──

  function permission() {
    if (!notificationsSupported() || (isIos() && !isStandalone())) return 'unsupported';
    return Notification.permission;
  }

  function isEnabled() {
    return !muted && permission() === 'granted';
  }

  function setMuted(value) {
    muted = value;
    try {
      if (value) localStorage.setItem(MUTED_KEY, '1');
      else localStorage.removeItem(MUTED_KEY);
    } catch (_) {}
  }

  function updateUi() {
    var status = permission();
    var enabled = isEnabled();
    var needsHelp = status === 'denied' || (status === 'default' && permissionRequest !== null);
    toggleBtn.dataset.state = status === 'unsupported' ? 'agenda' : enabled ? 'aktif' : 'mati';
    switchBtn.hidden = status === 'unsupported';

    if (!needsHelp) permissionHelp.hidden = true;
    switchBtn.removeAttribute('aria-controls');
    switchBtn.removeAttribute('aria-expanded');
    switchBtn.removeAttribute('role');
    switchBtn.removeAttribute('aria-checked');
    if (needsHelp) {
      switchBtn.dataset.action = 'help';
      switchBtn.textContent = 'Cara mengizinkan notifikasi';
      switchBtn.setAttribute('aria-controls', permissionHelp.id);
      switchBtn.setAttribute('aria-expanded', String(!permissionHelp.hidden));
    } else if (status === 'granted') {
      switchBtn.dataset.action = 'toggle';
      switchBtn.setAttribute('role', 'switch');
      switchBtn.setAttribute('aria-checked', String(enabled));
      switchBtn.textContent = enabled && !pushActive && !subscribing
        ? 'Notifikasi saat halaman terbuka' : 'Notifikasi perangkat';
    } else {
      switchBtn.dataset.action = 'enable';
      switchBtn.textContent = 'Nyalakan notifikasi';
    }
  }

  function startNotifications(retry) {
    syncPush(retry);
    if (!pushSupported()) check();
  }

  // Browser dapat mengubah izin situs sebelum requestPermission selesai.
  function refreshPermission() {
    var status = permission();
    if (status === lastPermission) return;
    var requested = permissionRequest !== null;
    permissionRequest = null;
    lastPermission = status;
    if (status === 'granted') {
      if (requested) setMuted(false);
      if (!muted) startNotifications(requested);
    } else {
      pushActive = false;
    }
    updateUi();
  }

  async function enable() {
    if (permission() === 'granted') {
      setMuted(false);
      startNotifications(true);
      updateUi();
      return;
    }
    if (permissionRequest || permission() !== 'default') return;
    var request;
    try {
      // Panggil langsung dari klik tombol, sebelum menunggu permintaan lain.
      request = Notification.requestPermission();
      permissionRequest = request;
      updateUi();
      await request;
    } catch (_) {
      // Izin dapat ditutup atau ditolak tanpa memengaruhi agenda.
    } finally {
      if (permissionRequest === request) {
        refreshPermission();
        permissionRequest = null;
        updateUi();
      }
    }
  }

  function setPanelOpen(open) {
    panel.hidden = !open;
    if (!open) permissionHelp.hidden = true;
    toggleBtn.setAttribute('aria-expanded', String(open));
  }

  function initPanel() {
    try { muted = localStorage.getItem(MUTED_KEY) === '1'; } catch (_) {}
    lastPermission = permission();
    if (navigator.permissions && lastPermission !== 'unsupported') {
      navigator.permissions.query({ name: 'notifications' }).then(function (status) {
        status.onchange = refreshPermission;
      }).catch(function () {});
    }
    window.addEventListener('focus', refreshPermission);
    window.addEventListener('storage', function (event) {
      if (event.key !== MUTED_KEY) return;
      muted = event.newValue === '1';
      if (!muted) syncPush();
      updateUi();
    });
    toggleBtn.addEventListener('click', function () {
      setPanelOpen(panel.hidden);
      if (panel.hidden) return;
      refreshPermission();
      updateUi();
      check();
    });

    switchBtn.addEventListener('click', async function () {
      if (switchBtn.dataset.action === 'help') {
        permissionHelp.hidden = !permissionHelp.hidden;
        switchBtn.setAttribute('aria-expanded', String(!permissionHelp.hidden));
        return;
      }
      if (!isEnabled()) return enable();
      setMuted(true);
      updateUi();
      switchBtn.disabled = true;
      try { await unsubscribePush(); } catch (_) {}
      switchBtn.disabled = false;
    });

    function closePanel() {
      setPanelOpen(false);
      toggleBtn.focus();
    }
    document.getElementById('notif-close').addEventListener('click', closePanel);
    document.addEventListener('keydown', function (event) {
      if (!panel.hidden && event.key === 'Escape') closePanel();
    });
    function closeOutside(event) {
      if (!panel.hidden && !panel.contains(event.target) && !toggleBtn.contains(event.target)) setPanelOpen(false);
    }
    document.addEventListener('click', closeOutside);
    document.addEventListener('focusin', closeOutside);
  }

  function renderAgenda(items, tanggal) {
    // Jangan bacakan ulang daftar yang sama pada setiap polling.
    var agenda = JSON.stringify([tanggal, items]);
    if (agenda === lastAgenda) return;
    lastAgenda = agenda;

    chip.hidden = items.length === 0;
    chip.textContent = items.length + ' rapat hari ini';
    toggleBtn.classList.toggle('has-meetings', !chip.hidden);
    toggleBtn.setAttribute('aria-label', chip.hidden ? toggleBtn.title : chip.textContent + ', buka agenda dan notifikasi');

    var date = document.getElementById('notif-date');
    date.dateTime = tanggal;
    date.textContent = new Date(tanggal + 'T00:00:00+08:00').toLocaleDateString('id-ID', {
      timeZone: 'Asia/Makassar', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
    });

    var template = document.getElementById('notif-meeting');
    var meetings = items.map(function (item) {
      var row = template.content.cloneNode(true);
      row.querySelector('time').textContent = formatJam(item.jam);
      row.querySelector('strong').textContent = [item.jenis_rancangan, item.tentang].filter(Boolean).join(' — ');
      row.querySelector('.notif-agenda-team').textContent = [item.tim_pokja, item.nama_kompilator].filter(Boolean).join(' · ');
      return row;
    });
    document.getElementById('notif-empty').hidden = items.length > 0;
    document.getElementById('notif-meetings').replaceChildren(...meetings);
  }

  // ── Notifikasi browser (cadangan tanpa Web Push) ──

  // Simpan id rapat yang sudah diberi notifikasi (per tanggal) agar tidak berulang tiap pindah halaman.
  function notifiedKey(tanggal) {
    return 'jadwal_notified_' + tanggal;
  }

  function getNotified(tanggal) {
    try {
      return JSON.parse(localStorage.getItem(notifiedKey(tanggal)) || '[]');
    } catch (_) {
      return [];
    }
  }

  function setNotified(tanggal, ids) {
    try {
      for (var i = localStorage.length - 1; i >= 0; i--) {
        var k = localStorage.key(i);
        if (k && k.indexOf('jadwal_notified_') === 0 && k !== notifiedKey(tanggal)) localStorage.removeItem(k);
      }
      localStorage.setItem(notifiedKey(tanggal), JSON.stringify(ids));
    } catch (_) {}
  }

  function syncBrowserNotifications(items, tanggal) {
    var activeTags = items.map(function (it) { return TAG_PREFIX + it.id; });

    return swRegistration().then(function (reg) {
      // Tutup otomatis notifikasi rapat yang bukan jadwal hari ini (tanggal sudah berganti)
      if (reg && reg.getNotifications) {
        reg.getNotifications().then(function (notifs) {
          notifs.forEach(function (n) {
            if (n.tag && n.tag.indexOf(TAG_PREFIX) === 0 && activeTags.indexOf(n.tag) === -1) n.close();
          });
        }).catch(function () {});
      }

      // Web Push aktif/sedang didaftarkan: notifikasi dikirim server, jangan dobel dari halaman.
      // Notifikasi lokal hanya cadangan bila Web Push tidak didukung atau gagal didaftarkan.
      if (pushActive || subscribing || !isEnabled()) return;

      var notified = getNotified(tanggal);
      var baru = items.filter(function (it) { return notified.indexOf(it.id) === -1; });
      if (baru.length === 0) return;

      baru.forEach(function (item) {
        var title = 'Rapat Harmonisasi Hari Ini';
        var options = {
          body: deskripsi(item),
          icon: '/images/icon-192.png',
          badge: '/images/icon-192.png',
          tag: TAG_PREFIX + item.id,
          data: { url: '/jadwal', tanggal: tanggal },
        };
        try {
          // Chrome Android hanya mendukung notifikasi lewat service worker
          if (reg) reg.showNotification(title, options).catch(function () {});
          else new Notification(title, options);
          notified.push(item.id);
        } catch (_) {}
      });
      setNotified(tanggal, notified);
    });
  }

  // ── Polling ──

  function check() {
    var requestId = ++lastCheck;
    return fetch(ENDPOINT, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store',
    })
      .then(function (resp) { return resp.ok ? resp.json() : null; })
      .then(function (json) {
        if (requestId !== lastCheck || !json || !json.success || !Array.isArray(json.data)) return;
        renderAgenda(json.data, json.tanggal);
        // Batas jam kerja hanya berlaku untuk pengingat otomatis.
        var items = json.jam_server >= WORK_START ? json.data : [];
        return syncBrowserNotifications(items, json.tanggal);
      })
      .catch(function () { /* jaringan/sesi bermasalah — coba lagi di polling berikutnya */ });
  }

  document.addEventListener('DOMContentLoaded', function () {
    chip = document.getElementById('notif-agenda-chip');
    toggleBtn = document.getElementById('notif-toggle-btn');
    panel = document.getElementById('notif-panel');
    switchBtn = document.getElementById('notif-switch');
    permissionHelp = document.getElementById('notif-permission-help');
    var vapidMeta = document.querySelector('meta[name="vapid-public-key"]');
    vapidKey = vapidMeta ? vapidMeta.content : '';
    if (!toggleBtn || !panel) return; // hanya dirender untuk pegawai (bukan Tamu)

    // Keluar: hapus langganan perangkat ini dulu agar akun berikutnya tidak menerima notifikasi akun ini
    var logout = document.getElementById('logout-link');
    if (logout) {
      logout.addEventListener('click', function (e) {
        if (!pushSupported()) return;
        e.preventDefault();
        var go = function () { window.location.href = logout.href; };
        withTimeout(unsubscribePush(), 2500).then(go, go);
      });
    }

    initPanel();
    updateUi();
    syncPush();
    check();
    setInterval(check, POLL_INTERVAL_MS);

    // Segera sesuaikan agenda setelah tambah, ubah, atau hapus jadwal.
    document.addEventListener('htmx:afterSwap', function (event) {
      if (event.detail.target && event.detail.target.id === 'jadwal-table-container') check();
    });

    // Segera perbarui ketika tab/PWA kembali aktif
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') {
        refreshPermission();
        check();
      }
    });
  });
})();
