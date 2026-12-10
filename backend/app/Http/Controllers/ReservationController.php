<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\FolioService;
use App\Services\StayService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    private function dates(): array
    {
        return [
            'arrival' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'hotel_id' => ['prohibited'],
        ];
    }

    public function available(Request $request, BookingService $bookings)
    {
        $hotel = $request->user()->receptionHotelId();
        $dates = $request->validate($this->dates());
        return response()->json($bookings->availability($hotel, $dates['arrival'], $dates['departure']));
    }

    public function index(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(Reservation::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $reservations = Reservation::deskRecords($hotel)
            ->when($request->filled('status'), fn ($query) => $query->where('r.status', $request->input('status')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($matches) use ($search) {
                    $matches->where('g.name', 'like', '%'.$search.'%')->orWhere('rooms.number', $search);
                    $reference = ltrim($search, '#');
                    if (ctype_digit($reference)) {
                        $matches->orWhere('r.id', $reference);
                    }
                });
            })
            ->when($request->input('status') === 'checked_out', fn ($query) => $query->orderByDesc('r.checked_out_at'))
            ->when($request->input('status') === 'checked_in', fn ($query) => $query->orderBy('rooms.number'))
            ->orderByDesc('r.id')->paginate(10);
        return response()->json($reservations)->header('Cache-Control', 'private, no-store');
    }

    public function calendar(Request $request, BookingService $bookings)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'start' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'hotel_id' => ['prohibited'],
        ]);
        $week = $bookings->calendar($hotel, CarbonImmutable::parse($input['start'], 'Africa/Casablanca'));
        return response()->json($week)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, BookingService $bookings, FolioService $folios)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate($this->dates() + [
            'guest_id' => ['required_without:guest_name', 'integer', 'prohibits:guest_name'],
            'guest_name' => ['required_without:guest_id', 'string', 'max:120'],
            'room_id' => ['required', 'integer'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'adults' => ['sometimes', 'integer', 'between:1,999'],
            'children' => ['sometimes', 'integer', 'between:0,999'],
            'booking_source' => ['nullable', 'string', 'max:80'],
            'payment_status' => ['sometimes', Rule::in(['unpaid', 'partial', 'paid'])],
            'payment_method' => ['required_if:payment_status,paid,partial', 'prohibited_unless:payment_status,paid,partial', Rule::in(['cash', 'card', 'transfer'])],
            'amount_mad' => ['required_if:payment_status,partial', 'prohibited_unless:payment_status,partial', 'decimal:0,2', 'between:0.01,99999999.99'],
            'quoted_total_centimes' => ['sometimes', 'integer', 'min:0'],
        ]);
        $booking = DB::transaction(function () use ($input, $bookings, $folios, $hotel, $request) {
            $guest = $input['guest_id'] ?? null;
            if ($guest === null) {
                $matches = DB::table('guests')->where(['hotel_id' => $hotel, 'name' => $input['guest_name']])->exists();
                abort_if($matches, 422, 'A guest with this name is registered. Choose their guest record or distinguish the new guest by their full name.');
                $guest = DB::table('guests')->insertGetId(['hotel_id' => $hotel, 'name' => $input['guest_name'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $details = array_intersect_key($input, array_flip(['contact_phone', 'arrival_time', 'adults', 'children', 'booking_source']));
            $booking = $bookings->book($hotel, $guest, $input['room_id'], $input['arrival'], $input['departure'], $details);
            $status = $input['payment_status'] ?? 'unpaid';
            if ($status !== 'unpaid') {
                $total = $booking['total_centimes'];
                abort_if(isset($input['quoted_total_centimes']) && (int) $input['quoted_total_centimes'] !== $total,
                    409, 'The room rate changed. Review the new price before recording payment.');
                $amount = $status === 'paid' ? $total : FolioService::centimes($input['amount_mad']);
                abort_if($amount <= 0 || ($status === 'partial' && $amount >= $total), 422, 'A partial payment must be less than the room total and greater than zero.');
                $folios->postEntry($hotel, $booking['id'], $request->user()->id, (string) Str::uuid(),
                    ['kind' => 'deposit', 'payment_method' => $input['payment_method'], 'unit_centimes' => $amount]);
            }
            return $booking;
        }, 3);
        return response()->json($booking, 201);
    }

    public function transition(Request $request, StayService $stays, int $id)
    {
        $stays->transition($request->user()->receptionHotelId(), $id, $request->route('target'));
        return response()->noContent();
    }

    public function extend(Request $request, BookingService $bookings, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'expected_departure' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:expected_departure', 'after:'.now('Africa/Casablanca')->toDateString()],
        ]);
        $bookings->extend($hotel, $id, $input['expected_departure'], $input['departure']);
        return response()->noContent();
    }

    public function move(Request $request, BookingService $bookings, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate(['from_room' => ['required', 'integer'],
            'to_room' => ['required', 'integer', 'different:from_room'],
            'released_status' => ['required', 'in:cleaning_needed,out_of_service']]);
        $bookings->move($hotel, $id, $input['from_room'], $input['to_room'], $input['released_status'], $request->user()->id);
        return response()->noContent();
    }

    public function key(Request $request, StayService $stays, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'state' => ['required', Rule::in(['issued', 'returned'])],
            'expected_event' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $stays->recordKey($hotel, $id, $request->user()->id, $input['state'], $input['expected_event']);
        return response()->noContent();
    }
}
