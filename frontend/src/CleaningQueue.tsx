import { useState } from 'react'
import type { Room } from './deskTypes'
import { useDeskAction } from './useDeskAction'
import { useDeskResource } from './useDeskResource'

export default function CleaningQueue({ rooms, refresh }: { rooms: Room[]; refresh: () => void }) {
  const queue = rooms.filter(room => room.status === 'cleaning_needed').sort((a, b) =>
    (a.next_arrival ?? '9999').localeCompare(b.next_arrival ?? '9999') ||
    (a.next_time ?? '24').localeCompare(b.next_time ?? '24') || a.number.localeCompare(b.number))
  const roster = useDeskResource<{ id: number; name: string }[]>('/api/v1/housekeeping/staff')
  const [notice, setNotice] = useState('')
  const change = useDeskAction(refresh)
  async function assign(room: Room, cleaner: number | null, start = false) {
    setNotice('')
    if (await change.submit('/api/v1/rooms/' + room.id + '/assignment', 'PATCH', { cleaner_id: cleaner, previous_cleaner: room.cleaner_id ?? null, start })) {
      setNotice('Room ' + room.number + (start ? ' cleaning started.' : ' assignment updated.'))
    }
  }
  async function markClean(room: Room) {
    setNotice('')
    if (await change.submit('/api/v1/rooms/' + room.id + '/status', 'PATCH', { status: 'available', expected_status: 'cleaning_needed' })) {
      setNotice('Room ' + room.number + ' marked clean.')
    }
  }
  return <section className="panel"><div className="section-head"><h2>Rooms to clean</h2>
    <button className="secondary" onClick={refresh}>Refresh</button></div>
    {change.error && <p role="alert">{change.error}</p>}{notice && <p role="status">{notice}</p>}
    {queue.length ? <ul className="guest-list">{queue.map(room => <li key={room.id}>
      <div><strong>Room {room.number}</strong><p>{room.type}{room.cleaning_started_at && ' · Cleaning in progress'}</p>
        {room.next_arrival && <p>Next arrival {room.next_arrival} {room.next_time?.slice(0, 5)}</p>}</div>
      <label>Assigned cleaner<select aria-label={'Cleaner for room ' + room.number} disabled={change.busy || !roster.data} value={room.cleaner_id ?? ''} onChange={e => void assign(room, e.target.value ? Number(e.target.value) : null)}>
        <option value="">Unassigned</option>{Array.isArray(roster.data) && roster.data.map(person => <option key={person.id} value={person.id}>{person.name}</option>)}</select></label>
      {room.cleaner_id && !room.cleaning_started_at && <button className="secondary" disabled={change.busy} onClick={() => void assign(room, room.cleaner_id!, true)}>Start cleaning</button>}
      <button disabled={change.busy} onClick={() => void markClean(room)}>Mark clean</button>
    </li>)}</ul> : <p>No rooms are waiting for cleaning.</p>}
    {roster.error && <p role="alert">The housekeeping staff list could not be loaded.</p>}
    {roster.data?.length === 0 && queue.length > 0 && <p>A manager can add housekeeping staff in Team.</p>}
  </section>
}
