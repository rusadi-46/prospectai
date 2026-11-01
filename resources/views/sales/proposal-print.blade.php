<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $proposal->proposal_number }} — {{ $proposal->title }}</title>
    <style>
        *{box-sizing:border-box}body{font:14px/1.55 Arial,sans-serif;color:#1f2937;margin:0;background:#f3f4f6}
        .sheet{max-width:900px;margin:32px auto;background:#fff;padding:56px;box-shadow:0 4px 24px #0001}
        .top{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #111827;padding-bottom:24px}
        h1{font-size:28px;margin:0 0 8px}.muted{color:#6b7280}.meta{text-align:right}
        table{width:100%;border-collapse:collapse;margin-top:32px}th,td{padding:12px;border-bottom:1px solid #e5e7eb;text-align:left}th:last-child,td:last-child{text-align:right}
        .totals{margin:20px 0 0 auto;width:320px}.totals div{display:flex;justify-content:space-between;padding:5px 0}.total{font-size:18px;font-weight:bold;border-top:2px solid #111827;margin-top:8px;padding-top:12px!important}
        .section{margin-top:28px;white-space:pre-line}.actions{max-width:900px;margin:16px auto;text-align:right}
        button{padding:10px 16px;border:0;border-radius:6px;background:#111827;color:#fff;cursor:pointer}
        @media print{body{background:#fff}.sheet{margin:0;max-width:none;box-shadow:none;padding:24px}.actions{display:none}}
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print / Save as PDF</button></div>
<main class="sheet">
    <div class="top">
        <div><div class="muted">PROPOSAL</div><h1>{{ $proposal->title }}</h1><strong>{{ $proposal->proposal_number }}</strong></div>
        <div class="meta"><strong>{{ $proposal->lead->business_name }}</strong><br>{{ $proposal->lead->email }}<br><span class="muted">Status: {{ ucfirst($proposal->status) }}</span><br>@if($proposal->valid_until)Valid until {{ $proposal->valid_until->format('d M Y') }}@endif</div>
    </div>
    @if($proposal->scope_of_work)<section class="section"><h2>Scope of Work</h2>{{ $proposal->scope_of_work }}</section>@endif
    @if($proposal->timeline)<section class="section"><h2>Timeline</h2>{{ $proposal->timeline }}</section>@endif
    <table><thead><tr><th>Service</th><th>Description</th><th>Qty</th><th>Unit price</th><th>Subtotal</th></tr></thead><tbody>
        @foreach($proposal->items as $item)<tr><td>{{ $item->service_name }}</td><td>{{ $item->description }}</td><td>{{ $item->quantity }}</td><td>{{ number_format((float)$item->unit_price, 0, ',', '.') }}</td><td>{{ number_format((float)$item->subtotal, 0, ',', '.') }}</td></tr>@endforeach
    </tbody></table>
    <div class="totals">
        <div><span>Subtotal</span><span>{{ $proposal->currency }} {{ number_format((float)$proposal->subtotal, 0, ',', '.') }}</span></div>
        <div><span>Discount</span><span>{{ $proposal->currency }} {{ number_format((float)$proposal->discount_amount, 0, ',', '.') }}</span></div>
        <div><span>Tax ({{ number_format((float)$proposal->tax_rate, 3) }}%)</span><span>{{ $proposal->currency }} {{ number_format((float)$proposal->tax_amount, 0, ',', '.') }}</span></div>
        <div class="total"><span>Total</span><span>{{ $proposal->currency }} {{ number_format((float)$proposal->total_amount, 0, ',', '.') }}</span></div>
    </div>
    @if($proposal->notes)<section class="section"><h2>Notes</h2>{{ $proposal->notes }}</section>@endif
    <section class="section muted">This proposal is a draft unless its status is explicitly marked as sent. Pricing and tax treatment should be reviewed before sending.</section>
</main>
</body>
</html>
