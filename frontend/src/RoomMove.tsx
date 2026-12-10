import { useState } from 'react'
import { money } from './deskTypes'
import type { Reservation, Room } from './deskTypes'
import { useDeskResource } from './useDeskResource'
import { useDeskAction } from './useDeskAction'

export default function RoomMove({ stay, today, saved }: { stay: Reservation; today: string; saved: (message: string) => void }) {
  const [room, setRoom] = useState('')
  const [released, setReleased] = useState('cleaning_needed')
  const { data, error } = useDeskResource<Room[]>('/api/v1/availability?arrival=' + today + '&departure=' + stay.departure)
  const action = useDeskAction()
  const choices = data?.filter(candidate => candidate.status === 'available' && Number(candidate.rate_centimes) === Number(stay.nightly_centimes))
  return <form className="stay-operation" onSubmit={async event => {
    event.preventDefault()
    if (await action.submit('/api/v1/reservations/' + stay.id + '/move', 'PATCH', { from_room: stay.room_id, to_room: Number(room), released_status: released })) {
      saved('Guest moved to room ' + choices?.find(candidate => candidate.id === Number(room))?.number + '.')
    }
  }}><h3>Change room</h3><p>The guest keeps their account and booked rate of {money(stay.nightly_centimes)} per night.</p>
    {error && <p role="alert">{error}</p>}
    {choices?.length === 0 ? <p>No clean rooms at this rate are available through {stay.departure}.</p> :
      <label>New room<select required value={room} onChange={e => setRoom(e.target.value)}><option value="">Choose a room</option>
        {choices?.map(r => <option value={r.id} key={r.id}>{r.number} · {r.type}</option>)}</select></label>}
    <label>Send room {stay.room} to<select value={released} onChange={e => setReleased(e.target.value)}>
      <option value="cleaning_needed">Cleaning</option><option value="out_of_service">Maintenance</option></select></label>
    {stay.key_state === 'issued' && <p>Record the old key return above before confirming.</p>}
    {action.error && <p role="alert">{action.error}</p>}
    <button disabled={!room || action.busy || stay.key_state === 'issued'}>Confirm room change</button></form>
}
