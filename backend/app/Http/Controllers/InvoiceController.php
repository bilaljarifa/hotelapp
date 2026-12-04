<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\FolioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index(Request $request, FolioService $folios)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'in:unpaid,partial,paid,void'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $receipts = DB::table('folio_entries')->where('hotel_id', $hotel)->whereIn('kind', ['deposit', 'payment'])
            ->groupBy('reservation_id')->selectRaw('reservation_id, SUM(unit_centimes) AS collected');
        $query = Invoice::query()->where('invoices.hotel_id', $hotel)
            ->join('reservations as r', 'r.id', '=', 'invoices.reservation_id')
            ->join('guests as g', 'g.id', '=', 'r.guest_id')
            ->leftJoinSub($receipts, 'receipts', 'receipts.reservation_id', '=', 'r.id')
            ->select('invoices.id', 'invoices.invoice_number', 'invoices.reservation_id', 'invoices.issued_at',
                'invoices.total_mad', 'invoices.payment_status', 'g.name as guest', 'receipts.collected');
        if ($request->filled('search')) {
            $pattern = '%'.strtr($input['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($match) use ($pattern) {
                $match->whereRaw("invoices.invoice_number LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("g.name LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
        $status = $input['status'] ?? null;
        if ($status === 'partial' || $status === 'unpaid') {
            $query->where('invoices.payment_status', 'unpaid')
                ->whereRaw($status === 'partial' ? 'COALESCE(collected, 0) > 0' : 'COALESCE(collected, 0) = 0');
        } elseif ($status) {
            $query->where('invoices.payment_status', $status);
        }
        $page = $query->orderByDesc('invoices.issued_at')->orderByDesc('invoices.id')->paginate(20);
        $page->through(function (Invoice $invoice) use ($folios) {
            $amounts = $folios->invoiceAmounts($invoice, (int) $invoice->collected);
            $status = $invoice->payment_status === 'unpaid' && $invoice->collected > 0 ? 'partial' : $invoice->payment_status;
            return $invoice->only(['id', 'invoice_number', 'reservation_id', 'guest', 'total_mad'])
                + ['issued_date' => $invoice->issued_at->timezone('Africa/Casablanca')->toDateString(), 'status' => $status] + $amounts;
        });
        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, FolioService $folios, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $invoice = DB::transaction(function () use ($hotel, $id, $folios) {
            $invoice = Invoice::where(['hotel_id' => $hotel, 'reservation_id' => $id])->firstOrFail();
            foreach ($folios->settlement($invoice) as $name => $value) {
                $invoice->setAttribute($name, $value);
            }
            return $invoice;
        });
        if ($request->query('format') === 'html' || $request->prefers(['application/json', 'text/html']) === 'text/html') {
            $property = DB::table('hotels')->where('id', $hotel)->value('name');
            $guest = DB::table('reservations as r')->join('guests as g', 'g.id', '=', 'r.guest_id')
                ->where(['r.hotel_id' => $hotel, 'r.id' => $id])->value('g.name');
            return response()->view('invoice', compact('invoice', 'property', 'guest'))->header('Cache-Control', 'private, no-store');
        }
        return response()->json($invoice)->header('Cache-Control', 'private, no-store');
    }

    public function pay(Request $request, FolioService $folios, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'payment_method' => ['required', 'in:cash,card,transfer'], 'hotel_id' => ['prohibited'],
            'amount_mad' => ['required_with:request_id', 'decimal:0,2', 'between:0.01,99999999.99'],
            'request_id' => ['required_with:amount_mad', 'uuid'],
        ]);
        $amount = isset($input['amount_mad']) ? FolioService::centimes($input['amount_mad']) : null;
        $folios->pay($hotel, $id, $request->user()->id, $input['payment_method'], $amount, $input['request_id'] ?? null);
        return response()->noContent();
    }
}
