import { useState } from 'react'
import { money } from './deskTypes'
import { useDeskResource } from './useDeskResource'

type Report = { occupied_nights: number; inventory_nights: number; room_revenue_centimes: number; sources: { source: string; bookings: number }[] }

export default function ManagerReport({ today }: { today: string }) {
  const [start, setStart] = useState(today.slice(0, 8) + '01')
  const [end, setEnd] = useState(today)
  const valid = start && end && start <= end && end <= today
  const { data, error } = useDeskResource<Report>(valid ? '/api/v1/reports?start=' + start + '&end=' + end : null)
  return <section className="panel stack"><div className="field-pair"><label>From<input type="date" value={start} max={end} onChange={e => setStart(e.target.value)}/></label>
    <label>Through<input type="date" value={end} min={start} max={today} onChange={e => setEnd(e.target.value)}/></label></div>
    {!valid ? <p>Select a date range through today.</p> : error ? <p role="alert">{error}</p> : !data ? <p>Loading report…</p> : <>
      <div className="day-grid"><article className="panel"><h2>Occupancy</h2>
        <strong>{data.inventory_nights ? (100 * data.occupied_nights / data.inventory_nights).toFixed(1) + '%' : '—'}</strong>
        <p>{data.occupied_nights} occupied room nights out of {data.inventory_nights} using current room inventory. In-house guests count toward tonight.</p></article>
        <article className="panel"><h2>Invoiced room revenue</h2><strong>{money(data.room_revenue_centimes)}</strong><p>Room charges on invoices issued in this period, before extras and tax.</p></article></div>
      <h2>Bookings by source</h2><p>Reservations created during this period, including later cancellations.</p>
      {data.sources.length ? <table><thead><tr><th>Source</th><th>Bookings</th></tr></thead><tbody>{data.sources.map(row =>
        <tr key={row.source}><th>{row.source}</th><td>{row.bookings}</td></tr>)}</tbody></table> : <p>No bookings created in this period.</p>}
    </>}
  </section>
}
