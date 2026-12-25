<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 96pt 32pt 43pt; }
        body { margin: 0; color: #122642; font: 9pt DejaVu Sans, sans-serif; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .header { position: fixed; top: -70pt; left: 0; right: 0; border-bottom: 3pt solid #1465bc; height: 54pt; }
        .brand { font-size: 15pt; font-weight: bold; }
        .logo { max-width: 127pt; max-height: 23pt; }
        .quote-title { color: #12385b; font-size: 22pt; font-weight: bold; line-height: 1.15; }
        .right { text-align: right; }
        .muted { color: #50647b; }
        .label { font-size: 8pt; color: #385c7f; font-weight: bold; text-transform: uppercase; letter-spacing: .5pt; }
        .cards { margin-bottom: 16pt; table-layout: fixed; }
        .card { background: #eef5fb; border: 1pt solid #dde8f2; padding: 9pt 12pt; }
        .value { font-size: 11pt; font-weight: bold; }
        .copy { white-space: pre-wrap; overflow-wrap: break-word; }
        .items { table-layout: fixed; }
        .items th { padding: 7pt 5pt; background: #15395b; color: #fff; text-align: left; font-size: 8pt; }
        .items .right { text-align: right; }
        .items td { padding: 8pt 5pt; border-bottom: .6pt solid #ceddeb; overflow-wrap: break-word; }
        .items tbody tr:nth-child(even) { background: #f3f7fb; }
        .num { font-size: 8pt; }
        .photo { max-width: 48pt; max-height: 44pt; }
        thead { display: table-header-group; }
        .summary { margin-top: 13pt; page-break-inside: avoid; }
        .totals td { padding: 3pt 8pt; }
        .grand td { color: #fff; font-weight: bold; background: #1465bc; padding: 7pt 8pt; }
        .block { margin-top: 12pt; padding-top: 7pt; border-top: .7pt solid #cfdeec; }
        .block-title { page-break-after: avoid; font-weight: bold; font-size: 12pt; margin-bottom: 2pt; }
        .condition { margin-top: 6pt; }
        .condition strong { display: block; page-break-after: avoid; }
        .signatures { margin-top: 22pt; page-break-inside: avoid; table-layout: fixed; }
        .signature { border-top: .7pt solid #99adc3; padding-top: 5pt; }
        .footer { position: fixed; bottom: -22pt; left: 0; right: 0; border-top: .7pt solid #c5d7e7; padding-top: 5pt; font-size: 8pt; color: #50647b; }
    </style>
</head>
<body>
@php
    $business = $document->business_snapshot ?? [];
    $details = $document->print_details ?? [];
    $issuer = ($business['legal_name'] ?? null) ?: ($business['name'] ?? 'Quotation');
    $money = fn ($value) => number_format((float) $value, 2);
@endphp
<header class="header">
    <table><tr>
        <td>
            @if($logo)<img class="logo" src="{{ $logo }}" alt="{{ $issuer }}"><br>@endif
            <strong>{{ $issuer }}</strong>
            @if(!empty($business['tax_number']))<span class="muted"> &nbsp; | &nbsp; Tax ID {{ $business['tax_number'] }}</span>@endif
        </td>
        <td class="right">
            <div class="quote-title">Quotation</div>
            <div><strong>{{ $document->number }}</strong> &nbsp; | &nbsp; <span class="muted">{{ $issuing && $document->status === 'draft' ? 'SENT' : strtoupper($document->status) }}</span></div>
        </td>
    </tr></table>
</header>
<div class="footer">{{ \Illuminate\Support\Str::limit($issuer.' | '.$document->number, 95) }}</div>
<table class="cards"><tr>
    <td class="card" style="width: 38%">
        <div class="label">Quote to</div>
        <div class="value">{{ $document->customer_company ?: $document->customer_name }}</div>
        @if($document->customer_company)<div>{{ $document->customer_name }}</div>@endif
        @if($document->customer_email || $document->customer_phone)
            <div>{{ implode('  |  ', array_filter([$document->customer_email, $document->customer_phone])) }}</div>
        @endif
        @if(!empty($details['customer_address']))<div class="copy">{{ $details['customer_address'] }}</div>@endif
    </td>
    <td class="card" style="width: 33%">
        <div class="label">Ship to</div>
        <div class="copy">{{ $details['ship_to'] ?? 'To be confirmed' }}</div>
    </td>
    <td class="card" style="width: 29%">
        <div><strong>Issue date</strong> &nbsp; {{ $document->issue_date?->format('d M Y') }}</div>
        <div><strong>Valid until</strong> &nbsp; {{ $document->expires_at?->format('d M Y') }}</div>
        <div><strong>Currency</strong> &nbsp; {{ $document->currency }}</div>
        @if(!empty($details['reference']))<div class="copy"><strong>Reference</strong> &nbsp; {{ $details['reference'] }}</div>@endif
    </td>
</tr></table>
<table class="items">
    <colgroup><col style="width:4%"><col style="width:9%"><col style="width:8%"><col style="width:30%"><col style="width:5%"><col style="width:6%"><col style="width:10%"><col style="width:9%"><col style="width:8%"><col style="width:11%"></colgroup>
    <thead><tr>
        <th style="width:3%">#</th><th style="width:9%">Product code</th><th style="width:8%">Image</th><th style="width:29%">Description</th><th style="width:5%">Unit</th><th style="width:5%" class="right">Qty</th>
        <th style="width:10%" class="right">Unit price</th><th style="width:10%" class="right">Amount</th><th style="width:9%" class="right">Tax</th><th style="width:12%" class="right">Line total</th>
    </tr></thead>
    <tbody>
    @foreach($document->items as $item)
        @php($tax = round((float) $item->total * (float) $item->tax_rate / 100, 2))
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $products->get($item->product_id)?->sku ?: '-' }}</td>
            <td>@if($images->get($item->product_id))<img class="photo" src="{{ $images->get($item->product_id) }}" alt="">@endif</td>
            <td class="copy">{{ $item->description }}</td>
            <td>{{ $item->unit ?: '-' }}</td>
            <td class="num right">{{ $money($item->quantity) }}</td>
            <td class="num right">{{ $money($item->unit_price) }}</td>
            <td class="num right">{{ $money($item->total) }}</td>
            <td class="num right">{{ $money($tax) }}@if($tax)<br><span class="muted">{{ $money($item->tax_rate) }}%</span>@endif</td>
            <td class="num right"><strong>{{ $money((float) $item->total + $tax) }}</strong></td>
        </tr>
    @endforeach
    </tbody>
</table>
<table class="summary"><tr>
    <td style="width:62%"></td>
    <td><table class="totals">
        <tr><td>Subtotal</td><td class="right">{{ $money($document->subtotal) }}</td></tr>
        @if((float) $document->discount > 0)<tr><td>Discount</td><td class="right">-{{ $money($document->discount) }}</td></tr>@endif
        <tr><td>Tax</td><td class="right">{{ $money($document->tax) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="right">{{ $document->currency }} {{ $money($document->total) }}</td></tr>
    </table></td>
</tr></table>
@if($document->notes)
    <div class="block" style="page-break-inside: avoid"><div class="block-title">Comments</div><div class="copy">{{ $document->notes }}</div></div>
@endif
@if($document->terms || !empty(array_filter(array_intersect_key($details, array_flip(['responsibilities','lead_time','payment_terms','warranty'])))))
    <div class="block">
        <div class="block-title">Terms and conditions</div>
        @foreach(['responsibilities'=>'Client responsibilities', 'lead_time'=>'Lead time', 'payment_terms'=>'Payment terms', 'warranty'=>'Warranty'] as $field => $label)
            @if(!empty($details[$field]))<div class="condition"><strong>{{ $label }}</strong><div class="copy">{{ $details[$field] }}</div></div>@endif
        @endforeach
        @if($document->terms)<div class="condition copy">{{ $document->terms }}</div>@endif
    </div>
@endif
<table class="signatures"><tr>
    <td style="width:27%"><div class="signature"><strong>Prepared by</strong><br>{{ $people->get($document->prepared_by) }}</div></td>
    <td style="width:9.5%"></td>
    <td style="width:27%"><div class="signature"><strong>Checked by</strong><br>{{ $people->get($document->approved_by) }}</div></td>
    <td style="width:9.5%"></td>
    <td style="width:27%"><div class="signature"><strong>Accepted by</strong><br>{{ $document->customer_company ?: $document->customer_name }}</div></td>
</tr></table>
</body>
</html>

