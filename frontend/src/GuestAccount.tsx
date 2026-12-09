import { useState } from 'react'
import type { FormEvent } from 'react'
import type { Account } from './deskTypes'
import { useDeskAction } from './useDeskAction'

export function AccountSummary({ account }: { account: Account }) {
  return <div className="stack">
    <div className="account-balance"><span>Balance due</span><strong>{account.balance_mad} MAD</strong></div>
    <div className="table-scroll"><table><thead><tr><th>Item</th><th>Qty</th><th>Rate (MAD)</th><th>Amount (MAD)</th></tr></thead>
      <tbody>{account.items.map((item, index) => <tr key={index}><th scope="row">{item.description}
        <small>{item.arrival ? item.arrival + ' – ' + item.departure : item.posted_at?.slice(0, 10)}</small></th>
        <td>{item.quantity}</td><td>{item.unit_mad}</td><td>{item.amount_mad}</td></tr>)}</tbody></table></div>
    <dl className="account-totals">
      <div><dt>Subtotal</dt><dd>{account.subtotal_mad} MAD</dd></div><div><dt>Tax</dt><dd>{account.tax_mad} MAD</dd></div>
      <div><dt>Total</dt><dd>{account.total_mad} MAD</dd></div><div><dt>Received</dt><dd>{account.paid_mad} MAD</dd></div>
    </dl>
    {account.receipts.length > 0 && <section><h3>Payments received</h3><ul className="receipt-list">{account.receipts.map(r =>
      <li key={r.id}><span>#{r.id} · {r.kind} · {r.payment_method}<small>{r.posted_at} UTC</small></span><strong>{r.amount_mad} MAD</strong>
        <a href={'/api/v1/receipts/' + r.id + '/print'} target="_blank" rel="noopener">Imprimer le reçu</a></li>)}</ul></section>}
  </div>
}

export function PaymentForm({ url, maximum, deposit = false, onSaved }: { url: string; maximum: string; deposit?: boolean; onSaved: () => void }) {
  const [method, setMethod] = useState('cash')
  const [amount, setAmount] = useState('')
  const [key, setKey] = useState(() => crypto.randomUUID())
  const action = useDeskAction(() => { setKey(crypto.randomUUID()); setAmount(''); onSaved() })
  function submit(event: FormEvent) {
    event.preventDefault()
    const body = amount ? { payment_method: method, amount_mad: amount, request_id: key } : { payment_method: method }
    void action.submit(url, deposit ? 'POST' : 'PATCH', body)
  }
  return <form onSubmit={submit}><fieldset disabled={action.busy}>
    <div className="field-pair"><label>{deposit ? 'Deposit (MAD)' : 'Payment amount (MAD)'}<input type="number" min="0.01" max={maximum}
      step="0.01" required={deposit} placeholder={maximum} value={amount} onChange={e => setAmount(e.target.value)}/></label>
      <label>Payment method<select value={method} onChange={e => setMethod(e.target.value)}>
        <option value="cash">Cash</option><option value="card">Card</option><option value="transfer">Transfer</option></select></label></div>
    {deposit && <small>Maximum deposit before tax · {maximum} MAD</small>}
    <button>{deposit ? 'Record deposit' : amount ? 'Record payment' : 'Record full payment'}</button>
    </fieldset>{action.error && <p role="alert">{action.error}</p>}</form>
}
