@extends('billing-print')
@section('title', 'Facture '.$invoice->invoice_number)
@section('property', $property)
@section('content')
<p>Client · {{ $guest }}<br>Réservation n° {{ $invoice->reservation_id }}<br>Émise le {{ $invoice->issued_at->timezone('Africa/Casablanca')->format('d/m/Y H:i') }}</p>
<table><thead><tr><th>Désignation</th><th>Quantité</th><th>Prix unitaire (MAD)</th><th>Montant (MAD)</th></tr></thead>
<tbody>@foreach ($invoice->items as $item)
<tr><td>{{ $item['description'] }}<small>{{ isset($item['arrival']) ? $item['arrival'].' – '.$item['departure'] : substr($item['posted_at'], 0, 10) }}</small></td><td>{{ $item['quantity'] }}</td><td>{{ $item['unit_mad'] }}</td><td>{{ $item['amount_mad'] }}</td></tr>
@endforeach</tbody></table>
<p>Sous-total · {{ $invoice->subtotal_mad }} MAD<br>Taxes · {{ $invoice->tax_mad }} MAD<br><strong>Total · {{ $invoice->total_mad }} MAD</strong></p>
<p>Statut · {{ $invoice->payment_status === 'unpaid' && $invoice->paid_mad !== '0.00' ? 'Partiellement payée' : __('billing.'.$invoice->payment_status, [], 'fr') }}</p>
@if ($invoice->receipts)
<h2>Paiements reçus</h2>
<table><thead><tr><th>Reçu</th><th>Mode de paiement</th><th>Date (heure locale)</th><th>MAD</th></tr></thead><tbody>
@foreach ($invoice->receipts as $receipt)
<tr><td>{{ $receipt['kind'] === 'deposit' ? 'Acompte' : 'Règlement' }} n° {{ $receipt['id'] }}</td><td>{{ __('billing.'.$receipt['payment_method'], [], 'fr') }}</td><td>{{ \Carbon\CarbonImmutable::parse($receipt['posted_at'], 'UTC')->timezone('Africa/Casablanca')->format('d/m/Y H:i') }}</td><td>{{ $receipt['amount_mad'] }}</td></tr>
@endforeach
</tbody></table>
@elseif ($invoice->payment_method)
<p>Mode de paiement · {{ __('billing.'.$invoice->payment_method, [], 'fr') }}</p>
@endif
<p>Montant reçu · {{ $invoice->paid_mad }} MAD<br><strong>Reste à payer · {{ $invoice->balance_mad }} MAD</strong></p>
@endsection
