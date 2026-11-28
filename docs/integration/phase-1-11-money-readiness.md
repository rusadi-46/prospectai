# Kesiapan untuk mencari klien (mode internal)

Status: **siap dicoba, belum terbukti di runtime.** Tidak ada `vendor/` di sesi build, jadi migration, PHPUnit, dan queue belum dijalankan. Frontend sudah dibangun dan dilihat di 3 ukuran layar dengan data contoh (bukan data nyata).

## Alur yang didukung

Cari bisnis (Google Places) -> simpan sebagai lead + skor awal -> crawl & audit website (opsional otomatis) -> email kontak diambil dari website -> skor kecocokan dengan alasan -> proposal (AI, atau dari hasil audit bila AI belum diatur) -> setujui -> draft email -> setujui -> kirim. WhatsApp: tombol membuka chat dengan teks siap kirim; manusia yang menekan kirim.

## Diperbaiki pada putaran ini

| Masalah                                                               | Dampak sebelumnya                   | Perbaikan                                                                               |
| --------------------------------------------------------------------- | ----------------------------------- | --------------------------------------------------------------------------------------- |
| `BusinessAnalysisManager` tidak di-import                             | "Buat proposal" pasti error         | Import diperbaiki + fallback dari hasil audit                                           |
| Skor lead tidak pernah dihitung otomatis                              | Lead tak bisa diurutkan             | `ProspectFitScorer` (dengan alasan per poin) dipanggil saat discovery dan setelah audit |
| Job memakai antrean `crawling/auditing/intelligence`                  | Worker standar tidak menjalankannya | Nama antrean bisa diatur, default `default`                                             |
| Email kontak tidak pernah diambil                                     | Tidak ada penerima outreach         | Crawler menyimpan email publik ke `lead_contacts`                                       |
| Discovery maks 20, tanpa paginasi/duplikat/penanganan error           | Hasil terbatas, error 500           | Hingga 60, dedupe place id + domain, pesan error jelas                                  |
| Halaman membungkus `<AppLayout>` dua kali (Phase 9: tiga kali)        | Sidebar ganda                       | Layout starter dipakai sekali                                                           |
| `route()` (Ziggy) dipakai di halaman Competitors, tidak ada di proyek | Halaman error                       | URL literal                                                                             |

## Belum ada / risiko yang harus Anda putuskan

1. **Ketentuan Google Places.** Ketentuan layanan Google Maps Platform membolehkan `place_id` disimpan tanpa batas, sedangkan koordinat hanya sementara (30 hari). Ringkasan pihak ketiga menyebut field lain tidak boleh disimpan. Menyimpan nama, alamat, telepon, dan website ke database lead bisa bertentangan dengan itu. Periksa ketentuan yang berlaku untuk akun Anda sebelum dipakai jangka panjang. Alternatif lebih aman: simpan `place_id`, ambil ulang detail saat dibutuhkan, dan simpan data hasil audit website milik lead.
2. **Biaya Google Places** per pencarian (field rating/website/telepon masuk SKU yang lebih mahal). Cek harga di akun Anda.
3. **Kepatuhan outreach.** Email dingin tetap tunduk pada aturan lokal (mis. UU PDP). Belum ada tautan berhenti berlangganan bertanda tangan; opt-out lewat balasan kata kunci.
4. **Harga di katalog adalah contoh.** Ganti di Services sebelum mengirim proposal.
5. **Skor adalah estimasi kecocokan**, bukan peluang closing. Bobotnya belum divalidasi terhadap hasil nyata.
6. **Cakupan blueprint.** Baru ada Prospect + sebagian Website/Competitor Intelligence. SEO keyword/Search Console, GEO, monitoring uptime/SSL/CWV, billing, dan multi-workspace belum ada.
7. **Belum teruji di runtime:** discovery nyata ke Google, crawl nyata, pengiriman email.

## Cara mulai

Lihat `phase-1-11-runbook.md`. Urutan cepat: isi `PROSPECTAI_GOOGLE_PLACES_KEY`, jalankan `php artisan queue:work`, buka Discover, cari "kategori + kota", centang audit otomatis, lalu buka Leads (urut skor).

## Mode sumber & pengaman biaya (putaran terbaru)

- **Tiga mode di Discover:** Google Places · Crawl website (tempel daftar URL, tanpa Google, tanpa biaya API) · Keduanya (Places lalu audit otomatis website yang ditemukan).
- **Penjaga kuota:** setiap permintaan ke Places API dicadangkan lebih dulu secara atomik (tabel `google_places_usage`, bulan menurut zona waktu Pasifik). Default: berhenti di `kuota gratis - margin 50` (950), jadi tidak ada tagihan dari app ini. Opsi "izinkan melewati kuota" hanya memperluas batas sebesar batas biaya tambahan (USD) yang Anda tetapkan. Saat batas tercapai, tidak ada permintaan yang dikirim ke Google.
- **Keterbatasan penjaga:** hanya menghitung permintaan dari aplikasi ini. Key yang dipakai di tempat lain, harga SKU yang berbeda dari yang Anda isi, atau perubahan harga Google tidak terlihat. Pasang juga batas kuota harian dan budget alert di Google Cloud (budget alert hanya memberi peringatan, bukan menghentikan).
- **Penyimpanan data Google, mode aman (default):** telepon, alamat, rating, jumlah ulasan, dan tautan Maps dihapus otomatis setelah 30 hari lewat `php artisan prospectai:purge-google-data` (terjadwal harian; butuh `schedule:work` atau cron). Yang tetap: `place_id`, nama, website, dan hasil audit/email dari website bisnis itu sendiri. Ini mengurangi risiko, bukan jaminan kepatuhan; nama dan website tetap data Google. Mode "penuh" menyimpan semuanya, pilih hanya setelah memastikan ketentuan Google.
- Skor yang sudah dihitung tetap tersimpan setelah data Google dihapus, tetapi penilaian ulang tidak lagi melihat telepon dan jumlah ulasan.

## Kontrol biaya AI (putaran terbaru)

- **Satu titik kendali** (`AiGate`, middleware HTTP global): semua panggilan ke `/v1/messages` (Claude) dan `/chat/completions` (OpenAI-compatible, termasuk OpenCode) melewatinya. Dicek: 6 titik panggilan AI di kode memakai salah satu endpoint itu.
- **AI mati secara bawaan.** Tidak ada permintaan ke penyedia AI sebelum Anda mengaktifkannya di Integrasi. Saat mati atau batas tercapai, proposal dibuat dari hasil audit (gratis).
- **Batas token per 5 jam dan mingguan** (bawaan 100.000 dan 500.000, input + output), dihitung dari angka pemakaian yang dilaporkan penyedia. Tercapai = permintaan tidak dikirim.
- **Cache:** analisis dengan input yang sama (penyedia + model + konteks ringkas) dipakai ulang selama 30 hari, termasuk saat AI mati.
- **Input dipangkas:** hanya 8 temuan terpenting, teks panjang dipotong, bukti mentah dibuang, batas karakter konteks. **Output dibatasi** (bawaan 900 token) di dua analyzer proposal; Phase 5-7 sudah memakai batas dari config-nya sendiri.
- Analisis kompetitor berbasis AI sekarang mati secara bawaan.
- **Batas:** (1) belum diuji di runtime; mekanisme middleware dicek pada source Laravel 13, bukan dijalankan. (2) Jika respons penyedia tidak berukuran terdeteksi, permintaan dihitung tetapi token dicatat 0 (penghitungan bisa kurang dari kenyataan). (3) `max_tokens` dikirim ke penyedia OpenAI-compatible; sebagian model baru menolaknya dan butuh `max_completion_tokens`; jika error, proposal otomatis jatuh ke mode gratis dengan pesan.

## Filter area & audit otomatis berprioritas (putaran terbaru)

- **Filter negara/kota (Google Places):** dipaksakan setelah hasil diterima, memakai komponen alamat terstruktur (kode negara, kota/kabupaten, kecamatan); bila komponen tidak ada, jatuh ke teks alamat. Kota induk cocok dengan kecamatannya ("Jakarta" cocok "Jakarta Selatan"), kota saudara tidak ("Jakarta Utara" ditolak). `regionCode` Google hanya kecenderungan, jadi hasil di luar area tetap menghabiskan kuota sebelum dibuang. Kolom `country` dan `city` lead kini diisi dari alamat sebenarnya (sebelumnya selalu "Indonesia" dan kota kosong).
- **Daftar negara** terbatas 10 pilihan (`PlaceArea::COUNTRIES`); tambah sesuai kebutuhan.
- **Mode crawl: Manual atau Otomatis.** Manual = tempel URL. Otomatis = sistem memilih website yang belum diaudit dari skor tertinggi, dibatasi per jalan (bawaan 10), per hari (bawaan 30), dan skor minimum. Tidak memakai AI. Tombol "Audit N teratas sekarang" memakai batas yang sama; jadwal per jam (`prospectai:auto-crawl`) mati secara bawaan dan butuh `schedule:work`/cron.
- **Pengaman:** lead tidak diantrekan dua kali selama job pertamanya menunggu (24 jam), maksimal 3 percobaan per lead. Aksi eksplisit (audit satu lead, tempel URL, Places + audit) tidak pernah diblokir batas, tetapi dihitung ke pemakaian hari ini.
- **Keterbatasan:** sebelum diaudit, skor hanya berdasar ulasan dan kontak (maksimum sekitar 40), sehingga urutan "potensi tertinggi" sebelum audit kasar; skor penuh baru ada setelah audit. Lead tanpa website tidak ikut audit otomatis. Hari dihitung menurut zona waktu aplikasi (`APP_TIMEZONE`, bawaan UTC): atur ke Asia/Jakarta jika ingin batas harian mengikuti hari lokal. Belum diuji di runtime.
