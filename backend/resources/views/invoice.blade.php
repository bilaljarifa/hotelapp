<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $invoice->invoice_number }}</title>
<style>
body { max-width: 46rem; margin: 3rem auto; padding: 0 1rem; font: 1rem/1.5 system-ui; background: white; color: #102c51 }
h1, h2 { color: #123c79 } thead { background: #eaf3ff }
button { background: #1758bc; color: white; border: 0; border-radius: .4rem; padding: .65rem 1rem; font: inherit; cursor: pointer }
table { border-collapse: collapse; width: 100% } td, th { padding: .6rem; text-align: right; border-bottom: 1px solid #cfdeed }
td:first-child, th:first-child { text-align: left } small { display: block }
@media print { button { display: none } body { margin: 0 } }
</style></head><body>
<p>{{ $property }}</p><h1>Invoice {{ $invoice->invoice_number }}</h1>
<p>Guest · {{ $guest }}<br>Reservation #{{ $invoice->reservation_id }}<br>Issued {{ $invoice->issued_at->timezone('Africa/Casablanca')->format('Y-m-d H:i') }}</p>
<table><thead><tr><th>Item</th><th>Quantity</th><th>Rate (MAD)</th><th>Amount (MAD)</th></tr></thead>
<tbody>@foreach ($invoice->items as $item)
<tr><td>{{ $item['description'] }}<small>{{ isset($item['arrival']) ? $item['arrival'].' – '.$item['departure'] : substr($item['posted_at'], 0, 10) }}</small></td><td>{{ $item['quantity'] }}</td><td>{{ $item['unit_mad'] }}</td><td>{{ $item['amount_mad'] }}</td></tr>
@endforeach</tbody></table>
<p>Subtotal · {{ $invoice->subtotal_mad }} MAD<br>Tax · {{ $invoice->tax_mad }} MAD<br><strong>Total · {{ $invoice->total_mad }} MAD</strong></p>
<p>Payment · {{ $invoice->payment_status === 'unpaid' && $invoice->paid_mad !== '0.00' ? 'Partially paid' : ucfirst($invoice->payment_status) }}</p>
@if ($invoice->receipts)
<h2>Payments received</h2>
<table><thead><tr><th>Receipt</th><th>Method</th><th>Date (UTC)</th><th>MAD</th></tr></thead><tbody>
@foreach ($invoice->receipts as $receipt)
<tr><td>{{ ucfirst($receipt['kind']) }} #{{ $receipt['id'] }}</td><td>{{ ucfirst($receipt['payment_method']) }}</td><td>{{ $receipt['posted_at'] }}</td><td>{{ $receipt['amount_mad'] }}</td></tr>
@endforeach
</tbody></table>
@elseif ($invoice->payment_method)
<p>Method · {{ ucfirst($invoice->payment_method) }}</p>
@endif
<p>Received · {{ $invoice->paid_mad }} MAD<br><strong>Balance due · {{ $invoice->balance_mad }} MAD</strong></p>
<button onclick="window.print()">Print or save PDF</button>
</body></html>
