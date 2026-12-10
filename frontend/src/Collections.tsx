import { useState } from 'react'
import type { Page } from './deskTypes'
import { useDeskResource } from './useDeskResource'
import Drawer from './Drawer'

type Receipt = { id: number; reservation_id: number; local_time: string; kind: string; staff: string; payment_method: string; amount_mad: string }
type Journal = { by_method: Record<'cash' | 'card' | 'transfer', string>; total_mad: string; receipts: Page<Receipt> }

export default function Collections({ today }: { today: string }) {
  const [date, setDate] = useState(today)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const { data, error } = useDeskResource<Journal>(date ? '/api/v1/collections?date=' + date + '&page=' + page : null, revision)
  return <div className="stack"><section className="panel"><header className="section-head"><label>Business date<input type="date" value={date} onChange={e => { setDate(e.target.value); setPage(1) }}/></label>
    <button className="secondary" disabled={!date} onClick={() => setRevision(n => n + 1)}>Refresh</button></header>
    {!date ? <p>Choose a business date.</p> : error ? <p role="alert">{error}</p> : !data ? <p>Loading receipts…</p> : <div className="stack">
      <div className="account-balance"><span>Total received</span><strong>{data.total_mad} MAD</strong></div>
      <dl className="account-totals">{(['cash', 'card', 'transfer'] as const).map(method => <div key={method}>
        <dt>{method[0].toUpperCase() + method.slice(1)}</dt><dd>{data.by_method[method]} MAD</dd></div>)}</dl>
      {data.receipts.data.length ? <div className="table-scroll"><table><thead><tr><th>Receipt</th><th>Local time</th><th>Stay</th><th>Recorded by</th><th>Method</th><th>MAD</th><th>Reçu</th></tr></thead>
        <tbody>{data.receipts.data.map(r => <tr key={r.id}><th>#{r.id}<small>{r.kind}</small></th><td>{r.local_time}</td><td>#{r.reservation_id}</td>
          <td>{r.staff}</td><td>{r.payment_method}</td><td>{r.amount_mad}</td>
          <td><a href={'/api/v1/receipts/' + r.id + '/print'} target="_blank" rel="noopener">Imprimer le reçu</a></td></tr>)}</tbody></table></div> : <p>No receipts recorded for this date.</p>}
      {data.receipts.last_page > 1 && <nav className="pager"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
        {page} / {data.receipts.last_page}<button disabled={page >= data.receipts.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}
    </div>}
  </section>{date && <Drawer key={date} date={date} today={today}/>}</div>
}
