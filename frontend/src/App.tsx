import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { BrowserRouter, Link, Route, Routes } from 'react-router-dom'
import ConnectionStatus from './ConnectionStatus'
import Reception from './Reception'
import Wordmark from './Wordmark'
import { ArrowRight, BellRing, CircleHelp, MapPin } from 'lucide-react'
import { changeSession, readProfile } from './session'
import type { Credentials, Profile } from './session'

export function StaffAccess() {
  const [profile, setProfile] = useState<Profile | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [signingOut, setSigningOut] = useState(false)
  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<Credentials>()

  useEffect(() => {
    const controller = new AbortController()
    readProfile(controller.signal)
      .then(user => { if (!controller.signal.aborted) setProfile(user) })
      .catch(() => { if (!controller.signal.aborted) setError('Cannot reach HotelFlow. Check the API connection below.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [])

  async function signIn(credentials: Credentials) {
    setError('')
    try {
      await changeSession(credentials)
      const user = await readProfile()
      if (!user) throw new Error('Your session could not be restored. Check that cookies are enabled.')
      setProfile(user)
      reset({ email: '', password: '' })
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Sign-in failed. Try again.')
    }
  }

  async function signOut() {
    setSigningOut(true)
    setError('')
    try {
      await changeSession()
      setProfile(null)
    } catch {
      setError('Sign-out failed. Please try again.')
    } finally {
      setSigningOut(false)
    }
  }

  if (profile) return <>
    <Reception profile={profile} signOut={signOut} signingOut={signingOut}/>
    {error && <p className="floating-alert" role="alert">{error}</p>}
  </>
  return <div className="entry"><header className="entry-header"><Wordmark/>
    <Link to="/status"><CircleHelp size={16}/>Connection status</Link></header>
    <main className="login-layout">
    <div className="login-photo">
      <img src="/amande-blue-courtyard.jpg" alt="Blue shutters and white arches around the demo riad’s courtyard pool" />
      <div className="photo-caption"><p><MapPin size={16}/>Marrakech, Morocco</p><h2>Hôtel Amande</h2></div>
    </div>
    <section className="login-side">
      <div className="login-content">
        <span className="desk-bell" aria-hidden="true"><BellRing size={25}/></span>
        <h1>Staff sign-in</h1><p>Sign in to your hotel’s front desk.</p>
        {loading ? <p role="status">Opening your session…</p> : <>
          <form onSubmit={handleSubmit(signIn)}>
            <label htmlFor="email">Work email</label><input id="email" type="email" placeholder="name@hotel.com" autoComplete="username" required {...register('email')}/>
            <label htmlFor="password">Password</label><input id="password" type="password" autoComplete="current-password" required {...register('password')}/>
            <button disabled={isSubmitting}>{isSubmitting ? 'Signing in…' : 'Sign in'}<ArrowRight size={17}/></button>
          </form>
          {import.meta.env.DEV && <div className="demo-entry">
            <h2>Explore Hôtel Amande</h2><p>Try the front desk as a receptionist or manage the hotel team as a manager.</p>
            <div className="demo-roles">
              <button className="secondary" disabled={isSubmitting} onClick={handleSubmit(() => signIn({ email: 'reception@example.test', password: 'HotelFlow-Demo-204' }))}>Open reception demo</button>
              <button className="secondary" disabled={isSubmitting} onClick={handleSubmit(() => signIn({ email: 'manager@example.test', password: 'HotelFlow-Manager-Demo-204' }))}>Open manager demo</button>
            </div>
          </div>}
        </>}
        {error && <p role="alert">{error}</p>}
      </div>
    </section>
  </main></div>
}

export default function App() {
  return <BrowserRouter><Routes>
    <Route path="/" element={<StaffAccess />} />
    <Route path="/reception" element={<StaffAccess />} />
    <Route path="/status" element={<ConnectionStatus />} />
    <Route path="*" element={<main><h1>Page not found</h1><Link to="/">Back to HotelFlow</Link></main>} />
  </Routes></BrowserRouter>
}
