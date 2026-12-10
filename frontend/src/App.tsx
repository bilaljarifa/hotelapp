import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { BrowserRouter, Link, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import ConnectionStatus from './ConnectionStatus'
import Reception from './Reception'
import PublicBooking from './PublicBooking'
import Wordmark, { hotelName } from './Wordmark'
import { ArrowRight, BellRing, CircleHelp, Eye, EyeOff, MapPin } from 'lucide-react'
import { changeSession, readProfile } from './session'
import type { Credentials, Profile } from './session'

const demoAccounts = [
  { role: 'Receptionist', email: 'reception@example.test', password: 'HotelFlow-Demo-204' },
  { role: 'Manager', email: 'manager@example.test', password: 'HotelFlow-Manager-Demo-204' },
]

export function StaffAccess() {
  const { pathname } = useLocation()
  const [showPassword, setShowPassword] = useState(false)
  const [profile, setProfile] = useState<Profile | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [signingOut, setSigningOut] = useState(false)
  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<Credentials>()

  useEffect(() => {
    const controller = new AbortController()
    readProfile(controller.signal)
      .then(user => { if (!controller.signal.aborted) setProfile(user) })
      .catch(() => { if (!controller.signal.aborted) setError('Cannot reach the hotel system. Check the connection status and try again.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [])

  useEffect(() => {
    function sessionExpired() {
      setProfile(null)
      setShowPassword(false)
      setError('Your session has expired. Sign in again.')
    }
    window.addEventListener('staff-session-expired', sessionExpired)
    return () => window.removeEventListener('staff-session-expired', sessionExpired)
  }, [])

  async function signIn(credentials: Credentials) {
    setError('')
    try {
      await changeSession(credentials)
      const user = await readProfile()
      if (!user) throw new Error('Your session could not be restored. Check that cookies are enabled.')
      setProfile(user)
      setShowPassword(false)
      reset({ email: '', password: '' })
    } catch (cause) {
      setError(cause instanceof TypeError ? 'Cannot reach the hotel system. Check your connection and try again.'
        : cause instanceof Error ? cause.message : 'Sign-in failed. Try again.')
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

  const destination = profile ? '/reception' : '/login'
  if (!loading && pathname !== destination) return <Navigate to={destination} replace />
  if (profile) return <>
    <Reception profile={profile} signOut={signOut} signingOut={signingOut}/>
    {error && <p className="floating-alert" role="alert">{error}</p>}
  </>
  return <div className="entry"><header className="entry-header"><Wordmark/>
    <nav className="room-actions"><Link to="/book">Book a stay</Link><Link to="/status"><CircleHelp size={16}/>Connection status</Link></nav></header>
    <main className="login-layout">
    <div className="login-photo">
      <img src="/amande-blue-courtyard.jpg" alt="" />
      <div className="photo-caption"><p><MapPin size={16}/>Kenitra, Morocco</p><h2>{hotelName}</h2></div>
    </div>
    <section className="login-side">
      <div className="login-content">
        <span className="desk-bell" aria-hidden="true"><BellRing size={25}/></span>
        <h1>Staff sign-in</h1><p>Enter your work email and password to open your workspace.</p>
        {loading ? <p role="status">Opening your session…</p> : <>
          <form onSubmit={handleSubmit(signIn)}>
            <label htmlFor="email">Work email</label><input id="email" type="email" placeholder="name@hotel.com" autoComplete="username" required {...register('email')}/>
            <label htmlFor="password">Password</label>
            <div className="password-field">
              <input id="password" type={showPassword ? 'text' : 'password'} autoComplete="current-password" required {...register('password')}/>
              <button className="text-button" type="button" aria-label={showPassword ? 'Hide password' : 'Show password'} onClick={() => setShowPassword(!showPassword)}>
                {showPassword ? <EyeOff size={18}/> : <Eye size={18}/>}
              </button>
            </div>
            <button disabled={isSubmitting}>{isSubmitting ? 'Signing in…' : 'Sign in'}<ArrowRight size={17}/></button>
          </form>
          {error && <p role="alert">{error}</p>}
          {import.meta.env.DEV && <section className="demo-accounts" aria-labelledby="demo-title">
            <h2 id="demo-title">Demo accounts</h2>
            <p>Choose a role to fill in the form, then select Sign in.</p>
            {demoAccounts.map(({ role, email, password }) => <div className="demo-account" key={email}>
              <h3>{role}</h3>
              <button type="button" className="text-button" disabled={isSubmitting} aria-label={`Use ${role.toLowerCase()} account`}
                onClick={() => { reset({ email, password }); setError('') }}>Use account</button>
              <dl><dt>Email</dt><dd>{email}</dd><dt>Password</dt><dd>{password}</dd></dl>
            </div>)}
          </section>}
        </>}
      </div>
    </section>
  </main></div>
}

export default function App() {
  return <BrowserRouter><Routes>
    {['/', '/login', '/reception'].map(path => <Route key={path} path={path} element={<StaffAccess />} />)}
    <Route path="/status" element={<ConnectionStatus />} />
    <Route path="/book" element={<PublicBooking />} />
    <Route path="*" element={<main><h1>Page not found</h1><Link to="/">Back to Town Hotel Kenitra</Link></main>} />
  </Routes></BrowserRouter>
}
