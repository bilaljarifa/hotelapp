<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(new DateTime('2026-05-10 12:00:00 UTC'));
    $this->hotel = DB::table('hotels')->insertGetId(['slug' => 'atlas', 'name' => 'Atlas', 'city' => 'Rabat', 'tax_basis_points' => 500]);
    $this->type = DB::table('room_types')->insertGetId(['hotel_id' => $this->hotel, 'name' => 'Suite', 'rate_centimes' => 25005]);
    $this->room = DB::table('rooms')->insertGetId(['hotel_id' => $this->hotel, 'room_type_id' => $this->type, 'number' => '204', 'status' => 'available']);
    $this->guest = DB::table('guests')->insertGetId(['hotel_id' => $this->hotel, 'name' => 'Lina Atlas']);
    $this->staff = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'receptionist')->value('id')]);
    $this->actingAs($this->staff);
    $this->details = ['room_id' => $this->room, 'guest_id' => $this->guest, 'arrival' => '2026-05-10', 'departure' => '2026-05-12'];
    $this->id = $this->postJson('/api/v1/reservations', $this->details)->assertCreated()->json('id');
    $this->stay = '/api/v1/reservations/'.$this->id;
    $this->readiness = '/api/v1/rooms/'.$this->room.'/status';
    $this->guestUrl = '/api/v1/guests/'.$this->guest;
});

it('saves guest and stay details with an advance receipt that is credited at checkout', function () {
    $input = ['room_id' => $this->room, 'arrival' => '2026-05-12', 'departure' => '2026-05-15',
        'guest_name' => 'Mina Example', 'contact_phone' => '+212 600 000 000', 'arrival_time' => '18:30',
        'adults' => 2, 'children' => 1, 'booking_source' => 'Expedia', 'payment_status' => 'partial',
        'payment_method' => 'card', 'amount_mad' => '300.00'];
    $id = $this->postJson('/api/v1/reservations', $input)->assertCreated()->json('id');
    $this->getJson('/api/v1/reservations/calendar?start=2026-05-12')->assertJsonPath('stays.0.guest', 'Mina Example')
        ->assertJsonPath('stays.0.contact_phone', $input['contact_phone'])->assertJsonPath('stays.0.adults', 2)
        ->assertJsonPath('stays.0.children', 1)->assertJsonPath('stays.0.booking_source', 'Expedia')
        ->assertJsonPath('stays.0.last_payment_method', 'card');
    $row = $this->getJson('/api/v1/reservations')->json('data.0');
    expect(substr($row['arrival_time'], 0, 5))->toBe('18:30');
    expect((int) $row['received_centimes'])->toBe(30000);
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertJsonPath('by_method.card', '300.00');
    $this->travelTo(new DateTime('2026-05-12 12:00:00 UTC'));
    $this->postJson("/api/v1/reservations/$id/check-in")->assertNoContent();
    $this->postJson("/api/v1/reservations/$id/check-out")->assertNoContent();
    $this->getJson("/api/v1/reservations/$id/invoice")->assertJsonPath('paid_mad', '300.00')
        ->assertJsonPath('subtotal_mad', '750.15')->assertJsonPath('balance_mad', '487.66');
});

it('rolls back an invalid advance and records a full room payment once', function () {
    $input = ['room_id' => $this->room, 'arrival' => '2026-05-12', 'departure' => '2026-05-13',
        'guest_name' => 'New Arrival', 'booking_source' => 'Booking.com', 'payment_method' => 'transfer'];
    $this->postJson('/api/v1/reservations', $input + ['payment_status' => 'partial', 'amount_mad' => '300.00'])->assertUnprocessable();
    $this->assertDatabaseMissing('guests', ['name' => 'New Arrival']);
    $this->assertDatabaseCount('folio_entries', 0);
    $this->postJson('/api/v1/reservations', $input + ['payment_status' => 'paid'])->assertCreated();
    $this->assertDatabaseCount('folio_entries', 1);
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertJsonPath('by_method.transfer', '250.05');
});

it('extends an occupied room at the booked rate up to the next arrival', function () {
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    DB::table('room_types')->where('id', $this->type)->update(['rate_centimes' => 30000]);
    $this->postJson('/api/v1/reservations', array_replace($this->details, ['arrival' => '2026-05-15', 'departure' => '2026-05-17']))->assertCreated();
    $extend = ['expected_departure' => '2026-05-12', 'departure' => '2026-05-15'];
    $this->patchJson($this->stay.'/extend', array_replace($extend, ['departure' => '2026-05-16']))->assertConflict();
    $this->patchJson($this->guestUrl.'/blacklist', ['is_blacklisted' => true, 'blacklist_reason' => 'Outstanding balance'])->assertNoContent();
    $this->patchJson($this->stay.'/extend', $extend)->assertUnprocessable();
    $this->patchJson($this->guestUrl.'/blacklist', ['is_blacklisted' => false])->assertNoContent();
    $this->patchJson($this->stay.'/extend', $extend)->assertNoContent();
    $this->patchJson($this->stay.'/extend', $extend)->assertNoContent();
    $this->patchJson($this->stay.'/extend', array_replace($extend, ['departure' => '2026-05-14']))->assertConflict();
    $this->getJson('/api/v1/reservations/calendar?start=2026-05-15')->assertJsonPath('events.0.id', $this->id);
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $this->getJson($this->stay.'/invoice')->assertJsonPath('items.0.quantity', 5)->assertJsonPath('subtotal_mad', '1250.25');
});

it('tracks the physical key through checkout and rejects stale handovers', function () {
    $key = $this->stay.'/key';
    $issue = ['state' => 'issued', 'expected_event' => null];
    $this->patchJson($key, $issue)->assertConflict();
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->patchJson($key, $issue)->assertNoContent();
    $this->patchJson($key, $issue)->assertNoContent();
    $event = $this->getJson('/api/v1/reservations/calendar?start=2026-05-10')->assertJsonPath('stays.0.key_state', 'issued')->json('stays.0.key_event_id');
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $this->patchJson($key, ['state' => 'returned', 'expected_event' => null])->assertConflict();
    $this->patchJson($key, ['state' => 'returned', 'expected_event' => $event])->assertNoContent();
    $this->getJson('/api/v1/reservations?status=checked_out')->assertJsonPath('data.0.key_state', 'returned');
    $this->assertDatabaseCount('reservation_key_events', 2);
    $this->assertDatabaseHas('reservation_key_events', ['reservation_id' => $this->id, 'staff_id' => $this->staff->id, 'state' => 'returned']);
});

it('keeps no-shows visible on the calendar without holding nights', function () {
    $this->postJson($this->stay.'/no-show')->assertNoContent();
    $this->getJson('/api/v1/reservations/calendar?start=2026-05-10')->assertJsonCount(0, 'stays')
        ->assertJsonPath('events.0.status', 'no_show')->assertJsonPath('days.0.available.0', $this->room);
});

it('settles a stay with extras, a deposit and two payment methods without duplicating receipts', function () {
    $folio = $this->stay.'/folio';
    $charge = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'description' => 'Breakfast', 'quantity' => 2, 'unit_mad' => '60.25'];
    $deposit = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'amount_mad' => '200.00', 'payment_method' => 'cash'];
    $this->postJson($folio.'/charges', $charge)->assertConflict();
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($folio.'/charges', $charge)->assertNoContent();
    $this->postJson($folio.'/charges', $charge)->assertNoContent();
    $this->postJson($folio.'/charges', array_replace($charge, ['quantity' => 3]))->assertConflict();
    $this->postJson($folio.'/deposits', array_replace($deposit, ['amount_mad' => '621.00']))->assertUnprocessable();
    $this->postJson($folio.'/deposits', $deposit)->assertNoContent();
    $this->postJson($folio.'/deposits', $deposit)->assertNoContent();
    $this->getJson($folio)->assertOk()->assertJsonPath('items.1.amount_mad', '120.50')
        ->assertJsonPath('paid_mad', '200.00')->assertJsonPath('balance_mad', '451.63');
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertJsonPath('by_method.cash', '200.00')->assertJsonCount(1, 'receipts.data');
    $depositId = DB::table('folio_entries')->where('request_id', $deposit['request_id'])->value('id');
    $this->get("/api/v1/receipts/$depositId/print")->assertOk()->assertSee('Acompte')->assertSee('Espèces')
        ->assertSee('200.00 MAD')->assertSee('Lina Atlas')->assertSee($this->staff->name);
    $chargeId = DB::table('folio_entries')->where('request_id', $charge['request_id'])->value('id');
    $this->get("/api/v1/receipts/$chargeId/print")->assertNotFound();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $this->postJson($folio.'/charges', array_replace($charge, ['request_id' => (string) \Illuminate\Support\Str::uuid()]))->assertConflict();
    $invoice = $this->getJson($this->stay.'/invoice')->assertJsonPath('subtotal_mad', '620.60')->assertJsonPath('tax_mad', '31.03')
        ->assertJsonPath('balance_mad', '451.63')->json();
    $this->getJson($this->guestUrl.'/history')->assertJsonPath('total_spent_mad', '200.00');
    $pay = '/api/v1/invoices/'.$invoice['id'].'/pay';
    $split = ['payment_method' => 'transfer', 'amount_mad' => '100.01', 'request_id' => (string) \Illuminate\Support\Str::uuid()];
    $this->patchJson($pay, ['payment_method' => 'card', 'amount_mad' => '25.00'])->assertUnprocessable();
    $this->patchJson($pay, array_replace($split, ['amount_mad' => '451.64']))->assertUnprocessable();
    $this->travelTo(new DateTime('2026-05-10 23:30:00 UTC'));
    $this->patchJson($pay, $split)->assertNoContent();
    $this->patchJson($pay, $split)->assertNoContent();
    $this->getJson($this->stay.'/invoice')->assertJsonPath('balance_mad', '351.62');
    $this->get($this->stay.'/invoice?format=html')->assertSee('Breakfast')->assertSee('351.62 MAD')->assertSee('Partiellement payée');
    $receiptId = DB::table('folio_entries')->where('request_id', $split['request_id'])->value('id');
    $this->get("/api/v1/receipts/$receiptId/print")->assertOk()->assertSee('Reçu de paiement n° '.$receiptId)
        ->assertSee('100.01 MAD')->assertSee('Virement bancaire')->assertSee($invoice['invoice_number'])
        ->assertSee('11/05/2026 00:30')->assertSee('window.print()', false);
    $this->patchJson($pay, ['payment_method' => 'card'])->assertNoContent();
    $this->patchJson($pay, $split)->assertNoContent();
    $this->getJson($this->stay.'/invoice')->assertJsonPath('balance_mad', '0.00')->assertJsonPath('paid_mad', '651.63')
        ->assertJsonPath('payment_status', 'paid')->assertJsonCount(3, 'receipts');
    $this->getJson($this->guestUrl.'/history')->assertJsonPath('total_spent_mad', '651.63');
    $this->getJson('/api/v1/collections?date=2026-05-11')->assertJsonPath('by_method.card', '351.62')
        ->assertJsonPath('by_method.transfer', '100.01')->assertJsonPath('total_mad', '451.63')->assertJsonPath('receipts.data.0.local_time', '00:30');
});

it('keeps folios and collection totals inside the assigned hotel and role', function () {
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $folio = $this->stay.'/folio';
    $deposit = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'amount_mad' => '5.00', 'payment_method' => 'cash'];
    $this->postJson($folio.'/deposits', $deposit)->assertNoContent();
    $other = DB::table('hotels')->insertGetId(['slug' => 'other', 'name' => 'Other', 'city' => 'Rabat']);
    $receiptId = DB::table('folio_entries')->where('request_id', $deposit['request_id'])->value('id');
    $this->staff->forceFill(['hotel_id' => $other])->save();
    $this->get("/api/v1/receipts/$receiptId/print")->assertNotFound();
    $this->getJson($folio)->assertNotFound();
    $this->postJson($folio.'/deposits', $deposit)->assertNotFound();
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertJsonPath('total_mad', '0.00')->assertJsonCount(0, 'receipts.data');
    $this->staff->forceFill(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'housekeeping')->value('id')])->save();
    $this->getJson($folio)->assertForbidden();
    $this->get("/api/v1/receipts/$receiptId/print")->assertForbidden();
    $this->postJson($folio.'/deposits', $deposit)->assertForbidden();
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertForbidden();
});

it('finds issued invoices by number, guest and payment state using the settled balance', function () {
    $list = '/api/v1/invoices';
    $this->getJson($list)->assertOk()->assertJsonCount(0, 'data');
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $invoice = $this->getJson($this->stay.'/invoice')->assertOk()->json();
    $this->getJson($list.'?search=Atlas&status=unpaid')->assertJsonCount(1, 'data')->assertJsonPath('data.0.balance_mad', '525.11')
        ->assertJsonPath('data.0.guest', 'Lina Atlas')->assertJsonPath('data.0.issued_date', '2026-05-10');
    $this->getJson($list.'?search=%25')->assertJsonCount(0, 'data');
    $pay = '/api/v1/invoices/'.$invoice['id'].'/pay';
    $this->patchJson($pay, ['payment_method' => 'cash', 'amount_mad' => '50.00', 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertNoContent();
    $this->getJson($list.'?search='.$invoice['invoice_number'].'&status=partial')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.paid_mad', '50.00')->assertJsonPath('data.0.balance_mad', '475.11');
    $this->getJson($list.'?status=unpaid')->assertJsonCount(0, 'data');
    $this->patchJson($pay, ['payment_method' => 'card'])->assertNoContent();
    $this->getJson($list.'?status=paid')->assertJsonPath('data.0.balance_mad', '0.00');
    $this->getJson($list.'?status=partial')->assertJsonCount(0, 'data');
    $this->getJson($list.'?status=unknown')->assertUnprocessable();

    $other = DB::table('hotels')->insertGetId(['slug' => 'other', 'name' => 'Other', 'city' => 'Fès']);
    $this->staff->forceFill(['hotel_id' => $other])->save();
    $this->getJson($list.'?search=Atlas')->assertJsonCount(0, 'data');
    $this->staff->forceFill(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'housekeeping')->value('id')])->save();
    $this->getJson($list)->assertForbidden();
});

it('preserves a maintenance hold applied after housekeeping opened the cleaning queue', function () {
    $this->patchJson($this->readiness, ['status' => 'cleaning_needed'])->assertNoContent();
    $this->patchJson($this->readiness, ['status' => 'out_of_service'])->assertNoContent();
    $this->patchJson($this->readiness, ['status' => 'available', 'expected_status' => 'cleaning_needed'])->assertConflict();
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'out_of_service']);
});

it('preserves paid invoices from before individual receipts were recorded', function () {
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    DB::table('invoices')->where('reservation_id', $this->id)->update(['payment_status' => 'paid', 'payment_method' => 'cash']);
    $this->getJson($this->stay.'/invoice')->assertJsonPath('balance_mad', '0.00')->assertJsonPath('paid_mad', '525.11')->assertJsonCount(0, 'receipts');
    $this->getJson($this->guestUrl.'/history')->assertJsonPath('total_spent_mad', '525.11');
    $this->getJson('/api/v1/collections?date=2026-05-10')->assertJsonPath('total_mad', '0.00');
});

it('takes an arrival through checkout, billing, payment and room cleaning', function () {
    $this->getJson('/api/v1/desk')->assertJsonPath('todayArrivals.0.id', $this->id);
    $this->getJson($this->stay.'/invoice')->assertNotFound();
    $this->postJson($this->stay.'/check-out')->assertConflict();
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'occupied']);
    expect(DB::table('reservations')->where('id', $this->id)->value('checked_in_at'))->not->toBeNull();
    $this->patchJson($this->readiness, ['status' => 'available'])->assertConflict();
    $this->deleteJson($this->stay)->assertConflict();
    $this->postJson($this->stay.'/no-show')->assertConflict();
    $this->getJson('/api/v1/reservations?status=checked_in')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/availability?arrival=2026-05-11&departure=2026-05-12')->assertExactJson([]);
    $this->getJson('/api/v1/availability?arrival=2026-05-12&departure=2026-05-13')->assertJsonCount(1);

    $this->travel(2)->days();
    $this->getJson('/api/v1/desk')->assertJsonPath('todayDepartures.0.id', $this->id);
    DB::table('room_types')->where('id', $this->type)->update(['rate_centimes' => 100000]);
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $this->getJson('/api/v1/desk')->assertJsonCount(0, 'todayDepartures');
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'cleaning_needed']);
    expect(DB::table('reservations')->where('id', $this->id)->value('checked_out_at'))->not->toBeNull();
    $invoice = $this->getJson($this->stay.'/invoice')->assertOk()->assertJsonPath('items.0.quantity', 2)
        ->assertJsonPath('items.0.unit_mad', '250.05')->assertJsonPath('subtotal_mad', '500.10')
        ->assertJsonPath('tax_mad', '25.01')->assertJsonPath('total_mad', '525.11')->assertJsonPath('payment_status', 'unpaid')->json();
    $this->get($this->stay.'/invoice?format=html')->assertOk()->assertSee($invoice['invoice_number'])->assertSee('525.11 MAD')->assertSee('Room 204');
    $this->getJson($this->guestUrl.'/history')->assertJsonPath('total_spent_mad', '0.00')->assertJsonPath('stays.data.0.id', $this->id);
    $pay = '/api/v1/invoices/'.$invoice['id'].'/pay';
    $this->patchJson($pay, ['payment_method' => 'cheque'])->assertUnprocessable();
    $this->patchJson($pay, ['payment_method' => 'card'])->assertNoContent();
    $this->patchJson($pay, ['payment_method' => 'card'])->assertNoContent();
    $this->patchJson($pay, ['payment_method' => 'cash'])->assertConflict();
    $this->patchJson($this->readiness, ['status' => 'available'])->assertNoContent();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'available']);
    $this->getJson($this->guestUrl.'/history')->assertJsonPath('total_spent_mad', '525.11');
    $this->getJson($this->stay.'/invoice')->assertJsonPath('payment_method', 'card')->assertJsonPath('payment_status', 'paid');
});

it('releases a no-show and preserves independent occupancy and cleaning holds', function () {
    $this->travel(-1)->days();
    $this->postJson($this->stay.'/no-show')->assertConflict();
    $this->postJson($this->stay.'/check-in')->assertConflict();
    $this->travel(1)->days();
    $this->patchJson($this->readiness, ['status' => 'cleaning_needed'])->assertNoContent();
    $this->postJson($this->stay.'/check-in')->assertConflict();
    $this->postJson($this->stay.'/no-show')->assertNoContent();
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'cleaning_needed']);
    $this->patchJson($this->readiness, ['status' => 'available'])->assertNoContent();
    $new = $this->postJson('/api/v1/reservations', $this->details)->assertCreated()->json('id');
    $this->postJson('/api/v1/reservations/'.$new.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/no-show')->assertNoContent();
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'occupied']);
    $this->assertDatabaseHas('reservations', ['id' => $this->id, 'status' => 'no_show']);
    $this->assertDatabaseCount('invoices', 0);
});

it('makes the same dates bookable immediately after a no-show in a ready room', function () {
    $this->postJson($this->stay.'/no-show')->assertNoContent();
    $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => 'available']);
    $this->postJson('/api/v1/reservations', $this->details)->assertCreated();
    $this->getJson('/api/v1/reservations?status=no_show')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->id);
});

it('rejects payment against a void invoice', function () {
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $invoice = DB::table('invoices')->where('reservation_id', $this->id);
    $invoice->update(['payment_status' => 'void']);
    $this->patchJson('/api/v1/invoices/'.$invoice->value('id').'/pay', ['payment_method' => 'transfer'])->assertConflict();
    $this->assertDatabaseHas('invoices', ['reservation_id' => $this->id, 'payment_status' => 'void', 'payment_method' => null]);
});

it('requires a blacklist reason, blocks booking and permits booking after removal', function () {
    $this->deleteJson($this->stay)->assertNoContent();
    $url = $this->guestUrl.'/blacklist';
    $this->patchJson($url, ['is_blacklisted' => true])->assertUnprocessable()->assertJsonValidationErrors('blacklist_reason');
    $this->patchJson($url, ['is_blacklisted' => true, 'blacklist_reason' => 'Unsettled previous bill'])->assertNoContent();
    $this->getJson('/api/v1/guests?search=Lina')->assertJsonPath('data.0.is_blacklisted', true);
    $this->postJson('/api/v1/reservations', $this->details)->assertUnprocessable()
        ->assertJsonPath('errors.guest_id.0', 'Booking blocked for this guest: Unsettled previous bill');
    $this->patchJson($url, ['is_blacklisted' => false])->assertNoContent();
    $this->assertDatabaseHas('guests', ['id' => $this->guest, 'blacklisted_at' => null, 'blacklist_reason' => null]);
    $this->postJson('/api/v1/reservations', $this->details)->assertCreated();
});

it('restricts housekeeping to room operations in its own property', function () {
    $this->staff->forceFill(['role_id' => DB::table('roles')->where('code', 'housekeeping')->value('id')])->save();
    $this->getJson('/api/v1/me')->assertJsonPath('workspace', 'housekeeping');
    $this->getJson('/api/v1/rooms')->assertOk()->assertJsonPath('0.number', '204');
    $this->patchJson($this->readiness, ['status' => 'occupied'])->assertUnprocessable();
    foreach (['out_of_service', 'cleaning_needed', 'available'] as $status) {
        $this->patchJson($this->readiness, ['status' => $status])->assertNoContent();
        $this->assertDatabaseHas('rooms', ['id' => $this->room, 'status' => $status]);
    }
    $this->getJson('/api/v1/desk')->assertForbidden();
    $this->getJson($this->guestUrl.'/history')->assertForbidden();
    $this->postJson($this->stay.'/check-in')->assertForbidden();
    $this->getJson($this->stay.'/invoice')->assertForbidden();
});

it('isolates stay transitions, housekeeping, history, blacklist and invoices by hotel', function () {
    $this->postJson($this->stay.'/check-in')->assertNoContent();
    $this->postJson($this->stay.'/check-out')->assertNoContent();
    $invoice = $this->getJson($this->stay.'/invoice')->assertOk()->json('id');
    $other = DB::table('hotels')->insertGetId(['slug' => 'other', 'name' => 'Other hotel', 'city' => 'Fès']);
    $this->staff->forceFill(['hotel_id' => $other])->save();
    foreach (['check-in', 'check-out', 'no-show'] as $action) {
        $this->postJson($this->stay.'/'.$action)->assertNotFound();
    }
    $this->getJson('/api/v1/rooms')->assertExactJson([]);
    $this->patchJson($this->readiness, ['status' => 'available'])->assertNotFound();
    $this->patchJson($this->guestUrl.'/blacklist', ['is_blacklisted' => true, 'blacklist_reason' => 'Other'])->assertNotFound();
    $this->getJson($this->guestUrl.'/history')->assertNotFound();
    $this->get($this->stay.'/invoice?format=html')->assertNotFound();
    $this->patchJson('/api/v1/invoices/'.$invoice.'/pay', ['payment_method' => 'transfer'])->assertNotFound();
    $this->assertDatabaseHas('invoices', ['id' => $invoice, 'payment_status' => 'unpaid']);
});
