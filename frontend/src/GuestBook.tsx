import { useState } from 'react'
import GuestDetails from './GuestDetails'
import { useForm } from 'react-hook-form'
import { csrfHeaders, staffRequest } from './session'
import { useDeskResource } from './useDeskResource'
import type { Guest, Page } from './deskTypes'

export default function GuestBook() {
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<number | null>(null)
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const { data, error: listError } = useDeskResource<Page<Guest>>('/api/v1/guests?page=' + page, revision)
  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<{ name: string; email: string }>()

  const submit = handleSubmit(async values => {
    setNotice('')
    setError('')
    try {
      const response = await staffRequest('/api/v1/guests', {
        method: 'POST', headers: await csrfHeaders(), body: JSON.stringify(values),
      })
      if (response.status === 422) throw new Error('Enter a guest name and a valid email, or leave email blank.')
      if (!response.ok) throw new Error('Could not save the guest. Check your session and try again.')
      const saved: Guest = await response.json()
      setNotice(saved.name + ' was added to the guest book.')
      reset()
      setPage(1)
      setRevision(value => value + 1)
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not save the guest.') }
  })
  return <div className="guest-layout">
    <div className="panel">
      <h2>Register a guest</h2>
      <form onSubmit={submit}>
        <label htmlFor="guest-name">Full name</label>
        <input id="guest-name" autoComplete="off" required maxLength={120} {...register('name')} />
        <label htmlFor="guest-email">Email (optional)</label>
        <input id="guest-email" type="email" autoComplete="off" maxLength={255} {...register('email')} />
        <button disabled={isSubmitting}>{isSubmitting ? 'Saving…' : 'Save guest'}</button>
      </form>
      {error && <p role="alert">{error}</p>}
      {notice && <p role="status">{notice}</p>}
    </div>
    <div className="panel"><h2>Guest book</h2>
      {listError ? <p role="alert">{listError}</p> : !data ? <p role="status">Loading guests…</p> :
        data.data.length === 0 ? <p>Registered guests will appear here.</p> :
        <><ul className="guest-list">{data.data.map(guest => <li key={guest.id}>
          <div><strong>{guest.name}</strong><p>{guest.email}</p>{guest.is_blacklisted && <strong>Blacklisted · {guest.blacklist_reason}</strong>}</div>
          <button className="text-button" aria-expanded={selected === guest.id} onClick={() => setSelected(selected === guest.id ? null : guest.id)}>Guest details</button>
          {selected === guest.id && <GuestDetails guest={guest} onChange={() => setRevision(v => v + 1)} />}
        </li>)}</ul>
          {data.last_page > 1 && <nav aria-label="Guest pages"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span>{page} / {data.last_page}</span><button disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}</>}
    </div>
  </div>
}

