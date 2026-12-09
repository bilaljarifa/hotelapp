@extends('billing-print')
@section('title', 'Reçu de paiement n° '.$receipt->id)
@section('property', $receipt->property)
@section('content')
<p>Client · {{ $receipt->guest }}<br>Réservation n° {{ $receipt->reservation_id }}
@if ($receipt->invoice_number)<br>Facture {{ $receipt->invoice_number }}@endif</p>
<p>Encaissé le {{ $localDate }} par {{ $receipt->staff }}</p>
<p>{{ $receipt->kind === 'deposit' ? 'Acompte' : 'Règlement de facture' }} · {{ __('billing.'.$receipt->payment_method, [], 'fr') }}</p>
<p><strong>Montant reçu · {{ $amount }} MAD</strong></p>
@endsection
