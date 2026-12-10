import { useState } from 'react'
import { KeyRound, ShieldBan } from 'lucide-react'
import DeskDialog from './DeskDialog'
import RoomMove from './RoomMove'
import { BookingFlag } from './GuestDetails'
import { followingDay, money, partyLabel, paymentMethods, stayLabels, stayNights, stayPayment, stayPhase } from './deskTypes'
import type { Reservation } from './deskTypes'
import { useDeskAction } from './useDeskAction'

type Props = {
  stay: Reservation; today: string; close: () => void; saved: (message: string) => void
  checkIn: () => void; noShow: () => void; checkOut: () => void
}
export default function StayDialog({ stay, today, close, saved, checkIn, noShow, checkOut }: Props) {
  const earliest = followingDay(stay.departure > today ? stay.departure : today)
  const [departure, setDeparture] = useState(earliest)
  const [section, setSection] = useState<'extend' | 'flag' | 'payment' | 'move' | null>(null)
  const [receiptId] = useState(() => crypto.randomUUID())
  const payment = stayPayment(stay)
  const action = useDeskAction()
  const base = '/api/v1/reservations/' + stay.id
  const phase = stayPhase(stay, today)
  const active = stay.status === 'confirmed' || stay.status === 'checked_in'
  const extra = (Date.parse(departure) - Date.parse(stay.departure)) / 86400000
  const withGuest = stay.key_state === 'issued'
  async function handover() {
    const state = withGuest ? 'returned' : 'issued'
    if (await action.submit(base + '/key', 'PATCH', { state, expected_event: stay.key_event_id })) {
      saved('Room ' + stay.room + ' key ' + state + '.')
    }
  }
  return <DeskDialog titleId="stay-title" onClose={close}><div className="stack">
    <header className="section-head"><div><h2 id="stay-title">{stay.guest}</h2><p>Room {stay.room} · Reservation #{stay.id}</p></div>
      <button className="secondary" onClick={close}>Close</button></header>
    <div className="stay-badges"><span className={'stay-chip phase-' + phase}>{stayLabels[phase]}</span>
      {!!stay.is_blacklisted && <span className="stay-chip phase-no_show">Booking blocked</span>}</div>
    <dl className="calendar-details"><dt>Phone</dt><dd>{stay.contact_phone ?? 'Not recorded'}</dd>
      <dt>Arrival</dt><dd>{stay.arrival} · {stay.arrival_time?.slice(0, 5) ?? 'Time unknown'}</dd>
      <dt>Departure</dt><dd>{stay.departure} · {stayNights(stay.arrival, stay.departure)} nights</dd>
      <dt>Occupancy</dt><dd>{partyLabel(stay)}</dd><dt>Booking source</dt><dd>{stay.booking_source ?? 'Not recorded'}</dd>
      <dt>Booked room total</dt><dd>{money(stay.total_centimes)}</dd>
      <dt>{stay.invoice_total_mad == null ? 'Room payment' : 'Invoice payment'}</dt><dd>{payment.label} · {money(payment.received)} received</dd>
      {payment.method && <><dt>Last payment method</dt><dd>{payment.method}</dd></>}</dl>
    {(stay.status === 'checked_in' || stay.status === 'checked_out') && <section className="key-handover">
      <div><KeyRound size={18}/><strong>Room key</strong></div>
      <p>{withGuest ? 'Issued to guest' : stay.key_state === 'returned' ? 'Returned to reception' : 'No handover recorded'}</p>
      {(stay.status === 'checked_in' || withGuest) && <button className="secondary" disabled={action.busy} onClick={() => void handover()}>{withGuest ? 'Record key return' : 'Issue key'}</button>}
    </section>}
    <div className="room-actions">
      {active && payment.balance > 0 && <button className="secondary" onClick={() => setSection(section === 'payment' ? null : 'payment')}>Record payment</button>}
      {stay.status === 'confirmed' && stay.arrival <= today && <>
        {stay.departure > today && <button onClick={checkIn}>Check in</button>}
        <button className="secondary" onClick={noShow}>Mark no-show</button></>}
      {stay.status === 'checked_in' && <button onClick={checkOut}>Check out</button>}
      {stay.status === 'checked_in' && stay.departure > today && <button className="secondary" onClick={() => setSection(section === 'move' ? null : 'move')}>Change room</button>}
      {active && !stay.is_blacklisted && <button className="secondary" aria-expanded={section === 'extend'} onClick={() => setSection(section === 'extend' ? null : 'extend')}>Extend stay</button>}
      <button className="secondary" aria-expanded={section === 'flag'} onClick={() => setSection(section === 'flag' ? null : 'flag')}><ShieldBan size={15}/>Guest blacklist</button>
    </div>
    {section === 'move' && <RoomMove stay={stay} today={today} saved={saved}/>}
    {section === 'payment' && <form className="stay-operation" onSubmit={async event => {
      event.preventDefault()
      const fields = new FormData(event.currentTarget)
      if (await action.submit(base + '/folio/deposits', 'POST', { request_id: receiptId, amount_mad: fields.get('amount'), payment_method: fields.get('method') })) saved('Payment recorded for reservation #' + stay.id + '.')
    }}><div className="field-pair"><label>Amount received (MAD)<input name="amount" type="number" min="0.01" max={payment.balance / 100} step="0.01" defaultValue={(payment.balance / 100).toFixed(2)} required/></label>
      <label>Payment method<select name="method" defaultValue="" required><option value="" disabled>Select method</option>
        {Object.entries(paymentMethods).map(([code, label]) => <option key={code} value={code}>{label}</option>)}</select></label></div>
      <button disabled={action.busy}>Save payment</button></form>}
    {section === 'extend' && <form className="stay-operation" onSubmit={async event => {
      event.preventDefault()
      if (await action.submit(base + '/extend', 'PATCH', { expected_departure: stay.departure, departure })) saved('Reservation #' + stay.id + ' extended to ' + departure + '.')
    }}><label>New departure<input type="date" required min={earliest} value={departure} onChange={event => setDeparture(event.target.value)}/></label>
      {departure >= earliest && <p>{extra} extra {extra === 1 ? 'night' : 'nights'} · {money(extra * stay.nightly_centimes)} additional · New room total <strong>{money(stay.total_centimes + extra * stay.nightly_centimes)}</strong></p>}
      <button disabled={action.busy || departure < earliest}>Confirm extension</button></form>}
    {section === 'flag' && <div className="stay-operation"><BookingFlag guest={{ id: stay.guest_id, is_blacklisted: stay.is_blacklisted, blacklist_reason: stay.blacklist_reason }}
      onChange={() => saved(stay.is_blacklisted ? 'Guest booking block removed.' : 'Guest blocked from new bookings and extensions.')}/></div>}
    {action.error && <p role="alert">{action.error}</p>}
  </div></DeskDialog>
}
