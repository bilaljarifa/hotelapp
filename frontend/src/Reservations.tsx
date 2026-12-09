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
import { dateLabel, followingDay, money, offsetDay, statusLabel, stayLabels, stayPhase } from './deskTypes'
import type { Guest, Page, Reservation, Room } from './deskTypes'
import type { FormEvent } from 'react'

type BookingStart = { arrival: string; roomId?: number }
function BookingForm({ today, initial, onSaved, onClose }: { today: string; initial: BookingStart; onSaved: (id: number, arrival: string) => void; onClose: () => void }) {
  const [arrival, setArrival] = useState(initial.arrival)
  const [departure, setDeparture] = useState(followingDay(initial.arrival))
  const [roomId, setRoomId] = useState(initial.roomId?.toString() ?? '')
  const [guestId, setGuestId] = useState('')
  const [search, setSearch] = useState('')
  const [revision, setRevision] = useState(0)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const valid = arrival >= today && departure > arrival
  const availability = useDeskResource<Room[]>(valid ? '/api/v1/availability?arrival=' + arrival + '&departure=' + departure : null, revision)
  const guests = useDeskResource<Page<Guest>>('/api/v1/guests?search=' + encodeURIComponent(search))
  const room = availability.data?.find(item => String(item.id) === roomId)
  const guest = guests.data?.data.find(item => String(item.id) === guestId)
  const nights = (Date.parse(departure) - Date.parse(arrival)) / 86400000

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!room || !guest || guest.is_blacklisted || !valid) return
    setSaving(true)
    setError('')
    try {
      const response = await staffRequest('/api/v1/reservations', {
        method: 'POST', headers: await csrfHeaders(),
        body: JSON.stringify({ arrival, departure, room_id: room.id, guest_id: guest.id }),
      })
      if (response.status === 409) {
        setRoomId('')
        setRevision(value => value + 1)
        throw new Error('Another booking or room update changed availability. Choose another room.')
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
    <fieldset disabled={saving}><div className="field-pair">
      <label>Arrival<input type="date" min={today} value={arrival} required onChange={e => {
        setArrival(e.target.value)
        if (e.target.value && departure <= e.target.value) setDeparture(followingDay(e.target.value))
      }} /></label>
      <label>Departure<input type="date" min={arrival ? followingDay(arrival) : today} value={departure} required onChange={e => setDeparture(e.target.value)} /></label>
    </div>
    <label>Available room<select value={room ? roomId : ''} required onChange={e => setRoomId(e.target.value)}>
      <option value="">{!valid ? 'Choose valid dates' : !availability.data ? 'Checking rooms…' : availability.data.length ? 'Select a room' : 'No rooms available'}</option>
      {availability.data?.map(item => <option key={item.id} value={item.id}>{item.number} · {item.type} · {money(item.rate_centimes)} / night</option>)}
    </select></label>
    {roomId && availability.data && !room && <p role="status">The selected room is unavailable for this stay. Choose another room or change the dates.</p>}
    <div className="field-pair"><label>Find a guest<input placeholder="Search by name" value={search} onChange={e => { setSearch(e.target.value); setGuestId('') }} /></label>
    <label>Registered guest<select value={guestId} required onChange={e => setGuestId(e.target.value)}>
      <option value="">Select a guest</option>{guests.data?.data.map(item => <option key={item.id} value={item.id}>{item.name}{item.email ? ' · ' + item.email : ''}</option>)}
    </select></label></div>
    {guest?.is_blacklisted && <p role="alert">Booking blocked · {guest.blacklist_reason}</p>}
    {guests.data?.data.length === 0 && <p>Register the guest in the guest book first.</p>}
    </fieldset>
    {(availability.error || guests.error || error) && <p role="alert">{error || availability.error || guests.error}</p>}
    <div className="quote"><span>{room ? nights + (nights === 1 ? ' night' : ' nights') + ' × ' + money(room.rate_centimes) : 'Stay total'}</span><strong>{room && valid ? money(room.rate_centimes * nights) : '—'}</strong></div>
    <button disabled={saving || !valid || !room || !guest || guest.is_blacklisted}>{saving ? 'Saving…' : 'Confirm reservation'}</button>
  </form>
}

const filters = {
  confirmed: 'Upcoming', checked_in: 'In-house', checked_out: 'Past reservations', no_show: 'No-shows', cancelled: 'Cancelled',
} as const
type Status = keyof typeof filters

export default function Reservations({ today, rooms, initialNew, onChange }: { today: string; rooms: Room[]; initialNew: boolean; onChange: () => void }) {
  const [booking, setBooking] = useState<BookingStart | null>(initialNew ? { arrival: today } : null)
  const [start, setStart] = useState(today)
  const [status, setStatus] = useState<Status>('confirmed')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [pending, setPending] = useState<{ row: Reservation; action: 'cancel' | 'no-show' } | null>(null)
  const [selected, setSelected] = useState<Reservation | null>(null)
  const [invoiceId, setInvoiceId] = useState<number | null>(null)
  const [folio, setFolio] = useState<Reservation | null>(null)
  const [message, setMessage] = useState('')
  const list = useDeskResource<Page<Reservation>>('/api/v1/reservations?status=' + status + '&page=' + page, revision)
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
    {booking ? <BookingForm today={today} initial={booking} onClose={() => setBooking(null)} onSaved={(id, arrival) => {
      setMessage('Reservation #' + id + ' confirmed.'); setBooking(null); setStatus('confirmed'); setPage(1)
      if (arrival < start || arrival >= offsetDay(start, 7)) setStart(arrival)
      refresh()
    }} /> : <ReservationCalendar rooms={rooms} today={today} start={start} setStart={setStart} revision={revision} inspect={setSelected}
      book={(arrival, roomId) => { setMessage(''); setBooking({ arrival, roomId }) }}
      newBooking={() => { setMessage(''); setBooking({ arrival: start }) }}/>}
    <div className="panel"><div className="section-head"><h2>Reservation register</h2></div>
      <nav className="status-filters" aria-label="Reservation status">{(Object.keys(filters) as Status[]).map(key =>
        <button className="secondary" key={key} aria-pressed={status === key} onClick={() => { setStatus(key); setPage(1); setPending(null) }}>{filters[key]}</button>)}</nav>
      {list.error ? <p role="alert">{list.error}</p> : !list.data ? <p role="status">Loading reservations…</p> :
        !list.data.data.length ? <div className="empty"><CalendarDays /><p>No reservations in this view.</p></div> :
        <><div className="table-scroll"><table><thead><tr><th>Guest</th><th>Room</th><th>Stay</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>{list.data.data.map(row => <tr key={row.id}><th scope="row"><button className="text-button" onClick={() => setSelected(row)}>{row.guest}</button><small>#{row.id}{row.is_blacklisted ? ' · Booking blocked' : ''}</small></th><td>{row.room}</td><td>{dateLabel(row.arrival)} – {dateLabel(row.departure)}</td><td>{money(row.total_centimes)}</td>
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
