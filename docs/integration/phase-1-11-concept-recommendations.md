# Rekomendasi konsep (untuk dicek, belum divalidasi)

Semua poin di bawah adalah gagasan untuk diuji, bukan fakta pasar.

1. **Audit gratis sebagai umpan (inbound).** Halaman publik kecil: calon klien memasukkan URL websitenya, mendapat ringkasan audit, lalu meninggalkan kontak. Mesin audit dan pengaman SSRF sudah ada; yang perlu ditambah: rate limit, captcha, dan persetujuan penggunaan data. Lead inbound biasanya lebih hangat daripada pesan dingin.
2. **Laporan mini sekali kirim.** Dari audit tanpa AI, buat satu halaman ringkas (3 temuan terpenting + 1 penawaran) yang bisa dikirim lewat WhatsApp atau email. Ini yang membuat penerima membalas.
3. **WhatsApp-first untuk pasar Indonesia.** Tombol WhatsApp manual sudah ada. Tambahan yang masuk akal: templat pesan per jenis temuan, dan pencatatan balasan manual.
4. **Paket layanan tetap (productized).** Harga dan lingkup tetap untuk 2-3 paket (mis. audit + perbaikan SEO dasar). Mengurangi waktu menyusun proposal dan mempermudah menjawab "berapa biayanya".
5. **Ukur corong sendiri sebelum menambah fitur.** Lead -> dihubungi -> membalas -> meeting -> menang, plus waktu ke balasan pertama. Tunda GEO, billing, dan multi-workspace sampai ada beberapa klien berbayar dari alur ini.
6. **Sumber lead tanpa biaya Google.** Impor CSV (belum dibangun), OpenStreetMap (data tidak selengkap Google), direktori yang mengizinkan penggunaan, dan daftar dari jejaring sendiri.
7. **AI di langkah terakhir saja.** Penilaian, pengurutan, dan temuan audit tetap aturan deterministik (gratis). Pakai AI hanya untuk merapikan pesan atau ringkasan, satu kali per lead, dengan model kecil.
