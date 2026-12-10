import { useState } from 'react'
import { money } from './deskTypes'
import { useDeskResource } from './useDeskResource'
import { useDeskAction } from './useDeskAction'

type Closing = { id: number; staff: string; closed_at: string; opening_centimes: number; cash_centimes: number; counted_centimes: number }
type DrawerData = { cash_centimes: number; closings: Closing[] }

export default function Drawer({ date, today }: { date: string; today: string }) {
  const [revision, setRevision] = useState(0)
  const [opening, setOpening] = useState('')
  const [counted, setCounted] = useState('')
  const [notice, setNotice] = useState('')
  const [requestId, setRequestId] = useState(() => crypto.randomUUID())
  const { data, error } = useDeskResource<DrawerData>('/api/v1/drawer?date=' + date, revision)
  const refresh = () => setRevision(n => n + 1)
  const action = useDeskAction(refresh)
  const expected = Math.round(Number(opening) * 100) + (data?.cash_centimes ?? 0)
  return <section className="panel stack"><header className="section-head"><h2>Cash drawer closing</h2>
    <button className="secondary" onClick={refresh}>Refresh drawer</button></header>
    {error && <p role="alert">{error}</p>}
    {action.error && <p role="alert">{action.error}</p>}{notice && <p role="status">{notice}</p>}
    {data && <>{date <= today && <form className="stay-operation" onSubmit={async event => {
      event.preventDefault()
      if (await action.submit('/api/v1/drawer', 'POST', { date, opening, counted, expected_cash: data.cash_centimes,
        previous_id: data.closings[0]?.id ?? null, request_id: requestId })) {
        setNotice('Drawer closing recorded.'); setOpening(''); setCounted(''); setRequestId(crypto.randomUUID())
      }
    }}>
      <p>Cash receipts for {date} since its last closing: <strong>{money(data.cash_centimes)}</strong></p>
      <div className="field-pair"><label>Opening float (MAD)<input type="number" min="0" step="0.01" max="99999999.99" required value={opening} onChange={e => setOpening(e.target.value)}/></label>
        <label>Counted cash (MAD)<input type="number" min="0" step="0.01" max="99999999.99" required value={counted} onChange={e => setCounted(e.target.value)}/></label></div>
      {opening && <p>Expected {money(expected)} {counted && <> · Difference {money(Math.round(Number(counted) * 100) - expected)}</>}</p>}
      <button disabled={action.busy}>Record closing</button></form>}
      {data.closings.length > 0 && <div className="table-scroll"><table><thead><tr><th>Closed by</th><th>Local time</th><th>Float</th><th>Cash receipts</th><th>Expected</th><th>Counted</th><th>Difference</th></tr></thead><tbody>
        {data.closings.map(row => { const expectedCash = Number(row.opening_centimes) + Number(row.cash_centimes)
          return <tr key={row.id}><th>{row.staff}</th><td>{new Date(row.closed_at.replace(' ', 'T') + 'Z').toLocaleTimeString('en-GB', { timeZone: 'Africa/Casablanca' })}</td>
            <td>{money(row.opening_centimes)}</td><td>{money(row.cash_centimes)}</td><td>{money(expectedCash)}</td><td>{money(row.counted_centimes)}</td>
            <td>{money(row.counted_centimes - expectedCash)}</td></tr> })}</tbody></table></div>}
    </>}
  </section>
}
