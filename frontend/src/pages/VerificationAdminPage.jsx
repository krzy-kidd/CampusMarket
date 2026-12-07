import { useEffect, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import api from '../lib/api.js'
import { getErrorMessage } from '../lib/http.js'
import CorFileViewer from '../components/CorFileViewer.jsx'
import ProfilePhotoButton from '../components/ProfilePhotoButton.jsx'
import { Button, FormField, Modal, TextArea } from '../components/ui.jsx'

async function fetchWorkspace(section, page = 1) {
  const requests = [api.get('/api/auth/admin/dashboard')]
  if (section === 'reviews') {
    requests.push(api.get('/api/auth/admin/verifications', { params: { page } }))
  }
  const [dashboardResponse, verificationsResponse] = await Promise.all(requests)
  const pageData = verificationsResponse?.data

  return {
    dashboard: dashboardResponse.data,
    verifications: pageData?.data || [],
    nextPage: pageData?.current_page < pageData?.last_page ? pageData.current_page + 1 : null,
  }
}

function formatDateTime(value) {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'UTC',
  }).format(date)
}

function ReviewQueue({ records, busy, onApprove, onReject }) {
  return (
    <section className="admin-panel admin-review-queue">
      <div className="admin-panel-heading">
        <div>
          <h3>Pending COR submissions</h3>
          <p>Review each student’s current Certificate of Registration.</p>
        </div>
      </div>
      {!records.length && <p className="admin-empty">There are no pending submissions.</p>}
      <div className="admin-record-list">
        {records.map((item) => (
          <article className="admin-record" key={item.id}>
            <div className="admin-student-identity">
              <ProfilePhotoButton
                src={item.user?.profile_photo_url}
                name={`${item.user?.first_name || ''} ${item.user?.last_name || ''}`}
                fallback={item.user?.first_name?.charAt(0) || '?'}
                className="admin-student-avatar"
              />
              <div>
                <h3>{item.user?.first_name} {item.user?.last_name}</h3>
                <p>{item.user?.email}</p>
              </div>
            </div>
            <p>{item.academic_year?.academic_year} · Submitted {formatDateTime(item.current_attempt?.created_at)}</p>
            {item.current_attempt_id && (
              <CorFileViewer attemptId={item.current_attempt_id} label="View private COR" />
            )}
            <div className="admin-actions">
              <button type="button" disabled={busy} onClick={() => onApprove(item)}>Approve</button>
              <button type="button" className="danger-button" disabled={busy} onClick={() => onReject(item)}>Reject</button>
            </div>
          </article>
        ))}
      </div>
    </section>
  )
}

export default function VerificationAdminPage() {
  const { user } = useOutletContext() || {}
  const [section, setSection] = useState('overview')
  const [dashboard, setDashboard] = useState(null)
  const [records, setRecords] = useState([])
  const [nextPage, setNextPage] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadingMore, setLoadingMore] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [rejectionTarget, setRejectionTarget] = useState(null)
  const [rejectionNotes, setRejectionNotes] = useState('')
  const [rejectionError, setRejectionError] = useState('')

  function openSection(nextSection) {
    if (nextSection === section) return
    setLoading(true)
    setError('')
    setSection(nextSection)
  }

  useEffect(() => {
    let active = true
    fetchWorkspace(section)
      .then((data) => {
        if (!active) return
        setDashboard(data.dashboard)
        setRecords(data.verifications)
        setNextPage(data.nextPage)
      })
      .catch((requestError) => {
        if (active) setError(getErrorMessage(requestError))
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => { active = false }
  }, [section])

  async function refresh() {
    const data = await fetchWorkspace(section)
    setDashboard(data.dashboard)
    setRecords(data.verifications)
    setNextPage(data.nextPage)
  }

  async function review(item, decision, adminNotes = '') {
    setBusy(true)
    setError('')
    setMessage('')
    if (decision === 'rejected') setRejectionError('')
    try {
      await api.post(
        `/api/auth/admin/verifications/${item.id}/attempts/${item.current_attempt_id}/review`,
        { decision, admin_notes: adminNotes },
      )
    } catch (requestError) {
      const messageText = getErrorMessage(requestError)
      if (decision === 'rejected') setRejectionError(messageText)
      else setError(messageText)
      setBusy(false)
      return false
    }

    setMessage(decision === 'approved' ? 'COR submission approved.' : 'COR submission rejected.')
    try {
      await refresh()
    } catch (requestError) {
      setError(`The review was saved, but the workspace could not refresh: ${getErrorMessage(requestError)}`)
    } finally {
      setBusy(false)
    }

    return true
  }

  async function submitRejection(event) {
    event.preventDefault()
    if (!rejectionTarget || !rejectionNotes.trim() || busy) return

    const submitted = await review(rejectionTarget, 'rejected', rejectionNotes.trim())
    if (submitted) {
      setRejectionTarget(null)
      setRejectionNotes('')
      setRejectionError('')
    }
  }

  async function loadMore() {
    if (!nextPage || loadingMore || busy) return
    setLoadingMore(true)
    setError('')
    try {
      const response = await api.get('/api/auth/admin/verifications', { params: { page: nextPage } })
      const pageData = response.data
      setRecords((current) => [...current, ...(pageData.data || [])])
      setNextPage(pageData.current_page < pageData.last_page ? pageData.current_page + 1 : null)
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setLoadingMore(false)
    }
  }

  if (loading && !dashboard) {
    return <main className="page-shell"><section className="status-card"><p role="status">Loading Verification Admin workspace…</p></section></main>
  }

  if (!dashboard) {
    return (
      <main className="page-shell">
        <section className="status-card">
          <h1>Verification workspace unavailable</h1>
          <p className="form-error" role="alert">{error || 'We could not load the verification workspace.'}</p>
          <Link className="text-link" to="/account">Back to account</Link>
        </section>
      </main>
    )
  }

  const metrics = [
    { label: 'Pending COR reviews', value: dashboard.pending_verifications, tone: 'green' },
    { label: 'Reviews by you', value: dashboard.reviews_by_admin, tone: 'blue' },
    { label: 'Approved by you', value: dashboard.approvals_by_admin, tone: 'violet' },
    { label: 'Rejected by you', value: dashboard.rejections_by_admin, tone: 'amber' },
  ]

  return (
    <main className="admin-shell verification-admin-shell">
      <div className="admin-layout">
        <aside className="admin-sidebar">
          <div className="admin-brand">
            <span className="admin-brand-mark" aria-hidden="true">C</span>
            <span><strong>RECREO</strong><small>VERIFICATION TEAM</small></span>
          </div>
          <p className="admin-nav-label">STAFF WORKSPACE</p>
          <nav className="admin-nav" aria-label="Verification Admin sections">
            {[
              ['overview', 'Overview'],
              ['reviews', 'COR reviews'],
            ].map(([key, label]) => (
              <button
                key={key}
                type="button"
                className={section === key ? 'is-selected' : ''}
                aria-current={section === key ? 'page' : undefined}
                disabled={busy || loadingMore}
                onClick={() => openSection(key)}
              >
                <span className="admin-nav-indicator" aria-hidden="true" />
                <span>{label}</span>
                {key === 'reviews' && dashboard.pending_verifications > 0 && (
                  <span className="admin-nav-count">{dashboard.pending_verifications}</span>
                )}
              </button>
            ))}
          </nav>
          <div className="admin-sidebar-footer">
            <div className="admin-profile">
              <ProfilePhotoButton
                src={user?.profile_photo_url}
                name={`${user?.first_name || ''} ${user?.last_name || ''}`}
                fallback={user?.first_name?.charAt(0) || 'A'}
                className="admin-avatar"
              />
              <span><strong>{user?.first_name} {user?.last_name}</strong><small>Verification Admin</small></span>
            </div>
            <Link to="/account">Account</Link>
          </div>
        </aside>
        <div className="admin-main">
          <section className="admin-heading">
            <div>
              <p className="eyebrow">VERIFICATION ADMIN</p>
              <h1>{section === 'overview' ? 'Review workspace' : 'COR reviews'}</h1>
              <p>Review student registration documents for {dashboard.current_academic_year || 'the current academic year'}.</p>
            </div>
            <span className="admin-account-email">{user?.email}</span>
          </section>
          {error && <p className="form-error admin-notice" role="alert">{error}</p>}
          {message && <p className="form-message admin-notice" role="status">{message}</p>}
          <section className="admin-content" aria-live="polite">
            {section === 'overview' ? (
              <>
                <div className="admin-overview-heading">
                  <div>
                    <h2>Your review activity</h2>
                    <p>Work through pending student COR submissions.</p>
                  </div>
                  <span className="admin-year-badge">{dashboard.current_academic_year || 'No current academic year'}</span>
                </div>
                <div className="admin-metrics">
                  {metrics.map(({ label, value, tone }) => (
                    <article className={`admin-metric admin-metric-${tone} admin-metric-static`} key={label}>
                      <span>{label}</span>
                      <strong>{value ?? 0}</strong>
                      <small>All time</small>
                    </article>
                  ))}
                </div>
                <section className="admin-panel admin-staff-next-step">
                  <div className="admin-panel-heading">
                    <div>
                      <h3>Ready to review?</h3>
                      <p>{dashboard.pending_verifications
                        ? `${dashboard.pending_verifications} submission${dashboard.pending_verifications === 1 ? '' : 's'} waiting for review.`
                        : 'There are no pending submissions right now.'}</p>
                    </div>
                    <Button onClick={() => openSection('reviews')}>Open COR review queue</Button>
                  </div>
                </section>
              </>
            ) : (
              <>
                {loading
                  ? <p role="status">Loading pending submissions…</p>
                  : <ReviewQueue records={records} busy={busy} onApprove={(item) => review(item, 'approved')} onReject={(item) => {
                    setRejectionTarget(item)
                    setRejectionNotes('')
                    setRejectionError('')
                  }} />}
                {nextPage && (
                  <div className="admin-pagination">
                    <span>{records.length} submissions loaded</span>
                    <button type="button" disabled={loadingMore || busy} onClick={loadMore}>
                      {loadingMore ? 'Loading…' : 'Load more'}
                    </button>
                  </div>
                )}
              </>
            )}
          </section>
        </div>
      </div>
      <Modal
        open={Boolean(rejectionTarget)}
        onClose={() => {
          if (!busy) {
            setRejectionTarget(null)
            setRejectionNotes('')
            setRejectionError('')
          }
        }}
        title="Reject COR submission"
        actions={(
          <>
            <Button variant="secondary" onClick={() => setRejectionTarget(null)} disabled={busy}>Cancel</Button>
            <Button type="submit" form="verification-admin-rejection-form" variant="danger" disabled={busy || !rejectionNotes.trim()}>
              {busy ? 'Submitting…' : 'Reject submission'}
            </Button>
          </>
        )}
      >
        <form id="verification-admin-rejection-form" className="admin-form" onSubmit={submitRejection}>
          <p>
            Rejection reason for <strong>{rejectionTarget?.user?.first_name} {rejectionTarget?.user?.last_name}</strong>.
          </p>
          {rejectionError && <p className="form-error" role="alert">{rejectionError}</p>}
          <FormField label="Reason for rejection" hint="This note will be sent to the student.">
            <TextArea
              value={rejectionNotes}
              onChange={(event) => setRejectionNotes(event.target.value)}
              maxLength={2000}
              rows={5}
              required
              autoFocus
              placeholder="Explain what needs to be corrected or resubmitted."
            />
          </FormField>
        </form>
      </Modal>
    </main>
  )
}
