# ProspectAI: Alur Aplikasi

Dokumen ini menjelaskan alur kerja aplikasi dari awal sampai closing, komponen teknis di baliknya, dan cara menjalankannya.
Semua keterangan diambil dari kode di repositori ini dan dari uji nyata (crawl website sungguhan melalui antrean Redis).

- **Stack:** Laravel 13 (PHP 8.3), Inertia + React 19 + TypeScript, Tailwind 4, PostgreSQL, Redis (cache + queue).
- **Mode:** internal, satu workspace (`internal`). Semua user yang login berbagi data yang sama.
- **Bahasa:** Indonesia (default) dan Inggris. Tombol **ID | EN** ada di sidebar dan di halaman login.

---

## 1. Gambaran besar

```mermaid
flowchart LR
    A[Cari bisnis<br/>Discover: Otomatis / Tempel URL / Google Business] --> B[Crawl & audit<br/>queue worker]
    B --> C[Temuan + skor<br/>detail Lead]
    C -. opsional .-> AI[Analisis AI<br/>Claude]
    C --> D[Proposal penawaran<br/>AI / manual / unggah]
    AI --> D
    D --> E[Outreach email<br/>setujui → kirim]
    E --> F[Pipeline<br/>deal, aktivitas]
    F --> G[Closing<br/>Menang / Gagal]
    C -. opsional .-> H[Campaigns<br/>email berurutan]
    H --> F
```

Tujuan aplikasi: **menemukan calon klien, melihat kekurangan websitenya, lalu menawarkan perbaikan lewat proposal profesional.**
Target awal 5–10 calon klien; progresnya tampil di panel "Misi awal" pada halaman Overview.
Ringkasan perubahan terbaru dan alasannya ada di [`ALUR-DAN-PERUBAHAN.md`](ALUR-DAN-PERUBAHAN.md).

---

## 2. Alur utama langkah demi langkah

### 2.1 Menemukan calon klien (`/discovery`)

| Mode | Sumber | Biaya | Cara kerja |
|---|---|---|---|
| **Otomatis** (bawaan) | Jenis bisnis + kota | ±7–12 ribu token AI per pencarian | Claude (CLI login atau API) mencari website bisnis lewat WebSearch, berjalan sebagai job di queue (`DiscoverWithClaudeJob`, 20–60 dtk). Direktori, marketplace, dan media sosial dibuang; domain yang sudah jadi lead dilewati. Butuh AI aktif. |
| **Tempel URL** | Daftar URL Anda sendiri | Gratis, tanpa AI | Satu URL per baris, atau `Nama, URL`. Maks. 50 per kiriman. |
| **Google Business** | Google Places API, kategori + lokasi | Kuota Google | Hanya muncul bila `PROSPECTAI_GOOGLE_PLACES_KEY` diisi. Hasil di luar negara/kota dibuang. |

Ketiga mode berakhir sama:

1. Setiap website menjadi satu `lead` (`source` = `claude_search` / `web_crawl` / `google_places`). Domain yang sudah ada dilewati.
2. Lead langsung diberi skor awal oleh `ProspectFitScorer`.
3. Setiap lead berwebsite dijadwalkan untuk di-crawl lewat `CrawlLeadJob`, dengan jeda 20 detik antar-lead.
4. **Opsional: Analisis AI setelah audit.** Lead yang dicentang dianalisis Claude di ujung rantai crawl (`AnalyzeLeadJob`),
   hanya bila skor setelah audit ≥ batas yang dipilih, maksimal N lead per pencarian. Hasilnya disimpan dan dipakai ulang saat membuat proposal.

Saat mode Otomatis berjalan, Discover menampilkan banner progres yang diperbarui tiap 4 detik, lalu jumlah lead baru.
Mesin crawl (*Bawaan* atau *Spatie*) ada di bagian **Lanjutan**. Setiap pencarian mewajibkan **centang pernyataan berhak
memeriksa website** (divalidasi server; user-nya dicatat di `crawl_authorized_by`).

**Pengaman Google Places** (panel "Batas & biaya"): kuota gratis bulanan, batas biaya tambahan, jumlah halaman per pencarian,
dan mode penyimpanan data (*Aman* menghapus telepon, alamat, rating, dan tautan Maps setelah masa simpan; *Penuh* menyimpan semuanya).
Perintah `prospectai:purge-google-data` berjalan harian untuk mode Aman.

### 2.2 Crawl & audit (di belakang layar)

```mermaid
sequenceDiagram
    participant U as User
    participant C as DiscoveryController
    participant Q as Queue (Redis)
    participant W as Worker
    participant S as SafeWebsiteCrawler
    U->>C: POST /discovery/search
    C->>Q: CrawlLeadJob (tertunda 20 dtk × urutan)
    Q->>W: ambil job
    W->>S: crawl(lead)
    S-->>W: CrawlRun + CrawlPage (hingga 12 halaman)
    W->>Q: chain: AuditLeadJob → RunIntelligencePipelineJob
    W-->>W: audit, profil teknologi, rekomendasi, skor ulang
    W-->>W: status lead: new → audited
```

`SafeWebsiteCrawler` mengambil halaman dari domain yang sama (maks. `PROSPECTAI_MAX_CRAWL_PAGES`, default 12) dan menyimpan:
judul, meta description, canonical, heading, tautan, gambar, data terstruktur (JSON-LD), jumlah kata, dan sinyal teknologi
(CMS, framework, analitik, alat marketing). Alamat email yang dipublikasikan di halaman situs disimpan sebagai kontak
(maks. 5; yang berdomain sama dengan situs diprioritaskan).

**Lapisan keamanan crawler** (berlaku untuk kedua mesin):

| Lapisan | Perilaku |
|---|---|
| `PublicUrlGuard` | Hanya alamat publik (lihat di bawah); divalidasi di setiap permintaan **dan setiap lompatan redirect**. |
| `RobotsGate` | Mematuhi `robots.txt` (RFC 9309: 4xx = boleh, 5xx = dianggap dilarang). robots.txt diambil lewat guard yang sama, bukan `file_get_contents`. Matikan hanya bila perlu: `PROSPECTAI_CRAWL_RESPECT_ROBOTS=false`. |
| Satu situs | Crawl tidak keluar dari host lead (abaikan `www.`); redirect ke domain lain tidak diikuti. |
| Tanpa JavaScript | Mesin Spatie tidak pernah memakai Browsershot/headless browser. |
| Hanya HTML | Tipe konten lain dilewati; aset biner dan tautan berbau aksi (logout, delete, cart, wp-admin, …) tidak dikunjungi. |
| Batas | Halaman (`PROSPECTAI_MAX_CRAWL_PAGES`), ukuran respons, waktu, kedalaman, dan jeda antarpermintaan. |
| Anti-dobel | Satu crawl per lead pada satu waktu (job duplikat dibuang) dan jeda per domain (`PROSPECTAI_CRAWL_COOLDOWN`, default 300 dtk). |
| Rate limit | Per user: pencarian Discover 10/menit; crawl 20/menit dan 200/jam; unggah file 10/menit. Lewat batas = HTTP 429. |

**Perlindungan SSRF** (`PublicUrlGuard`), berlaku di setiap permintaan dan setiap pengalihan (redirect):

- Hanya `http`/`https`, hanya port 80 dan 443, tanpa kredensial di URL.
- Host lokal (`localhost`, `.local`, `.internal`) diblokir.
- Semua alamat IP hasil DNS harus publik; IP privat, loopback, link-local, dan rentang cadangan ditolak.
- Alamat IP yang sudah divalidasi dikunci ke permintaan (DNS pinning) agar tidak bisa diganti saat koneksi.
- Ukuran respons dibatasi (`PROSPECTAI_MAX_RESPONSE_KB`, default 2048 KB) dan waktu tunggu dibatasi.

**Audit** (`WebsiteAuditService` dan `AdvancedWebsiteAuditService`) menghasilkan temuan per halaman:
halaman bukan HTTP 200, judul/meta description/H1 hilang, H1 ganda, canonical tidak ada, gambar tanpa alt, teks terlalu sedikit.
**Rekomendasi layanan** (`OpportunityRecommendationService`) memetakan temuan dan teknologi ke peluang jual:
SEO & GEO, UX/aksesibilitas, perawatan WordPress, analitik & pelacakan konversi, chatbot AI, pengembangan website.

### 2.3 Skor dan prioritas (`/leads`)

Skor 0–100 dihitung `LeadScoringService` dari enam sinyal berbobot:

| Sinyal | Bobot maks |
|---|---|
| Kualitas website (peluang perbaikan) | 25 |
| Potensi pertumbuhan (ulasan, rating) | 20 |
| Peluang SEO | 20 |
| Peluang AI/layanan | 15 |
| Kredibilitas | 10 |
| Kemudahan dihubungi (email, nomor seluler) | 10 |

Pita skor: **≥ 80** Prioritas tinggi, **≥ 60** Menjanjikan, **≥ 40** Rendah, di bawahnya Kurang cocok.
Skor adalah **estimasi kecocokan dari data publik**, bukan prediksi pembelian. Semakin rendah skor audit website,
semakin besar peluang perbaikan yang bisa ditawarkan. Alasan skor ditampilkan di halaman detail lead.

Halaman **Leads** menyediakan pencarian, filter (skor, status, ada/tidak ada website), pengurutan, tombol
"Audit N website teratas" (maks. 50 per klik), dan **Tambah manual**. Halaman detail lead menampilkan skor kecocokan,
hasil audit, layanan yang bisa ditawarkan, kontak, proposal, status, dan riwayat aktivitas.

**Audit ulang otomatis** (kartu lipat di samping Discover): memilih lead berskor tertinggi yang belum di-crawl (atau yang auditnya
sudah lama), dibatasi per-jalan dan per-hari, tiap jam lewat `prospectai:auto-crawl` (butuh `schedule:work` atau cron).
Maksimal 3 percobaan per lead. Tidak memakai AI.

Detail lead juga menampilkan **Bandingkan kompetitor** (setelah diaudit) untuk benchmark beranda pesaing.

### 2.4 Status lead

`Baru → Teraudit → Terkualifikasi → Proposal siap → Dihubungi → Membalas → Meeting → Negosiasi → Menang / Gagal`

- `Baru → Teraudit` otomatis di akhir pipeline crawl. Tahap berikutnya diubah manual di halaman detail lead
  atau lewat Pipeline. Status yang lebih lanjut tidak pernah ditimpa balik oleh crawl ulang.

### 2.5 Proposal penawaran (`/proposals`)

Dari kartu **Proposal penawaran** di detail lead, pilih bahasa surat (Indonesia/English), lalu salah satu dari tiga cara:

| Cara | Yang terjadi |
|---|---|
| **Buat dengan AI** | Claude menulis surat dari temuan audit (dan analisis AI tersimpan bila ada) dalam satu panggilan (±4 ribu token, ±15 dtk). Lalu tampil pratinjau surat. Bila AI mati/kuota habis/gagal, otomatis jatuh ke template. |
| **Tulis manual** | Surat langsung terisi dari temuan audit **tanpa AI**, lalu halaman Edit terbuka untuk disesuaikan. |
| **Unggah file** | PDF/DOC(X)/PPT(X)/ODT buatan sendiri menjadi draf proposal. |

**Format surat** (AI dan manual memakai struktur yang sama):
Kepada Yth. → Pembuka → **Landasan** → **Temuan** (penjelasan + dampaknya bagi bisnis) → **Solusi yang kami tawarkan**
(yang dikerjakan + hasil yang diharapkan) → Ruang lingkup & jadwal → Investasi → Langkah berikutnya → Penutup → Hormat kami, [nama].

- AI hanya menulis narasi. **Layanan, harga, ruang lingkup, dan jadwal** selalu diambil dari katalog Anda (`/sales/services`) dan
  hasil audit; solusi untuk layanan di luar katalog dibuang. AI tidak bisa mengarang harga atau layanan.
- **Edit** draf: per bagian surat (pembuka, landasan, tiap masalah/solusi bisa ditambah/dihapus, penutup), rincian harga
  (total dihitung ulang server), lingkup, jadwal, catatan untuk klien.
- **Setujui** secara manual; disetujui = dikunci, **Kembalikan ke draf** membukanya lagi.
- **Cetak / PDF** (`/sales/proposals/{id}/print`): sampul dengan identitas perusahaan (`PROSPECTAI_COMPANY_*`), bagian bernomor,
  tabel investasi, blok tanda tangan, nomor halaman. Pengingat "DRAF" hanya muncul selama masih draf.
- File unggahan disimpan **privat** dengan nama acak, dicek berdasarkan isi, diunduh hanya lewat login.
  Batas = yang lebih kecil antara 10 MB dan `upload_max_filesize`/`post_max_size` PHP.

**Pencegahan proposal ganda.** Satu lead hanya boleh punya **satu draf terbuka**.
- Kartu proposal menampilkan **Buka draf** bila draf ada; permintaan kedua diarahkan ke draf itu.
- Kunci cache per lead (180 dtk) menahan klik ganda saat AI masih menulis.
- Indeks unik parsial di PostgreSQL (`proposals_one_open_draft_per_lead`) menjamin aturan ini walau terjadi balapan permintaan.
- Draf email: satu draf/persetujuan tertunda per proposal + penerima (`outreach_one_pending_per_recipient`).

### 2.6 Outreach email (`/outreach`): dua langkah manusia

```mermaid
flowchart LR
    P[Proposal disetujui] --> D[Buat draft email]
    D --> A[Setujui draft]
    A --> S[Kirim email]
    S --> M[Mailer]
    X[(email_suppressions)] -. penerima diblokir .-> S
```

- Draft email dibuat dari proposal yang sudah disetujui, dengan alamat penerima yang Anda isi. Draft bisa **diedit**
  (penerima, subjek, isi), **dihapus**, dan persetujuan bisa **dibatalkan** selama belum terkirim.
- Halaman ini hanya menampilkan email mandiri; pesan kampanye ditinjau di dalam kampanye masing-masing.
- Setiap email melalui **dua persetujuan manusia**: setujui draft, lalu kirim. Penerima yang berhenti berlangganan diblokir otomatis.
- Selama `MAIL_MAILER=log`, email hanya ditulis ke log dan **tidak benar-benar terkirim**. Atur SMTP sebelum dipakai sungguhan.
- Balasan masuk dapat dicatat lewat webhook `POST /api/webhooks/prospectai/inbound`
  (tanda tangan HMAC-SHA256 di header `X-ProspectAI-Signature`, rahasia `PROSPECTAI_INBOUND_WEBHOOK_SECRET`).

### 2.7 Kampanye (`/campaigns`)

Untuk outreach berurutan ke banyak penerima. Kampanye dimulai sebagai **draf**; tidak ada email terkirim sampai kampanye
diaktifkan **dan** setiap pesan disetujui satu per satu. Penerima ditambahkan dari lead, urutan langkah (sequence) disusun,
balasan dicatat lalu diklasifikasikan. Maks. 250 penerima per kampanye (`PROSPECTAI_CAMPAIGN_MAX_RECIPIENTS`).

### 2.7a WhatsApp (`/whatsapp`)

Pesan pendekatan marketing ke calon klien, satu per satu (halaman ini atau tombol **WhatsApp** di detail lead) maupun massal.

| Mode (Pengaturan) | Cara kirim | Massal |
|---|---|---|
| **Manual** (bawaan) | Membuka `wa.me` berisi teks siap kirim; Anda menekan kirim lalu mengonfirmasi hasilnya. | Tidak |
| **Gateway** | HTTP API pilihan Anda (contoh Fonnte/WAHA), lewat `SendWaMessageJob` di queue. | Ya |
| **Ekstensi browser** | Folder `wa-browser-extension/`, diunduh sebagai zip dari Pengaturan; mengirim lewat WhatsApp Web. API `/api/wa-browser/*` dengan header `X-WA-Token`. | Ya |

- **Template:** Perkenalan, Belum punya website, Hasil cek website, Kirim tautan proposal, Follow-up. Bisa diedit.
  Placeholder hanya diisi dari data tersimpan; lead yang datanya kosong dilewati.
- **Lampiran gambar:** satu gambar per template (JPG/PNG/WebP, maks. 2 MB), teks pesan menjadi keterangannya.
  Disimpan privat di `storage/app/private/wa-images`; gateway dan ekstensi mengunduhnya lewat tautan bertanda tangan
  `/api/wa-media/*` (berlaku 24 jam). Mode manual tidak bisa membawa gambar (unduh lalu lampirkan sendiri).
  Mode Gateway butuh **Body pesan bergambar** dan `APP_URL` yang bisa diakses gateway; tanpa itu pengiriman ditolak,
  bukan dikirim sebagai teks saja. Setelah memperbarui aplikasi, unduh ulang ekstensi (versi 1.3.0).
- **Nomor tidak valid:** bila hasil pasti terakhir sebuah nomor adalah "tidak terdaftar", lead ditandai **Nomor tidak
  valid** dan tidak bisa dikirimi. Tanda hilang bila nomor lead diganti atau pesan dikonfirmasi **Terkirim** di Riwayat.
  Ekstensi hanya memvonis dari teks dialog WhatsApp; dialog lain dilaporkan belum terverifikasi.
- **Nomor:** dari form audit gratis, tautan WhatsApp di website, lalu telepon lead (hanya seluler 08…/628…).
- **Aturan kirim:** daftar **jangan hubungi**, masa jeda per nomor (bawaan 14 hari), batas harian otomatis (bawaan 30),
  jeda acak 60–150 detik, satu pesan per nomor dalam satu kiriman massal. Template perkenalan tidak dikirim ulang
  ke nomor yang sudah pernah dikirimi.
- Pesan berstatus **Terkirim** mencatat aktivitas lead dan mengubah status menjadi `Dihubungi`.
- Balasan WhatsApp (termasuk `STOP`) **tidak terbaca otomatis**; blokir nomornya dari halaman Kirim atau Riwayat.
- Tombol WhatsApp di halaman Proposal dan tautan nomor di kartu Kontak hanya membuka chat; keduanya tidak tercatat
  dan tidak memeriksa daftar jangan hubungi.
- Risiko: pengiriman otomatis lewat WhatsApp Web atau gateway tidak resmi melanggar ketentuan WhatsApp dan bisa membuat
  nomor diblokir. Pakai nomor khusus dan volume kecil.
- Mode Gateway butuh `QUEUE_CONNECTION` selain `sync` dan worker aktif. Gateway di jaringan lokal ditolak kecuali
  `PROSPECTAI_WA_ALLOW_PRIVATE_GATEWAY=true`.

### 2.8 Pipeline penjualan (`/sales/pipeline`)

Papan deal per tahap: Terkualifikasi → Discovery → Proposal → Negosiasi → Menang / Gagal. Menampilkan pipeline terbuka,
perkiraan tertimbang, dan pendapatan menang. Tautan **Buat proposal →** di kartu deal membuka detail lead. Aktivitas dan tugas
tindak lanjut dicatat per lead.

### 2.9 Intelligence (mesin di belakang audit)

"Intelligence" **bukan menu**, melainkan mesin yang berjalan otomatis setelah setiap crawl (`RunIntelligencePipelineJob`):
deteksi teknologi (CMS, analitik), audit lanjutan, rekomendasi layanan, dan skor ulang. Hasilnya tampil di detail Lead
("Layanan yang bisa ditawarkan") dan dipakai proposal. Laporan Lighthouse opsional (`PROSPECTAI_LIGHTHOUSE_ENABLED`).

- **Kompetitor** (`/leads/{lead}/competitors`, tombol "Bandingkan kompetitor" di detail lead): benchmark sinyal beranda publik
  kompetitor dan ringkasan AI. Skor berupa heuristik ringan, bukan peringkat Google atau estimasi trafik.

---

### 2.10 Edit & hapus per daftar

| Daftar | Edit | Hapus |
|---|---|---|
| Leads | Dialog Edit (nama, website, kontak, mesin crawl). Mengubah website mengosongkan status audit. | Soft delete; ditolak bila ada proposal terkirim/diterima. |
| Proposal | Halaman Edit penuh (hanya draf) | Soft delete; draf email tertunda ikut dihapus |
| Draf email | Edit saat berstatus draf | Hapus draf/disetujui/gagal (tidak untuk yang terkirim) |
| Layanan | Dialog Edit (kode tetap) | **Arsipkan** (proposal lama aman) dan aktifkan kembali |
| Deal | Judul, nilai, probabilitas | Hapus (lead tidak ikut terhapus) |
| Kampanye | (lihat halaman kampanye) | Hanya draf/dijeda yang belum mengirim |

Semua penghapusan memakai dialog konfirmasi, bukan `window.confirm()`.

## 3. AI di aplikasi

Semua panggilan Claude lewat satu kelas, `ClaudeClient`: **CLI** (default; login langganan `claude-personal` atau `claude`,
tanpa API key) atau **API** (opsional, `PROSPECTAI_CLAUDE_API_KEY`). Detail konfigurasi: `docs/phases/01b-full-mvp-baseline/AI-PROVIDERS.md`.

| Fitur | Kapan AI dipakai | Kira-kira token |
|---|---|---|
| Discover → Otomatis | Saat mencari website bisnis (WebSearch) | 7–12 rb / pencarian |
| Analisis AI setelah audit | Bila dicentang di Discover, hanya lead dengan skor ≥ batas | ±2 rb / lead |
| Buat proposal dengan AI | Saat tombol ditekan | ±4 rb / proposal |
| Bandingkan kompetitor | Saat benchmark dijalankan | ±3–5 rb |
| Campaigns | Draf email AI & klasifikasi balasan | ±1 rb / pesan |

**AI default mati.** Aktifkan di **Integrasi → Aktifkan AI**. Semua panggilan melewati `AiGate`: diblokir bila AI mati atau batas
token per 5 jam (bawaan 100.000) atau mingguan (bawaan 500.000) tercapai. Tiap jendela mulai dihitung pada permintaan
pertamanya; ini batas aplikasi, terpisah dari kuota langganan Claude. Pemakaian dicatat per profil (`ai_usage_profiles`). Analisis dengan bukti yang sama dipakai ulang
dari cache. Halaman **Integrasi** menampilkan profil AI yang aktif per fitur, profil login CLI, dan sisa token.

Menu **Otomasi & AI** lama (Workflows, Approvals, Governance, Prompts) beserta izin `workflow.*` sudah diarsipkan ke `_archive/`
karena tidak tersambung ke alur cari klien → proposal (lihat `ALUR-DAN-PERUBAHAN.md`).

---

## 4. Menjalankan aplikasi

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan db:seed            # katalog layanan & pengaturan awal
npm run build                  # atau: npm run dev
php artisan serve
php artisan queue:work         # WAJIB: tanpa ini crawl & audit tidak berjalan
php artisan schedule:work      # opsional: auto-crawl tiap jam + pembersihan data Google
```

Kebutuhan layanan: PostgreSQL; queue dan cache bisa `database` atau `redis` (bukan `sync`/`array`, karena status pencarian
Otomatis dibaca lintas proses). Setelah mengubah kode job, jalankan `php artisan queue:restart` lalu pastikan worker hidup lagi
(tanpa supervisor, worker berhenti dan harus dijalankan ulang manual). Cek koneksi Claude: `php artisan prospectai:claude-check`.

### Variabel `.env` penting

| Variabel | Fungsi |
|---|---|
| `PROSPECTAI_CLAUDE_TRANSPORT` (`cli`/`api`), `PROSPECTAI_CLAUDE_CLI_PROFILE` (`claude-personal`/`claude`), `PROSPECTAI_CLAUDE_CLI_MODEL` | Koneksi Claude. CLI = tanpa API key. |
| `PROSPECTAI_CLAUDE_SEARCH_MAX_RESULTS` | Batas bisnis per pencarian Otomatis (default 20). |
| `PROSPECTAI_GOOGLE_PLACES_KEY` | Opsional: mengaktifkan mode Google Business. |
| `PROSPECTAI_COMPANY_NAME`, `_EMAIL`, `_PHONE`, `_WEBSITE` | Identitas pengirim di sampul dan tanda tangan proposal. |
| `PROSPECTAI_CLAUDE_API_KEY` / `OPENAI_API_KEY` / `OPENCODE_API_KEY` | Penyedia AI berbasis API key (opsional). |
| `PROSPECTAI_MAX_CRAWL_PAGES`, `PROSPECTAI_CRAWL_TIMEOUT`, `PROSPECTAI_MAX_RESPONSE_KB` | Batas crawler. |
| `PROSPECTAI_CRAWL_ENGINE` (`builtin`/`spatie`) | Mesin crawl bawaan. |
| `PROSPECTAI_CRAWL_RESPECT_ROBOTS`, `PROSPECTAI_CRAWL_COOLDOWN` | Kepatuhan robots.txt dan jeda per domain. |
| `PROSPECTAI_SPATIE_CONCURRENCY`, `_MAX_DEPTH`, `_DELAY_MS`, `_TIME_LIMIT` | Penyetelan mesin Spatie. |
| `upload_max_filesize`, `post_max_size` (php.ini) | Batas unggah proposal; naikkan bila PDF Anda > 2 MB. |
| `PROSPECTAI_CRAWL_USER_AGENT` | Cantumkan kontak yang benar agar pemilik situs bisa menghubungi Anda. |
| `PROSPECTAI_WA_ALLOW_PRIVATE_GATEWAY` | `true` mengizinkan gateway WhatsApp di jaringan lokal (mis. WAHA self-hosted). Default `false`. |
| `MAIL_MAILER` + kredensial SMTP | Pengiriman email. `log` = tidak benar-benar terkirim. |
| `PROSPECTAI_INBOUND_WEBHOOK_SECRET` | Rahasia HMAC webhook balasan masuk. |
| `PROSPECTAI_DEFAULT_COUNTRY` | Negara bawaan lead (default Indonesia). |

---

### Dropdown (Select2)

Semua dropdown memakai **Select2** lewat komponen `resources/js/components/select2.tsx` (jQuery 3.7 + select2 4.0.13): pencarian
otomatis bila opsi > 8, tombol hapus pilihan opsional, tema mengikuti token warna (terang/gelap), dan isinya ikut diterjemahkan ID/EN.
Di dalam dialog, dropdown dirender di dalam dialog agar tidak terpotong.

## 5. Peta halaman dan rute

| Menu | Rute | Catatan |
|---|---|---|
Semua rute aplikasi ada di **satu file**, `routes/prospectai.php`, dikelompokkan per langkah alur (dulu tersebar di `phase2…phase9.php`).

| Grup menu | Menu | Rute | Catatan |
|---|---|---|---|
| Cari klien | Overview | `/overview` | Misi awal, metrik, funnel, persiapan |
| | Discover | `/discovery` | Otomatis / Tempel URL / Google Business, audit ulang otomatis |
| | Leads | `/leads`, `/leads/{id}`, `/leads/{id}/competitors` | Daftar, detail (temuan, layanan, proposal), kompetitor |
| Penawaran | Proposals | `/proposals`, `/proposals/{id}`, `/proposals/{id}/edit`, `/sales/proposals/{id}/print` | AI / manual / unggah, edit, setujui, cetak |
| | Services & harga | `/sales/services` | Katalog layanan dan harga (sumber harga proposal) |
| Follow-up | Outreach | `/outreach` | Setujui draft, kirim |
| | WhatsApp | `/whatsapp`, `/whatsapp/history`, `/whatsapp/settings` | Kirim satuan/massal, riwayat, jangan hubungi, mode kirim |
| | Campaigns | `/campaigns`, `/campaigns/{id}` | Urutan email, persetujuan per pesan |
| | Pipeline | `/sales/pipeline` | Deal, aktivitas, tugas |
| Bawah | Queue | `/queue` | Job gagal, ulangi |
| | Integrasi | `/settings/prospectai` | Profil AI aktif, sisa token, batas biaya |
| Akun | `/settings/profile`, `/settings/security`, `/settings/appearance` | Profil, kata sandi, 2FA, passkey, tema |

---

## 6. Model data utama

| Kelompok | Tabel |
|---|---|
| Lead & kontak | `leads`, `lead_contacts`, `crm_activities` |
| Crawl & audit | `crawl_runs`, `crawl_pages`, `website_audits`, `audit_findings`, `lighthouse_reports` |
| Intelijen | `lead_technology_profiles`, `opportunity_analyses`, `opportunity_recommendations`, `lead_intelligence_scores` |
| Kompetitor | `competitor_sites`, `competitor_snapshots`, `competitor_ai_insights` |
| Penjualan | `sales_deals`, `sales_tasks`, `service_catalog`, `proposals`, `proposal_items` |
| WhatsApp | `wa_messages` (antrean + riwayat, termasuk `media_path`), `wa_suppressions` (jangan hubungi) |
| Outreach & kampanye | `outreach_messages`, `email_suppressions`, `email_campaigns`, `email_campaign_steps`, `email_campaign_recipients`, `email_campaign_replies` |
| AI | `ai_usage_windows` (jendela 5 jam & mingguan yang dibatasi), `ai_usage_monthly` (total per bulan), `ai_usage_profiles` (per profil, mis. `cli:claude-personal`), `opportunity_analyses` |
| Diarsipkan (tabel dibiarkan, tidak dipakai kode) | `ai_usage_events`, `ai_guardrail_events`, `prospectai_prompt_versions`, `prospectai_workspace_budgets`, `prospectai_workflows*`, `prospectai_permissions`, `prospectai_user_permissions` |
| Pengaturan & kuota | `prospectai_settings`, `google_places_usage` |

---

## 6a. Bahasa (ID / EN)

Terjemahan dilakukan di sisi klien oleh `resources/js/lib/i18n.ts` memakai kamus pasangan
Indonesia–Inggris di `resources/js/lib/i18n-dictionary.ts`. Pilihan tersimpan di `localStorage` (`prospectai.locale`).

- Menambah teks: tambahkan satu baris `['Teks Indonesia', 'English text']`. Tanda `{n}` dipakai untuk bagian dinamis.
- Teks dinamis di JSX harus ditulis sebagai satu string (template literal), misalnya `` {`Sisa ${n}`} ``, supaya bisa dicocokkan.
- Tidak diterjemahkan: nama bisnis, isi email/proposal, dan data buatan pengguna.
- Isi temuan audit lama yang sudah tersimpan tetap sesuai teks aslinya; terjemahan hanya berlaku bila kalimatnya ada di kamus.

---

## 7. Hasil verifikasi dan perbaikan

Alur crawl diuji end-to-end dengan website nyata (queue Redis, worker sungguhan). Hasil: 3 website, 24 halaman tersimpan,
judul dan email terbaca, audit dan skor terhitung, 0 job gagal. Bug yang ditemukan dan diperbaiki:

| # | Berkas | Masalah | Perbaikan |
|---|---|---|---|
| 1 | `DiscoveryController` | Mode crawl error karena `$planner` tidak masuk ke closure | Ditambahkan ke `use (...)` |
| 2 | `CrawlLeadJob` | Memakai trait `Illuminate\Bus\Dispatchable` yang tidak ada | Diganti `Illuminate\Foundation\Bus\Dispatchable` |
| 3 | `SafeWebsiteCrawler` | `stream => true` memaksa stream handler yang menolak opsi cURL (DNS pinning) | Batas ukuran lewat callback `progress`, proteksi SSRF tetap utuh |
| 4 | `PublicUrlGuard` | Beberapa entri `CURLOPT_RESOLVE` untuk host sama saling menimpa; IPv6 terakhir terpakai walau jaringan tanpa IPv6 | Satu entri dengan alamat dipisah koma, IPv4 lebih dulu |
| 5 | `RunIntelligencePipelineJob` | Status lead tidak pernah menjadi `audited` | `new → audited` di akhir pipeline |
| 6 | `LeadIntelligenceController` (kini diarsipkan) | Kolom `leads.name` tidak ada (HTTP 500) | Memakai `business_name` |
| 7 | `SafeWebsiteCrawler` | Run dibuat sebelum URL divalidasi (run gagal tercatat untuk URL berbahaya) | Validasi di awal, sebelum run/jaringan |
| 8 | `select2` | Plugin tidak terpasang (`select2 is not a function`): build CommonJS berupa fungsi pabrik, dan jQuery 4 punya dua instance | Memanggil pabrik sekali; jQuery diturunkan ke 3.7.1 |

**Perubahan dependensi:** `spatie/crawler` ^8.5 memaksa `guzzlehttp/guzzle` turun dari 8.3.1 ke 7.16.1 (v9 Spatie butuh PHP 8.4).
Alur crawl diuji ulang setelahnya. Frontend menambah `jquery@3` dan `select2`.

### Belum diuji / keterbatasan

- Pengiriman email ke penerima nyata (mailer masih `log`).
- Mode Google Business (butuh API key).
- Alur penuh mode Otomatis dari tombol (pencarian → lead → crawl) lewat UI; yang sudah diuji adalah pencarian Claude dari PHP.
- Tampilan baru (Discover, Integrasi, Lead, Proposal, cetak) belum diperiksa di browser.
- Crawl ulang, "Audit N website teratas", dan auto-crawl melalui worker setelah perbaikan terakhir.
- Mode gelap secara visual (termasuk tema Select2).
- Pengiriman email nyata, dan pelampiran file proposal ke email (file hanya disimpan/diunduh).
- Pemulihan data soft delete (lead/proposal) belum punya UI; dilakukan lewat database.
- Otorisasi MVP hanya `auth`: user yang login dapat menyetujui/mengirim. Cocok untuk tim internal tepercaya.
- Tautan berhenti berlangganan tidak bertanda tangan; opt-out lewat kata kunci balasan.
- Pengujian otomatis (PHPUnit) belum ada untuk alur crawl dan outreach.
