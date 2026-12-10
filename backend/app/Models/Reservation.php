<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Reservation extends Model
{
    public const STATUSES = ['confirmed', 'checked_in', 'checked_out', 'cancelled', 'no_show'];

    public static function deskRecords(int $hotel): Builder
    {
        $key = DB::table('reservation_key_events')->whereColumn('reservation_id', 'r.id')->orderByDesc('id')->limit(1);
        $receipts = DB::table('folio_entries')->whereColumn('reservation_id', 'r.id')->whereIn('kind', ['deposit', 'payment']);
        return self::query()->from('reservations as r')->where('r.hotel_id', $hotel)
            ->join('guests as g', 'g.id', '=', 'r.guest_id')->join('rooms', 'rooms.id', '=', 'r.room_id')
            ->leftJoin('invoices as i', 'i.reservation_id', '=', 'r.id')
            ->select(['r.id', 'r.room_id', 'rooms.number as room', 'r.guest_id', 'g.name as guest',
                'g.is_blacklisted', 'g.blacklist_reason', 'r.arrival', 'r.departure', 'r.nightly_centimes',
                'r.total_centimes', 'r.status', 'r.checked_in_at', 'r.checked_out_at', 'r.contact_phone',
                'r.arrival_time', 'r.adults', 'r.children', 'r.booking_source', 'i.total_mad as invoice_total_mad',
                'i.payment_status as invoice_payment_status', 'i.payment_method as invoice_payment_method'])
            ->addSelect(['received_centimes' => (clone $receipts)->selectRaw('COALESCE(SUM(unit_centimes), 0)'),
                'last_payment_method' => (clone $receipts)->select('payment_method')->orderByDesc('id')->limit(1)])
            ->addSelect(['key_state' => (clone $key)->select('state'), 'key_event_id' => (clone $key)->select('id')]);
    }

    protected $casts = [
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];
}
