export type Status = 'available' | 'occupied' | 'cleaning_needed' | 'out_of_service'
export type Room = { id: number; number: string; type: string; status: Status; rate_centimes: number }
export type Guest = { id: number; name: string; email: string | null; is_blacklisted: boolean; blacklist_reason: string | null }
export type Page<T> = { data: T[]; current_page: number; last_page: number }
export type Stay = { id: number; guest: string; room: string; arrival: string; departure: string }
export type Reservation = Stay & { total_centimes: number; status: 'confirmed' | 'checked_in' | 'checked_out' | 'no_show' | 'cancelled' }
export type Desk = { hotel: { name: string; city: string }; rooms: Room[]; today: string; departures: number; arrivals: number; upcoming: Stay[]; todayArrivals: Stay[]; todayDepartures: Stay[] }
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
export const followingDay = (date: string) => new Date(Date.parse(date + 'T00:00:00Z') + 86400000).toISOString().slice(0, 10)
