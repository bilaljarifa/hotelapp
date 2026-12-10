export type Status = 'available' | 'occupied' | 'cleaning_needed' | 'out_of_service'
export type Room = { id: number; number: string; type: string; status: Status; rate_centimes: number
  cleaner_id?: number | null; cleaner?: string | null; cleaning_started_at?: string | null
  next_arrival?: string | null; next_time?: string | null }
export type Guest = { id: number; name: string; email: string | null; is_blacklisted: boolean; blacklist_reason: string | null }
export type Page<T> = { data: T[]; current_page: number; last_page: number }
export type Stay = { id: number; guest: string; room: string; arrival: string; arrival_time?: string | null; departure: string }
export type Reservation = Stay & {
  checked_in_at?: string | null; checked_out_at?: string | null
  room_id: number; guest_id: number; total_centimes: number; nightly_centimes: number
  status: 'confirmed' | 'checked_in' | 'checked_out' | 'no_show' | 'cancelled'
  is_blacklisted: boolean; blacklist_reason: string | null
  key_state: 'issued' | 'returned' | null; key_event_id: number | null
  contact_phone: string | null; arrival_time: string | null; adults: number | null; children: number | null; booking_source: string | null
  received_centimes: number | string; last_payment_method: string | null
  invoice_total_mad: string | null; invoice_payment_status: string | null; invoice_payment_method: string | null
}
export const paymentMethods = { cash: 'Cash', card: 'Card', transfer: 'Bank transfer' }
export function stayPayment(stay: Reservation) {
  const total = stay.invoice_total_mad == null ? stay.total_centimes : Math.round(Number(stay.invoice_total_mad) * 100)
  const received = stay.invoice_payment_status === 'paid' ? total : Number(stay.received_centimes ?? 0)
  const balance = Math.max(0, total - received)
  const label = stay.invoice_payment_status === 'void' ? 'Void' : balance === 0 ? 'Paid' : received > 0 ? 'Partially paid' : 'Unpaid'
  const method = stay.last_payment_method ?? stay.invoice_payment_method
  return { label, received, balance, method: paymentMethods[method as keyof typeof paymentMethods] ?? method }
}
export const stayNights = (arrival: string, departure: string) => (Date.parse(departure) - Date.parse(arrival)) / 86400000
export function partyLabel(stay: Reservation) {
  if (stay.adults == null) return 'Occupancy unknown'
  return stay.adults + (stay.adults === 1 ? ' adult' : ' adults') + ' · ' + (stay.children ?? 0) + (stay.children === 1 ? ' child' : ' children')
}
export const stayLabels = {
  confirmed: 'Confirmed', arriving: 'Arriving today', late: 'Late arrival', checked_in: 'In-house',
  departing: 'Departing today', overdue: 'Checkout overdue', checked_out: 'Checked out',
  no_show: 'No-show', cancelled: 'Cancelled',
}
export function stayPhase(stay: Reservation, today: string): keyof typeof stayLabels {
  if (stay.status === 'confirmed' && stay.arrival <= today) return stay.arrival === today ? 'arriving' : 'late'
  if (stay.status === 'checked_in' && stay.departure <= today) return stay.departure === today ? 'departing' : 'overdue'
  return stay.status
}
export type Desk = { hotel: { name: string; city: string }; rooms: Room[]; today: string; departures: number; arrivals: number; openHandovers: number; upcoming: Stay[]; todayArrivals: Stay[]; todayDepartures: Stay[] }
export const statuses: Status[] = ['available', 'occupied', 'cleaning_needed', 'out_of_service']
export const statusLabel = (status: string) => status.replaceAll('_', ' ')
export type Account = {
  subtotal_mad: string; tax_mad: string; total_mad: string; paid_mad: string; balance_mad: string
  items: { description: string; arrival?: string; departure?: string; posted_at?: string; quantity: number; unit_mad: string; amount_mad: string }[]
  receipts: { id: number; kind: 'deposit' | 'payment'; amount_mad: string; payment_method: string; posted_at: string }[]
}
export type Invoice = Account & {
  id: number; invoice_number: string
  payment_status: 'unpaid' | 'paid' | 'void'; payment_method: string | null
}
const currency = new Intl.NumberFormat('en-MA', { style: 'currency', currency: 'MAD', maximumFractionDigits: 2 })
export const money = (centimes: number) => currency.format(centimes / 100)
export const dateLabel = (date: string) => new Date(date + 'T12:00:00Z').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' })
export const offsetDay = (date: string, days: number) => new Date(Date.parse(date + 'T00:00:00Z') + days * 86400000).toISOString().slice(0, 10)
export const followingDay = (date: string) => offsetDay(date, 1)
