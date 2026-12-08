import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import Wordmark from './Wordmark'

type Connection = 'checking' | 'online' | 'offline'
const labels = {
  checking: 'Checking connection…',
  online: 'Connected to Town Hotel Kenitra',
  offline: 'Unavailable. Start the Laravel server and try again.',
}

export default function ConnectionStatus() {
  const [connection, setConnection] = useState<Connection>('checking')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    let active = true
    const timeout = window.setTimeout(() => controller.abort(), 5000)

    async function check() {
      try {
        const response = await fetch('/api/v1/health', {
          headers: { Accept: 'application/json' },
          signal: controller.signal,
        })
        if (!response.ok) throw new Error('API unavailable')
        const data = await response.json()
        if (active) setConnection(data.service === 'HotelFlow' && data.status === 'ok' ? 'online' : 'offline')
      } catch {
        if (active) setConnection('offline')
      } finally {
        window.clearTimeout(timeout)
      }
    }

    void check()
    return () => {
      active = false
      window.clearTimeout(timeout)
      controller.abort()
    }
  }, [attempt])

  return (
    <main className="connection-page">
      <Wordmark/>
      <p><Link to="/reception">Open the reception desk →</Link></p>
      <section className="panel" aria-labelledby="connection-title">
        <h1 id="connection-title">API connection</h1>
        <p role="status"><span className={'dot ' + connection} aria-hidden="true" />{labels[connection]}</p>
        <code>GET /api/v1/health</code>
        <button disabled={connection === 'checking'} onClick={() => {
          setConnection('checking')
          setAttempt(value => value + 1)
        }}>Check again</button>
      </section>
    </main>
  )
}
