import { useState } from 'react'
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react'
import { dateLabel, offsetDay, stayLabels, stayPhase } from './deskTypes'
import type { Reservation, Room } from './deskTypes'
import { useDeskResource } from './useDeskResource'

type CalendarDay = { date: string; available: number[] }
type Week = { days: CalendarDay[]; stays: Reservation[]; events: Reservation[] }
const weekday = new Intl.DateTimeFormat('en-GB', { weekday: 'short', timeZone: 'UTC' })
const legend = ['confirmed', 'arriving', 'checked_in', 'departing', 'no_show'] as const

function roomCells(room: Room, today: string, days: CalendarDay[], stays: Reservation[], book: (date: string, id: number) => void, inspect: (stay: Reservation) => void) {
  const cells = []
  for (let i = 0; i < days.length;) {
    const day = days[i]
    const stay = stays.find(item => item.arrival <= day.date && item.departure > day.date)
    if (stay) {
      let end = i + 1
      while (end < days.length && days[end].date < stay.departure) end++
      const phase = stayPhase(stay, today)
      cells.push(<td key={day.date} colSpan={end - i}><button className={'stay-block phase-' + phase} onClick={() => inspect(stay)}>
        <strong>{stay.guest}</strong><small>{stayLabels[phase]}{stay.is_blacklisted ? ' · Blocked' : ''}</small>
      </button></td>)
      i = end
    } else {
      cells.push(<td key={day.date}>{day.available.includes(room.id)
        ? <button className="open-night" aria-label={'Book room ' + room.number + ' on ' + day.date} onClick={() => book(day.date, room.id)}><Plus size={15}/></button>
        : <span className="held-night" aria-label={'Room ' + room.number + ' unavailable on ' + day.date}>Held</span>}</td>)
      i++
    }
  }
  return cells
}

type Props = {
  rooms: Room[]; today: string; start: string; revision: number
  setStart: (date: string) => void; book: (date: string, id: number) => void; newBooking: () => void
  inspect: (stay: Reservation) => void
}
export default function ReservationCalendar({ rooms, today, start, revision, setStart, book, newBooking, inspect }: Props) {
  const [retry, setRetry] = useState(0)
  const { data, error } = useDeskResource<Week>('/api/v1/reservations/calendar?start=' + start, revision + retry)
  const previous = offsetDay(start, -7)
  return <section className="panel calendar-panel" aria-labelledby="calendar-heading">
    <header className="section-head"><div><h2 id="calendar-heading">Reservation calendar</h2><p>Select an open night to book a room.</p></div>
      <button onClick={newBooking}><Plus size={16}/>New reservation</button></header>
    <div className="calendar-toolbar"><strong>{dateLabel(start)} – {dateLabel(offsetDay(start, 6))} {offsetDay(start, 6).slice(0, 4)}</strong>
      <div className="calendar-controls">
        <button className="secondary" aria-label="Previous week" disabled={start <= today} onClick={() => setStart(previous < today ? today : previous)}><ChevronLeft size={16}/></button>
        <button className="secondary" onClick={() => setStart(today)}>Today</button>
        <button className="secondary" aria-label="Next week" onClick={() => setStart(offsetDay(start, 7))}><ChevronRight size={16}/></button>
        <input type="date" aria-label="Calendar start date" min={today} value={start} onChange={e => {
          if (e.target.validity.valid && e.target.value >= today) setStart(e.target.value)
        }}/>
      </div></div>
    <div className="stay-legend" aria-label="Calendar color key">{legend.map(phase => <span className={'stay-chip phase-' + phase} key={phase}>{stayLabels[phase]}</span>)}</div>
    {error ? <p role="alert">{error} <button className="text-button" onClick={() => setRetry(value => value + 1)}>Retry calendar</button></p> :
      !data ? <p role="status">Loading calendar…</p> : !rooms.length ? <p>No rooms in this property.</p> :
        <div className="table-scroll"><table className="stay-calendar" aria-label="Room reservations by night">
          <thead><tr><th scope="col">Room</th>{data.days.map(day => <th scope="col" key={day.date} aria-current={day.date === today ? 'date' : undefined}>
            <small>{weekday.format(new Date(day.date))}</small>{dateLabel(day.date)}</th>)}</tr></thead>
          <tbody>{rooms.map(room => <tr key={room.id}><th scope="row">{room.number}<small>{room.type}</small></th>
            {roomCells(room, today, data.days, data.stays.filter(stay => stay.room_id === room.id), book, inspect)}</tr>)}</tbody>
        </table></div>}
    {!!data?.events?.length && <div className="calendar-events"><h3>Departures and no-shows</h3>
      {data.events.map(stay => {
        const phase = stayPhase(stay, today)
        const departure = stay.status === 'checked_in'
        return <button key={stay.id} className="secondary" onClick={() => inspect(stay)}>
          <span className={'stay-chip phase-' + (departure && phase === 'checked_in' ? 'departing' : phase)}>{departure && phase === 'checked_in' ? 'Departure' : stayLabels[phase]}</span>
          {dateLabel(departure ? stay.departure : stay.arrival)} · {stay.guest} · Room {stay.room}
        </button>
      })}</div>}
  </section>
}
