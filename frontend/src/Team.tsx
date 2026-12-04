import { useState } from 'react'
import type { FormEvent } from 'react'
import type { Page } from './deskTypes'
import { roleLabels } from './session'
import type { StaffRole } from './session'
import { useDeskAction } from './useDeskAction'
import { useDeskResource } from './useDeskResource'

type Member = { id: number; name: string; email: string; role: StaffRole }

function RoleAssignment({ member, saved }: { member: Member; saved: () => void }) {
  const [role, setRole] = useState(member.role)
  const action = useDeskAction(saved)
  return <form onSubmit={e => { e.preventDefault(); void action.submit('/api/v1/team/' + member.id, 'PATCH', { role }) }}>
    <div className="room-actions"><select aria-label={'Role for ' + member.name} value={role} disabled={action.busy}
      onChange={e => setRole(e.target.value as StaffRole)}>
      <option value="receptionist">Receptionist</option><option value="housekeeping">Housekeeping</option>
    </select><button className="secondary" disabled={role === member.role || action.busy}>Save role</button></div>
    {action.error && <p role="alert">{action.error}</p>}
  </form>
}

export default function Team() {
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  const refresh = () => setRevision(n => n + 1)
  const { data, error } = useDeskResource<Page<Member>>('/api/v1/team?page=' + page, revision)
  const create = useDeskAction(refresh)
  async function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    setNotice('')
    const account = { name: values.get('name'), email: values.get('email'), password: values.get('password'), role: values.get('role') }
    if (await create.submit('/api/v1/team', 'POST', account)) {
      setNotice('Account created for ' + values.get('name') + '.')
      form.reset()
      setPage(1)
    }
  }
  return <div className="guest-layout">
    <section className="panel"><h2>Add staff member</h2><form onSubmit={add}><fieldset disabled={create.busy}>
      <label>Staff name<input name="name" required maxLength={120}/></label>
      <label>Work email<input name="email" type="email" required maxLength={254}/></label>
      <label>Sign-in password<input name="password" type="password" required minLength={12} maxLength={72} autoComplete="new-password" placeholder="At least 12 characters"/></label>
      <label>Assigned role<select name="role"><option value="receptionist">Receptionist</option><option value="housekeeping">Housekeeping</option></select></label>
      <button>Create staff account</button></fieldset>{create.error && <p role="alert">{create.error}</p>}</form></section>
    <section className="panel"><h2>Hotel team</h2>{notice && <p role="status">{notice}</p>}
      {error ? <p role="alert">{error} <button onClick={refresh}>Retry</button></p> : !data ? <p>Loading team…</p> :
        <ul className="guest-list">{data.data.map(member => <li key={member.id}>
          <div><strong>{member.name}</strong><p>{member.email}</p></div>
          {member.role === 'hotel_manager' ? <span>{roleLabels.hotel_manager}</span> :
            <RoleAssignment key={member.role} member={member} saved={() => { setNotice('Role updated for ' + member.name + '.'); refresh() }}/>}
        </li>)}</ul>}
      {data && data.last_page > 1 && <nav className="pager" aria-label="Team pages"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
        {page} / {data.last_page}<button disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</button></nav>}
    </section></div>
}
