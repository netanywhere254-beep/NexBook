<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Invoice {{ $invoice->invoice_number }} · NexBook</title>
<style>
:root{font-family:Arial,Helvetica,sans-serif;color:#172235;background:#f1f4f8}*{box-sizing:border-box}body{margin:0;padding:28px}.sheet{max-width:900px;margin:0 auto;background:#fff;padding:42px;border:1px solid #e2e8f0}.top{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #172235;padding-bottom:22px}.brand{font-size:24px;font-weight:800}.muted{color:#66758a;font-size:12px;line-height:1.5}.number{text-align:right}.number h1{font-size:27px;margin:0 0 7px}.meta{display:grid;grid-template-columns:1fr 1fr;gap:26px;margin:28px 0}.meta h3{font-size:11px;text-transform:uppercase;letter-spacing:.7px;color:#66758a;margin:0 0 8px}.meta strong{font-size:14px}.dates{display:flex;gap:24px;margin-top:12px;font-size:12px}.table{width:100%;border-collapse:collapse;margin-top:22px}.table th{background:#f2f5f9;text-align:left;font-size:10px;text-transform:uppercase;letter-spacing:.4px;color:#5d6c80;padding:11px 9px}.table td{border-bottom:1px solid #e8edf3;padding:12px 9px;font-size:12px;vertical-align:top}.right{text-align:right;white-space:nowrap}.tax-meta{display:block;color:#68788d;font-size:10px;margin-top:4px}.totals{width:320px;max-width:100%;margin:22px 0 0 auto}.total-row{display:flex;justify-content:space-between;padding:6px 0;font-size:12px}.total-row.final{border-top:2px solid #172235;margin-top:7px;padding-top:12px;font-size:17px;font-weight:800}.foot{border-top:1px solid #e8edf3;margin-top:32px;padding-top:15px;font-size:10px;color:#66758a;line-height:1.5}.actions{max-width:900px;margin:0 auto 14px;display:flex;justify-content:flex-end}.actions button{background:#176bd6;color:white;border:0;border-radius:8px;padding:10px 16px;font-weight:700}@media print{body{background:#fff;padding:0}.sheet{border:0;max-width:none;padding:18mm}.actions{display:none}}@media(max-width:620px){body{padding:0}.sheet{padding:22px}.top{flex-direction:column}.number{text-align:left}.meta{grid-template-columns:1fr}.table{font-size:10px}.table th,.table td{padding:8px 5px}}
</style>
</head>
<body>
<div class="actions"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
<main class="sheet">
<header class="top">
<div><div class="brand">{{ $organization->name }}</div><div class="muted">Generated with NexBook</div></div>
<div class="number"><h1>INVOICE</h1><strong>{{ $invoice->invoice_number }}</strong><div class="muted">{{ strtoupper(str_replace('_', ' ', $invoice->status)) }}</div></div>
</header>
<section class="meta">
<div><h3>Bill to</h3><strong>{{ $invoice->customer_name }}</strong><div class="muted">{{ $invoice->customer_email }}</div><div class="muted">{{ $invoice->customer_phone }}</div></div>
<div><h3>Invoice details</h3><div class="dates"><span>Issue date<br><strong>{{ optional($invoice->issue_date)->format('d M Y') }}</strong></span><span>Due date<br><strong>{{ optional($invoice->due_date)->format('d M Y') }}</strong></span></div><div class="muted" style="margin-top:10px">Currency: {{ $invoice->currency }}</div></div>
</section>
<table class="table">
<thead><tr><th>Description</th><th class="right">Qty</th><th class="right">Unit price</th><th class="right">Tax</th><th class="right">Line total</th></tr></thead>
<tbody>
@foreach($invoice->lines as $line)
<tr>
<td>{{ $line->description }}@if($line->tax_code)<span class="tax-meta">{{ $line->tax_code }} · Rule v{{ $line->tax_rule_version }} · {{ $line->tax_inclusive ? 'Tax inclusive' : 'Tax exclusive' }}@if($line->tax_legal_reference) · {{ $line->tax_legal_reference }}@endif</span>@endif</td>
<td class="right">{{ $line->quantity }}</td>
<td class="right">{{ $invoice->currency }} {{ number_format((float) $line->unit_price, 2) }}</td>
<td class="right">{{ $invoice->currency }} {{ number_format((float) $line->tax_amount, 2) }}</td>
<td class="right">{{ $invoice->currency }} {{ number_format((float) ($line->gross_total ?? $line->line_total), 2) }}</td>
</tr>
@endforeach
</tbody>
</table>
<section class="totals">
<div class="total-row"><span>Net subtotal</span><strong>{{ $invoice->currency }} {{ number_format((float) $invoice->subtotal, 2) }}</strong></div>
<div class="total-row"><span>Tax total</span><strong>{{ $invoice->currency }} {{ number_format((float) $invoice->tax_total, 2) }}</strong></div>
<div class="total-row final"><span>Total</span><strong>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</strong></div>
<div class="total-row"><span>Amount paid</span><strong>{{ $invoice->currency }} {{ number_format((float) $invoice->amount_paid, 2) }}</strong></div>
<div class="total-row"><span>Balance due</span><strong>{{ $invoice->currency }} {{ number_format(max(0, (float) $invoice->total - (float) $invoice->amount_paid), 2) }}</strong></div>
</section>
<footer class="foot">
@if(data_get($invoice->metadata, 'tax_snapshot.disclaimer'))
{{ data_get($invoice->metadata, 'tax_snapshot.disclaimer') }}<br>
@endif
@if($invoice->lines->contains(fn ($line) => $line->tax_source_url))
Tax rule source references are recorded on the invoice lines for audit review. The applicable law and the organisation's registration and exemption position must be independently confirmed.
@endif
<br>Thank you for your business.
</footer>
</main>
</body>
</html>
