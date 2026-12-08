import { useState } from 'react'
import { csrfHeaders, staffRequest } from './session'

export function useDeskAction(onSaved?: () => void) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function submit(url: string, method: 'POST' | 'PATCH' | 'DELETE', body?: object) {
    setBusy(true)
    setError('')
    try {
      const response = await staffRequest(url, { method, headers: await csrfHeaders(), body: body && JSON.stringify(body) })
      if (!response.ok) {
        const problem = await response.json().catch(() => null)
        throw new Error(problem?.message ?? 'The request failed. Try again.')
      }
      onSaved?.()
      return true
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'The request failed.')
      return false
    } finally {
      setBusy(false)
    }
  }
  return { submit, busy, error }
}
