# Alur ProspectAI dan Catatan Perubahan

Tanggal: 5 November 2026. Dokumen ini merangkum alur aplikasi setelah dirampingkan, apa yang berubah, apa yang diarsipkan,
dan apa yang belum diuji. Detail teknis per halaman tetap di [`APP-FLOW.md`](APP-FLOW.md).

## Tujuan

Cari calon klien → lihat kekurangan websitenya → pilih yang paling potensial → kirim proposal penawaran kerja sama.
Semua yang tidak membantu alur ini diarsipkan supaya project awal tetap sederhana.

## Alur kerja

```mermaid
flowchart TD
    D1["Discover<br/>Otomatis (Claude cari website) · Tempel URL · Google Business"] --> L[Lead tersimpan + skor awal]
    L --> C[Crawl & audit otomatis<br/>queue worker, 1 website / 20 dtk]
    C --> I[Intelligence otomatis<br/>teknologi, rekomendasi layanan, skor ulang]
    I -. dicentang di Discover .-> A[Analisis AI<br/>hanya skor ≥ batas]
    I --> LD[Detail Lead<br/>temuan, layanan yang bisa ditawarkan, kompetitor]
    A --> LD
    LD --> P{Proposal penawaran}
    P -->|Buat dengan AI| P1[Claude menulis surat dari temuan]
    P -->|Tulis manual| P2[Surat terisi dari temuan, tanpa AI]
    P -->|Unggah file| P3[PDF / Word buatan sendiri]
    P1 --> E[Edit → Setujui → Cetak / PDF]
    P2 --> E
    P3 --> E
    E --> O[Outreach: draf email → setujui → kirim]
    O --> PL[Pipeline: deal, menang / kalah]
```

### Langkah demi langkah

1. **Discover** (`/discovery`): pilih satu dari tiga mode.
   - **Otomatis**: tulis jenis bisnis dan kota. Claude mencari website bisnisnya (±20–60 dtk, ±7–12 ribu token). Butuh AI aktif.
   - **Tempel URL**: daftar website sendiri. Gratis, tanpa AI.
   - **Google Business**: Google Places API. Hanya tampil bila key diisi.
   - Opsional: centang **Analisis AI setelah audit** dan pilih skor minimum.
2. **Crawl & audit** berjalan otomatis di queue. Status lead berubah `Baru → Teraudit`.
3. **Leads** (`/leads`): urutkan berdasar skor. Detail lead menampilkan temuan audit, layanan yang bisa ditawarkan,
   tombol **Bandingkan kompetitor**, dan kartu **Proposal penawaran**.
4. **Proposal**: pilih bahasa, lalu **Buat dengan AI**, **Tulis manual**, atau **Unggah file**. Edit, setujui, cetak/PDF.
5. **Follow-up**: Outreach (satu email per proposal, dua kali persetujuan manusia), Campaigns (email berurutan), Pipeline (deal).

## Format proposal profesional

AI dan manual menghasilkan struktur surat yang sama, sehingga satu editor dan satu template cetak berlaku untuk keduanya:

| Bagian | Isi | Sumber |
|---|---|---|
| Sampul | Nama perusahaan pengirim, judul, klien, nomor, tanggal, masa berlaku | `PROSPECTAI_COMPANY_*`, data proposal |
| Kepada Yth. + Pembuka | Alasan menghubungi, satu observasi konkret | AI atau template |
| 01 Landasan | Apa yang ditinjau dan kondisinya dalam bahasa sehari-hari | AI atau template (skor audit) |
| 02 Temuan | Tiap masalah: penjelasan + **dampaknya bagi bisnis** | AI atau template (temuan audit dikelompokkan) |
| 03 Solusi | Tiap solusi: yang dikerjakan + **hasil yang diharapkan** | AI atau template (rekomendasi layanan) |
| 04 Ruang lingkup & jadwal | Deliverable per layanan, perkiraan minggu | Template, **tidak pernah dari AI** |
| 05 Investasi | Tabel layanan, harga, diskon, pajak, total | Katalog layanan, **tidak pernah dari AI** |
| 06 Langkah berikutnya, Penutup, Tanda tangan | Ajakan bertindak yang tidak memaksa | AI atau template |

Aturan untuk AI: hanya memakai bukti audit, tanpa angka/peringkat/janji karangan, tanpa layanan di luar katalog.
Catatan internal ("tinjau sebelum kirim") tidak lagi ikut tercetak; label DRAF hanya muncul selama status masih draf.

## Fitur yang dipakai vs diarsipkan

| Fitur | Status | Alasan |
|---|---|---|
| Overview, Discover, Leads, Proposals, Services, Outreach, Queue, Integrasi | **Dipakai** | Inti alur |
| Pipeline, Campaigns, Bandingkan kompetitor | **Dipakai** (dipilih pemilik project) | Follow-up dan penguat proposal |
| Intelligence (mesin) | **Dipakai, otomatis** | Deteksi teknologi + rekomendasi layanan dipakai skor dan proposal |
| Halaman `/intelligence` | Diarsipkan | Hanya tabel ulang dari data yang sama; informasinya sudah di detail Lead |
| Otomasi & AI: Automation Dashboard, Workflows, Approvals, Governance, Prompts | Diarsipkan | Tidak tersambung ke alur cari klien → proposal; "Prompts" disimpan tapi tidak pernah dipakai AI |
| AI Skills, Humanize, Guardrails, red-team, budget per workspace | Diarsipkan | Tidak punya tampilan atau tidak dipakai fitur lain |
| Izin `workflow.*` + perintah `prospectai:grant-permissions` | Diarsipkan | Hanya menjaga menu yang diarsipkan |
| Halaman CRM | Diarsipkan | Tidak ada di menu; status lead sudah ditampilkan di Leads/Overview (model `CrmActivity` tetap dipakai untuk riwayat aktivitas) |
| Proposal Builder (`/sales/proposals/create`) | Diarsipkan | Duplikat jalur manual; diganti "Tulis manual" + halaman Edit |
| Pencarian Brave / Google Custom Search | Dihapus | Diganti mode Otomatis (Claude) |

File yang diarsipkan ada di `_archive/` dengan struktur folder asli, **tidak dihapus**. Tabel database lama dibiarkan.
Cara memulihkan ada di `_archive/README.md`.

## Ringkasan perubahan teknis

### Koneksi Claude tanpa API key
- `ClaudeClient`: transport `cli` (default, `claude -p`, profil `claude-personal`/`claude` via `CLAUDE_CONFIG_DIR`) atau `api`.
- Panggilan headless tanpa tools/MCP/CLAUDE.md; overhead ±620 token. WebSearch hanya diaktifkan untuk mode Otomatis.
- Perbaikan: di `php artisan serve`, `PATH` dan `HOME` tidak sampai ke proses anak, sehingga CLI "tidak ditemukan".
  Kini path binary dicari sendiri dan `PATH`/`HOME` diteruskan eksplisit.
- Semua panggilan melewati `AiGate` (saklar on/off, batas token per 5 jam dan mingguan) dan dicatat per profil di `ai_usage_profiles`.
- `php artisan prospectai:claude-check` untuk uji koneksi.

### Discover
- Tiga mode: Otomatis (`ClaudeBusinessFinder` + `DiscoverWithClaudeJob`), Tempel URL, Google Business.
- Banner progres pencarian (polling 4 dtk), opsi Analisis AI setelah audit (`AnalyzeLeadJob`, ambang skor + batas jumlah).

### Proposal
- `ProposalAiWriter`: satu panggilan AI menulis narasi; harga/lingkup/jadwal dari `ProposalTemplateBuilder`.
- `ProposalTemplateBuilder` kini menghasilkan struktur surat yang sama (tanpa AI).
- Detail lead: kartu Proposal penawaran dengan tiga pilihan dan pilihan bahasa.
- Editor per bagian surat; template cetak baru (`resources/views/sales/proposal-print.blade.php`).
- Halaman Edit punya panel **Bantuan AI**:
  - **Tulis ulang dengan AI** (`POST /proposals/{id}/ai-rewrite`): narasi baru dari temuan + instruksi opsional (nada, fokus);
    item harga, lingkup, dan jadwal tidak diubah. Uji: 17 dtk, ±5,3 ribu token.
  - **Periksa dengan AI** (`POST /proposals/{id}/ai-review`): diangkat dari skill arsip `proposal_scope_review`; menandai
    kalimat ambigu, deliverable yang hilang, ketergantungan pada klien, klaim tanpa bukti, dan ketidakcocokan harga–lingkup.
    Hasil disimpan di draf (`content.ai_review`) dan tampil di panel. Uji: 14 dtk, ±5,2 ribu token, 6 catatan relevan.

### Struktur kode
- Rute digabung ke `routes/prospectai.php` (117 rute, sebelumnya 150), dikelompokkan per langkah alur.
- Menu: **Cari klien** (Overview, Discover, Leads) · **Penawaran** (Proposals, Services & harga) · **Follow-up** (Outreach, Campaigns, Pipeline).
- Dashboard: kartu "Misi awal" lebih terang; status AI menyebut mode, model, profil, dan sisa token.

## Tambahan untuk mendapatkan klien (5 November 2026)

| Fitur | Di mana | Catatan |
|---|---|---|
| Kontak WhatsApp, telepon, sosmed dari website | Detail Lead → Kontak; pesan WA memakai 2 masalah teratas | `ReachabilityExtractor`; isi lead lama: `php artisan prospectai:backfill-reach` (21 lead terisi) |
| Link proposal online + pelacakan | Detail proposal → "Link proposal online" | `/p/{token}`; dibuka/jawaban (Setuju, Call, Pertanyaan, Belum) tercatat di `proposal_events` dan aktivitas lead |
| Follow-up otomatis H+3 dan H+7 | Overview → "Follow-up hari ini" | Dibuat saat link dibagikan atau email proposal terkirim; selesai otomatis saat klien menjawab |
| PageSpeed Insights + screenshot beranda | Proposal (bagian Landasan) | Butuh `PROSPECTAI_PAGESPEED_KEY`; tanpa key fitur diam |
| Halaman audit gratis | `/audit-gratis` (tautan di Integrasi) | Honeypot, jeda minimal, 3/jam per IP, batas harian global |
| Profil perusahaan & bukti sosial | Integrasi → "Profil perusahaan untuk proposal" | Tercetak di sampul, "Mengapa memilih kami", tanda tangan |
| Perbaikan template | Proposal | Periode "(per bulan)" di nama layanan; kalimat hasil tanpa janji |

## Format proposal mengikuti referensi agensi

Acuan: `Proposal_Kamala_Home_ID.docx` dan `Proposal_Kamala_Home_EN.docx`. Berlaku untuk proposal AI dan manual, ID dan EN.

| Bagian (ID / EN) | Isi | Sumber data |
|---|---|---|
| Sampul | Nama brand klien, domain, judul pekerjaan, Disiapkan oleh / Prepared by, Ditujukan kepada / Submitted to, tanggal | Lead + profil perusahaan |
| 1. Latar Belakang / Executive Summary | Pembuka + kondisi saat ini + screenshot beranda (bila ada PageSpeed) | AI atau template |
| 2. Audit Website Saat Ini / Current Website Audit | Tabel No · Kategori Masalah · Keterangan · Dampak (TINGGI/SEDANG/RENDAH berwarna) | Temuan audit (maks. 8) |
| 3. Solusi & Pendekatan / Proposed Solution & Approach | Sub-bagian 3.1, 3.2 … per layanan: pendekatan, poin pekerjaan, hasil yang diharapkan | Satu per layanan yang ditagih |
| 4. Timeline Pengerjaan / Project Timeline | Tabel Periode · Fase · Deliverable (discovery → layanan → uji & peluncuran → bulanan) | Katalog layanan, bukan AI |
| 5. Estimasi Biaya / Investment Estimate | Tabel IDR (+ USD bila `PROSPECTAI_PROPOSAL_USD_RATE` diisi), baris TOTAL, catatan | Katalog harga, bukan AI |
| 6. Mengapa Memilih Kami? / Why Partner With Us? | Keunggulan (poin), portofolio, testimoni | Integrasi → Profil perusahaan |
| 7. Langkah Selanjutnya / Next Steps | Poin langkah, penutup, kontak, tanda tangan | AI atau template |

Warna navy `#1B3A5C` dan emas `#C9A84C`, font Arial, seperti referensi. Baris "Target KPI" dari referensi sengaja tidak dibuat
otomatis karena berisi janji angka yang tidak didukung data audit; tulis manual di catatan bila memang disepakati.
Editor proposal kini punya pilihan dampak per masalah, poin pekerjaan per solusi, dan tabel fase timeline.

## Verifikasi

| Yang diuji | Hasil |
|---|---|
| Panggilan Claude lewat `artisan serve` (request web sungguhan) | Berhasil setelah perbaikan PATH/HOME |
| Pencarian Otomatis dari PHP (bengkel mobil, Surabaya) | 5 website dalam 17 dtk, 7.114 token, tanpa direktori |
| Proposal AI (DC Beauty Clinic) | 12 dtk, 3.864 token; masalah + dampak, solusi + hasil, tanpa angka karangan |
| Proposal manual (DC Beauty Clinic) | 3 temuan, 3 solusi, 3 item harga; template cetak ter-render |
| Unit test ProspectAI | Lulus kecuali `LeadScoringServiceTest` (gagal sejak sebelum perubahan) |
| Feature test | Tidak bisa jalan di mesin ini: ekstensi `pdo_sqlite` tidak terpasang |
| Build frontend + TypeScript | Bersih |

## Belum diuji

- Alur Otomatis penuh dari tombol di UI (pencarian → lead → crawl → analisis AI) karena akan membuat lead sungguhan.
- Tampilan baru di browser (Discover, Lead, Proposal, Edit, cetak/PDF, Integrasi, sidebar).
- Transport `api` dengan API key sungguhan, termasuk web search lewat API.
- Mode Google Business (butuh key).

## Yang perlu dilakukan setelah menarik perubahan ini

```bash
php artisan migrate            # tabel ai_usage_profiles & ai_usage_windows (bila belum)
php artisan config:clear
npm run build
php artisan queue:restart      # lalu jalankan lagi: php artisan queue:work
php artisan prospectai:claude-check
```

Isi `PROSPECTAI_COMPANY_NAME` (dan email/telepon/website) di `.env` agar sampul dan tanda tangan proposal lengkap.
