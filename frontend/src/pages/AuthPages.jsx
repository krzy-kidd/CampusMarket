import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Button, Card, FormField, SelectInput, TextInput } from '../components/ui.jsx'
import BlurText from '../components/reactbits/BlurText/BlurText.jsx'
import CursorGrid from '../components/reactbits/CursorGrid/CursorGrid.jsx'
import campusPhoto from '../assets/images/images (1).jpg'
import api from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'
import { cacheCurrentUser, clearCurrentUserCache, getCurrentUser } from '../lib/session.js'
import { safeInternalRoute } from '../lib/navigation.js'

const STUDENT_LEVELS = [
  { value: 'undergraduate', label: 'Undergraduate' },
  { value: 'graduate', label: 'Graduate' },
  { value: 'post_baccalaureate', label: 'Post-baccalaureate' },
]

function yearLevelsForTrack(track) {
  const count = {
    '2-Year Track': 2,
    '4-Year Track': 4,
    '5-Year Track': 5,
  }[track] || 0
  return ['First', 'Second', 'Third', 'Fourth', 'Fifth']
    .slice(0, count)
    .map((year) => `${year} year`)
}



function PasswordInput({
  id,
  label,
  name,
  value,
  onChange,
  autoComplete,
  visible,
  onToggle,
  ...inputProps
}) {
  return (
    <div className="auth-field">
      <label className="ui-field-label" htmlFor={id}>{label}</label>
      <div className="auth-password-control">
        <TextInput
          {...inputProps}
          id={id}
          name={name}
          type={visible ? 'text' : 'password'}
          autoComplete={autoComplete}
          value={value}
          onChange={onChange}
        />
        <button
          className="auth-password-toggle"
          type="button"
          aria-label={visible ? 'Hide password' : 'Show password'}
          aria-controls={id}
          aria-pressed={visible}
          onClick={onToggle}
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            {visible
              ? <path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.2A10.7 10.7 0 0112 5c5.1 0 8.7 4.1 10 7a11.8 11.8 0 01-3 4.1M6.2 6.2A12.4 12.4 0 002 12c1.3 2.9 4.9 7 10 7 1.2 0 2.4-.2 3.4-.6" />
              : <><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" /><circle cx="12" cy="12" r="3" /></>}
          </svg>
        </button>
      </div>
    </div>
  )
}

function AuthLayout({ children }) {
  return (
    <main className="auth-page">
      <aside className="auth-promo">
        <div className="auth-promo-brand" aria-label="RECREO">
          <BrandLogo className="auth-promo-brand-logo" alt="" aria-hidden="true" />
          <span>RECREO</span>
        </div>
        <div className="auth-promo-copy">
          <p>WMSU STUDENT MARKETPLACE</p>
          <h2><BlurText text="Your campus." /><br /><BlurText text="Your community." stepDelay={70} /></h2>
          <span>Find useful things, pass them on, and connect with fellow WMSU students.</span>
        </div>
        <div className="auth-promo-note">
          <span aria-hidden="true">✓</span>
          <span>Student email and annual COR verification help keep the community focused on WMSU.</span>
        </div>
        <img className="auth-promo-background" src={campusPhoto} alt="" aria-hidden="true" />
        <CursorGrid
          className="auth-promo-grid"
          cellSize={56}
          color="#ffffff"
          highlight="area"
          gridStyle="lines"
          radius={150}
          holdTime={500}
          fadeDuration={900}
          fillOpacity={0.16}
          gridOpacity={0.1}
          spotlight={0.4}
          clickPulse
        />
      </aside>
      <div className="auth-form-panel">{children}</div>
    </main>
  )
}

export function AuthPage({ mode }) {
  const navigate = useNavigate()
  const location = useLocation()
  const isRegister = mode === 'register'
  const [visiblePasswords, setVisiblePasswords] = useState(false)
  const [catalog, setCatalog] = useState(null)
  const [catalogError, setCatalogError] = useState('')
  const [form, setForm] = useState({
    first_name: '',
    last_name: '',
    college: '',
    student_level: '',
    course: '',
    year_level: '',
    section: '',
    email: '',
    password: '',
    password_confirmation: '',
  })
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [remember, setRemember] = useState(false)

  useEffect(() => {
    if (!isRegister) return undefined

    let active = true
    api.get('/api/academic-catalog')
      .then(({ data }) => {
        if (active) setCatalog(data)
      })
      .catch(() => {
        if (active) setCatalogError('The WMSU program catalog could not be loaded. Refresh the page to try again.')
      })

    return () => {
      active = false
    }
  }, [isRegister])

  const levelColleges = (catalog?.colleges || []).filter((college) =>
    college.programs.some((program) => program.status === 'active' && program.degree_level === form.student_level),
  )
  const selectedCollege = levelColleges.find((college) => college.college_name === form.college)
  const courseOptions = (selectedCollege?.programs || []).flatMap((program) => {
    if (program.status !== 'active' || program.degree_level !== form.student_level) return []
    const majors = program.majors.length ? program.majors : [null]
    return majors.map((major) => ({
      value: major ? `${program.program_name} — ${major}` : program.program_name,
      durationTrack: program.duration_track,
    }))
  })
  const selectedCourse = courseOptions.find((option) => option.value === form.course)
  const yearLevels = yearLevelsForTrack(selectedCourse?.durationTrack)

  function update(event) {
    const { name, value } = event.target
    const updatedForm = { ...form, [name]: value }

    if (name === 'student_level') {
      updatedForm.college = ''
      updatedForm.course = ''
      updatedForm.year_level = ''
    }

    if (name === 'college') {
      updatedForm.course = ''
      updatedForm.year_level = ''
    }

    if (name === 'course') updatedForm.year_level = ''

    setForm(updatedForm)
  }

  function finishLogin(user, message, justRegistered = false) {
    cacheCurrentUser(user)
    const defaultDestination = user.admin_role ? '/admin' : '/marketplace'
    const destination = safeInternalRoute(location.state?.returnTo, defaultDestination)
    if (!user.email_verified) {
      navigate('/verify-email', {
        replace: true,
        state: {
          email: user.email,
          justRegistered,
          notice: justRegistered ? message : '',
          returnTo: destination === '/verify-email' ? '/marketplace' : destination,
        },
      })
      return
    }
    navigate(destination, { replace: true, state: { notice: message } })
  }

  async function submit(event) {
    event.preventDefault()
    setError('')

    if (isRegister && form.password !== form.password_confirmation) {
      setError('The password confirmation does not match.')
      return
    }

    if (isRegister && !catalog) {
      setError(catalogError || 'The WMSU program catalog is still loading. Please try again.')
      return
    }

    setBusy(true)
    try {
      await ensureCsrfCookie()
      const { data } = await api.post(
        `/api/auth/${isRegister ? 'register' : 'login'}`,
        isRegister ? form : { email: form.email, password: form.password, remember },
      )
      finishLogin(data.user, data.message, isRegister)
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout>
      <Card as="section" className="auth-card" aria-labelledby="auth-title">
        <p className="auth-eyebrow">{isRegister ? 'Join the campus community' : 'Welcome back'}</p>
        <h1 id="auth-title">{isRegister ? 'Create your account' : 'Sign in to RECREO'}</h1>
        <p className="auth-intro">
          {isRegister
            ? 'Use your WMSU student details to get started.'
            : 'Log in to continue to the WMSU student marketplace. If your email is not verified yet, we’ll guide you through it.'}
        </p>
        <form className="account-form auth-form" onSubmit={submit}>
          {isRegister && (
            <>
              <div className="form-grid">
                <FormField label="First name">
                  <TextInput name="first_name" value={form.first_name} onChange={update} required maxLength="100" autoComplete="given-name" />
                </FormField>
                <FormField label="Last name">
                  <TextInput name="last_name" value={form.last_name} onChange={update} required maxLength="100" autoComplete="family-name" />
                </FormField>
              </div>
              <FormField label="Student level">
                <SelectInput name="student_level" value={form.student_level} onChange={update} required>
                  <option value="">Select your student level</option>
                  {STUDENT_LEVELS.map((studentLevel) => (
                    <option key={studentLevel.value} value={studentLevel.value}>{studentLevel.label}</option>
                  ))}
                </SelectInput>
              </FormField>
              <FormField label="College">
                <SelectInput
                  name="college"
                  value={form.college}
                  onChange={update}
                  disabled={!form.student_level || !catalog}
                  required
                >
                  <option value="">
                    {!form.student_level
                      ? 'Select student level first'
                      : catalog ? 'Select your college' : 'Loading colleges…'}
                  </option>
                  {levelColleges.map((college) => (
                    <option key={college.college_name} value={college.college_name}>{college.college_name}</option>
                  ))}
                </SelectInput>
              </FormField>
              <FormField label="Program and major">
                <SelectInput
                  name="course"
                  value={form.course}
                  onChange={update}
                  disabled={!form.college || !courseOptions.length}
                  required
                >
                  <option value="">{form.college ? 'Select your program' : 'Select college first'}</option>
                  {courseOptions.map((option) => (
                    <option key={option.value} value={option.value}>{option.value}</option>
                  ))}
                </SelectInput>
              </FormField>
              {form.student_level === 'undergraduate' && (
                <FormField label="Year level">
                  <SelectInput name="year_level" value={form.year_level} onChange={update} required disabled={!yearLevels.length}>
                    <option value="">{form.course ? 'Select your year level' : 'Select program first'}</option>
                    {yearLevels.map((yearLevel) => (
                      <option key={yearLevel} value={yearLevel}>{yearLevel}</option>
                    ))}
                  </SelectInput>
                </FormField>
              )}
              <FormField label="Section (optional)" hint="For example BSIT-1A.">
                <TextInput name="section" value={form.section} onChange={update} maxLength="50" />
              </FormField>
            </>
          )}
          <FormField
            label="WMSU email address"
            hint={isRegister
              ? 'Use your own WMSU student email. You’ll need access to its inbox to verify your account.'
              : 'Enter the WMSU student email address you used to register.'}
          >
            <TextInput name="email" type="email" autoComplete="email" placeholder="yourwmsuacc@wmsu.edu.ph" value={form.email} onChange={update} required />
          </FormField>
          <PasswordInput
            id="account-password"
            label={isRegister ? 'Create password' : 'Password'}
            name="password"
            autoComplete={isRegister ? 'new-password' : 'current-password'}
            value={form.password}
            onChange={update}
            visible={visiblePasswords}
            onToggle={() => setVisiblePasswords((visible) => !visible)}
            required
            minLength={isRegister ? 8 : undefined}
            maxLength={isRegister ? 255 : undefined}
            pattern={isRegister ? '(?=.*[A-Za-z])(?=.*[0-9]).{8,}' : undefined}
            title={isRegister ? 'Use at least 8 characters with at least one letter and one number.' : undefined}
          />
          {isRegister && (
            <PasswordInput
              id="account-password-confirmation"
              label="Confirm password"
              name="password_confirmation"
              autoComplete="new-password"
              value={form.password_confirmation}
              onChange={update}
              visible={visiblePasswords}
              onToggle={() => setVisiblePasswords((visible) => !visible)}
              required
            />
          )}
          {!isRegister && (
            <div className="auth-form-meta">
              <label className="auth-remember">
                <input
                  type="checkbox"
                  checked={remember}
                  onChange={(event) => setRemember(event.target.checked)}
                />
                Remember me
              </label>
              <Link className="text-link" to="/forgot-password">Forgot password?</Link>
            </div>
          )}
          {catalogError && isRegister && <p className="form-error" role="alert">{catalogError}</p>}
          {error && <p className="form-error" role="alert">{error}</p>}
          <Button type="submit" disabled={busy || (isRegister && !catalog)} className="auth-submit">
            {busy ? 'Please wait…' : isRegister ? 'Create account' : 'Sign in'}
          </Button>
        </form>
        <p className="auth-form-footer">
          {isRegister ? 'Already have an account? ' : 'New to RECREO? '}
          <Link className="text-link" to={isRegister ? '/login' : '/register'}>
            {isRegister ? 'Sign in' : 'Create an account'}
          </Link>
        </p>
        {isRegister && (
          <p className="auth-verification-note">
            After registration, verify your WMSU email and submit your COR for the current academic year.
          </p>
        )}
      </Card>
    </AuthLayout>
  )
}

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function submit(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/forgot-password', { email })
      setMessage(data.message)
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout>
      <Card as="section" className="auth-card" aria-labelledby="auth-title">
        <p className="auth-eyebrow">Account recovery</p>
        <h1 id="auth-title">Reset your password</h1>
        <p className="auth-intro">Enter your WMSU email address. If an account exists, we’ll send a password reset link.</p>
        <form className="account-form auth-form" onSubmit={submit}>
          <FormField
            label="WMSU email address"
            hint="Enter the WMSU email address linked to your account."
          >
            <TextInput type="email" autoComplete="email" placeholder="yourwmsuacc@wmsu.edu.ph" value={email} onChange={(event) => setEmail(event.target.value)} required />
          </FormField>
          {error && <p className="form-error" role="alert">{error}</p>}
          {message && <p className="form-message" role="status">{message}</p>}
          <Button type="submit" disabled={busy} className="auth-submit">
            {busy ? 'Please wait…' : 'Send reset link'}
          </Button>
        </form>
        <p className="auth-form-footer"><Link className="text-link" to="/login">Back to sign in</Link></p>
      </Card>
    </AuthLayout>
  )
}

export function ResetPasswordPage() {
  const params = new URLSearchParams(window.location.search)
  const [form, setForm] = useState({
    token: params.get('token') || '',
    email: params.get('email') || '',
    password: '',
    password_confirmation: '',
  })
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [visiblePasswords, setVisiblePasswords] = useState(false)

  function update(event) {
    setForm({ ...form, [event.target.name]: event.target.value })
  }

  async function submit(event) {
    event.preventDefault()
    setError('')
    setMessage('')

    if (form.password !== form.password_confirmation) {
      setError('The password confirmation does not match.')
      return
    }

    setBusy(true)
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/reset-password', form)
      setMessage(data.message)
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout>
      <Card as="section" className="auth-card" aria-labelledby="auth-title">
        <p className="auth-eyebrow">Account recovery</p>
        <h1 id="auth-title">Choose a new password</h1>
        <p className="auth-intro">Use a new password that is at least 8 characters and contains letters and numbers.</p>
        {!form.token && (
          <p className="form-error" role="alert">
            This password reset link is missing or invalid. <Link to="/forgot-password">Request a new link</Link>.
          </p>
        )}
        <form className="account-form auth-form" onSubmit={submit}>
          <FormField
            label="WMSU email address"
            hint="Enter the WMSU email address linked to your account."
          >
            <TextInput name="email" type="email" autoComplete="email" placeholder="yourwmsuacc@wmsu.edu.ph" value={form.email} onChange={update} required />
          </FormField>
          <PasswordInput
            id="reset-password"
            label="New password"
            name="password"
            autoComplete="new-password"
            value={form.password}
            onChange={update}
            visible={visiblePasswords}
            onToggle={() => setVisiblePasswords((visible) => !visible)}
            minLength="8"
            maxLength="255"
            pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}"
            title="Use at least 8 characters with at least one letter and one number."
            required
          />
          <PasswordInput
            id="reset-password-confirmation"
            label="Confirm new password"
            name="password_confirmation"
            autoComplete="new-password"
            value={form.password_confirmation}
            onChange={update}
            visible={visiblePasswords}
            onToggle={() => setVisiblePasswords((visible) => !visible)}
            required
          />
          <input name="token" type="hidden" value={form.token} />
          {error && <p className="form-error" role="alert">{error}</p>}
          {message && <p className="form-message" role="status">{message}</p>}
          <Button type="submit" disabled={busy || !form.token} className="auth-submit">
            {busy ? 'Please wait…' : 'Reset password'}
          </Button>
        </form>
        <p className="auth-form-footer"><Link className="text-link" to="/login">Back to sign in</Link></p>
      </Card>
    </AuthLayout>
  )
}

export function VerifyEmailPage() {
  const location = useLocation()
  const [result, setResult] = useState({ status: 'checking', authRequired: false })
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [actionMessage, setActionMessage] = useState('')
  const [actionError, setActionError] = useState('')
  const returnTo = safeInternalRoute(location.state?.returnTo, '/account')

  useEffect(() => {
    let active = true

    async function loadVerificationStatus() {
      try {
        const { data } = await getCurrentUser({ refresh: true })
        if (active) {
          setResult({
            status: data.user.email_verified ? 'success' : 'pending',
            email: data.user.email,
            authRequired: false,
            message: data.user.email_verified
              ? 'Your email address is already verified. Next, complete Step 2: submit your COR for the current academic year. Your COR must be approved before you can publish an item.'
              : '',
          })
        }
      } catch (requestError) {
        if (active) {
          setResult({
            status: 'error',
            authRequired: requestError.response?.status === 401,
            email: location.state?.email,
            message: getErrorMessage(requestError),
          })
        }
      }
    }

    loadVerificationStatus()
    return () => { active = false }
  }, [location.state?.email])

  async function verifyCode(event) {
    event.preventDefault()
    setBusy(true)
    setActionMessage('')
    setActionError('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/email/verify-code', { code })
      clearCurrentUserCache()
      setCode('')
      setResult({
        status: 'success',
        message: `${data.message} Next, complete Step 2: submit your COR for the current academic year. Your COR must be approved before you can publish an item.`,
        authRequired: false,
      })
    } catch (requestError) {
      setActionError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function resendVerificationCode() {
    setBusy(true)
    setActionMessage('')
    setActionError('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/email/verification-code')
      setActionMessage(data.message)
    } catch (requestError) {
      setActionError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  const title = result.status === 'checking'
    ? 'Checking your email status…'
    : result.status === 'pending'
      ? 'Verify your WMSU email'
      : result.status === 'success'
        ? 'Email verified'
        : result.authRequired
          ? 'Sign in to verify your email'
          : 'Could not verify email'

  return (
    <main className="page-shell">
      <section className="status-card">
        <p className="eyebrow">Email verification</p>
        <h1>{title}</h1>
        {result.status === 'pending' && (
          <p className="status-detail">
            {result.email || location.state?.email
              ? <>Enter the 6-digit code sent to <strong>{result.email || location.state?.email}</strong>.</>
              : 'Enter the 6-digit code sent to your WMSU email address.'}
          </p>
        )}
        {result.status === 'error' && result.message && <p className="form-error" role="alert">{result.message}</p>}
        {result.message && result.status !== 'error' && <p className="form-message" role="status">{result.message}</p>}
        {location.state?.notice && result.status === 'pending' && <p className="form-message" role="status">{location.state.notice}</p>}
        {actionMessage && <p className="form-message" role="status">{actionMessage}</p>}
        {actionError && <p className="form-error" role="alert">{actionError}</p>}
        {result.status === 'pending' && (
          <>
            <form className="account-form verification-upload-form" onSubmit={verifyCode}>
              <FormField label="6-digit verification code" hint="The code expires after 10 minutes.">
                <TextInput
                  name="code"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  pattern="[0-9]{6}"
                  maxLength="6"
                  value={code}
                  onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
                  required
                />
              </FormField>
              <Button type="submit" disabled={busy || code.length !== 6}>
                {busy ? 'Please wait…' : 'Verify email'}
              </Button>
            </form>
            <p className="status-detail">If it hasn’t arrived, you can send another code.</p>
            <div className="status-actions">
              <Button type="button" variant="secondary" onClick={resendVerificationCode} disabled={busy}>
                {busy ? 'Please wait…' : 'Resend code'}
              </Button>
            </div>
          </>
        )}
        <div className="status-actions">
          {result.authRequired ? (
            <Button
              to="/login"
              state={{ returnTo: '/marketplace' }}
            >
              Sign in
            </Button>
          ) : result.status === 'error' ? (
            <Button to="/login" variant="secondary">Back to sign in</Button>
          ) : result.status === 'success' ? (
            <Button to="/account">Proceed to Step 2: Submit COR</Button>
          ) : (
            <Button to={returnTo}>Continue</Button>
          )}
        </div>
      </section>
    </main>
  )
}
