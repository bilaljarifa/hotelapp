// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import App from './App'

beforeEach(() => {
  // jsdom does not implement native modal opening or closing.
  Object.defineProperty(HTMLDialogElement.prototype, 'showModal', { configurable: true, value: function () { this.open = true } })
  Object.defineProperty(HTMLDialogElement.prototype, 'close', { configurable: true, value: function () { this.open = false } })
})

afterEach(() => {
  cleanup()
  window.history.replaceState({}, '', '/')
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

it('lets a guest book directly from the public page and see the confirmed reference', async () => {
  window.history.replaceState({}, '', '/book')
  document.cookie = 'XSRF-TOKEN=test-token'
  const fetcher = vi.fn(async (url: string, options?: RequestInit) => {
    if (url.startsWith('/api/v1/public/availability?')) return Response.json([{ id: 2, name: 'Double', nightly_centimes: 65000 }])
    if (url === '/sanctum/csrf-cookie') return new Response(null, { status: 204 })
    if (url === '/api/v1/public/bookings') {
      expect(JSON.parse(String(options?.body))).toMatchObject({ room_type_id: 2, name: 'Guest Example', nightly_centimes: 65000 })
      return Response.json({ id: 31, total_centimes: 65000 }, { status: 201 })
    }
    throw new Error('Unexpected request ' + url)
  })
  vi.stubGlobal('fetch', fetcher)
  render(<App/>)
  fireEvent.click(screen.getByRole('button', { name: 'Find rooms' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Select Double' }))
  fireEvent.change(screen.getByLabelText('Full name'), { target: { value: 'Guest Example' } })
  fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'guest@example.test' } })
  fireEvent.change(screen.getByLabelText('Phone'), { target: { value: '0600000000' } })
  fireEvent.click(screen.getByRole('button', { name: /Confirm reservation/ }))
  await screen.findByRole('heading', { name: 'Reservation confirmed' })
  expect(screen.getByText('#31')).toBeTruthy()
})

it('shows a failed connection and can recover when reception retries', async () => {
  window.history.replaceState({}, '', '/status')
  const request = vi.fn()
    .mockRejectedValueOnce(new Error('Connection refused'))
    .mockResolvedValueOnce(Response.json({ service: 'HotelFlow', status: 'ok' }))
  vi.stubGlobal('fetch', request)
  render(<App />)
  expect(screen.getByRole('status').textContent).toContain('Checking')
  await screen.findByText(/Unavailable/)
  fireEvent.click(screen.getByRole('button', { name: 'Check again' }))
  await screen.findByText('Connected to Town Hotel Kenitra')
  expect(request).toHaveBeenCalledTimes(2)
})

it('requires staff credentials to open reception, registers a guest and signs out', async () => {
  window.history.replaceState({}, '', '/reception')
  const profile = { id: 1, name: 'Lina Amari', email: 'reception@example.test' }
  document.cookie = 'XSRF-TOKEN=test-token'
  const noContent = () => new Response(null, { status: 204 })
  const request = vi.fn()
    .mockResolvedValueOnce(new Response(null, { status: 401 }))
    .mockResolvedValueOnce(noContent())
    .mockResolvedValueOnce(noContent())
    .mockResolvedValueOnce(Response.json(profile))
    .mockResolvedValueOnce(Response.json({ today: '2026-05-10', todayArrivals: [], todayDepartures: [], upcoming: [], arrivals: 0, departures: 0, hotel: { name: 'Town Hotel Kenitra', city: 'Kenitra' }, rooms: [
      { id: 1, number: '101', type: 'Single', status: 'available', rate_centimes: 48000 },
    ] }))
    .mockResolvedValueOnce(Response.json({ data: [], current_page: 1, last_page: 1 }))
    .mockResolvedValueOnce(noContent())
    .mockResolvedValueOnce(Response.json({ id: 1, name: 'Sam Demo', email: null }, { status: 201 }))
    .mockResolvedValueOnce(Response.json({ data: [{ id: 1, name: 'Sam Demo', email: null }], current_page: 1, last_page: 1 }))
    .mockResolvedValueOnce(noContent())
    .mockResolvedValueOnce(noContent())
  vi.stubGlobal('fetch', request)
  render(<App />)
  fireEvent.change(await screen.findByLabelText('Work email'), { target: { value: profile.email } })
  expect(window.location.pathname).toBe('/login')
  fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'staff-test-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  await screen.findByText(profile.name)
  expect(window.location.pathname).toBe('/reception')
  expect(screen.queryByRole('button', { name: 'Team' })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Room board' }))
  await screen.findByText('101')
  fireEvent.change(screen.getByLabelText('Housekeeping filter'), { target: { value: 'cleaning_needed' } })
  await screen.findByText('No rooms match this status.')
  fireEvent.click(screen.getByRole('button', { name: 'Guest book' }))
  await screen.findByText('Registered guests will appear here.')
  fireEvent.change(screen.getByLabelText('Full name'), { target: { value: 'Sam Demo' } })
  fireEvent.click(screen.getByRole('button', { name: 'Save guest' }))
  await screen.findByText('Sam Demo')
  expect(request).toHaveBeenCalledWith('/api/v1/session', expect.objectContaining({
    method: 'POST', headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'test-token' }),
    body: JSON.stringify({ email: profile.email, password: 'staff-test-password' }),
  }))
  fireEvent.click(screen.getByRole('button', { name: 'Sign out' }))
  await screen.findByRole('heading', { name: 'Staff sign-in' })
  expect(window.location.pathname).toBe('/login')
})

it('returns staff to sign-in when the desk session expires', async () => {
  vi.stubGlobal('fetch', vi.fn()
    .mockResolvedValueOnce(Response.json({ id: 1, name: 'Reception', role: 'receptionist' }))
    .mockResolvedValueOnce(new Response(null, { status: 401 })))
  render(<App />)
  await screen.findByText('Your session has expired. Sign in again.')
  expect(window.location.pathname).toBe('/login')
})

it('shows both local demo accounts and fills the selected credentials before sign-in', async () => {
  const request = vi.fn().mockResolvedValue(new Response(null, { status: 401 }))
  vi.stubGlobal('fetch', request)
  render(<App />)
  for (const [role, email, password] of [
    ['receptionist', 'reception@example.test', 'HotelFlow-Demo-204'],
    ['manager', 'manager@example.test', 'HotelFlow-Manager-Demo-204'],
  ]) {
    await screen.findByText(email)
    screen.getByText(password)
    fireEvent.click(screen.getByRole('button', { name: `Use ${role} account` }))
    expect((screen.getByLabelText('Work email') as HTMLInputElement).value).toBe(email)
    expect((screen.getByLabelText('Password') as HTMLInputElement).value).toBe(password)
  }
  expect(request).toHaveBeenCalledTimes(1)
})

const desk = {
  today: '2026-05-10', hotel: { name: 'Atlas', city: 'Rabat' }, upcoming: [],
  arrivals: 0, departures: 0, todayArrivals: [], todayDepartures: [], rooms: [],
}

it('posts a shift note and shows who handled it in the history', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let posted = false
  let handled = false
  const message = 'Expect a late arrival after 23:00.'
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Lina', role: 'receptionist' })
    if (url.endsWith('/desk')) return Response.json({ ...desk, openHandovers: posted && !handled ? 1 : 0 })
    if (url.endsWith('/handovers') && init?.method === 'POST') {
      expect(JSON.parse(String(init.body))).toEqual({ message, reservation_id: '9' })
      posted = true
    }
    if (url.endsWith('/handovers/1/handle') && init?.method === 'PATCH') handled = true
    if (url.includes('/handovers?')) {
      const visible = posted && url.includes('status=' + (handled ? 'handled' : 'open'))
      return Response.json({ last_page: 1, data: visible ? [{ id: 1, message, reservation_id: 9, guest: 'Amal', room: '204',
        author: 'Lina', posted_at: '2026-12-08 16:00:00', handler: handled ? 'Lina' : null,
        handled_at: handled ? '2026-12-08 18:00:00' : null }] : [] })
    }
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Shift handover' }))
  fireEvent.change(await screen.findByLabelText('Note for the next shift'), { target: { value: message } })
  fireEvent.change(screen.getByLabelText('Reservation number (optional)'), { target: { value: '9' } })
  fireEvent.click(screen.getByRole('button', { name: 'Post note' }))
  await screen.findByText('Reservation #9 · Amal · Room 204')
  fireEvent.click(screen.getByRole('button', { name: 'Overview' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Review handover' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Mark handled' }))
  await screen.findByText('No notes awaiting handover.')
  fireEvent.click(screen.getByRole('button', { name: 'Handled' }))
  await screen.findByText(/Handled by Lina/)
})

it('checks in an arrival, checks out a departure, cleans the room and records payment', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  const stay = { id: 12, guest: 'Amal Test', room: '307', arrival: desk.today, departure: '2026-05-11', total_centimes: 45000 }
  let status = 'confirmed'
  let roomStatus = 'available'
  let paid = false
  const done = () => new Response(null, { status: 204 })
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    switch (url) {
      case '/api/v1/me': return Response.json({ id: 1, name: 'Reception' })
      case '/sanctum/csrf-cookie': return done()
      case '/api/v1/desk': return Response.json({ ...desk, today: status === 'confirmed' ? stay.arrival : stay.departure,
        rooms: [{ id: 8, number: '307', type: 'Suite', rate_centimes: 45000, status: roomStatus }],
        todayArrivals: status === 'confirmed' ? [stay] : [], todayDepartures: status === 'checked_in' ? [stay] : [] })
      case '/api/v1/reservations/12/check-in': status = 'checked_in'; roomStatus = 'occupied'; return done()
      case '/api/v1/reservations/12/check-out': status = 'checked_out'; roomStatus = 'cleaning_needed'; return done()
      case '/api/v1/rooms/8/status': roomStatus = JSON.parse(String(init?.body)).status; return done()
      case '/api/v1/reservations?status=confirmed&page=1': return Response.json({ data: [], last_page: 1 })
      case '/api/v1/reservations?status=checked_in&page=1': return Response.json({ data: status === 'checked_in' ? [{ ...stay, status }] : [], last_page: 1 })
      case '/api/v1/reservations?status=checked_out&page=1': return Response.json({ data: [{ ...stay, status }], last_page: 1 })
      case '/api/v1/reservations/12/invoice': return Response.json({
        id: 21, invoice_number: 'HF-21', subtotal_mad: '450.00', tax_mad: '0.00', total_mad: '450.00',
        payment_status: paid ? 'paid' : 'unpaid', payment_method: paid ? 'card' : null,
        paid_mad: paid ? '450.00' : '0.00', balance_mad: paid ? '0.00' : '450.00', receipts: [],
        items: [{ description: 'Room 307', ...stay, quantity: 1, unit_mad: '450.00', amount_mad: '450.00' }],
      })
      case '/api/v1/invoices/21/pay': paid = true; return done()
      default: throw new Error('Unexpected request ' + url)
    }
  })
  vi.stubGlobal('fetch', request)
  render(<App />)
  fireEvent.click(await screen.findByRole('button', { name: 'Check in' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Current guests' }))
  await screen.findByRole('button', { name: stay.guest })
  fireEvent.click(await screen.findByRole('button', { name: 'Check out' }))
  await screen.findByText('No guests are currently checked in.')
  fireEvent.click(await screen.findByRole('button', { name: 'Close' }))
  fireEvent.click(screen.getByRole('button', { name: 'Room board' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Mark clean' }))
  await screen.findByText('available', { selector: '.pill' })
  fireEvent.click(await screen.findByRole('button', { name: 'Past reservations' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Invoice / payment' }))
  fireEvent.change(await screen.findByLabelText('Payment method'), { target: { value: 'card' } })
  fireEvent.click(screen.getByRole('button', { name: 'Record full payment' }))
  await screen.findByText('Payment · paid card')
  expect(request).toHaveBeenCalledWith('/api/v1/invoices/21/pay', expect.objectContaining({ method: 'PATCH', body: '{"payment_method":"card"}' }))
  expect(screen.getByRole('link', { name: 'Imprimer la facture' }).getAttribute('href')).toBe('/api/v1/reservations/12/invoice?format=html')
})

it('posts breakfast and a deposit to an in-house account and finds the cash receipt in daily collections', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let charge = false
  let collected = false
  const room = { description: 'Room 204', quantity: 1, unit_mad: '500.00', amount_mad: '500.00' }
  const receipt = { id: 4, kind: 'deposit', payment_method: 'cash', amount_mad: '100.00', posted_at: '2026-05-10 14:00:00' }
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Amal' })
    if (url.endsWith('/desk')) return Response.json(desk)
    if (url.includes('/reservations?')) return Response.json({ data: url.includes('checked_in') ? [
      { id: 7, guest: 'Client', room: '204', arrival: desk.today, departure: '2026-05-11', total_centimes: 50000, status: 'checked_in' },
    ] : [], last_page: 1 })
    if (url.endsWith('/folio')) {
      const total = charge ? '620.00' : '500.00'
      return Response.json({ subtotal_mad: total, total_mad: total, paid_mad: collected ? '100.00' : '0.00',
        tax_mad: '0.00', balance_mad: collected ? '520.00' : total, deposit_available_mad: collected ? '520.00' : total,
        receipts: collected ? [receipt] : [], items: charge ? [room, { description: 'Breakfast', quantity: 2, unit_mad: '60.00', amount_mad: '120.00' }] : [room] })
    }
    if (url.endsWith('/charges')) {
      expect(JSON.parse(String(init?.body))).toMatchObject({ description: 'Breakfast', quantity: 2, unit_mad: '60.00', request_id: expect.any(String) })
      charge = true
    }
    if (url.endsWith('/deposits')) {
      expect(JSON.parse(String(init?.body))).toMatchObject({ payment_method: 'cash', amount_mad: '100.00', request_id: expect.any(String) })
      collected = true
    }
    if (url.includes('/collections?')) return Response.json({ total_mad: '100.00', by_method: { cash: '100.00', card: '0.00', transfer: '0.00' },
      receipts: { last_page: 1, data: [{ ...receipt, reservation_id: 7, staff: 'Amal', local_time: '15:00' }] } })
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Reservations' }))
  fireEvent.click(await screen.findByRole('button', { name: 'In-house' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Guest account' }))
  fireEvent.change(await screen.findByLabelText('Charge description'), { target: { value: 'Breakfast' } })
  fireEvent.change(screen.getByLabelText('Quantity'), { target: { value: '2' } })
  fireEvent.change(screen.getByLabelText('Unit price (MAD)'), { target: { value: '60.00' } })
  fireEvent.click(screen.getByRole('button', { name: 'Post charge' }))
  await screen.findByText('Breakfast')
  fireEvent.click(screen.getByRole('button', { name: 'Deposit' }))
  fireEvent.change(screen.getByLabelText('Deposit (MAD)'), { target: { value: '100.00' } })
  fireEvent.click(screen.getByRole('button', { name: 'Record deposit' }))
  await screen.findByText('520.00 MAD', { selector: 'strong' })
  expect(screen.getByRole('link', { name: 'Imprimer le reçu' }).getAttribute('href')).toBe('/api/v1/receipts/4/print')
  fireEvent.click(screen.getByRole('button', { name: 'Close' }))
  fireEvent.click(screen.getByRole('button', { name: 'Daily collections' }))
  await screen.findByText('15:00')
  expect(screen.getByRole('link', { name: 'Imprimer le reçu' }).getAttribute('href')).toBe('/api/v1/receipts/4/print')
  expect(request).toHaveBeenCalledWith('/api/v1/collections?date=' + desk.today + '&page=1', expect.anything())
})

it('lets a hotel manager create a receptionist and change the housekeeping assignment', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  const manager = { id: 3, name: 'Manager Demo', email: 'manager@example.test', role: 'hotel_manager' }
  const members = [manager]
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json(manager)
    if (url.endsWith('/desk')) return Response.json(desk)
    if (url.includes('/team?page=')) return Response.json({ data: members, last_page: 1, current_page: 1 })
    if (url.endsWith('/team') && init?.method === 'POST') {
      const { name, email, role } = JSON.parse(String(init.body))
      members.push({ id: 4, name, email, role })
      return Response.json(members[1], { status: 201 })
    }
    if (url.endsWith('/team/4')) members[1].role = JSON.parse(String(init?.body)).role
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Team' }))
  await screen.findByText('manager@example.test')
  fireEvent.change(screen.getByLabelText('Staff name'), { target: { value: 'Amal' } })
  fireEvent.change(screen.getByLabelText('Work email'), { target: { value: 'amal@example.test' } })
  fireEvent.change(screen.getByLabelText('Sign-in password'), { target: { value: 'test-staff-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Create staff account' }))
  await screen.findByText('amal@example.test')
  fireEvent.change(screen.getByLabelText('Role for Amal'), { target: { value: 'housekeeping' } })
  fireEvent.click(screen.getByRole('button', { name: 'Save role' }))
  await screen.findByText('Role updated for Amal.')
  expect(request).toHaveBeenCalledWith('/api/v1/team/4', expect.objectContaining({ method: 'PATCH', body: '{"role":"housekeeping"}' }))
})

it('finds a facture and updates the invoice register after settlement', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let paid = false
  const request = vi.fn(async (url: string) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json(desk)
    const status = paid ? 'paid' : 'partial'
    const amounts = { total_mad: '150.00', paid_mad: paid ? '150.00' : '50.00', balance_mad: paid ? '0.00' : '100.00' }
    if (url.includes('/invoices?')) {
      const filter = new URL(url, 'http://localhost').searchParams.get('status')
      const row = { id: 8, reservation_id: 17, invoice_number: 'HF-1-00000017', guest: 'Sam Atlas', issued_date: desk.today, ...amounts, status }
      return Response.json({ last_page: 1, data: !filter || filter === status ? [row] : [] })
    }
    if (url.endsWith('/reservations/17/invoice')) return Response.json({ id: 8, invoice_number: 'HF-1-00000017', ...amounts,
      subtotal_mad: '150.00', tax_mad: '0.00', receipts: [], items: [], payment_status: paid ? 'paid' : 'unpaid' })
    if (url.endsWith('/invoices/8/pay')) paid = true
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Factures' }))
  fireEvent.change(await screen.findByLabelText('Find an invoice'), { target: { value: 'Sam Atlas' } })
  fireEvent.change(screen.getByLabelText('Payment status'), { target: { value: 'partial' } })
  expect((await screen.findByRole('link', { name: 'Imprimer la facture' })).getAttribute('href')).toBe('/api/v1/reservations/17/invoice?format=html')
  fireEvent.click(await screen.findByRole('button', { name: 'Enregistrer un paiement' }))
  expect(request).toHaveBeenCalledWith('/api/v1/invoices?page=1&search=Sam+Atlas&status=partial', expect.anything())
  await screen.findByRole('button', { name: 'Record full payment' })
  fireEvent.click(screen.getByRole('button', { name: 'Record full payment' }))
  await screen.findByText(/Payment · paid/)
  fireEvent.click(screen.getByRole('button', { name: 'Close' }))
  await screen.findByText('No invoices match these filters.')
  fireEvent.change(screen.getByLabelText('Payment status'), { target: { value: 'paid' } })
  await screen.findByText('0.00')
})

it('opens ménage for housekeeping and clears a cleaned room from its queue', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let clean = false
  const request = vi.fn(async (url: string) => {
    if (url.endsWith('/me')) return Response.json({ id: 2, name: 'Housekeeper', workspace: 'housekeeping' })
    if (url.endsWith('/rooms')) return Response.json([{ id: 4, number: '103', type: 'Single', status: clean ? 'available' : 'cleaning_needed', rate_centimes: 50000 }])
    if (url.endsWith('/4/status')) clean = true
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  await screen.findByText('Room 103')
  expect(screen.queryByRole('button', { name: 'Factures' })).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Mark clean' }))
  await screen.findByText('No rooms are waiting for cleaning.')
  expect(request).toHaveBeenCalledWith('/api/v1/rooms/4/status', expect.objectContaining({ method: 'PATCH',
    body: JSON.stringify({ status: 'available', expected_status: 'cleaning_needed' }) }))
  fireEvent.click(screen.getByRole('button', { name: 'Room board' }))
  await screen.findByText('available', { selector: '.pill' })
})

it('shows the blacklist reason and prevents submission for a flagged guest', async () => {
  const guest = { id: 4, name: 'Sam Atlas', is_blacklisted: true, blacklist_reason: 'Unpaid balance' }
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json(desk)
    if (url.includes('/availability?')) return Response.json([{ id: 2, number: '102', type: 'Suite', rate_centimes: 90000 }])
    if (url.includes('/guests?')) return Response.json({ data: [guest] })
    return Response.json({ data: [], last_page: 1 })
  }))
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'New reservation' }))
  await screen.findByRole('option', { name: 'Sam Atlas' })
  fireEvent.change(screen.getByLabelText('Available room'), { target: { value: '2' } })
  fireEvent.change(screen.getByLabelText('Registered guest'), { target: { value: '4' } })
  expect(screen.getByRole('alert').textContent).toContain('Unpaid balance')
  expect((screen.getByRole('button', { name: 'Confirm reservation' }) as HTMLButtonElement).disabled).toBe(true)
})

it('books a multi-night stay from an open calendar cell and shows the saved guest', async () => {
  const room = { id: 2, number: '102', type: 'Suite', rate_centimes: 90000, status: 'available' }
  const arrival = '2026-05-17'
  const departure = '2026-05-19'
  const stay = { id: 19, guest: 'Rima Atlas', room_id: 2, arrival, departure, total_centimes: 180000, status: 'confirmed' }
  let saved = false
  document.cookie = 'XSRF-TOKEN=test-token'
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json({ ...desk, rooms: [room] })
    if (url.includes('/calendar?start=')) {
      const start = url.split('start=')[1]
      const days = Array.from({ length: 7 }, (_, index) => {
        const date = new Date(Date.parse(start) + index * 86400000).toISOString().slice(0, 10)
        return { date, available: saved && date >= arrival && date < departure ? [] : [2] }
      })
      return Response.json({ stays: saved ? [stay] : [], days })
    }
    if (url.includes('/availability?')) return Response.json([room])
    if (url.includes('/guests?')) return Response.json({ data: [{ id: 4, name: stay.guest }] })
    if (url.endsWith('/reservations') && init?.method === 'POST') {
      expect(JSON.parse(String(init.body))).toMatchObject({ room_id: 2, guest_id: 4, arrival, departure,
        contact_phone: '+212600000001', arrival_time: '18:30', adults: 2, children: 1,
        booking_source: 'Expedia', payment_status: 'partial', payment_method: 'card', amount_mad: '300' })
      saved = true
      return Response.json({ id: stay.id }, { status: 201 })
    }
    if (url.includes('/reservations?')) return Response.json({ data: [], last_page: 1 })
    return new Response(null, { status: 204 })
  }))
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Reservations' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Next week' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Book room 102 on ' + arrival }))
  await screen.findByRole('option', { name: /102/ })
  expect((screen.getByLabelText('Available room') as HTMLSelectElement).value).toBe('2')
  fireEvent.change(screen.getByLabelText('Departure'), { target: { value: departure } })
  fireEvent.change(screen.getByLabelText('Registered guest'), { target: { value: '4' } })
  fireEvent.change(screen.getByLabelText('Phone number'), { target: { value: '+212600000001' } })
  fireEvent.change(screen.getByLabelText('Expected arrival time'), { target: { value: '18:30' } })
  fireEvent.change(screen.getByLabelText('Adults'), { target: { value: '2' } })
  fireEvent.change(screen.getByLabelText('Children'), { target: { value: '1' } })
  fireEvent.change(screen.getByLabelText('Booking source'), { target: { value: 'Expedia' } })
  fireEvent.change(screen.getByLabelText('Room payment'), { target: { value: 'partial' } })
  fireEvent.change(screen.getByLabelText('Payment method'), { target: { value: 'card' } })
  fireEvent.change(screen.getByLabelText('Amount received (MAD)'), { target: { value: '300' } })
  await screen.findByRole('option', { name: /102/ })
  fireEvent.click(screen.getByRole('button', { name: 'Confirm reservation' }))
  const block = await screen.findByRole('button', { name: /Rima Atlas Confirmed/ })
  expect(block.closest('td')?.colSpan).toBe(2)
  fireEvent.click(block)
  await screen.findByRole('dialog', { name: stay.guest })
})

it('requires confirmation before moving an arrival into the no-shows register', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let status = 'confirmed'
  const row = { id: 7, guest: 'Ken Atlas', room: '402', arrival: desk.today, departure: '2026-05-12', total_centimes: 90000 }
  const request = vi.fn(async (url: string) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json(desk)
    if (url.endsWith('/no-show')) status = 'no_show'
    if (url.includes('/reservations?')) return Response.json({ data: [{ ...row, status }], last_page: 1 })
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Reservations' }))
  fireEvent.click(await screen.findByRole('button', { name: 'No-show' }))
  await screen.findByRole('dialog', { name: 'Mark guest as a no-show?' })
  expect(status).toBe('confirmed')
  fireEvent.click(screen.getByRole('button', { name: 'Confirm no-show' }))
  await screen.findByText('Reservation #7 · no show')
  expect(screen.getByRole('button', { name: 'No-shows' }).getAttribute('aria-pressed')).toBe('true')
  expect(request).toHaveBeenCalledWith('/api/v1/reservations/7/no-show', expect.objectContaining({ method: 'POST' }))
})

it('manages an in-house guest from the calendar and refreshes the saved key and extension', async () => {
  const room = { id: 2, number: '202', type: 'Apartment', rate_centimes: 45000, status: 'occupied' }
  const stay = { id: 7, guest_id: 4, guest: 'Zina Atlas', room_id: 2, room: '202', arrival: desk.today,
    departure: '2026-05-12', status: 'checked_in', nightly_centimes: 45000, total_centimes: 90000,
    key_state: null as string | null, key_event_id: null as number | null, is_blacklisted: false }
  document.cookie = 'XSRF-TOKEN=test-token'
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json({ ...desk, rooms: [room] })
    if (url.includes('/calendar?')) return Response.json({ days: [{ date: desk.today, available: [] }], stays: [stay], events: [] })
    if (url.includes('/reservations?')) return Response.json({ data: [], last_page: 1 })
    if (url.endsWith('/key')) {
      expect(JSON.parse(String(init?.body))).toEqual({ state: 'issued', expected_event: null })
      stay.key_state = 'issued'; stay.key_event_id = 1
    }
    if (url.endsWith('/extend')) {
      expect(JSON.parse(String(init?.body))).toEqual({ expected_departure: '2026-05-12', departure: '2026-05-13' })
      stay.departure = '2026-05-13'; stay.total_centimes = 135000
    }
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Reservations' }))
  const block = () => screen.findByRole('button', { name: 'Zina Atlas In-house' })
  fireEvent.click(await block())
  fireEvent.click(await screen.findByRole('button', { name: 'Issue key' }))
  await screen.findByText('Room 202 key issued.')
  fireEvent.click(await block())
  await screen.findByText('Issued to guest')
  fireEvent.click(screen.getByRole('button', { name: 'Extend stay' }))
  fireEvent.click(screen.getByRole('button', { name: 'Confirm extension' }))
  await screen.findByText('Reservation #7 extended to 2026-05-13.')
})

it('shows guest spending and adds or removes a booking block in the guest book', async () => {
  document.cookie = 'XSRF-TOKEN=test-token'
  let guest = { id: 9, name: 'Eva Atlas', is_blacklisted: false, blacklist_reason: null }
  const request = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/me')) return Response.json({ id: 1, name: 'Reception' })
    if (url.endsWith('/desk')) return Response.json(desk)
    if (url.includes('/guests?page=')) return Response.json({ data: [guest], last_page: 1 })
    if (url.includes('/history?')) return Response.json({ total_spent_mad: '400.00', stays: { data: [
      { id: 5, room: '204', arrival: '2026-01-20', departure: '2026-01-21', payment_status: 'paid', total_mad: '400.00' },
    ], last_page: 1 } })
    if (url.endsWith('/blacklist')) guest = { ...guest, ...JSON.parse(String(init?.body)) }
    return new Response(null, { status: 204 })
  })
  vi.stubGlobal('fetch', request)
  render(<App/>)
  fireEvent.click(await screen.findByRole('button', { name: 'Guest book' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Guest details' }))
  await screen.findByText('Total spent · 400.00 MAD')
  await screen.findByText(/Room 204.*400.00 MAD/)
  fireEvent.change(screen.getByLabelText('Blacklist reason'), { target: { value: 'Previous balance' } })
  fireEvent.click(screen.getByRole('button', { name: 'Add to blacklist' }))
  await screen.findByText('Booking blocked · Previous balance')
  fireEvent.click(screen.getByRole('button', { name: 'Remove from blacklist' }))
  await screen.findByLabelText('Blacklist reason')
  expect(guest.is_blacklisted).toBe(false)
})
