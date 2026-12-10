import { useState } from 'react'
import { ArrowDownLeft, ArrowUpRight, BedDouble, BookOpen, Building2, CalendarDays, ChevronRight, CircleHelp, LayoutDashboard, LogOut, MapPin, PanelTopClose, PanelTopOpen, Plus, Receipt, Users } from 'lucide-react'
import { Link } from 'react-router-dom'
import GuestBook from './GuestBook'
import Reservations from './Reservations'
import Collections from './Collections'
import ManagerReport from './ManagerReport'
import InvoiceRegister from './InvoiceRegister'
import CleaningQueue from './CleaningQueue'
import Team from './Team'
import Handover from './Handover'
import { roleLabels } from './session'
import { Brush, ClipboardList, FileText } from 'lucide-react'
import Wordmark, { hotelName } from './Wordmark'
import { dateLabel, money, statuses, statusLabel } from './deskTypes'
import { useDeskAction } from './useDeskAction'
import type { Desk, Room, Stay } from './deskTypes'
import type { Profile } from './session'
import { useDeskResource } from './useDeskResource'

const sections = [
  { name: 'Overview', icon: LayoutDashboard }, { name: 'Reservations', icon: CalendarDays },
  { name: 'Current guests', icon: Users }, { name: 'Past reservations', icon: BookOpen },
  { name: 'Shift handover', icon: ClipboardList },
  { name: 'Room board', icon: BedDouble }, { name: 'Ménage', icon: Brush }, { name: 'Guest book', icon: Users },
  { name: 'Factures', icon: FileText }, { name: 'Daily collections', icon: Receipt },
] as const
const managerSections = [...sections, { name: 'Reports', icon: LayoutDashboard }, { name: 'Team', icon: Users }] as const
type View = typeof managerSections[number]['name']

function RoomBoard({ rooms, refresh }: { rooms: Room[]; refresh: () => void }) {
  const action = useDeskAction(refresh)
  const [filter, setFilter] = useState('all')
  const visible = rooms.filter(room => filter === 'all' || room.status === filter)
  return <div className="panel"><div className="section-head"><div><h2>Room inventory</h2><p>{rooms.length} rooms in this property</p></div>
    <label className="inline-field">Housekeeping filter<select value={filter} onChange={e => setFilter(e.target.value)}><option value="all">All rooms</option>
      {statuses.map(status => <option key={status} value={status}>{statusLabel(status)}</option>)}</select></label></div>
    {action.error && <p role="alert">{action.error}</p>}
    <div className="room-grid">{visible.map(room => <article key={room.id} className={'room-card ' + room.status} aria-label={'Room ' + room.number}>
      <header><BedDouble size={23}/><span className={'pill ' + room.status}>{statusLabel(room.status)}</span></header>
      <h3>{room.number}</h3><p>{room.type} <span>·</span> {money(room.rate_centimes)} / night</p>
      {room.cleaner && <p>{room.cleaning_started_at ? 'Cleaning in progress' : 'Assigned'} · {room.cleaner}</p>}
      {room.status !== 'occupied' && <div className="room-actions">{statuses.filter(s => s !== 'occupied' && s !== room.status).map(s =>
        <button key={s} className="text-button" disabled={action.busy} onClick={() => void action.submit('/api/v1/rooms/' + room.id + '/status', 'PATCH', { status: s })}>
          {s === 'available' ? 'Mark clean' : s === 'cleaning_needed' ? 'Send to cleaning' : 'Take out of service'}</button>)}</div>}
    </article>)}</div>
      {!visible.length && <p>No rooms match this status.</p>}</div>
}

function DailyStays({ title, stays, action, refresh }: { title: string; stays: Stay[]; action: 'check-in' | 'check-out'; refresh: () => void }) {
  const change = useDeskAction(refresh)
  const Icon = action === 'check-in' ? ArrowDownLeft : ArrowUpRight
  return <article className="panel movements"><header className="section-head"><div className="heading-with-icon">
    <span className={'icon-box ' + action}><Icon size={19}/></span><h2>{title}</h2></div>
    <span className="count">{stays.length}</span></header>
    {stays.length === 0 ? <p>No stays due today.</p> : <ul className="guest-list">{stays.map(stay =>
      <li key={stay.id}><span>{action === 'check-in' && stay.arrival_time && <strong>{stay.arrival_time.slice(0, 5)} · </strong>}{stay.guest} · Room {stay.room}</span>
        <button disabled={change.busy} onClick={() => void change.submit('/api/v1/reservations/' + stay.id + '/' + action, 'POST')}>
          {action === 'check-in' ? 'Check in' : 'Check out'}</button></li>)}</ul>}
    {change.error && <p role="alert">{change.error}</p>}
  </article>
}

function Overview({ data, navigate, refresh }: { data: Desk; navigate: (view: View) => void; refresh: () => void }) {
  const counts = statuses.map(status => data.rooms.filter(room => room.status === status).length)
  let total = 0
  const segments = counts.map((count, index) => {
    const start = total
    total += count * 100 / (data.rooms.length || 1)
    return 'var(--' + statuses[index] + ') ' + start + '% ' + total + '%'
  })
  return <div className="stack">
    {data.openHandovers > 0 && <div className="panel section-head"><strong>
      {data.openHandovers} {data.openHandovers === 1 ? 'note needs' : 'notes need'} follow-up</strong>
      <button className="text-button" onClick={() => navigate('Shift handover')}>Review handover <ChevronRight size={15}/></button></div>}
    <div className="property-row">
      <section className="property-banner">
        {data.hotel.name === hotelName && <img src="/amande-blue-courtyard.jpg" alt="Courtyard of the demo riad"/>}
        <div className="property-caption"><p><MapPin size={15}/>{data.hotel.city}</p><h2>{data.hotel.name}</h2></div>
      </section>
      <article className="panel readiness"><header className="section-head"><h2>Room conditions</h2>
        <button className="text-button" onClick={() => navigate('Room board')} aria-label="Open room board">Room board <ChevronRight size={14}/></button></header>
        <div className="room-summary"><div className="room-ring" style={{ background: data.rooms.length ? 'conic-gradient(' + segments.join(', ') + ')' : 'var(--line)' }}>
          <div><strong>{data.rooms.length}</strong><span>Rooms</span></div></div>
          <ul className="conditions">{statuses.map((status, i) => <li key={status}>
            <span className={'dot-label ' + status}>{statusLabel(status)}</span><strong>{counts[i]}</strong></li>)}</ul>
        </div>
      </article>
    </div>
    <div className="day-grid"><DailyStays title="Today's arrivals" stays={data.todayArrivals} action="check-in" refresh={refresh}/>
      <DailyStays title="Today's departures" stays={data.todayDepartures} action="check-out" refresh={refresh}/></div>
    <article className="panel"><div className="section-head"><div><h2>Upcoming arrivals</h2><p>Next five confirmed stays</p></div>
      <button className="text-button" onClick={() => navigate('Reservations')}>View all <ChevronRight size={15}/></button></div>
      {data.upcoming.length ? <div className="table-scroll"><table><thead><tr><th>Guest</th><th>Room</th><th>Arrival</th><th>Departure</th></tr></thead>
        <tbody>{data.upcoming.map(stay => <tr key={stay.id}><th scope="row">{stay.guest}</th><td>{stay.room}</td><td>{dateLabel(stay.arrival)}</td><td>{dateLabel(stay.departure)}</td></tr>)}</tbody></table></div> :
        <div className="empty"><BookOpen size={20}/><p>No upcoming arrivals.</p></div>}</article>
  </div>
}

export default function Reception({ profile, signOut, signingOut }: { profile: Profile; signOut: () => void; signingOut: boolean }) {
  const [view, setView] = useState<View>('Overview')
  const [compact, setCompact] = useState(false)
  const [cleaningOnly, setCleaningOnly] = useState(true)
  const [newBooking, setNewBooking] = useState(false)
  const [revision, setRevision] = useState(0)
  const housekeeping = profile.workspace === 'housekeeping' || profile.role === 'housekeeping'
  const manager = profile.role === 'hotel_manager'
  const { data, error } = useDeskResource<Desk>(housekeeping ? null : '/api/v1/desk', revision)
  const board = useDeskResource<Room[]>(housekeeping ? '/api/v1/rooms' : null, revision)
  const refresh = () => setRevision(v => v + 1)
  if (housekeeping) return <main className="workspace"><header className="page-head"><h1>Housekeeping</h1>
    <button disabled={signingOut} onClick={signOut}>Sign out</button></header>
    <nav className="status-filters" aria-label="Housekeeping views">
      <button className="secondary" aria-pressed={cleaningOnly} onClick={() => setCleaningOnly(true)}>Ménage</button>
      <button className="secondary" aria-pressed={!cleaningOnly} onClick={() => setCleaningOnly(false)}>Room board</button></nav>
    {board.error ? <p role="alert">{board.error} <button onClick={refresh}>Retry</button></p> :
      !board.data ? <p>Loading rooms…</p> : cleaningOnly ? <CleaningQueue rooms={board.data} refresh={refresh}/> : <RoomBoard rooms={board.data} refresh={refresh}/>}</main>
  function navigate(next: View) { setNewBooking(false); setView(next) }

  return <div className={'shell' + (compact ? ' compact' : '')}>
    <header className="app-header"><div className="header-inner">
      <Wordmark/>
      <div className="property-context"><Building2 size={16}/>{data?.hotel.name === hotelName ? 'Reception' : data?.hotel.name ?? 'Reception'}</div>
      <div className="staff-tools"><span className="avatar" aria-hidden="true">{profile.name.split(' ').map(part => part[0]).slice(0,2).join('')}</span>
        <div className="staff-identity"><span className="staff-name">{profile.name}</span>{profile.role && <small>{roleLabels[profile.role]}</small>}</div>
        <Link className="icon-button" to="/status" title="Connection status" aria-label="Connection status"><CircleHelp size={19}/></Link>
        <button className="icon-button" onClick={signOut} disabled={signingOut} title="Sign out" aria-label="Sign out"><LogOut size={18}/></button></div>
    </div></header>
    <div className="nav-band"><div className="nav-inner"><nav aria-label="Reception views">{(manager ? managerSections : sections).map(({ name, icon: Icon }) =>
      <button key={name} aria-label={name} title={name} aria-pressed={view === name} onClick={() => navigate(name)}>
        <Icon size={17}/><span>{name}</span></button>)}</nav>
      <button className="nav-toggle" onClick={() => setCompact(!compact)} aria-label={compact ? 'Expand navigation' : 'Collapse navigation'} title={compact ? 'Expand navigation' : 'Collapse navigation'}>
        {compact ? <PanelTopOpen size={17}/> : <PanelTopClose size={17}/>}</button></div></div>
      <main className="workspace"><div className="page-head"><div>{data && <p>{new Date(data.today + 'T12:00:00Z').toLocaleDateString('en-GB', { weekday:'long', day:'numeric', month:'long', year:'numeric', timeZone:'UTC' })}</p>}
        <h1>{view === 'Overview' ? 'Front desk overview' : view}</h1></div>
        {data && view !== 'Reservations' && <button onClick={() => { setNewBooking(true); setView('Reservations') }}><Plus size={17}/>New reservation</button>}</div>
      {error ? <div role="alert">{error} <button onClick={() => setRevision(v => v + 1)}>Retry</button></div> : !data ? <p role="status" className="skeleton">Loading reception desk…</p> :
        view === 'Overview' ? <Overview data={data} navigate={navigate} refresh={refresh}/> : view === 'Room board' ? <RoomBoard rooms={data.rooms} refresh={refresh}/> :
        view === 'Team' && manager ? <Team/> :
        view === 'Reports' && manager ? <ManagerReport today={data.today}/> :
        view === 'Shift handover' ? <Handover stays={[...data.todayArrivals, ...data.todayDepartures, ...data.upcoming]} onChange={refresh}/> :
        view === 'Ménage' ? <CleaningQueue rooms={data.rooms} refresh={refresh}/> :
        view === 'Factures' ? <InvoiceRegister openReservations={() => navigate('Reservations')}/> :
        view === 'Daily collections' ? <Collections today={data.today}/> :
        view === 'Guest book' ? <GuestBook/> : <Reservations key={view} rooms={data.rooms} today={data.today} initialNew={newBooking}
          fixedStatus={view === 'Current guests' ? 'checked_in' : view === 'Past reservations' ? 'checked_out' : undefined} onChange={refresh}/>}
      </main>
  </div>
}
