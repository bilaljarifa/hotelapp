import { useState } from 'react'
import type { FormEvent } from 'react'
import DeskDialog from './DeskDialog'
import { AccountSummary, PaymentForm } from './GuestAccount'
import type { Account, Reservation } from './deskTypes'
import { useDeskResource } from './useDeskResource'
import { useDeskAction } from './useDeskAction'

function ExtraCharge({ url, onSaved }: { url: string; onSaved: () => void }) {
  const [key, setKey] = useState(() => crypto.randomUUID())
  const action = useDeskAction(onSaved)
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    if (await action.submit(url, 'POST', { request_id: key, description: values.get('description'),
      quantity: Number(values.get('quantity')), unit_mad: values.get('price') })) {
      form.reset()
      setKey(crypto.randomUUID())
    }
  }
  return <form onSubmit={submit}><fieldset disabled={action.busy}>
    <label>Charge description<input name="description" required maxLength={120} placeholder="Breakfast, laundry, airport transfer…" /></label>
    <div className="field-pair"><label>Quantity<input name="quantity" type="number" min="1" max="999" defaultValue="1" required /></label>
      <label>Unit price (MAD)<input name="price" type="number" min="0.01" max="99999999.99" step="0.01" required /></label></div>
    <button>Post charge</button></fieldset>{action.error && <p role="alert">{action.error}</p>}</form>
}

export default function FolioDialog({ stay, onClose }: { stay: Reservation; onClose: () => void }) {
  const url = '/api/v1/reservations/' + stay.id + '/folio'
  const [revision, setRevision] = useState(0)
  const [tab, setTab] = useState<'charge' | 'deposit'>('charge')
  const [message, setMessage] = useState('')
  const { data, error } = useDeskResource<Account & { deposit_available_mad: string }>(url, revision)
  function saved(notice: string) { setRevision(n => n + 1); setMessage(notice) }
  return <DeskDialog titleId="folio-title" onClose={onClose}>
    <header className="section-head"><div><h2 id="folio-title">Guest account</h2><p>{stay.guest} · Room {stay.room} · Stay #{stay.id}</p></div>
      <button className="secondary" onClick={onClose}>Close</button></header>
    {error ? <p role="alert">{error}</p> : !data ? <p>Loading guest account…</p> : <div className="stack">
      <AccountSummary account={data}/>
      <div><nav className="status-filters" aria-label="Post to account">
        <button className="secondary" aria-pressed={tab === 'charge'} onClick={() => { setTab('charge'); setMessage('') }}>Extra charge</button>
        <button className="secondary" aria-pressed={tab === 'deposit'} onClick={() => { setTab('deposit'); setMessage('') }}>Deposit</button>
      </nav>
      {tab === 'charge' ? <ExtraCharge url={url + '/charges'} onSaved={() => saved('Charge posted.')}/> :
        Number(data.deposit_available_mad) > 0 ? <PaymentForm deposit url={url + '/deposits'} maximum={data.deposit_available_mad} onSaved={() => saved('Deposit recorded.')}/> :
        <p>The pre-tax charges are fully covered.</p>}
      </div>{message && <p className="notice" role="status">{message}</p>}
    </div>}
  </DeskDialog>
}
