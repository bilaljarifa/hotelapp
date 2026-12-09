import { useState } from 'react'
import InvoiceDialog from './InvoiceDialog'
import type { Page } from './deskTypes'
import { useDeskResource } from './useDeskResource'

const states = { unpaid: 'Unpaid', partial: 'Partially paid', paid: 'Paid', void: 'Void' } as const
type InvoiceRow = {
  id: number; invoice_number: string; reservation_id: number; issued_date: string; guest: string
  total_mad: string; paid_mad: string; balance_mad: string; status: keyof typeof states
}

export default function InvoiceRegister({ openReservations }: { openReservations: () => void }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<number | null>(null)
  const query = new URLSearchParams({ page: String(page) })
  if (search.trim()) query.set('search', search.trim())
  if (status) query.set('status', status)
  const { data, error } = useDeskResource<Page<InvoiceRow>>('/api/v1/invoices?' + query, revision)

  return <section className="panel stack"><h2>Invoice register</h2>
    <div className="field-pair">
      <label>Find an invoice<input type="search" maxLength={120} value={search} placeholder="Invoice number or guest name"
        onChange={event => { setSearch(event.target.value); setPage(1) }} /></label>
      <label>Payment status<select value={status} onChange={event => { setStatus(event.target.value); setPage(1) }}>
        <option value="">All invoices</option>{Object.entries(states).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
    </div>
    {error ? <p role="alert">{error} <button onClick={() => setRevision(v => v + 1)}>Retry</button></p> : !data ? <p>Loading invoices…</p> :
      data.data.length === 0 ? (search || status ? <p>No invoices match these filters.</p> :
        <div><p>Invoices appear here when a guest checks out.</p><button className="text-button" onClick={openReservations}>Open reservations</button></div>) :
      <div className="table-scroll"><table><thead><tr><th>Invoice</th><th>Guest</th><th>Status</th><th>Total (MAD)</th><th>Received</th><th>Balance due</th><th>Actions</th></tr></thead>
        <tbody>{data.data.map(row => <tr key={row.id}><th scope="row">{row.invoice_number}<small>{row.issued_date}</small></th>
          <td>{row.guest}</td><td>{states[row.status]}</td><td>{row.total_mad}</td><td>{row.paid_mad}</td><td><strong>{row.balance_mad}</strong></td>
          <td><div className="room-actions"><button className="secondary" onClick={() => setSelected(row.reservation_id)}>
            {row.status === 'unpaid' || row.status === 'partial' ? 'Enregistrer un paiement' : 'Voir la facture'}</button>
            <a href={'/api/v1/reservations/' + row.reservation_id + '/invoice?format=html'} target="_blank" rel="noopener">Imprimer la facture</a>
          </div></td></tr>)}</tbody></table></div>}
    {data && data.last_page > 1 && <nav className="pager" aria-label="Invoice pages"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
      {page} / {data.last_page}<button disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}
    {selected !== null && <InvoiceDialog reservationId={selected} onClose={() => setSelected(null)} onPayment={() => { setPage(1); setRevision(v => v + 1) }}/>}
  </section>
}
