import { useEffect, useState } from 'react'
import { staffRequest } from './session'

export function useDeskResource<T>(url: string | null, revision = 0) {
  const [result, setResult] = useState<{ url: string; data: T | null; error: string } | null>(null)
  useEffect(() => {
    if (!url) return
    const target = url
    const controller = new AbortController()
    async function load() {
      try {
        const response = await staffRequest(target, { headers: { Accept: 'application/json' }, signal: controller.signal })
        if (response.status === 403) throw new Error('This account does not have reception access.')
        if (response.status === 401) throw new Error('Your session has expired. Sign in again.')
        if (!response.ok) throw new Error('The hotel records could not be loaded.')
        const data: T = await response.json()
        if (!controller.signal.aborted) setResult({ url: target, data, error: '' })
      } catch (cause) {
        if (!controller.signal.aborted) setResult({ url: target, data: null, error: cause instanceof Error ? cause.message : 'Connection failed.' })
      }
    }
    void load()
    return () => controller.abort()
  }, [url, revision])
  return result?.url === url && result ? result : { data: null, error: '' }
}
