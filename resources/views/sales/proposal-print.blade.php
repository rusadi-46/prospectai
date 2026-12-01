@php
    /*
     * Proposal document, used for the internal print view and the client's online link (/p/{token}).
     * Layout follows the agency reference (Proposal_Kamala_Home_ID/EN.docx): cover, numbered sections, audit table
     * with impact levels, solution sub-sections, timeline table, cost table, why us, next steps. Navy + gold, Arial.
     */
    $c = $proposal->content ?? [];
    $lc = in_array($c['locale'] ?? null, ['id', 'en'], true) ? $c['locale'] : 'id';
    $co = array_filter((array) ($company ?? config('prospectai.company', [])), fn ($v) => $v !== null && $v !== '' && $v !== []);
    $public = $public ?? false;
    $screenshot = $screenshot ?? null;
    $usdRate = (float) config('prospectai.proposal_usd_rate', 0);
    $T = [
        'id' => [
            'kicker' => 'Proposal Penawaran Kerja Sama', 'by' => 'Disiapkan oleh:', 'for' => 'Ditujukan kepada:', 'date' => 'Tanggal', 'number' => 'No.', 'valid' => 'Berlaku sampai',
            's_background' => 'Latar Belakang', 's_audit' => 'Audit Website Saat Ini', 's_solution' => 'Solusi & Pendekatan', 's_timeline' => 'Timeline Pengerjaan',
            's_cost' => 'Estimasi Biaya', 's_why' => 'Mengapa Memilih Kami?', 's_next' => 'Langkah Selanjutnya', 's_notes' => 'Catatan Tambahan',
            'audit_intro' => 'Berikut adalah temuan utama dari pemeriksaan teknis dan konten terhadap website :site:',
            'no' => 'No', 'category' => 'Kategori Masalah', 'detail' => 'Keterangan', 'impact' => 'Dampak',
            'high' => 'TINGGI', 'medium' => 'SEDANG', 'low' => 'RENDAH',
            'result' => 'Hasil yang diharapkan', 'timeline_intro' => 'Rencana pengerjaan dengan rincian sebagai berikut:',
            'period' => 'Periode', 'phase' => 'Fase', 'deliverable' => 'Deliverable',
            'cost_intro' => 'Estimasi biaya di bawah ini dapat disesuaikan dengan kebutuhan spesifik setelah diskusi.',
            'service' => 'Layanan', 'idr' => 'Estimasi (IDR)', 'usd' => 'Estimasi (USD)', 'subtotal' => 'Subtotal', 'discount' => 'Diskon', 'tax' => 'Pajak', 'total' => 'TOTAL ESTIMASI',
            'note' => 'Catatan', 'rate' => 'Kurs USD 1 = Rp :rate.', 'experience' => 'Pengalaman kami', 'testimonials' => 'Kata klien kami',
            'next_intro' => 'Untuk melanjutkan kerja sama ini, berikut langkah yang kami rekomendasikan:',
            'contact' => 'Hubungi kami untuk diskusi lebih lanjut:', 'regards' => 'Hormat kami,',
            'shot' => 'Tampilan beranda di ponsel saat kami tinjau', 'speed' => 'skor kecepatan',
            'summary' => 'Ringkasan', 'assessment' => 'Temuan & Kondisi Saat Ini', 'opps' => 'Peluang & Rekomendasi', 'scope' => 'Ruang Lingkup', 'assume' => 'Asumsi & Batasan',
            'print' => 'Cetak / Simpan PDF', 'draft' => 'DRAF: belum dikirim ke klien. Tinjau isi, harga, dan pajak sebelum mengirim.', 'page' => 'Halaman',
            'respond' => 'Bagaimana tanggapan Anda?', 'r_accept' => 'Saya setuju, lanjutkan', 'r_call' => 'Jadwalkan call dulu', 'r_decline' => 'Belum sekarang', 'r_question' => 'Kirim pertanyaan',
            'r_name' => 'Nama Anda (opsional)', 'r_message' => 'Pertanyaan atau catatan',
            'thanks' => ['accept' => 'Terima kasih! Kami akan menghubungi Anda untuk langkah berikutnya.', 'call' => 'Terima kasih. Kami akan menghubungi Anda untuk menjadwalkan call.', 'question' => 'Pertanyaan Anda sudah kami terima dan akan segera kami jawab.', 'decline' => 'Terima kasih atas waktunya. Silakan hubungi kami kapan pun bila berubah pikiran.'],
            'answered' => 'Tanggapan Anda sudah kami terima',
        ],
        'en' => [
            'kicker' => 'Partnership Proposal', 'by' => 'Prepared by:', 'for' => 'Submitted to:', 'date' => 'Date', 'number' => 'No.', 'valid' => 'Valid until',
            's_background' => 'Executive Summary', 's_audit' => 'Current Website Audit', 's_solution' => 'Proposed Solution & Approach', 's_timeline' => 'Project Timeline',
            's_cost' => 'Investment Estimate', 's_why' => 'Why Partner With Us?', 's_next' => 'Next Steps', 's_notes' => 'Additional Notes',
            'audit_intro' => 'Below are the key findings from our technical and content review of :site:',
            'no' => 'No', 'category' => 'Issue', 'detail' => 'Details', 'impact' => 'Impact',
            'high' => 'HIGH', 'medium' => 'MEDIUM', 'low' => 'LOW',
            'result' => 'Expected result', 'timeline_intro' => 'The work is planned as follows:',
            'period' => 'Period', 'phase' => 'Phase', 'deliverable' => 'Deliverables',
            'cost_intro' => 'The estimate below can be adjusted to your specific needs after we discuss them.',
            'service' => 'Service', 'idr' => 'Estimate (IDR)', 'usd' => 'Estimate (USD)', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'tax' => 'Tax', 'total' => 'TOTAL ESTIMATE',
            'note' => 'Note', 'rate' => 'Exchange rate USD 1 = Rp :rate.', 'experience' => 'Our experience', 'testimonials' => 'What clients say',
            'next_intro' => 'To move forward, we recommend the following steps:',
            'contact' => 'Contact us for further discussion:', 'regards' => 'Kind regards,',
            'shot' => 'Your homepage on a phone when we reviewed it', 'speed' => 'speed score',
            'summary' => 'Summary', 'assessment' => 'Findings & Current State', 'opps' => 'Opportunities & Recommendations', 'scope' => 'Scope of Work', 'assume' => 'Assumptions & Limitations',
            'print' => 'Print / Save as PDF', 'draft' => 'DRAFT: not yet sent to the client. Review content, prices and tax before sending.', 'page' => 'Page',
            'respond' => 'What would you like to do?', 'r_accept' => 'I agree, let us proceed', 'r_call' => 'Schedule a call first', 'r_decline' => 'Not right now', 'r_question' => 'Send a question',
            'r_name' => 'Your name (optional)', 'r_message' => 'Question or note',
            'thanks' => ['accept' => 'Thank you! We will contact you about the next steps.', 'call' => 'Thank you. We will contact you to schedule a call.', 'question' => 'We received your question and will answer soon.', 'decline' => 'Thank you for your time. Reach out any time if things change.'],
            'answered' => 'We have received your response',
        ],
    ][$lc];
    $letter = ! empty($c['opening']) || ! empty($c['problems']) || ! empty($c['solutions']);
    $rows = fn ($k) => array_values(array_filter((array) ($c[$k] ?? []), fn ($r) => is_array($r) && trim((string) ($r['title'] ?? $r['phase'] ?? '')) !== ''));
    $str = fn ($v) => is_string($v) ? $v : (is_array($v) ? (string) ($v['title'] ?? $v['description'] ?? '') : '');
    $list = fn ($k) => array_values(array_filter(array_map($str, (array) ($c[$k] ?? []))));
    $money = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $usd = fn ($n) => '$ '.number_format((float) $n / max(1, $usdRate), 0, '.', ',');
    $date = fn ($d) => $d ? $d->locale($lc)->translatedFormat('d F Y') : null;
    $month = fn ($d) => $d ? $d->locale($lc)->translatedFormat('F Y') : null;
    $site = $proposal->lead->domain ?: preg_replace('#^https?://#', '', (string) $proposal->lead->website_url);
    $contact = implode(' | ', array_filter([$co['email'] ?? null, $co['phone'] ?? null, $co['website'] ?? null]));
    $n = 0;   // running section number
    $h = function (string $key) use (&$n, $T) { $n++; return '<h2><span class="no">'.$n.'.</span> '.e(mb_strtoupper($T[$key])).'</h2>'; };
@endphp
<!doctype html>
<html lang="{{ $lc }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if($public)<meta name="robots" content="noindex, nofollow">@endif
    <title>{{ $proposal->title }} — {{ $proposal->lead->business_name }}</title>
    <style>
        :root{--navy:#1B3A5C;--gold:#C9A84C;--ink:#1f2937;--body:#374151;--muted:#6B7280;--line:#E5E7EB;--tint:#F0F4F8;--tint2:#E8EFF7}
        *{box-sizing:border-box}
        body{font:14px/1.65 Arial,"Helvetica Neue",sans-serif;color:var(--body);margin:0;background:#eef1f5}
        .sheet{max-width:860px;margin:32px auto;background:#fff;box-shadow:0 6px 30px #0000000f}
        .cover{padding:72px 64px 56px;text-align:center;border-top:8px solid var(--navy);page-break-after:always}
        .cover .client{font-size:30px;font-weight:700;letter-spacing:.08em;color:var(--navy);text-transform:uppercase}
        .cover .domain{color:var(--muted);margin-top:4px}
        .cover .title{margin:36px auto 0;padding:14px 0;max-width:620px;border-top:1px solid var(--gold);border-bottom:1px solid var(--gold);font-size:20px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.03em}
        .cover .kicker{margin-top:14px;font-size:11px;letter-spacing:.2em;text-transform:uppercase;color:var(--gold);font-weight:700}
        .cover .who{display:grid;grid-template-columns:1fr 1fr;gap:28px;max-width:620px;margin:48px auto 0;text-align:left}
        .cover .who small{display:block;color:var(--muted);font-size:12px}.cover .who strong{display:block;color:var(--navy);font-size:15px;margin-top:2px}
        .cover .who span{display:block;font-size:12px;color:var(--muted)}
        .cover .meta{margin-top:36px;font-size:12px;color:var(--muted)}
        .body{padding:20px 64px 56px}
        h2{font-size:16px;font-weight:700;color:var(--navy);margin:40px 0 12px;padding-bottom:8px;border-bottom:2px solid var(--gold);letter-spacing:.02em;page-break-after:avoid}
        h2 .no{color:var(--gold)}
        h3{font-size:14px;font-weight:700;color:var(--navy);margin:22px 0 6px;page-break-after:avoid}
        p{margin:0 0 10px}ul{margin:6px 0 10px;padding-left:20px}li{margin-bottom:5px}.pre{white-space:pre-line}.muted{color:var(--muted)}
        table{width:100%;border-collapse:collapse;margin:10px 0 8px;font-size:13px}
        th{background:var(--navy);color:#fff;text-align:left;padding:9px 10px;font-weight:700}
        td{padding:9px 10px;border-bottom:1px solid var(--line);vertical-align:top}tr:nth-child(even) td{background:var(--tint)}tr{page-break-inside:avoid}
        td.c{text-align:center;width:44px}td.r,th.r{text-align:right;white-space:nowrap}td strong{color:var(--ink)}td small{display:block;color:var(--muted);font-size:12px;margin-top:2px}
        .lvl{display:inline-block;padding:3px 9px;border-radius:4px;font-size:11px;font-weight:700;letter-spacing:.04em}
        .lvl.high{background:#FEE2E2;color:#DC2626}.lvl.medium{background:#FEF9C3;color:#B45309}.lvl.low{background:#DCFCE7;color:#15803D}
        tr.group td{background:var(--tint2);font-weight:700;color:var(--navy)}
        tr.total td{background:var(--navy);color:#fff;font-weight:700;font-size:14px}
        .result{font-size:13px;padding:7px 11px;border-radius:6px;background:var(--tint)}
        .shot{margin:18px 0 0;text-align:center}.shot img{max-width:260px;width:100%;border:1px solid var(--line);border-radius:16px;box-shadow:0 8px 24px #0000001a}
        .shot figcaption{font-size:12px;color:var(--muted);margin-top:8px}
        .quote{margin:8px 0;padding:10px 14px;border-left:3px solid var(--gold);background:var(--tint);color:var(--ink)}.quote span{display:block;font-size:12px;color:var(--muted);margin-top:4px}
        .sign{margin-top:28px;color:var(--ink)}.sign strong{display:block;margin-top:40px}.sign span{display:block;font-size:12px;color:var(--muted)}
        .fine{margin-top:12px;font-size:12px;color:var(--muted)}
        .draft{padding:10px 64px;background:#fef3c7;color:#92400e;font-size:12px}
        .respond{padding:28px 64px 40px;border-top:1px solid var(--line);background:#fafafa}
        .respond .in{width:100%;border:1px solid var(--line);border-radius:8px;padding:10px 12px;font:inherit;margin:8px 0}
        .respond .btns{display:flex;flex-wrap:wrap;gap:8px;margin:6px 0 12px}
        .respond button.primary{background:var(--navy)}.respond button.ghost{background:#fff;color:var(--ink);border:1px solid var(--line)}
        .ok-msg{margin:0;padding:14px 16px;border-radius:10px;background:#DCFCE7;color:#065f46;font-weight:700}
        .err{color:#b91c1c;font-size:13px}.hp{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
        .actions{max-width:860px;margin:16px auto;text-align:right}button{padding:10px 16px;border:0;border-radius:8px;background:var(--navy);color:#fff;cursor:pointer;font:inherit}
        /* Layar ponsel (tidak memengaruhi cetak): margin dirapatkan agar isi punya ruang. */
        @media screen and (max-width:600px){body{background:#fff}.sheet{margin:0;box-shadow:none}.cover{padding:40px 20px 32px}.cover .who{grid-template-columns:1fr;gap:16px}
            .body{padding:8px 20px 40px}.draft{padding:10px 20px}.respond{padding:24px 20px 32px}.actions{margin:12px 20px}th,td{padding:8px 6px}}
        @media screen and (max-width:360px){.cover,.body,.draft,.respond{padding-left:14px;padding-right:14px}table{font-size:12px}}
        @page{size:A4;margin:16mm 0 18mm;@bottom-right{content:"{{ $T['page'] }} " counter(page);font-size:10px;color:#6B7280;margin-right:16mm}}
        @media print{body{background:#fff}.sheet{margin:0;max-width:none;box-shadow:none}.actions,.respond{display:none}
            th,tr.total td,tr.group td,tr:nth-child(even) td,.lvl,.cover,.result,.quote,.draft{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">{{ $T['print'] }}</button></div>
<main class="sheet">
    @if($proposal->status === 'draft')<div class="draft">{{ $T['draft'] }}</div>@endif

    <header class="cover">
        <div class="client">{{ $proposal->lead->business_name }}</div>
        @if($site)<div class="domain">{{ $site }}</div>@endif
        <div class="title">{{ $proposal->title }}</div>
        <div class="kicker">{{ $T['kicker'] }}</div>
        <div class="who">
            <div><small>{{ $T['by'] }}</small><strong>{{ $co['name'] ?? ($c['sender'] ?? '—') }}</strong>@if($contact)<span>{{ $contact }}</span>@endif</div>
            <div><small>{{ $T['for'] }}</small><strong>{{ $proposal->lead->business_name }}</strong>@if($site)<span>{{ $site }}</span>@endif</div>
        </div>
        <div class="meta">{{ $T['date'] }}: {{ $month($proposal->created_at) }} · {{ $T['number'] }} {{ $proposal->proposal_number }}@if($proposal->valid_until) · {{ $T['valid'] }} {{ $date($proposal->valid_until) }}@endif</div>
    </header>

    <div class="body">
        @if($letter)
            {{-- 1. Background --}}
            @if(!empty($c['opening']) || !empty($c['background']))
                {!! $h('s_background') !!}
                @if(!empty($c['opening']))<p>{{ $c['opening'] }}</p>@endif
                @if(!empty($c['background']))<p class="pre">{{ $c['background'] }}</p>@endif
                @if($screenshot)
                    <figure class="shot"><img src="{{ $screenshot }}" alt="{{ $T['shot'] }}">
                        <figcaption>{{ $T['shot'] }}@if(!empty($checkedAt)) ({{ $date($checkedAt) }})@endif @if(isset($speed))· {{ $T['speed'] }} {{ $speed }}/100 @endif</figcaption></figure>
                @endif
            @endif

            {{-- 2. Audit table --}}
            @if($rows('problems'))
                {!! $h('s_audit') !!}
                <p>{{ str_replace(':site', $site ?: $proposal->lead->business_name, $T['audit_intro']) }}</p>
                <table><thead><tr><th class="c">{{ $T['no'] }}</th><th>{{ $T['category'] }}</th><th>{{ $T['detail'] }}</th><th>{{ $T['impact'] }}</th></tr></thead><tbody>
                    @foreach($rows('problems') as $i => $p)
                        @php($lvl = in_array($p['severity'] ?? null, ['high', 'medium', 'low'], true) ? $p['severity'] : 'medium')
                        <tr><td class="c">{{ $i + 1 }}</td><td><strong>{{ $p['title'] }}</strong></td>
                            <td>{{ $p['explanation'] ?? '' }}@if(!empty($p['impact']))<small>{{ $p['impact'] }}</small>@endif</td>
                            <td><span class="lvl {{ $lvl }}">{{ $T[$lvl] }}</span></td></tr>
                    @endforeach
                </tbody></table>
            @endif

            {{-- 3. Solutions --}}
            @if($rows('solutions'))
                {!! $h('s_solution') !!}
                @php($sn = $n)
                @foreach($rows('solutions') as $i => $s)
                    <h3>{{ $sn }}.{{ $i + 1 }} {{ $s['title'] }}</h3>
                    @if(!empty($s['explanation']))<p>{{ $s['explanation'] }}</p>@endif
                    @if(!empty($s['points']))<ul>@foreach($s['points'] as $pt)<li>{{ $pt }}</li>@endforeach</ul>@endif
                    @if(!empty($s['result']))<p class="result"><b>{{ $T['result'] }}:</b> {{ $s['result'] }}</p>@endif
                @endforeach
            @endif
        @else
            {{-- Older list-style drafts --}}
            @if(!empty($c['executive_summary']))<h2>{{ $T['summary'] }}</h2><p class="pre">{{ $c['executive_summary'] }}</p>@endif
            @if($list('current_assessment'))<h2>{{ $T['assessment'] }}</h2><ul>@foreach($list('current_assessment') as $row)<li>{{ $row }}</li>@endforeach</ul>@endif
            @if($list('opportunities'))<h2>{{ $T['opps'] }}</h2><ul>@foreach($list('opportunities') as $row)<li>{{ $row }}</li>@endforeach</ul>@endif
            @if($proposal->scope_of_work)<h2>{{ $T['scope'] }}</h2><p class="pre">{{ $proposal->scope_of_work }}</p>@endif
        @endif

        {{-- 4. Timeline --}}
        @if($rows('phases') || $proposal->timeline)
            {!! $h('s_timeline') !!}
            @if($rows('phases'))
                <p>{{ $T['timeline_intro'] }}</p>
                <table><thead><tr><th>{{ $T['period'] }}</th><th>{{ $T['phase'] }}</th><th>{{ $T['deliverable'] }}</th></tr></thead><tbody>
                    @foreach($rows('phases') as $ph)<tr><td><strong>{{ $ph['period'] }}</strong></td><td>{{ $ph['phase'] }}</td><td>{{ $ph['deliverables'] ?? '' }}</td></tr>@endforeach
                </tbody></table>
            @endif
            @if($proposal->timeline)<p class="muted">{{ $proposal->timeline }}</p>@endif
        @endif

        {{-- 5. Cost --}}
        @if($proposal->items->isNotEmpty())
            {!! $h('s_cost') !!}
            <p>{{ $c['investment_note'] ?? $T['cost_intro'] }}</p>
            <table><thead><tr><th>{{ $T['service'] }}</th><th class="r">{{ $T['idr'] }}</th>@if($usdRate > 0)<th class="r">{{ $T['usd'] }}</th>@endif</tr></thead><tbody>
                @foreach($proposal->items as $item)
                    <tr><td><strong>{{ $item->service_name }}</strong>@if($item->quantity > 1) × {{ $item->quantity }}@endif @if($item->description)<small>{{ $item->description }}</small>@endif</td>
                        <td class="r">{{ $money($item->subtotal) }}</td>@if($usdRate > 0)<td class="r">{{ $usd($item->subtotal) }}</td>@endif</tr>
                @endforeach
                @if((float) $proposal->discount_amount > 0 || (float) $proposal->tax_rate > 0)
                    <tr class="group"><td>{{ $T['subtotal'] }}</td><td class="r">{{ $money($proposal->subtotal) }}</td>@if($usdRate > 0)<td class="r">{{ $usd($proposal->subtotal) }}</td>@endif</tr>
                    @if((float) $proposal->discount_amount > 0)<tr><td>{{ $T['discount'] }}</td><td class="r">− {{ $money($proposal->discount_amount) }}</td>@if($usdRate > 0)<td class="r">− {{ $usd($proposal->discount_amount) }}</td>@endif</tr>@endif
                    @if((float) $proposal->tax_rate > 0)<tr><td>{{ $T['tax'] }} ({{ rtrim(rtrim(number_format((float) $proposal->tax_rate, 3), '0'), '.') }}%)</td><td class="r">{{ $money($proposal->tax_amount) }}</td>@if($usdRate > 0)<td class="r">{{ $usd($proposal->tax_amount) }}</td>@endif</tr>@endif
                @endif
                <tr class="total"><td>{{ $T['total'] }}</td><td class="r">{{ $money($proposal->total_amount) }}</td>@if($usdRate > 0)<td class="r">~ {{ $usd($proposal->total_amount) }}</td>@endif</tr>
            </tbody></table>
            @if($list('assumptions') || $usdRate > 0)
                <p class="fine"><b>{{ $T['note'] }}:</b> {{ implode(' ', $list('assumptions')) }}@if($usdRate > 0) {{ str_replace(':rate', number_format($usdRate, 0, ',', '.'), $T['rate']) }}@endif</p>
            @endif
        @endif

        {{-- 6. Why us --}}
        @if(!empty($co['about']) || !empty($co['strengths']) || !empty($co['portfolio']) || !empty($co['testimonials']))
            {!! $h('s_why') !!}
            @if(!empty($co['about']))<p class="pre">{{ $co['about'] }}</p>@endif
            @if(!empty($co['strengths']))<ul>@foreach($co['strengths'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
            @if(!empty($co['portfolio']))<h3>{{ $T['experience'] }}</h3><ul>@foreach($co['portfolio'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
            @if(!empty($co['testimonials']))
                <h3>{{ $T['testimonials'] }}</h3>
                @foreach($co['testimonials'] as $t)<blockquote class="quote">“{{ $t['quote'] }}”@if(!empty($t['author']))<span>{{ $t['author'] }}</span>@endif</blockquote>@endforeach
            @endif
        @endif

        {{-- 7. Next steps --}}
        @if($list('next_steps') || !empty($c['closing']))
            {!! $h('s_next') !!}
            @if($list('next_steps'))<p>{{ $T['next_intro'] }}</p><ul>@foreach($list('next_steps') as $row)<li>{{ $row }}</li>@endforeach</ul>@endif
            @if(!empty($c['closing']))<p style="margin-top:16px">{{ $c['closing'] }}</p>@endif
            @if($contact)<p>{{ $T['contact'] }}<br><b>{{ $contact }}</b></p>@endif
            <div class="sign">{{ $T['regards'] }}
                <strong>{{ $c['sender'] ?? ($co['name'] ?? '') }}</strong>
                @if(!empty($co['name']) && !empty($c['sender']))<span>{{ $co['name'] }}</span>@endif
            </div>
        @endif

        @if(! $letter && $list('assumptions'))<h2>{{ $T['assume'] }}</h2><ul>@foreach($list('assumptions') as $row)<li>{{ $row }}</li>@endforeach</ul>@endif
        @if($proposal->notes){!! $h('s_notes') !!}<p class="pre">{{ $proposal->notes }}</p>@endif
    </div>

    @if($public)
        <section class="respond" id="tanggapan">
            @if(!empty($answered))
                <p class="ok-msg">{{ $T['thanks'][$answered] ?? $T['answered'] }}</p>
            @elseif(in_array($proposal->status, ['accepted', 'rejected'], true))
                <p class="ok-msg">{{ $T['answered'] }}.</p>
            @else
                <h2 style="margin-top:0">{{ $T['respond'] }}</h2>
                <form method="post" action="{{ route('proposals.public.respond', $proposal->share_token) }}">
                    @csrf
                    <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                    <input type="text" name="name" maxlength="120" placeholder="{{ $T['r_name'] }}" class="in">
                    <div class="btns">
                        <button name="type" value="accept" class="primary">{{ $T['r_accept'] }}</button>
                        <button name="type" value="call" class="ghost">{{ $T['r_call'] }}</button>
                        <button name="type" value="decline" class="ghost">{{ $T['r_decline'] }}</button>
                    </div>
                    <textarea name="message" rows="3" maxlength="2000" placeholder="{{ $T['r_message'] }}" class="in"></textarea>
                    @if(isset($errors) && $errors->has('message'))<p class="err">{{ $errors->first('message') }}</p>@endif
                    <button name="type" value="question" class="ghost">{{ $T['r_question'] }}</button>
                </form>
            @endif
        </section>
    @endif
</main>
</body>
</html>
