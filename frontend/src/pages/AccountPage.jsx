import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useOutletContext } from 'react-router-dom'
import { Badge, Button, Card, FormField, Modal, SelectInput, TextInput } from '../components/ui.jsx'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'
import { cacheCurrentUser, clearCurrentUserCache } from '../lib/session.js'
import ActiveSessions from '../components/ActiveSessions.jsx'
import NotificationPreferences from '../components/NotificationPreferences.jsx'
import CorFileViewer from '../components/CorFileViewer.jsx'
import ProfilePhotoButton from '../components/ProfilePhotoButton.jsx'
import useSession from '../components/useSession.js'

const VERIFICATION_STATUSES = {
  not_configured: {
    label: 'Academic year not configured',
    variant: 'info',
    message: 'A current academic year has not been configured yet. COR submission will be available when it is set up.',
  },
  not_submitted: {
    label: 'Not submitted',
    variant: 'neutral',
    message: 'Submit your Certificate of Registration for the current academic year to begin verification.',
  },
  pending: {
    label: 'Under review',
    variant: 'warning',
    message: 'Your COR is awaiting review. You can check back here for the latest status.',
  },
  approved: {
    label: 'Verified',
    variant: 'success',
    message: 'Your COR is approved for the current academic year.',
  },
  rejected: {
    label: 'Action required',
    variant: 'danger',
    message: 'Your COR was not approved. Review the admin feedback below and submit a new copy.',
  },
}

const STUDENT_LEVEL_LABELS = {
  undergraduate: 'Undergraduate',
  graduate: 'Graduate',
  post_baccalaureate: 'Post-baccalaureate',
}

async function fetchAccountData(account, { refreshVerification = false } = {}) {
  if (account.admin_role) return { account, verification: null }

  const { data: verification } = await api.get(
    '/api/auth/verification/status',
    refreshVerification ? { cache: false } : undefined,
  )
  return { account, verification }
}

export function AccountPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { user: sessionUser = null } = useOutletContext() || {}
  const { refreshSession } = useSession()
  const [account, setAccount] = useState(sessionUser)
  const cachedVerification = getCachedGet('/api/auth/verification/status')
  const [verification, setVerification] = useState(() => cachedVerification?.data || null)
  const [error, setError] = useState('')
  const [message, setMessage] = useState(location.state?.notice || '')
  const [busy, setBusy] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const [selectedCorName, setSelectedCorName] = useState('')
  const [selectedPhotoName, setSelectedPhotoName] = useState('')
  const [loading, setLoading] = useState(!sessionUser?.admin_role && !cachedVerification)
  const [retryKey, setRetryKey] = useState(0)
  const [passwordForm, setPasswordForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [passwordFeedback, setPasswordFeedback] = useState({ error: '', message: '' })
  const [passwordBusy, setPasswordBusy] = useState(false)
  const [logoutOpen, setLogoutOpen] = useState(false)
  const [detailsForm, setDetailsForm] = useState(() => ({
    first_name: sessionUser?.first_name || '',
    last_name: sessionUser?.last_name || '',
    year_level: sessionUser?.year_level || '',
    section: sessionUser?.section || '',
  }))
  const [detailsFeedback, setDetailsFeedback] = useState({ error: '', message: '' })
  const [detailsBusy, setDetailsBusy] = useState(false)

  async function loadAccount({ refreshVerification = true } = {}) {
    try {
      const data = await fetchAccountData(sessionUser, { refreshVerification })
      setAccount(data.account)
      setVerification(data.verification)
      setLoading(false)
      setError('')
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        navigate('/login', { replace: true })
      } else {
        setError(getErrorMessage(requestError))
        setLoading(false)
      }
    }
  }

  useEffect(() => {
    let active = true
    fetchAccountData(sessionUser)
      .then((data) => {
        if (active) {
          setAccount(data.account)
          setVerification(data.verification)
          setLoading(false)
          setError('')
        }
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) {
          navigate('/login', { replace: true })
        } else {
          setError(getErrorMessage(requestError))
          setLoading(false)
        }
      })
    return () => { active = false }
  }, [navigate, retryKey, sessionUser])

  async function sendVerificationCode() {
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/email/verification-code')
      setMessage(data.message)
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function submitCor(event) {
    event.preventDefault()
    const form = event.currentTarget
    const file = form.elements.cor.files[0]
    if (!file) return

    setBusy(true)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      const body = new FormData()
      body.append('cor', file)
      const { data } = await api.post('/api/auth/verification/cor', body)
      setMessage(data.message)
      form.reset()
      setSelectedCorName('')
      await Promise.all([loadAccount(), refreshSession({ force: true }).catch(() => {})])
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function submitProfilePhoto(event) {
    event.preventDefault()
    const form = event.currentTarget
    const file = form.elements.photo.files[0]
    if (!file) return

    setBusy(true)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      const body = new FormData()
      body.append('photo', file)
      const { data } = await api.post('/api/auth/profile/photo', body)
      setAccount(current => current ? { ...current, profile_photo_url: data.profile_photo_url } : current)
      setMessage(data.message)
      form.reset()
      setSelectedPhotoName('')
      await Promise.all([loadAccount(), refreshSession({ force: true }).catch(() => {})])
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function removeProfilePhoto() {
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.delete('/api/auth/profile/photo')
      setAccount((current) => current ? { ...current, profile_photo_url: data.profile_photo_url } : current)
      setMessage(data.message)
      refreshSession({ force: true }).catch(() => {})
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function refreshVerification() {
    setRefreshing(true)
    await loadAccount()
    setRefreshing(false)
  }

  function updatePasswordForm(event) {
    setPasswordForm((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  function updateDetailsForm(event) {
    setDetailsForm((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  async function saveDetails(event) {
    event.preventDefault()
    setDetailsBusy(true)
    setDetailsFeedback({ error: '', message: '' })
    try {
      await ensureCsrfCookie()
      const { data } = await api.patch('/api/auth/profile', detailsForm)
      setAccount((current) => (current ? { ...current, ...data.user } : data.user))
      cacheCurrentUser(data.user)
      setDetailsFeedback({ error: '', message: data.message })
    } catch (requestError) {
      setDetailsFeedback({ error: getErrorMessage(requestError), message: '' })
    } finally {
      setDetailsBusy(false)
    }
  }

  async function submitPasswordChange(event) {
    event.preventDefault()
    setPasswordFeedback({ error: '', message: '' })

    if (passwordForm.password !== passwordForm.password_confirmation) {
      setPasswordFeedback({ error: 'The password confirmation does not match.', message: '' })
      return
    }

    setPasswordBusy(true)
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/password', passwordForm)
      setPasswordForm({ current_password: '', password: '', password_confirmation: '' })
      setPasswordFeedback({ error: '', message: data.message })
    } catch (requestError) {
      setPasswordFeedback({ error: getErrorMessage(requestError), message: '' })
    } finally {
      setPasswordBusy(false)
    }
  }

  async function logout() {
    setBusy(true)
    try {
      await ensureCsrfCookie()
      await api.post('/api/auth/logout')
      clearCurrentUserCache()
      navigate('/login', { replace: true })
    } catch (requestError) {
      setError(getErrorMessage(requestError))
      setBusy(false)
      setLogoutOpen(false)
    }
  }

  if (loading) {
    return <main className="page-shell"><section className="status-card"><p role="status">Loading your account…</p></section></main>
  }

  if (!account) {
    return (
      <main className="page-shell">
        <section className="status-card">
          <p className="form-error" role="alert">{error || 'Your account details are unavailable.'}</p>
          <div className="status-actions">
            <Button
              variant="secondary"
              onClick={() => {
                setError('')
                setLoading(true)
                setRetryKey((key) => key + 1)
              }}
            >
              Try again
            </Button>
          </div>
        </section>
      </main>
    )
  }

  const canSubmit = account.email_verified
    && ['not_submitted', 'rejected'].includes(verification?.status)
  const currentStatus = VERIFICATION_STATUSES[verification?.status]
    || { label: 'Status unavailable', variant: 'neutral', message: 'Verification status is unavailable. Please try refreshing.' }

  return (
    <main className="page-shell verification-page">
      <section className="status-card verification-account-card">
        <p className="eyebrow">{account.admin_role ? 'Administrator account' : 'Student account'}</p>
        <h1>Welcome, {account.first_name}</h1>
        <p className="status-detail verification-account-email">{account.email}</p>
        <section className="profile-photo-settings" aria-labelledby="profile-photo-heading">
          <ProfilePhotoButton
            src={account.profile_photo_url}
            name={`${account.first_name} ${account.last_name}`}
            fallback={`${account.first_name?.charAt(0) || '?'}${account.last_name?.charAt(0) || ''}`}
            className="profile-photo-preview"
          />
          <div className="profile-photo-content">
            <h2 id="profile-photo-heading">Profile photo</h2>
            <p>Other students can see this photo on your seller profile, listings, and conversations.</p>
            <form className="profile-photo-form" onSubmit={submitProfilePhoto}>
              <label htmlFor="profile-photo-upload">Choose a JPG, PNG, or WebP image (up to 2 MB).</label>
              <input
                id="profile-photo-upload"
                name="photo"
                type="file"
                accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                onChange={(event) => setSelectedPhotoName(event.target.files[0]?.name || '')}
                required
              />
              {selectedPhotoName && <small>Selected: {selectedPhotoName}</small>}
              <div className="status-actions">
                <Button type="submit" disabled={busy || !selectedPhotoName}>
                  {busy ? 'Saving photo…' : account.profile_photo_url ? 'Change photo' : 'Upload photo'}
                </Button>
                {account.profile_photo_url && (
                  <Button type="button" variant="secondary" onClick={removeProfilePhoto} disabled={busy}>
                    Remove photo
                  </Button>
                )}
              </div>
            </form>
          </div>
        </section>
        {!account.admin_role && (
          <Card as="section" className="verification-panel account-details-panel" aria-labelledby="student-details-heading">
            <div className="verification-panel-heading">
              <div>
                <p className="eyebrow">Account details</p>
                <h2 id="student-details-heading">Student details</h2>
              </div>
            </div>
            <dl className="account-details-grid">
              <div>
                <dt>Name</dt>
                <dd>{account.first_name} {account.last_name}</dd>
              </div>
              <div>
                <dt>WMSU email</dt>
                <dd>{account.email}</dd>
              </div>
              <div>
                <dt>Student level</dt>
                <dd>{STUDENT_LEVEL_LABELS[account.student_level] || 'Not recorded'}</dd>
              </div>
              <div>
                <dt>College</dt>
                <dd>{account.college || 'Not recorded'}</dd>
              </div>
              <div>
                <dt>Program and major</dt>
                <dd>{account.course || 'Not recorded'}</dd>
              </div>
              <div>
                <dt>Year level</dt>
                <dd>{account.year_level || (account.student_level === 'undergraduate' ? 'Not recorded' : 'Not applicable')}</dd>
              </div>
              <div>
                <dt>Section</dt>
                <dd>{account.section || 'Not provided'}</dd>
              </div>
            </dl>
            <form className="account-form" onSubmit={saveDetails}>
              <div className="form-grid">
                <FormField label="First name">
                  <TextInput name="first_name" value={detailsForm.first_name} onChange={updateDetailsForm} required maxLength="100" autoComplete="given-name" />
                </FormField>
                <FormField label="Last name">
                  <TextInput name="last_name" value={detailsForm.last_name} onChange={updateDetailsForm} required maxLength="100" autoComplete="family-name" />
                </FormField>
              </div>
              <div className="form-grid">
                <FormField label="Year level">
                  <SelectInput name="year_level" value={detailsForm.year_level} onChange={updateDetailsForm}>
                    <option value="">Not applicable</option>
                    {['First year', 'Second year', 'Third year', 'Fourth year', 'Fifth year'].map((year) => (
                      <option key={year} value={year}>{year}</option>
                    ))}
                  </SelectInput>
                </FormField>
                <FormField label="Section">
                  <TextInput name="section" value={detailsForm.section} onChange={updateDetailsForm} maxLength="50" />
                </FormField>
              </div>
              {detailsFeedback.error && <p className="form-error" role="alert">{detailsFeedback.error}</p>}
              {detailsFeedback.message && <p className="form-message" role="status">{detailsFeedback.message}</p>}
              <Button type="submit" disabled={detailsBusy}>
                {detailsBusy ? 'Saving…' : 'Save details'}
              </Button>
            </form>
            <p>College, program, student level, and WMSU email changes are handled by an administrator.</p>
          </Card>
        )}
        <div className="status-actions">
          {!account.admin_role && (
            <Link className="primary-link" to="/dashboard">Open student dashboard</Link>
          )}
          {account.admin_role && (
            <Link className="primary-link" to="/admin">Admin dashboard</Link>
          )}
        </div>
        {error && <p className="form-error" role="alert">{error}</p>}
        {message && <p className="form-message" role="status">{message}</p>}
        {!account.admin_role && <Card className="verification-panel email-verification-panel">
          <div className="verification-panel-heading">
            <div>
              <p className="eyebrow">Step 1</p>
              <h2>WMSU email verification</h2>
            </div>
            <Badge variant={account.email_verified ? 'success' : 'warning'}>
              {account.email_verified ? 'Verified' : 'Not verified'}
            </Badge>
          </div>
          <p>
            {account.email_verified
              ? 'Your email is verified. You can submit a COR for the current academic year.'
              : 'Verify your WMSU email before submitting your Certificate of Registration.'}
          </p>
          {!account.email_verified && (
            <div className="status-actions">
              <Button type="button" onClick={sendVerificationCode} disabled={busy}>
                {busy ? 'Please wait…' : 'Resend verification code'}
              </Button>
            </div>
          )}
        </Card>}
        {!account.admin_role && <Card className="verification-panel cor-verification-panel">
          <div className="verification-panel-heading">
            <div>
              <p className="eyebrow">Step 2 · {verification?.academic_year || 'Current academic year'}</p>
              <h2>Certificate of Registration</h2>
            </div>
            <Badge variant={currentStatus.variant}>{currentStatus.label}</Badge>
          </div>
          <p>{currentStatus.message}</p>
          {verification?.academic_year && (
            <p className="verification-year-label">Verification for academic year {verification.academic_year}</p>
          )}
          {canSubmit && (
            <form className="account-form verification-upload-form" onSubmit={submitCor}>
              <FormField
                label="Upload your COR"
                hint="Accepted formats: PDF, JPG, or PNG. Maximum file size: 10 MB."
              >
                <TextInput
                  name="cor"
                  type="file"
                  accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                  onChange={(event) => setSelectedCorName(event.target.files[0]?.name || '')}
                  required
                />
              </FormField>
              {selectedCorName && (
                <p className="verification-selected-file">Selected file: {selectedCorName}</p>
              )}
              <Button type="submit" disabled={busy}>
                {busy ? 'Submitting COR…' : verification?.status === 'rejected' ? 'Resubmit COR' : 'Submit COR for review'}
              </Button>
            </form>
          )}
          <div className="verification-status-actions">
            <Button type="button" variant="secondary" onClick={refreshVerification} disabled={refreshing || busy}>
              {refreshing ? 'Refreshing…' : 'Refresh status'}
            </Button>
          </div>
          {verification?.attempts?.length > 0 && (
            <ol className="verification-attempt-list">
              {verification.attempts.map((attempt) => (
                <li key={attempt.id}>
                  <div className="verification-attempt-heading">
                    <strong>Submission {attempt.attempt_number}</strong>
                    <Badge variant={VERIFICATION_STATUSES[attempt.submission_status]?.variant || 'neutral'}>
                      {VERIFICATION_STATUSES[attempt.submission_status]?.label || attempt.submission_status}
                    </Badge>
                  </div>
                  {attempt.reviewed_at && (
                    <p className="verification-attempt-date">
                      Reviewed {new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium' }).format(new Date(attempt.reviewed_at))}
                    </p>
                  )}
                  {attempt.admin_notes && (
                    <div className="verification-feedback">
                      <strong>Admin feedback</strong>
                      <p>{attempt.admin_notes}</p>
                    </div>
                  )}
                  <CorFileViewer attemptId={attempt.id} />
                </li>
              ))}
            </ol>
          )}
        </Card>}
        <Card className="verification-panel">
          <div className="verification-panel-heading">
            <div>
              <p className="eyebrow">Account security</p>
              <h2>Password</h2>
            </div>
          </div>
          <p>Use at least 8 characters with at least one letter and one number. Changing your password signs out your other devices.</p>
          <form className="account-form" onSubmit={submitPasswordChange}>
            <FormField label="Current password">
              <TextInput
                name="current_password"
                type="password"
                autoComplete="current-password"
                value={passwordForm.current_password}
                onChange={updatePasswordForm}
                required
              />
            </FormField>
            <FormField label="New password" hint="At least 8 characters with a letter and a number.">
              <TextInput
                name="password"
                type="password"
                autoComplete="new-password"
                minLength="8"
                maxLength="255"
                value={passwordForm.password}
                onChange={updatePasswordForm}
                required
              />
            </FormField>
            <FormField label="Confirm new password">
              <TextInput
                name="password_confirmation"
                type="password"
                autoComplete="new-password"
                value={passwordForm.password_confirmation}
                onChange={updatePasswordForm}
                required
              />
            </FormField>
            {passwordFeedback.error && <p className="form-error" role="alert">{passwordFeedback.error}</p>}
            {passwordFeedback.message && <p className="form-message" role="status">{passwordFeedback.message}</p>}
            <Button type="submit" disabled={passwordBusy}>
              {passwordBusy ? 'Changing password…' : 'Change password'}
            </Button>
          </form>
        </Card>
        <ActiveSessions />
        <NotificationPreferences />
        <div className="verification-account-actions">
          <Button type="button" variant="secondary" onClick={() => setLogoutOpen(true)} disabled={busy}>Sign out</Button>
        </div>
        <Modal
          open={logoutOpen}
          onClose={() => {
            if (!busy) setLogoutOpen(false)
          }}
          title="Sign out of RECREO?"
          actions={(
            <>
              <Button variant="secondary" onClick={() => setLogoutOpen(false)} disabled={busy}>Cancel</Button>
              <Button onClick={logout} disabled={busy}>
                {busy ? 'Signing out…' : 'Sign out'}
              </Button>
            </>
          )}
        >
          <p>Are you sure you want to sign out? You will need to sign in again to message sellers, manage listings, or view your transactions.</p>
        </Modal>
      </section>
    </main>
  )
}
