import { useState } from 'react'
import { useDeskAction } from './useDeskAction'
import { useDeskResource } from './useDeskResource'
import type { Guest, Page } from './deskTypes'

type PastStay = { id: number; room: string; arrival: string; departure: string; total_mad: string; payment_status: string }

export default function GuestDetails({ guest, onChange }: { guest: Guest; onChange: () => void }) {
  const [reason, setReason] = useState('')
  const [page, setPage] = useState(1)
  const base = '/api/v1/guests/' + guest.id
  const history = useDeskResource<{ stays: Page<PastStay>; total_spent_mad: string }>(base + '/history?page=' + page)
  const action = useDeskAction(() => { setReason(''); onChange() })
  return <section className="guest-details"><h3>Stay history for {guest.name}</h3>
    {history.error ? <p role="alert">{history.error}</p> : !history.data ? <p>Loading history…</p> : <>
      <strong>Total spent · {history.data.total_spent_mad} MAD</strong>
      {!history.data.stays.data.length && <p>No completed stays.</p>}
      {history.data.stays.data.map(stay => <p key={stay.id}>Room {stay.room} · {stay.arrival} – {stay.departure} · {stay.total_mad} MAD ({stay.payment_status})</p>)}
      {history.data.stays.last_page > 1 && <nav className="pager"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous stays</button>
        <button disabled={page >= history.data.stays.last_page} onClick={() => setPage(page + 1)}>Next stays</button></nav>}
    </>}
    <form onSubmit={e => { e.preventDefault(); void action.submit(base + '/blacklist', 'PATCH', { is_blacklisted: !guest.is_blacklisted, blacklist_reason: guest.is_blacklisted ? null : reason.trim() }) }}>
      {guest.is_blacklisted ? <p>Booking blocked · {guest.blacklist_reason}</p> :
        <label>Blacklist reason<input value={reason} required maxLength={255} onChange={e => setReason(e.target.value)} /></label>}
      <button className="secondary" disabled={action.busy || (!guest.is_blacklisted && !reason.trim())}>{guest.is_blacklisted ? 'Remove from blacklist' : 'Add to blacklist'}</button>
    </form>{action.error && <p role="alert">{action.error}</p>}
  </section>
}
