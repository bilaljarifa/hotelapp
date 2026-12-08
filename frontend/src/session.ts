export const roleLabels = { hotel_manager: 'Hotel manager', receptionist: 'Receptionist', housekeeping: 'Housekeeping' } as const
export type StaffRole = keyof typeof roleLabels
export type Profile = { id: number; name: string; email: string; role?: StaffRole; workspace?: 'housekeeping' }
export type Credentials = { email: string; password: string }

export async function staffRequest(url: string, options: RequestInit) {
  const response = await fetch(url, options)
  if (response.status === 401 && !options.signal?.aborted) {
    window.dispatchEvent(new Event('staff-session-expired'))
  }
  return response
}

export async function readProfile(signal?: AbortSignal): Promise<Profile | null> {
  const response = await fetch('/api/v1/me', { headers: { Accept: 'application/json' }, signal })
  if (response.status === 401) return null
  if (!response.ok) throw new Error('Your profile could not be loaded.')
  return response.json()
}

export async function csrfHeaders() {
  const csrf = await fetch('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } })
  if (!csrf.ok) throw new Error('The session could not be opened. Try again.')
  const token = document.cookie.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='))
  if (!token) throw new Error('Allow cookies for this site and try again.')
  return {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-XSRF-TOKEN': decodeURIComponent(token.slice('XSRF-TOKEN='.length)),
  }
}

export async function changeSession(credentials?: Credentials) {
  const response = await fetch('/api/v1/session', {
    method: credentials ? 'POST' : 'DELETE',
    headers: await csrfHeaders(),
    body: credentials ? JSON.stringify(credentials) : undefined,
  })
  if (!credentials && response.status === 401) return
  if (response.status === 422) throw new Error('Check your email and password.')
  if (response.status === 429) throw new Error('Too many attempts. Try again in a minute.')
  if (!response.ok) throw new Error('The request failed. Please try again.')
}
