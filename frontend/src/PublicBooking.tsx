import { useState } from 'react'
import { Link } from 'react-router-dom'
import Wordmark, { hotelName } from './Wordmark'
import { followingDay, money, stayNights } from './deskTypes'
import { csrfHeaders } from './session'
import { useDeskResource } from './useDeskResource'

type RoomType = { id: number; name: string; nightly_centimes: number }
type Confirmation = { id: number; total_centimes: number }

function BookingForm({ room, arrival, departure, back }: { room: RoomType; arrival: string; departure: string; back: () => void }) {
  const [requestId] = useState(() => crypto.randomUUID())
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [confirmation, setConfirmation] = useState<Confirmation | null>(null)
  const nights = stayNights(arrival, departure)
  if (confirmation) return <section className="panel stack" role="status"><h2>Reservation confirmed</h2>
    <p>Your booking reference is <strong>#{confirmation.id}</strong>. Reception has your reservation.</p>
    <p>{room.name} · {arrival} to {departure}</p><p>Room total before tax: {money(confirmation.total_centimes)}. Pay at the hotel.</p>
    <button onClick={back}>Book another stay</button></section>
  return <form className="panel stack" onSubmit={async event => {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const fields = Object.fromEntries(['name', 'email', 'phone', 'adults', 'children'].map(key => [key, form.get(key)]))
    setBusy(true); setError('')
    try {
      const response = await fetch('/api/v1/public/bookings', { method: 'POST', headers: await csrfHeaders(),
        body: JSON.stringify({ ...fields, arrival, departure, room_type_id: room.id, nightly_centimes: room.nightly_centimes, request_id: requestId }) })
      const result = await response.json()
      if (!response.ok) throw new Error(response.status === 429 ? 'Too many attempts. Try again in a minute.' : result.message ?? 'The reservation could not be completed.')
      setConfirmation(result)
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Please try again.') }
    finally { setBusy(false) }
  }}><header className="section-head"><h2>{room.name}</h2><button className="secondary" type="button" disabled={busy} onClick={back}>Change selection</button></header>
    <p>{arrival} to {departure} · {nights} {nights === 1 ? 'night' : 'nights'} at {money(room.nightly_centimes)} per night</p>
    <strong>Room total before tax: {money(nights * room.nightly_centimes)}</strong>
    <label>Full name<input name="name" autoComplete="name" maxLength={120} required/></label>
    <div className="field-pair"><label>Email<input name="email" type="email" autoComplete="email" maxLength={254} required/></label>
      <label>Phone<input name="phone" type="tel" autoComplete="tel" maxLength={40} required/></label></div>
    <div className="field-pair"><label>Adults<input name="adults" type="number" min="1" max="999" defaultValue="1" required/></label>
      <label>Children<input name="children" type="number" min="0" max="999" defaultValue="0" required/></label></div>
    {error && <p role="alert">{error}</p>}
    <button disabled={busy}>{busy ? 'Confirming…' : 'Confirm reservation · Pay at hotel'}</button></form>
}

export default function PublicBooking() {
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date())
  const [arrival, setArrival] = useState(today)
  const [departure, setDeparture] = useState(followingDay(today))
  const [searched, setSearched] = useState(false)
  const [revision, setRevision] = useState(0)
  const [room, setRoom] = useState<RoomType | null>(null)
  const { data, error } = useDeskResource<RoomType[]>(searched ? '/api/v1/public/availability?arrival=' + arrival + '&departure=' + departure : null, revision)
  return <div className="entry"><header className="entry-header"><Wordmark/><Link to="/login">Staff sign-in</Link></header>
    <main className="workspace booking-public"><div className="property-banner"><img src="/amande-blue-courtyard.jpg" alt="Hotel courtyard"/>
      <div className="property-caption"><p>Kenitra, Morocco</p><h1>{hotelName}</h1></div></div>
    {room ? <BookingForm room={room} arrival={arrival} departure={departure} back={() => { setRoom(null); setRevision(v => v + 1) }}/> :
      <section className="panel stack"><h2>Book your stay</h2><form className="stack" onSubmit={event => { event.preventDefault(); setSearched(true); setRevision(v => v + 1) }}>
        <div className="field-pair"><label>Arrival<input type="date" min={today} required value={arrival} onChange={e => {
          setSearched(false); setArrival(e.target.value); if (e.target.value && departure <= e.target.value) setDeparture(followingDay(e.target.value))
        }}/></label><label>Departure<input type="date" min={arrival ? followingDay(arrival) : today} required value={departure} onChange={e => {
          setSearched(false); setDeparture(e.target.value)
        }}/></label></div><button>Find rooms</button></form>
        {searched && (error ? <p role="alert">{error}</p> : !data ? <p role="status">Checking availability…</p> : data.length ?
          <ul className="guest-list">{data.map(type => <li key={type.id}><div><strong>{type.name}</strong><p>{money(type.nightly_centimes)} per night before tax</p></div>
            <button className="secondary" onClick={() => setRoom(type)}>Select {type.name}</button></li>)}</ul> : <p>No rooms available for those dates.</p>)}</section>}
    </main></div>
}
