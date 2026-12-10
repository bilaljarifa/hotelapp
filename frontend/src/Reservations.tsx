import { useState } from 'react'
import InvoiceDialog from './InvoiceDialog'
import FolioDialog from './FolioDialog'
import DeskDialog from './DeskDialog'
import ReservationCalendar from './ReservationCalendar'
import StayDialog from './StayDialog'
import { useDeskAction } from './useDeskAction'
import { CalendarDays } from 'lucide-react'
import { csrfHeaders, staffRequest } from './session'
import { useDeskResource } from './useDeskResource'
import { dateLabel, followingDay, money, offsetDay, partyLabel, paymentMethods, statusLabel, stayLabels, stayNights, stayPayment, stayPhase } from './deskTypes'
import type { Guest, Page, Reservation, Room } from './deskTypes'
import type { FormEvent } from 'react'

type BookingStart = { arrival: string; roomId?: number }
function BookingForm({ today, initial, onSaved, onClose }: { today: string; initial: BookingStart; onSaved: (id: number, arrival: string) => void; onClose: () => void }) {
  const [arrival, setArrival] = useState(initial.arrival)
  const [departure, setDeparture] = useState(followingDay(initial.arrival))
  const [roomId, setRoomId] = useState(initial.roomId?.toString() ?? '')
  const [guestId, setGuestId] = useState('')
  const [search, setSearch] = useState('')
  const [source, setSource] = useState('Direct')
  const [payment, setPayment] = useState('unpaid')
  const [revision, setRevision] = useState(0)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const valid = arrival >= today && departure > arrival
  const availability = useDeskResource<Room[]>(valid ? '/api/v1/availability?arrival=' + arrival + '&departure=' + departure : null, revision)
  const guests = useDeskResource<Page<Guest>>('/api/v1/guests?search=' + encodeURIComponent(search))
  const room = availability.data?.find(item => String(item.id) === roomId)
  const guest = guests.data?.data.find(item => String(item.id) === guestId)
  const nights = stayNights(arrival, departure)
  const maxNights = arrival ? stayNights(arrival, '9999-12-31') : undefined
  const canBookGuest = guest ? !guest.is_blacklisted : !guestId && !!search.trim()

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!room || !canBookGuest || !valid) return
    const fields = new FormData(event.currentTarget)
    setSaving(true)
    setError('')
    try {
      const response = await staffRequest('/api/v1/reservations', {
        method: 'POST', headers: await csrfHeaders(),
        body: JSON.stringify({ arrival, departure, room_id: room.id, ...(guest ? { guest_id: guest.id } : { guest_name: search.trim() }),
          contact_phone: fields.get('phone') || null, arrival_time: fields.get('eta') || null,
          adults: Number(fields.get('adults')), children: Number(fields.get('children')),
          booking_source: source === 'Other' ? fields.get('source_name') : source, payment_status: payment,
          ...(payment !== 'unpaid' && { payment_method: fields.get('method'), quoted_total_centimes: nights * room.rate_centimes }),
          ...(payment === 'partial' && { amount_mad: fields.get('amount') }),
        }),
      })
      if (response.status === 409) {
        setRoomId('')
        setRevision(value => value + 1)
        const problem = await response.json().catch(() => null)
        throw new Error(problem?.message ?? 'Availability changed. Check the room and price again.')
      }
      if (!response.ok) {
        const problem = await response.json().catch(() => null)
        throw new Error(problem?.errors?.guest_id?.[0] ?? problem?.message ?? 'Unable to confirm the reservation.')
      }
      onSaved((await response.json()).id, arrival)
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Unable to save the reservation.') }
    finally { setSaving(false) }
  }

  return <form className="panel booking-form" onSubmit={submit}>
    <div className="section-head"><h2>New reservation</h2><button type="button" className="text-button" onClick={onClose} disabled={saving}>Close</button></div>
    <fieldset disabled={saving}><legend>Guest and contact</legend>
    <div className="field-pair"><label>Guest name<input placeholder="Full name" autoComplete="name" maxLength={120} required={!guest} value={guest?.name ?? search} onChange={e => { setSearch(e.target.value); setGuestId('') }} /></label>
    <label>Phone number<input type="tel" name="phone" autoComplete="tel" maxLength={40} placeholder="+212 …"/></label></div>
    <label>Registered guest<select value={guestId} onChange={e => setGuestId(e.target.value)}>
      <option value="">New guest</option>{guests.data?.data.map(item => <option key={item.id} value={item.id}>{item.name}{item.email ? ' · ' + item.email : ''}</option>)}
    </select></label>
    {guest?.is_blacklisted && <p role="alert">Booking blocked · {guest.blacklist_reason}</p>}
    </fieldset>
    <fieldset disabled={saving}><legend>Stay and occupancy</legend><div className="field-pair">
      <label>Arrival<input type="date" min={today} value={arrival} required onChange={e => {
        setArrival(e.target.value)
        if (e.target.value) setDeparture(offsetDay(e.target.value, nights > 0 ? nights : 1))
      }} /></label>
      <label>Departure<input type="date" min={arrival ? followingDay(arrival) : today} value={departure} required onChange={e => setDeparture(e.target.value)} /></label>
    </div>
    <div className="field-pair"><label>Expected arrival time<input type="time" name="eta"/></label>
      <label>Nights<input type="number" min={1} max={maxNights} required value={Number.isFinite(nights) ? nights : ''} onChange={e => {
        const value = e.target.valueAsNumber
        setDeparture(maxNights && Number.isInteger(value) && value >= 1 && value <= maxNights ? offsetDay(arrival, value) : '')
      }}/></label></div>
    <div className="field-pair"><label>Adults<input type="number" name="adults" defaultValue={1} min={1} max={999} required/></label>
      <label>Children<input type="number" name="children" defaultValue={0} min={0} max={999} required/></label></div>
    <label>Available room<select value={room ? roomId : ''} required onChange={e => setRoomId(e.target.value)}>
      <option value="">{!valid ? 'Choose valid dates' : !availability.data ? 'Checking rooms…' : availability.data.length ? 'Select a room' : 'No rooms available'}</option>
      {availability.data?.map(item => <option key={item.id} value={item.id}>{item.number} · {item.type} · {money(item.rate_centimes)} / night</option>)}
    </select></label>
    {roomId && availability.data && !room && <p role="status">The selected room is unavailable for this stay. Choose another room or change the dates.</p>}
    </fieldset>
    <fieldset disabled={saving}><legend>Booking source and payment</legend>
    <div className="field-pair"><label>Booking source<select value={source} onChange={e => setSource(e.target.value)}>
      {['Direct', 'Booking.com', 'Expedia', 'Airbnb', 'Travel agency', 'Other'].map(name => <option key={name}>{name}</option>)}</select></label>
    <label>Room payment<select value={payment} onChange={e => setPayment(e.target.value)}>
      <option value="unpaid">Unpaid</option><option value="partial">Partially paid</option><option value="paid">Paid in full</option></select></label></div>
    {source === 'Other' && <label>Source name<input name="source_name" maxLength={80} required/></label>}
    {payment !== 'unpaid' && <div className="field-pair"><label>Payment method<select name="method" defaultValue="" required>
      <option value="" disabled>Select method</option>{Object.entries(paymentMethods).map(([code, label]) => <option key={code} value={code}>{label}</option>)}</select></label>
      {payment === 'partial' && <label>Amount received (MAD)<input type="number" name="amount" min="0.01" max={room ? (nights * room.rate_centimes - 1) / 100 : undefined} step="0.01" required/></label>}</div>}
    </fieldset>
    {(availability.error || guests.error || error) && <p role="alert">{error || availability.error || guests.error}</p>}
    <div className="quote"><span>{room ? nights + (nights === 1 ? ' night' : ' nights') + ' × ' + money(room.rate_centimes) : 'Stay total'}</span><strong>{room && valid ? money(room.rate_centimes * nights) : '—'}</strong></div>
    <button disabled={saving || !valid || !room || !canBookGuest}>{saving ? 'Saving…' : 'Confirm reservation'}</button>
  </form>
}

const filters = {
  confirmed: 'Upcoming', checked_in: 'In-house', checked_out: 'Checked out', no_show: 'No-shows', cancelled: 'Cancelled',
} as const
type Status = keyof typeof filters
const localDateTime = new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Casablanca', dateStyle: 'medium', timeStyle: 'short' })

export default function Reservations({ today, rooms, initialNew, fixedStatus, onChange }: {
  today: string; rooms: Room[]; initialNew: boolean; fixedStatus?: 'checked_in' | 'checked_out'; onChange: () => void
}) {
  const [booking, setBooking] = useState<BookingStart | null>(initialNew ? { arrival: today } : null)
  const [start, setStart] = useState(today)
  const [status, setStatus] = useState<Status>('confirmed')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [pending, setPending] = useState<{ row: Reservation; action: 'cancel' | 'no-show' } | null>(null)
  const [selected, setSelected] = useState<Reservation | null>(null)
  const [invoiceId, setInvoiceId] = useState<number | null>(null)
  const [folio, setFolio] = useState<Reservation | null>(null)
  const [message, setMessage] = useState('')
  const query = new URLSearchParams({ status: fixedStatus ?? status, page: String(page) })
  if (search.trim()) query.set('search', search.trim())
  const list = useDeskResource<Page<Reservation>>('/api/v1/reservations?' + query, revision)
  function refresh() { setRevision(value => value + 1); onChange() }
  const change = useDeskAction(refresh)
  async function transition(id: number, action: 'check-in' | 'check-out' | 'cancel' | 'no-show') {
    const url = '/api/v1/reservations/' + id
    const ok = action === 'cancel' ? await change.submit(url, 'DELETE') : await change.submit(url + '/' + action, 'POST')
    if (ok) {
      setPending(null)
      setPage(1)
      const next = { 'check-in': 'checked_in', 'check-out': 'checked_out', 'cancel': 'cancelled', 'no-show': 'no_show' } as const
      setStatus(next[action])
      setMessage('Reservation #' + id + ' · ' + statusLabel(next[action]))
      if (action === 'check-out') setInvoiceId(id)
    }
  }
  return <div className="stack">
    {message && <p role="status" className="notice">{message}</p>}
    {change.error && <p role="alert">{change.error}</p>}
    {!fixedStatus && (booking ? <BookingForm today={today} initial={booking} onClose={() => setBooking(null)} onSaved={(id, arrival) => {
      setMessage('Reservation #' + id + ' confirmed.'); setBooking(null); setStatus('confirmed'); setPage(1)
      if (arrival < start || arrival >= offsetDay(start, 7)) setStart(arrival)
      refresh()
    }} /> : <ReservationCalendar rooms={rooms} today={today} start={start} setStart={setStart} revision={revision} inspect={setSelected}
      book={(arrival, roomId) => { setMessage(''); setBooking({ arrival, roomId }) }}
      newBooking={() => { setMessage(''); setBooking({ arrival: start }) }}/>)}
    <div className="panel">{fixedStatus ? <div className="section-head">
      <label>Find by guest, room or reservation number<input type="search" value={search} maxLength={120}
        onChange={event => { setSearch(event.target.value); setPage(1) }}/></label>
      <button className="secondary" onClick={refresh}>Refresh</button></div> : <>
      <div className="section-head"><h2>Reservation register</h2></div>
      <nav className="status-filters" aria-label="Reservation status">{(Object.keys(filters) as Status[]).map(key =>
        <button className="secondary" key={key} aria-pressed={status === key} onClick={() => { setStatus(key); setPage(1); setPending(null) }}>{filters[key]}</button>)}</nav></>}
      {list.error ? <p role="alert">{list.error}</p> : !list.data ? <p role="status">Loading reservations…</p> :
        !list.data.data.length ? <div className="empty"><CalendarDays /><p>{search.trim() ? 'No matching stays.' : fixedStatus === 'checked_in' ? 'No guests are currently checked in.' : fixedStatus === 'checked_out' ? 'Completed stays will appear here after checkout.' : 'No reservations in this view.'}</p></div> :
        <><div className="table-scroll"><table><thead><tr><th>Guest / phone</th><th>Room / guests</th><th>Stay / arrival time</th><th>Source</th><th>Room total / payment</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>{list.data.data.map(row => <tr key={row.id}><th scope="row"><button className="text-button" onClick={() => setSelected(row)}>{row.guest}</button>
          <small>{row.contact_phone}</small><small>#{row.id}{row.is_blacklisted ? ' · Booking blocked' : ''}</small></th><td>{row.room}<small>{partyLabel(row)}</small></td>
          <td>{dateLabel(row.arrival)} – {dateLabel(row.departure)}<small>{stayNights(row.arrival, row.departure)} nights{row.arrival_time && ' · ' + row.arrival_time.slice(0, 5)}</small>
            {fixedStatus === 'checked_in' && row.checked_in_at && <small>Checked in {localDateTime.format(new Date(row.checked_in_at))}</small>}
            {fixedStatus === 'checked_out' && row.checked_out_at && <small>Checked out {localDateTime.format(new Date(row.checked_out_at))}</small>}</td>
          <td>{row.booking_source ?? '—'}</td><td>{money(row.total_centimes)}<small>{stayPayment(row).label}{stayPayment(row).method && ' · ' + stayPayment(row).method}</small></td>
          <td><span className={'stay-chip phase-' + stayPhase(row, today)}>{stayLabels[stayPhase(row, today)]}</span>
            {row.key_state === 'issued' && <small>Key with guest</small>}</td><td><div className="room-actions">
          {row.status === 'confirmed' && <>
              {row.arrival <= today && row.departure > today && <button disabled={change.busy} onClick={() => void transition(row.id, 'check-in')}>Check in</button>}
              {row.arrival <= today && <button className="secondary" onClick={() => setPending({ row, action: 'no-show' })}>No-show</button>}
              <button className="text-button" onClick={() => setPending({ row, action: 'cancel' })}>Cancel</button></>}
          {row.status === 'checked_in' && <><button className="secondary" onClick={() => setFolio(row)}>Guest account</button>
            <button disabled={change.busy} onClick={() => void transition(row.id, 'check-out')}>Check out</button></>}
          {row.status === 'checked_out' && <button className="secondary" onClick={() => setInvoiceId(row.id)}>Invoice / payment</button>}
          </div></td></tr>)}</tbody></table></div>
          {list.data.last_page > 1 && <nav className="pager" aria-label="Reservation pages"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>{page} / {list.data.last_page}<button disabled={page === list.data.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}</>}
    </div>
    {selected && <StayDialog stay={selected} today={today} close={() => setSelected(null)}
      saved={notice => { setMessage(notice); setSelected(null); refresh() }}
      checkIn={() => { setSelected(null); void transition(selected.id, 'check-in') }}
      checkOut={() => { setSelected(null); void transition(selected.id, 'check-out') }}
      noShow={() => { setPending({ row: selected, action: 'no-show' }); setSelected(null) }}/>}
    {pending && <DeskDialog titleId="confirm-action" onClose={() => setPending(null)}>
      <div className="stack"><h2 id="confirm-action">{pending.action === 'cancel' ? 'Cancel reservation?' : 'Mark guest as a no-show?'}</h2>
        <p>{pending.row.guest} · Room {pending.row.room} · {pending.row.arrival} – {pending.row.departure}</p>
        <p>This releases the reserved dates.</p>
        {change.error && <p role="alert">{change.error}</p>}
        <div className="actions"><button className="secondary" disabled={change.busy} onClick={() => setPending(null)}>Keep reservation</button>
          <button className="danger" disabled={change.busy} onClick={() => void transition(pending.row.id, pending.action)}>
            {pending.action === 'cancel' ? 'Confirm cancellation' : 'Confirm no-show'}</button></div>
      </div></DeskDialog>}
    {folio && <FolioDialog stay={folio} onClose={() => setFolio(null)}/>}
    {invoiceId !== null && <InvoiceDialog reservationId={invoiceId} onClose={() => setInvoiceId(null)} onPayment={refresh}/>}
  </div>
}
