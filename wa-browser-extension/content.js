// Berjalan di web.whatsapp.com. Alur: minta satu pesan ke ProspectAI -> buka chat lewat /send?phone&text ->
// tekan tombol kirim -> laporkan hasil -> tunggu jeda dari server -> ulangi. Hanya aktif setelah pengguna menekan "Mulai".
(() => {
  'use strict';

  const JOB_KEY = 'wa_prospectai_job';
  const ENABLED_KEY = 'wa_prospectai_enabled';
  // Teks dialog yang berarti nomor tidak terdaftar (Indonesia dan Inggris). Dialog lain tidak boleh divonis.
  const NO_WA_TEXT = /(url|tautan)[^.]{0,30}(invalid|tidak valid)|(isn['’]t|not) (registered )?on whatsapp|tidak (ada|terdaftar) di whatsapp|tidak menggunakan whatsapp/i;
  const DIALOG_SELECTOR = '[role="dialog"], [data-animate-modal-popup="true"]';
  let enabled = false;
  let timer = null;
  let banner = null;

  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const $ = (sel) => document.querySelector(sel);

  // ---- komunikasi ----
  function call(message) {
    return new Promise((resolve) => {
      try {
        chrome.runtime.sendMessage(message, (res) => {
          resolve(res || { ok: false, error: (chrome.runtime.lastError && chrome.runtime.lastError.message) || 'Tidak ada respons dari ekstensi' });
        });
      } catch (e) {
        resolve({ ok: false, error: String(e && e.message || e) });
      }
    });
  }

  // ---- penyimpanan ----
  const loadJob = () => { try { return JSON.parse(sessionStorage.getItem(JOB_KEY)); } catch (e) { return null; } };
  const saveJob = (job) => sessionStorage.setItem(JOB_KEY, JSON.stringify(job));
  const clearJob = () => sessionStorage.removeItem(JOB_KEY);

  function loadEnabled() {
    return new Promise((resolve) => chrome.storage.local.get(ENABLED_KEY, (v) => resolve(Boolean(v && v[ENABLED_KEY]))));
  }
  const saveEnabled = (value) => chrome.storage.local.set({ [ENABLED_KEY]: value });

  // ---- elemen WhatsApp Web (bisa berubah saat WhatsApp memperbarui tampilannya) ----
  const loggedIn = () => Boolean($('#pane-side'));
  const composer = () => $('footer [contenteditable="true"]');
  // Penanda tombol kirim berbeda antar versi dan bahasa WhatsApp Web; sebagian versi tidak memakai data-icon.
  const SEND_MARKS = ['[aria-label="Send"]', '[aria-label="Kirim"]', '[data-icon="send"]', '[data-icon="wds-ic-send-filled"]'];
  function findSendButton(roots) {
    const found = document.querySelectorAll(roots.flatMap((root) => SEND_MARKS.map((mark) => root + ' ' + mark)).join(', '));
    const mark = found[found.length - 1];
    return mark ? (mark.closest('button') || mark.closest('[role="button"]')) : null;
  }
  const sendButton = () => findSendButton(['footer']);
  const hasDialog = () => Boolean($(DIALOG_SELECTOR));
  const dialogText = () => [...document.querySelectorAll(DIALOG_SELECTOR)].map((d) => d.textContent).join(' ').replace(/\s+/g, ' ').trim();
  const composerEmpty = () => { const c = composer(); return Boolean(c) && c.textContent.trim() === ''; };

  // ---- panel kecil ----
  function ensureBanner() {
    if (banner) { return; }
    banner = document.createElement('div');
    banner.style.cssText = 'position:fixed;left:12px;bottom:12px;z-index:2147483647;background:#111b21;color:#e9edef;font:13px/1.4 system-ui,sans-serif;padding:8px 10px;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.4);max-width:320px';
    banner.innerHTML = '<div style="font-weight:600;margin-bottom:4px">Pengirim WhatsApp ProspectAI</div><div data-s></div><button data-b style="margin-top:6px;padding:4px 10px;border:0;border-radius:6px;cursor:pointer"></button>';
    banner.querySelector('[data-b]').addEventListener('click', toggle);
    document.documentElement.appendChild(banner);
  }

  function setStatus(text) {
    ensureBanner();
    banner.querySelector('[data-s]').textContent = text;
    const b = banner.querySelector('[data-b]');
    b.textContent = enabled ? '⏸ Jeda' : '▶ Mulai';
    b.style.background = enabled ? '#e9c46a' : '#25d366';
  }

  function toggle() {
    enabled = !enabled;
    saveEnabled(enabled);
    if (enabled) {
      setStatus('Memeriksa antrean…');
      schedule(1);
    } else {
      clearTimeout(timer);
      setStatus('Dijeda. Tekan Mulai untuk melanjutkan.');
    }
  }

  function schedule(seconds) {
    clearTimeout(timer);
    if (enabled) { timer = setTimeout(tick, Math.max(1, seconds) * 1000); }
  }

  const REASONS = {
    empty: 'Antrean kosong.',
    gap: 'Menunggu jeda antar pesan.',
    cap: 'Batas pesan harian tercapai.',
    paused: 'Dihentikan sementara karena beberapa pesan terakhir gagal. Periksa WhatsApp Web.',
    disabled: 'Mode browser belum aktif di Pengaturan WhatsApp ProspectAI.',
  };

  // ---- alur utama ----
  async function tick() {
    if (!enabled) { return; }

    const job = loadJob();
    if (job) { await processJob(job); return; }

    if (!loggedIn()) {
      setStatus('Menunggu WhatsApp Web login (scan QR bila diminta)…');
      schedule(5);
      return;
    }

    const res = await call({ type: 'next' });
    if (!res.ok) {
      setStatus('Tidak bisa terhubung ke ProspectAI: ' + res.error);
      schedule(60);
      return;
    }
    if (!res.job) {
      setStatus((REASONS[res.reason] || 'Tidak ada pesan.') + (res.queued ? ' Menunggu: ' + res.queued : ''));
      schedule(res.retry_in || 30);
      return;
    }

    setStatus('Membuka chat ' + res.job.phone + '…');
    saveJob({ id: res.job.id, phone: res.job.phone, message: res.job.message, image_path: res.job.image_path || null, state: 'opening' });
    location.href = 'https://web.whatsapp.com/send?phone=' + encodeURIComponent(res.job.phone) + '&text=' + encodeURIComponent(res.job.message);
  }

  // Harus jauh di bawah 3 menit: setelah itu server menganggap pesan yang diambil tidak dilaporkan.
  const CHAT_TIMEOUT_MS = 90000;

  async function waitForChat() {
    const t0 = Date.now();
    for (;;) {
      if (composer() && sendButton()) { return 'ready'; }
      // vonis "nomor tidak valid" hanya dari isi dialog; dialog lain (mis. pemuatan chat) ditunggu
      if (loggedIn() && !composer() && NO_WA_TEXT.test(dialogText())) { return 'no_wa'; }
      // Batas waktu dicek setelah halaman diperiksa: di tab latar belakang, sleep bisa molor jauh melewati batas.
      if (Date.now() - t0 >= CHAT_TIMEOUT_MS) { return 'timeout'; }
      await sleep(500);
    }
  }

  // Hanya nama elemen, tanpa nomor atau isi chat. Server membatasi pesan error 400 karakter.
  function chatProblem() {
    const names = (sel, attr) => [...document.querySelectorAll(sel)].map((e) => e.getAttribute(attr)).filter(Boolean).join(', ') || '-';
    return [
      'Chat tidak siap dalam ' + CHAT_TIMEOUT_MS / 1000 + ' detik.',
      'Kolom pesan: ' + (composer() ? 'ada' : 'tidak ada'),
      'tombol kirim: ' + (sendButton() ? 'ada' : 'tidak ada'),
      'tab: ' + (document.hidden ? 'tersembunyi' : 'terlihat'),
      'label tombol: ' + names('footer button, footer [role="button"]', 'aria-label'),
      'ikon: ' + names('footer [data-icon]', 'data-icon'),
    ].join('; ').slice(0, 400);
  }

  async function processJob(job) {
    // Halaman dimuat ulang setelah tombol kirim ditekan: jangan kirim lagi, minta pengguna memeriksa.
    if (job.state === 'clicked') {
      await report(job, 'unknown', 'Halaman dimuat ulang setelah menekan kirim.');
      return;
    }

    setStatus('Menunggu chat ' + job.phone + ' terbuka…');
    const chat = await waitForChat();
    if (chat === 'no_wa') { await report(job, 'no_wa'); return; }
    // teks dialog ikut dilaporkan agar bisa diperiksa dan pola NO_WA_TEXT dilengkapi
    if (chat === 'timeout' && loggedIn() && !composer() && dialogText()) { await report(job, 'unknown', 'Dialog tidak dikenal: ' + dialogText().slice(0, 200)); return; }
    if (chat === 'timeout') {
      await report(job, 'failed', loggedIn() ? chatProblem() : 'WhatsApp Web belum login.');
      return;
    }
    if (composerEmpty()) { await report(job, 'failed', 'Kolom pesan kosong; teks tidak terisi dari tautan.'); return; }

    if (job.image_path) { await sendWithImage(job); return; }

    job.state = 'clicked';
    saveJob(job); // disimpan sebelum klik agar muat ulang tidak membuat kirim ganda
    sendButton().click();

    const t0 = Date.now();
    while (Date.now() - t0 < 15000 && !composerEmpty()) { await sleep(500); }
    if (!composerEmpty()) { await report(job, 'unknown', 'Kolom pesan masih terisi setelah menekan kirim.'); return; }

    await sleep(2000); // beri waktu WhatsApp Web menandai pesan
    await report(job, 'sent');
  }

  // Pesan bergambar (BELUM diuji di WhatsApp Web asli): tempel gambar ke kolom pesan, isi keterangan, kirim.
  // Bila langkah mana pun gagal, pesan dilaporkan gagal dan tidak ada teks yang terkirim tanpa gambar.
  async function sendWithImage(job) {
    setStatus('Mengunduh gambar…');
    const img = await call({ type: 'image', path: job.image_path });
    if (!img.ok) { await report(job, 'failed', img.error); return; }

    // Didekode di sini; fetch() ke data URL bisa ditolak kebijakan keamanan halaman.
    const bytes = Uint8Array.from(atob(img.dataUrl.split(',')[1]), (c) => c.charCodeAt(0));
    const type = img.type || 'image/jpeg';
    const file = new File([bytes], 'lampiran.' + (type.split('/')[1] || 'jpg'), { type });

    // kosongkan kolom pesan (teks dari tautan) lalu tempel gambar
    const box = composer();
    box.focus();
    document.execCommand('selectAll', false, null);
    document.execCommand('delete', false, null);
    if (!composerEmpty()) { await report(job, 'failed', 'Kolom pesan tidak bisa dikosongkan.'); return; }
    const data = new DataTransfer();
    data.items.add(file);
    box.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));

    // tunggu jendela pratinjau gambar dengan kolom keterangan
    const captionSel = '[role="dialog"] [contenteditable="true"], [data-animate-modal-popup="true"] [contenteditable="true"]';
    const t0 = Date.now();
    while (Date.now() - t0 < 15000 && !$(captionSel)) { await sleep(500); }
    const caption = $(captionSel);
    if (!caption) { await report(job, 'failed', 'Pratinjau gambar tidak muncul setelah menempel gambar.'); return; }

    caption.focus();
    document.execCommand('insertText', false, job.message);
    await sleep(800);
    if (caption.textContent.trim() === '') { await report(job, 'failed', 'Keterangan gambar tidak terisi.'); return; }

    const sendBtn = findSendButton(['[role="dialog"]', '[data-animate-modal-popup="true"]']);
    if (!sendBtn) { await report(job, 'failed', 'Tombol kirim pada pratinjau gambar tidak ditemukan.'); return; }

    job.state = 'clicked';
    saveJob(job);
    sendBtn.click();

    const t1 = Date.now();
    while (Date.now() - t1 < 20000 && hasDialog()) { await sleep(500); }
    if (hasDialog()) { await report(job, 'unknown', 'Pratinjau gambar masih terbuka setelah menekan kirim.'); return; }

    await sleep(3000);
    await report(job, 'sent');
  }

  async function report(job, status, error) {
    clearJob();
    const res = await call({ type: 'result', payload: { id: job.id, status, error: error || null } });
    const label = { sent: 'terkirim', failed: 'gagal', no_wa: 'tidak ada WhatsApp', unknown: 'tidak terverifikasi' }[status];
    setStatus('Pesan ke ' + job.phone + ': ' + label + (error ? ' (' + error + ')' : '') + (res.ok ? '' : ' [laporan ke ProspectAI gagal: ' + res.error + ']'));
    schedule(res.ok && res.next_in ? res.next_in : 30);
  }

  async function init() {
    enabled = await loadEnabled();
    setStatus(enabled ? 'Memeriksa antrean…' : 'Dijeda. Tekan Mulai untuk mengirim antrean.');
    schedule(3);
  }

  init();
})();
