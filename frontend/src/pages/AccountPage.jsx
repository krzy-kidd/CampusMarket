import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useOutletContext } from 'react-router-dom'
import { Badge, Button, Card, FormField, TextInput } from '../components/ui.jsx'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'
import { clearCurrentUserCache } from '../lib/session.js'
import CorFileViewer from '../components/CorFileViewer.jsx'
import ProfilePhotoButton from '../components/ProfilePhotoButton.jsx'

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

  async function loadAccount({ refreshVerification = true } = {}) {
    try {
      const data = await fetchAccountData(sessionUser, { refreshVerification })
      setAccount(current => current || data.account)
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
      await loadAccount()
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
      await loadAccount()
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
        <div className="verification-account-actions">
          <Button type="button" variant="secondary" onClick={logout} disabled={busy}>Sign out</Button>
        </div>
      </section>
    </main>
  )
}
