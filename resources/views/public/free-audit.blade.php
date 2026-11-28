@php
    $brand = $company['name'] ?? 'Tim kami';
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if($mode === 'result' && ! $audit)<meta http-equiv="refresh" content="10">@endif
    <title>Audit website gratis — {{ $brand }}</title>
    <style>
        :root{--ink:#111827;--body:#374151;--muted:#6b7280;--line:#e5e7eb;--accent:#4338ca;--soft:#eef2ff;--warn:#fff7ed}
        *{box-sizing:border-box}body{margin:0;font:15px/1.6 "Inter","Helvetica Neue",Arial,sans-serif;color:var(--body);background:#f6f7fb}
        .wrap{max-width:640px;margin:0 auto;padding:40px 20px 64px}
        .brand{font-weight:600;color:var(--ink);font-size:14px}
        h1{font-size:28px;line-height:1.2;color:var(--ink);margin:28px 0 8px}
        .lead{font-size:16px;color:var(--muted);margin:0 0 24px}
        .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:24px}
        label{display:block;font-size:13px;font-weight:600;color:var(--ink);margin:14px 0 6px}
        input[type=text],input[type=email],input[type=url]{width:100%;height:44px;border:1px solid var(--line);border-radius:10px;padding:0 12px;font:inherit}
        input:focus{outline:2px solid var(--accent);outline-offset:1px}
        .check{display:flex;gap:10px;align-items:flex-start;font-size:13px;color:var(--muted);margin-top:16px}
        .check input{margin-top:3px}
        button{margin-top:20px;width:100%;height:46px;border:0;border-radius:10px;background:var(--accent);color:#fff;font:600 15px/1 inherit;cursor:pointer}
        .err{color:#b91c1c;font-size:13px;margin-top:6px}
        .hp{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
        .score{display:flex;align-items:baseline;gap:8px;margin:4px 0 4px}.score b{font-size:44px;color:var(--ink);line-height:1}
        ol.p{list-style:none;padding:0;margin:16px 0 0;display:grid;gap:10px}
        ol.p li{border:1px solid var(--line);border-radius:10px;padding:12px 14px}ol.p strong{color:var(--ink)}
        .note{font-size:13px;background:var(--warn);border-radius:8px;padding:6px 10px;margin-top:6px}
        .muted{color:var(--muted);font-size:13px}.spin{display:inline-block;width:14px;height:14px;border:2px solid var(--line);border-top-color:var(--accent);border-radius:50%;animation:s 1s linear infinite;vertical-align:-2px;margin-right:6px}
        @keyframes s{to{transform:rotate(360deg)}}
        ul.points{padding-left:18px;margin:8px 0 0;color:var(--muted);font-size:14px}
    </style>
</head>
<body>
<main class="wrap">
    <div class="brand">{{ $brand }}</div>

    @if($mode === 'form')
        <h1>Cek kesehatan website Anda, gratis</h1>
        <p class="lead">Kami memeriksa halaman publik website Anda: kemudahan ditemukan di Google, kerapian halaman, dan kecepatan. Hasilnya dalam bahasa sederhana, tanpa biaya dan tanpa kewajiban.</p>
        <form class="card" method="post" action="{{ route('free-audit.submit') }}">
            @csrf
            <input type="hidden" name="started" value="{{ $started }}">
            <div class="hp" aria-hidden="true"><label>Situs perusahaan<input type="text" name="company_site" tabindex="-1" autocomplete="off"></label></div>

            <label for="website">Alamat website</label>
            <input id="website" type="text" name="website" value="{{ old('website') }}" placeholder="mis. tokoanda.co.id" required maxlength="255">
            @error('website')<div class="err">{{ $message }}</div>@enderror

            <label for="name">Nama Anda / nama bisnis</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="120">
            @error('name')<div class="err">{{ $message }}</div>@enderror

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="160">
            @error('email')<div class="err">{{ $message }}</div>@enderror

            <label for="whatsapp">WhatsApp (opsional)</label>
            <input id="whatsapp" type="text" name="whatsapp" value="{{ old('whatsapp') }}" placeholder="08…" maxlength="30">

            <label class="check"><input type="checkbox" name="consent" value="1" {{ old('consent') ? 'checked' : '' }}>
                <span>Saya pemilik/pengelola website ini dan setuju website diperiksa serta dihubungi oleh {{ $brand }} terkait hasilnya.</span></label>
            @error('consent')<div class="err">{{ $message }}</div>@enderror

            <button type="submit">Periksa website saya</button>
            <p class="muted" style="margin:12px 0 0">Pemeriksaan hanya membaca halaman yang terbuka untuk publik dan mengikuti robots.txt.</p>
        </form>
    @else
        <h1>Hasil pemeriksaan {{ $lead->domain }}</h1>
        @if(! $audit)
            <div class="card">
                <p style="margin:0"><span class="spin"></span><strong>Sedang memeriksa website Anda…</strong></p>
                <p class="muted" style="margin:8px 0 0">Biasanya 1–3 menit. Halaman ini diperbarui sendiri. Anda juga boleh menutupnya; kami akan menghubungi Anda dengan hasilnya.</p>
            </div>
        @else
            <div class="card">
                <div class="muted">Skor keseluruhan</div>
                <div class="score"><b>{{ (int) $audit->overall_score }}</b><span class="muted">/ 100</span></div>
                <p class="muted" style="margin:0">Semakin tinggi semakin baik. Skor dihitung dari halaman yang terbuka untuk publik.</p>
                @if($problems)
                    <ol class="p">@foreach($problems as $p)
                        <li><strong>{{ $p['title'] }}</strong><div class="muted">{{ $p['explanation'] }}</div>@if(!empty($p['impact']))<div class="note">{{ $p['impact'] }}</div>@endif</li>
                    @endforeach</ol>
                @else
                    <p>Kami tidak menemukan masalah menonjol. Website Anda dalam kondisi baik.</p>
                @endif
            </div>
            <div class="card" style="margin-top:16px">
                <strong style="color:var(--ink)">Langkah berikutnya</strong>
                <p style="margin:6px 0 0">{{ $brand }} akan menghubungi Anda untuk menjelaskan hasil ini dan cara memperbaikinya. Gratis dan tanpa kewajiban.</p>
                <ul class="points">
                    @if(!empty($company['phone']))<li>Telepon / WhatsApp: {{ $company['phone'] }}</li>@endif
                    @if(!empty($company['email']))<li>Email: {{ $company['email'] }}</li>@endif
                    @if(!empty($company['website']))<li>{{ $company['website'] }}</li>@endif
                </ul>
            </div>
        @endif
    @endif
</main>
</body>
</html>
