// Penghubung ke ProspectAI. Content script (di web.whatsapp.com) tidak memanggil API langsung supaya token
// tidak terbuka ke halaman WhatsApp dan tidak terkena batasan lintas-origin.
'use strict';

let configPromise = null;

function config() {
  configPromise = configPromise || fetch(chrome.runtime.getURL('config.json')).then((r) => r.json());
  return configPromise;
}

async function request(path, options) {
  const cfg = await config();
  const res = await fetch(cfg.baseUrl.replace(/\/$/, '') + '/api/wa-browser/' + path, {
    ...options,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-WA-Token': cfg.token },
  });
  let data = null;
  try { data = await res.json(); } catch (e) { /* bukan JSON */ }
  if (!res.ok) {
    return { ok: false, status: res.status, error: (data && data.error) || 'HTTP ' + res.status };
  }
  return data || { ok: false, error: 'Respons bukan JSON' };
}

// Unduh gambar lampiran sebagai data URL. Hanya dari ProspectAI milik ekstensi ini; tautannya bertanda tangan.
async function fetchImage(path) {
  const cfg = await config();
  if (typeof path !== 'string' || !path.startsWith('/api/wa-media/')) { return { ok: false, error: 'Alamat gambar tidak valid.' }; }
  const res = await fetch(cfg.baseUrl.replace(/\/$/, '') + path);
  if (!res.ok) { return { ok: false, error: 'Gambar tidak bisa diunduh (HTTP ' + res.status + ').' }; }
  const blob = await res.blob();
  if (blob.size > 3 * 1024 * 1024) { return { ok: false, error: 'Gambar terlalu besar.' }; }
  const dataUrl = await new Promise((resolve, reject) => {
    const r = new FileReader();
    r.onload = () => resolve(r.result);
    r.onerror = () => reject(new Error('Gagal membaca gambar.'));
    r.readAsDataURL(blob);
  });
  return { ok: true, dataUrl, type: blob.type };
}

chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  let task = null;
  if (msg && msg.type === 'next') {
    task = request('next', { method: 'GET' });
  } else if (msg && msg.type === 'result') {
    task = request('result', { method: 'POST', body: JSON.stringify(msg.payload) });
  } else if (msg && msg.type === 'image') {
    task = fetchImage(msg.path);
  }
  if (!task) { return false; }

  task.then(sendResponse).catch((e) => sendResponse({ ok: false, error: String(e && e.message || e) }));
  return true; // respons asinkron
});
