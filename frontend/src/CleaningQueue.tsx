import { useState } from 'react'
import type { Room } from './deskTypes'
import { useDeskAction } from './useDeskAction'

export default function CleaningQueue({ rooms, refresh }: { rooms: Room[]; refresh: () => void }) {
  const queue = rooms.filter(room => room.status === 'cleaning_needed')
  const [notice, setNotice] = useState('')
  const change = useDeskAction(refresh)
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
      <div><strong>Room {room.number}</strong><p>{room.type}</p></div>
      <button disabled={change.busy} onClick={() => void markClean(room)}>Mark clean</button>
    </li>)}</ul> : <p>No rooms are waiting for cleaning.</p>}
  </section>
}
