import { useState } from 'react'
import DeskDialog from './DeskDialog'
import type { Invoice } from './deskTypes'
import { useDeskResource } from './useDeskResource'
import { AccountSummary, PaymentForm } from './GuestAccount'

export default function InvoiceDialog({ reservationId, onClose, onPayment }: { reservationId: number; onClose: () => void; onPayment?: () => void }) {
  const [revision, setRevision] = useState(0)
  const url = '/api/v1/reservations/' + reservationId + '/invoice'
  const { data, error } = useDeskResource<Invoice>(url, revision)
  return <DeskDialog titleId="invoice-title" onClose={onClose}>
    <header className="section-head"><h2 id="invoice-title">Invoice {data?.invoice_number}</h2><button onClick={onClose}>Close</button></header>
    {error ? <p role="alert">{error}</p> : !data ? <p>Loading invoice…</p> : <div className="stack">
      <AccountSummary account={data}/>
      <p role="status">Payment · {data.payment_status === 'unpaid' && Number(data.paid_mad) > 0 ? 'partially paid' : data.payment_status} {data.payment_method}</p>
      {data.payment_status === 'unpaid' && <PaymentForm url={'/api/v1/invoices/' + data.id + '/pay'}
        maximum={data.balance_mad} onSaved={() => { setRevision(value => value + 1); onPayment?.() }}/>}
      <a href={url + '?format=html'} target="_blank" rel="noopener">Print invoice or save PDF</a>
    </div>}
  </DeskDialog>
}
