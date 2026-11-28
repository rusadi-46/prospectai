<?php

namespace App\Domain\Proposals\Services;

/**
 * All wording used by the template proposal, in Indonesian (id) and English (en).
 * Plain text with :placeholders — no AI involved, so output is predictable and every sentence can be edited by hand.
 */
class ProposalCopy
{
    public const LOCALES = ['id', 'en'];

    public static function locale(?string $locale): string
    {
        return in_array($locale, self::LOCALES, true) ? $locale : 'id';
    }

    /** @param array<string,scalar> $params */
    public static function t(string $locale, string $key, array $params = []): string
    {
        $text = self::STRINGS[self::locale($locale)][$key] ?? self::STRINGS['en'][$key] ?? $key;
        foreach ($params as $k => $v) {
            $text = str_replace(':'.$k, (string) $v, $text);
        }

        return $text;
    }

    /** Service wording by catalog code: name, why-we-suggest, deliverables, and a rough duration in weeks [min, max]. */
    public static function service(string $locale, string $key): ?array
    {
        $s = self::SERVICES[$key] ?? null;
        if (! $s) {
            return null;
        }
        $l = self::locale($locale);

        return ['name' => $s['name'][$l], 'why' => $s['why'][$l], 'deliverables' => $s['deliverables'][$l], 'weeks' => $s['weeks']];
    }

    /** Audit finding kinds (matched from the stored English audit text): label, why it matters, recommended fix. */
    public static function finding(string $locale, string $kind): ?array
    {
        $f = self::FINDINGS[$kind] ?? null;
        $l = self::locale($locale);

        return $f ? ['label' => $f['label'][$l], 'impact' => $f['impact'][$l], 'fix' => $f['fix'][$l]] : null;
    }

    private const STRINGS = [
        'id' => [
            'title' => 'Proposal Peningkatan Digital — :name',
            'summary_audited' => ':name saat ini memiliki website :url. Kami meninjau :pages halaman yang terbuka untuk publik dan menilai kondisi SEO, konten, dan aksesibilitasnya. Skor keseluruhan saat ini :score/100 (:band).',
            'summary_unaudited' => ':name memiliki website :url, tetapi audit teknis belum dilakukan. Proposal ini disusun dari informasi publik yang tersedia dan akan dipertajam setelah audit.',
            'summary_nosite' => 'Kami belum menemukan website resmi untuk :name pada profil publik yang kami tinjau. Hal ini membuka peluang untuk membangun kehadiran digital yang kuat sejak awal.',
            'summary_reviews' => 'Bisnis ini memiliki reputasi baik di Google (rating :rating dari :count ulasan), sehingga investasi pada website dan visibilitas pencarian berpeluang memberi hasil yang nyata.',
            'band_good' => 'baik', 'band_fair' => 'cukup', 'band_poor' => 'perlu perbaikan',
            'severity_critical' => 'Kritis', 'severity_high' => 'Tinggi', 'severity_medium' => 'Sedang', 'severity_low' => 'Rendah',
            'finding_line' => '[:severity] :label — :impact (:count halaman terdampak). Saran: :fix',
            'finding_line_single' => '[:severity] :label — :impact Saran: :fix',
            'speed_line' => 'Kecepatan halaman di perangkat seluler memperoleh skor :score/100 pada uji Lighthouse.',
            'tech_line' => 'Website berjalan di :cms; hal ini memengaruhi pilihan perawatan dan pengembangan.',
            'analytics_none' => 'Tidak terdeteksi alat analitik umum, sehingga hasil kunjungan dan konversi sulit diukur.',
            'nosite_line' => 'Belum ada website yang dapat ditinjau untuk bisnis ini.',
            'no_findings' => 'Tidak ditemukan masalah menonjol pada halaman yang ditinjau. Peluang utama ada pada pertumbuhan dan pengukuran.',
            'opp_line' => ':name — :why',
            'scope_header' => 'Ruang lingkup pekerjaan',
            'scope_service' => ':name:',
            'timeline' => 'Perkiraan pengerjaan :min–:max minggu sejak materi dan persetujuan diterima. Jadwal final dikonfirmasi setelah pertemuan penjajakan.',
            'timeline_tbc' => 'Dikonfirmasi setelah pertemuan penjajakan.',
            'investment' => 'Harga di bawah mengikuti katalog layanan kami dan dapat disesuaikan dengan kebutuhan setelah diskusi. Belum termasuk pajak kecuali dinyatakan lain.',
            'next_1' => 'Jadwalkan pertemuan singkat (30 menit) untuk memvalidasi temuan dan prioritas.',
            'next_2' => 'Sepakati ruang lingkup dan anggaran final.',
            'next_3' => 'Persetujuan proposal dan pembayaran uang muka, lalu pekerjaan dimulai.',
            'assume_1' => 'Proposal ini disusun dari informasi yang terbuka untuk publik dan hasil audit otomatis; temuan perlu divalidasi bersama klien.',
            'assume_2' => 'Hasil di mesin pencari bergantung pada banyak faktor di luar kendali kami; kami tidak menjanjikan peringkat tertentu.',
            'assume_3' => 'Materi (teks, foto, akses hosting/domain) disediakan klien tepat waktu.',
            'monthly' => 'per bulan',
            'notes' => 'Draf ini dibuat dari template tanpa AI berdasarkan hasil audit. Tinjau dan sesuaikan sebelum dikirim.',
            // Offer-letter sections (template without AI; same structure as the AI letter).
            'letter_title' => 'Proposal Perbaikan Website & Optimasi SEO',
            'letter_title_nosite' => 'Proposal Pembuatan Website & SEO Lokal',
            'opening' => 'Kami telah meninjau kehadiran online :name dan menemukan beberapa hal yang, bila diperbaiki, dapat membantu lebih banyak calon pelanggan menemukan dan menghubungi bisnis Bapak/Ibu. Proposal ini menyajikan temuan tersebut beserta rencana solusi dan estimasi biayanya.',
            'opening_nosite' => 'Saat ini calon pelanggan yang mencari :name secara online belum menemukan website resminya. Proposal ini menyajikan rencana agar bisnis Bapak/Ibu lebih mudah ditemukan dan dipercaya secara online.',
            'problem_many' => 'Kami menemukan hal ini di :count halaman. Perbaikannya: :fix',
            'problem_one' => 'Perbaikannya: :fix',
            'solution_explain' => 'Yang kami kerjakan: :items.',
            'closing' => 'Kami senang menjelaskan temuan ini secara langsung dalam pertemuan singkat tanpa biaya. Silakan balas surat ini atau hubungi kami pada waktu yang paling nyaman bagi Bapak/Ibu.',
            'p_nosite_title' => 'Belum ada website resmi',
            'p_nosite_text' => 'Calon pelanggan yang mencari bisnis Bapak/Ibu di internet hanya menemukan profil di platform lain, atau tidak menemukan apa pun.',
            'p_nosite_impact' => 'Calon pelanggan bisa memilih pesaing yang informasinya lebih lengkap dan lebih mudah dihubungi.',
            'p_speed_title' => 'Website lambat dibuka di ponsel',
            'p_speed_text' => 'Uji kecepatan memberi skor :score dari 100 untuk tampilan di ponsel.',
            'p_speed_impact' => 'Pengunjung cenderung menutup halaman yang lambat sebelum sempat melihat layanan Bapak/Ibu.',
            'p_analytics_title' => 'Belum ada pengukuran pengunjung',
            'p_analytics_text' => 'Kami tidak menemukan alat analitik yang umum dipakai di website.',
            'p_analytics_impact' => 'Sulit mengetahui dari mana pelanggan datang dan bagian mana yang perlu diperbaiki.',
            'phase_discovery' => 'Discovery & perencanaan',
            'phase_discovery_do' => 'Briefing, pengumpulan materi dan akses, rencana halaman dan prioritas perbaikan.',
            'phase_launch' => 'Uji & peluncuran',
            'phase_launch_do' => 'Uji di desktop dan ponsel, perbaikan akhir, serah terima dan panduan singkat.',
            'period_week' => 'Minggu :a',
            'period_weeks' => 'Minggu :a–:b',
            'period_monthly' => 'Bulanan (mulai setelah peluncuran)',
            'timeline_total' => 'Total perkiraan :weeks minggu sejak materi dan persetujuan diterima. Jadwal final dikonfirmasi setelah pertemuan penjajakan.',
        ],
        'en' => [
            'title' => 'Digital Improvement Proposal — :name',
            'summary_audited' => ':name currently operates the website :url. We reviewed :pages publicly accessible page(s) and assessed SEO, content and accessibility. The current overall score is :score/100 (:band).',
            'summary_unaudited' => ':name has a website at :url, but a technical audit has not been run yet. This proposal is based on publicly available information and will be refined after an audit.',
            'summary_nosite' => 'We could not find an official website for :name in the public profiles we reviewed. This is an opportunity to build a strong digital presence from the start.',
            'summary_reviews' => 'The business has a strong reputation on Google (rating :rating from :count reviews), so investing in its website and search visibility is likely to produce tangible returns.',
            'band_good' => 'good', 'band_fair' => 'fair', 'band_poor' => 'needs improvement',
            'severity_critical' => 'Critical', 'severity_high' => 'High', 'severity_medium' => 'Medium', 'severity_low' => 'Low',
            'finding_line' => '[:severity] :label — :impact (:count pages affected). Recommendation: :fix',
            'finding_line_single' => '[:severity] :label — :impact Recommendation: :fix',
            'speed_line' => 'Mobile page speed scored :score/100 in a Lighthouse test.',
            'tech_line' => 'The website runs on :cms, which shapes maintenance and development options.',
            'analytics_none' => 'No common analytics tool was detected, so visits and conversions are hard to measure.',
            'nosite_line' => 'There is no website to review for this business yet.',
            'no_findings' => 'No standout issues were found on the pages reviewed. The main opportunity lies in growth and measurement.',
            'opp_line' => ':name — :why',
            'scope_header' => 'Scope of work',
            'scope_service' => ':name:',
            'timeline' => 'Estimated delivery is :min–:max weeks after materials and approval are received. The final schedule is confirmed after a discovery meeting.',
            'timeline_tbc' => 'To be confirmed after a discovery meeting.',
            'investment' => 'Prices below follow our service catalogue and can be adjusted to your needs after discussion. Taxes are excluded unless stated otherwise.',
            'next_1' => 'Schedule a short (30-minute) call to validate the findings and priorities.',
            'next_2' => 'Agree on the final scope and budget.',
            'next_3' => 'Proposal approval and down payment, then work begins.',
            'assume_1' => 'This proposal is based on publicly available information and an automated audit; findings should be validated with the client.',
            'assume_2' => 'Search results depend on many factors outside our control; we do not guarantee specific rankings.',
            'assume_3' => 'The client provides materials (copy, photos, hosting/domain access) on time.',
            'monthly' => 'per month',
            'notes' => 'This draft was generated from a template (no AI) using audit results. Review and adjust before sending.',
            'letter_title' => 'Website Improvement & SEO Optimization Proposal',
            'letter_title_nosite' => 'Website Development & Local SEO Proposal',
            'opening' => 'We reviewed the online presence of :name and found a few things that, once fixed, can help more potential customers find and contact your business. This proposal sets out those findings together with the proposed solution and cost estimate.',
            'opening_nosite' => 'Right now, people looking for :name online cannot find an official website. This proposal sets out a plan to make your business easier to find and to trust online.',
            'problem_many' => 'We found this on :count pages. The fix: :fix',
            'problem_one' => 'The fix: :fix',
            'solution_explain' => 'What we do: :items.',
            'closing' => 'We would be glad to walk you through these findings in a short, free call. Simply reply to this letter or contact us at a time that suits you.',
            'p_nosite_title' => 'No official website yet',
            'p_nosite_text' => 'People searching for your business online only find profiles on other platforms, or nothing at all.',
            'p_nosite_impact' => 'Potential customers may choose a competitor whose information is more complete and easier to reach.',
            'p_speed_title' => 'The website loads slowly on phones',
            'p_speed_text' => 'A speed test scored the mobile version :score out of 100.',
            'p_speed_impact' => 'Visitors tend to leave a slow page before they see what you offer.',
            'p_analytics_title' => 'Visits are not being measured',
            'p_analytics_text' => 'We did not find a common analytics tool on the website.',
            'p_analytics_impact' => 'It is hard to know where customers come from and what to improve.',
            'phase_discovery' => 'Discovery & planning',
            'phase_discovery_do' => 'Briefing, collecting materials and access, page plan and fix priorities.',
            'phase_launch' => 'Testing & launch',
            'phase_launch_do' => 'Desktop and mobile testing, final fixes, handover and a short guide.',
            'period_week' => 'Week :a',
            'period_weeks' => 'Weeks :a–:b',
            'period_monthly' => 'Monthly (after launch)',
            'timeline_total' => 'Estimated :weeks weeks in total after materials and approval are received. The final schedule is confirmed after a discovery meeting.',
        ],
    ];

    private const FINDINGS = [
        'no_pages' => [
            'label' => ['id' => 'Halaman tidak dapat dibaca', 'en' => 'No crawlable pages'],
            'impact' => ['id' => 'mesin pencari dan pengunjung mungkin tidak dapat mengakses website.', 'en' => 'search engines and visitors may not be able to reach the website.'],
            'fix' => ['id' => 'pastikan alamat website benar dan dapat diakses publik.', 'en' => 'verify the website address and public accessibility.'],
        ],
        'http_error' => [
            'label' => ['id' => 'Halaman menghasilkan error HTTP', 'en' => 'Pages returning HTTP errors'],
            'impact' => ['id' => 'pengunjung melihat halaman rusak dan mesin pencari menurunkan kepercayaan.', 'en' => 'visitors see broken pages and search engines lose trust.'],
            'fix' => ['id' => 'perbaiki respons server atau arahkan ke halaman yang relevan.', 'en' => 'fix the server response or redirect to a relevant page.'],
        ],
        'title' => [
            'label' => ['id' => 'Judul halaman (title) kosong', 'en' => 'Missing page titles'],
            'impact' => ['id' => 'judul adalah faktor utama tampilan dan peringkat di hasil pencarian.', 'en' => 'titles are a primary factor in search appearance and ranking.'],
            'fix' => ['id' => 'tambahkan judul unik yang menggambarkan isi tiap halaman.', 'en' => 'add a unique, descriptive title to every page.'],
        ],
        'meta' => [
            'label' => ['id' => 'Meta description kosong', 'en' => 'Missing meta descriptions'],
            'impact' => ['id' => 'ringkasan di hasil pencarian menjadi acak sehingga rasio klik menurun.', 'en' => 'search snippets become arbitrary, lowering click-through.'],
            'fix' => ['id' => 'tulis ringkasan khas untuk tiap halaman.', 'en' => 'write a distinct summary for each page.'],
        ],
        'h1' => [
            'label' => ['id' => 'Heading utama (H1) tidak ada', 'en' => 'Missing H1 headings'],
            'impact' => ['id' => 'struktur halaman kurang jelas bagi pembaca dan mesin pencari.', 'en' => 'page structure is unclear to readers and search engines.'],
            'fix' => ['id' => 'gunakan satu heading utama yang menjelaskan topik halaman.', 'en' => 'use one clear primary heading describing the page topic.'],
        ],
        'multi_h1' => [
            'label' => ['id' => 'Lebih dari satu H1', 'en' => 'Multiple H1 headings'],
            'impact' => ['id' => 'hierarki judul membingungkan.', 'en' => 'heading hierarchy is confusing.'],
            'fix' => ['id' => 'rapikan hierarki heading.', 'en' => 'tidy the heading hierarchy.'],
        ],
        'canonical' => [
            'label' => ['id' => 'URL kanonis tidak terdeteksi', 'en' => 'Canonical URL not detected'],
            'impact' => ['id' => 'risiko konten ganda dan sinyal peringkat yang terbagi.', 'en' => 'risk of duplicate content and diluted ranking signals.'],
            'fix' => ['id' => 'tambahkan tag canonical pada halaman yang dapat diindeks.', 'en' => 'add canonical tags on indexable pages.'],
        ],
        'alt' => [
            'label' => ['id' => 'Gambar tanpa teks alternatif', 'en' => 'Images without alt text'],
            'impact' => ['id' => 'mengurangi aksesibilitas dan peluang muncul di pencarian gambar.', 'en' => 'reduces accessibility and image-search visibility.'],
            'fix' => ['id' => 'beri teks alternatif yang bermakna pada gambar informatif.', 'en' => 'add meaningful alt text to informative images.'],
        ],
        'thin' => [
            'label' => ['id' => 'Isi teks halaman sangat sedikit', 'en' => 'Thin page content'],
            'impact' => ['id' => 'halaman sulit menjawab maksud pencarian pengunjung.', 'en' => 'pages struggle to answer visitors\' search intent.'],
            'fix' => ['id' => 'lengkapi dengan informasi yang berguna dan spesifik.', 'en' => 'expand with useful, specific information.'],
        ],
    ];

    private const SERVICES = [
        'web_development' => [
            'name' => ['id' => 'Pembuatan Website Company Profile', 'en' => 'Company Profile Website Development'],
            'why' => ['id' => 'calon pelanggan punya tempat resmi untuk melihat layanan Anda dan langsung menghubungi Anda.', 'en' => 'potential customers get one official place to see your services and contact you directly.'],
            'deliverables' => ['id' => ['Desain responsif (seluler dan desktop)', 'Halaman utama, layanan, tentang, dan kontak', 'Dasar SEO on-page dan kecepatan', 'Formulir kontak dan tombol WhatsApp', 'Pelatihan singkat pengelolaan konten'], 'en' => ['Responsive design (mobile and desktop)', 'Home, services, about and contact pages', 'On-page SEO and speed fundamentals', 'Contact form and WhatsApp button', 'Short content-management training']],
            'weeks' => [3, 5],
        ],
        'website_redesign' => [
            'name' => ['id' => 'Redesign & Perbaikan Website (UX)', 'en' => 'Website Redesign & UX Improvement'],
            'why' => ['id' => 'tampilan yang lebih mudah dipakai membantu lebih banyak pengunjung menemukan informasi dan menghubungi Anda.', 'en' => 'an easier-to-use site helps more visitors find what they need and get in touch.'],
            'deliverables' => ['id' => ['Tinjauan UX dan alur pengunjung', 'Perbaikan tata letak dan navigasi', 'Perbaikan aksesibilitas (teks alternatif, kontras)', 'Pengujian di berbagai perangkat'], 'en' => ['UX and visitor-flow review', 'Layout and navigation improvements', 'Accessibility fixes (alt text, contrast)', 'Cross-device testing']],
            'weeks' => [3, 6],
        ],
        'seo_geo' => [
            'name' => ['id' => 'SEO Teknis & Optimasi Konten (SEO/GEO)', 'en' => 'Technical SEO & Content Optimisation (SEO/GEO)'],
            'why' => ['id' => 'halaman menjadi lebih mudah dipahami mesin pencari dan pencarian berbasis AI, sehingga peluang ditemukan calon pelanggan lebih besar. Peringkat tertentu tidak bisa dijanjikan siapa pun.', 'en' => 'pages become easier for search engines and AI search to understand, which improves the chance of being found. No one can promise a specific ranking.'],
            'deliverables' => ['id' => ['Perbaikan title, meta description, dan heading', 'Penambahan canonical dan data terstruktur', 'Optimasi konten halaman utama', 'Laporan sebelum–sesudah'], 'en' => ['Title, meta description and heading fixes', 'Canonical tags and structured data', 'Core-page content optimisation', 'Before/after report']],
            'weeks' => [2, 4],
        ],
        'local_seo' => [
            'name' => ['id' => 'SEO Lokal & Google Business Profile', 'en' => 'Local SEO & Google Business Profile'],
            'why' => ['id' => 'profil bisnis yang lengkap membantu bisnis muncul saat calon pelanggan mencari di sekitar mereka.', 'en' => 'a complete business profile helps the business appear when nearby customers search.'],
            'deliverables' => ['id' => ['Optimasi Google Business Profile', 'Konsistensi nama, alamat, dan telepon', 'Strategi ulasan pelanggan', 'Laporan bulanan'], 'en' => ['Google Business Profile optimisation', 'Name, address and phone consistency', 'Customer-review strategy', 'Monthly report']],
            'weeks' => [2, 3],
        ],
        'analytics_setup' => [
            'name' => ['id' => 'Setup Analytics & Tracking Konversi', 'en' => 'Analytics & Conversion Tracking Setup'],
            'why' => ['id' => 'tanpa data, sulit mengetahui sumber pelanggan dan apa yang perlu diperbaiki.', 'en' => 'without data it is hard to know where customers come from and what to improve.'],
            'deliverables' => ['id' => ['Pemasangan Google Analytics 4 dan Tag Manager', 'Pelacakan formulir, klik telepon/WhatsApp', 'Dasbor ringkas'], 'en' => ['Google Analytics 4 and Tag Manager setup', 'Form, phone and WhatsApp click tracking', 'Summary dashboard']],
            'weeks' => [1, 2],
        ],
        'maintenance' => [
            'name' => ['id' => 'Maintenance Website (WordPress)', 'en' => 'Website Maintenance (WordPress)'],
            'why' => ['id' => 'pembaruan, cadangan, dan pemeriksaan keamanan rutin menjaga website tetap aman dan cepat.', 'en' => 'regular updates, backups and security checks keep the website safe and fast.'],
            'deliverables' => ['id' => ['Pembaruan inti, tema, dan plugin', 'Cadangan terjadwal', 'Pemeriksaan keamanan dan uptime', 'Laporan bulanan'], 'en' => ['Core, theme and plugin updates', 'Scheduled backups', 'Security and uptime checks', 'Monthly report']],
            'weeks' => [1, 1],
        ],
        'ai_chatbot' => [
            'name' => ['id' => 'Chatbot Layanan Pelanggan', 'en' => 'Customer Service Chatbot'],
            'why' => ['id' => 'pertanyaan umum tetap terjawab di luar jam kerja, dan kontak calon pelanggan tercatat untuk Anda tindak lanjuti.', 'en' => 'common questions are answered after hours, and prospect contact details are recorded for your follow-up.'],
            'deliverables' => ['id' => ['Penyusunan basis pengetahuan dari FAQ', 'Integrasi di website / WhatsApp', 'Alur serah-terima ke staf', 'Pengujian dan penyesuaian'], 'en' => ['Knowledge base built from your FAQs', 'Website / WhatsApp integration', 'Hand-off flow to staff', 'Testing and tuning']],
            'weeks' => [2, 3],
        ],
    ];
}
