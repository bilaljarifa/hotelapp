import { useState } from 'react'
import type { FormEvent } from 'react'
import type { Page, Stay } from './deskTypes'
import { useDeskAction } from './useDeskAction'
import { useDeskResource } from './useDeskResource'

type Note = {
  id: number; message: string; reservation_id: number | null; guest: string | null; room: string | null
  author: string; posted_at: string; handler: string | null; handled_at: string | null
}

const hotelTime = new Intl.DateTimeFormat('en-GB', {
  timeZone: 'Africa/Casablanca', dateStyle: 'medium', timeStyle: 'short',
})
function displayTime(utc: string) {
  return hotelTime.format(new Date(utc.replace(' ', 'T') + 'Z'))
}

export default function Handover({ stays, onChange }: { stays: Stay[]; onChange: () => void }) {
  const [status, setStatus] = useState<'open' | 'handled'>('open')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  const refresh = () => setRevision(value => value + 1)
  const action = useDeskAction()
  const { data, error } = useDeskResource<Page<Note>>('/api/v1/handovers?status=' + status + '&page=' + page, revision)
  const suggestions = new Map(stays.map(stay => [stay.id, stay]))

  async function post(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const fields = new FormData(form)
    setNotice('')
    if (await action.submit('/api/v1/handovers', 'POST', {
      message: String(fields.get('message')).trim(), reservation_id: fields.get('reservation_id') || null,
    })) {
      form.reset()
      setNotice('Note posted for the next shift.')
      setStatus('open')
      setPage(1)
      refresh()
      onChange()
    }
  }

  async function handle(id: number) {
    setNotice('')
    if (await action.submit('/api/v1/handovers/' + id + '/handle', 'PATCH')) {
      setNotice('Note moved to handled.')
      setPage(1)
      refresh()
      onChange()
    }
  }

  return <div className="stack">
    {notice && <p className="notice" role="status">{notice}</p>}
    {action.error && <p role="alert">{action.error}</p>}
    <div className="guest-layout">
      <section className="panel"><h2>Leave a note</h2>
        <form onSubmit={post}><fieldset disabled={action.busy}>
          <label>Note for the next shift<textarea name="message" required maxLength={1000} rows={4} placeholder="What needs follow-up?"/></label>
          <label>Reservation number (optional)<input name="reservation_id" type="number" min="1" step="1" list="handover-stays"/></label>
          <datalist id="handover-stays">{Array.from(suggestions.values(), stay =>
            <option key={stay.id} value={stay.id}>{stay.guest} · Room {stay.room}</option>)}</datalist>
          <button>Post note</button>
        </fieldset></form>
      </section>
      <section className="panel"><div className="section-head"><h2>Shift notes</h2>
        <button className="text-button" onClick={refresh}>Refresh</button></div>
        <nav className="status-filters" aria-label="Note status">{(['open', 'handled'] as const).map(value =>
          <button className="secondary" key={value} aria-pressed={value === status} onClick={() => { setStatus(value); setPage(1) }}>
            {value === 'open' ? 'Open' : 'Handled'}</button>)}</nav>
        {error ? <p role="alert">{error}</p> : !data ? <p role="status">Loading notes…</p> :
          !data.data.length ? <p>{status === 'open' ? 'No notes awaiting handover.' : 'No handled notes yet.'}</p> :
          <ul className="guest-list">{data.data.map(note => <li key={note.id}><div>
            {note.reservation_id && <small>Reservation #{note.reservation_id} · {note.guest} · Room {note.room}</small>}
            <div className="handover-message">{note.message}</div>
            <p>Posted by {note.author} · {displayTime(note.posted_at)}</p>
            {note.handled_at && <p>Handled by {note.handler} · {displayTime(note.handled_at)}</p>}
          </div>{!note.handled_at && <button className="secondary" disabled={action.busy} onClick={() => void handle(note.id)}>Mark handled</button>}</li>)}</ul>}
        {data && data.last_page > 1 && <nav className="pager" aria-label="Note pages">
          <button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>{page} / {data.last_page}
          <button disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}
      </section>
    </div>
  </div>
}
