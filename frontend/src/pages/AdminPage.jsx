import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import api from '../lib/api.js'
import { getErrorMessage } from '../lib/http.js'
import { cacheCurrentUser, getCurrentUser } from '../lib/session.js'
import ProfilePhotoButton from '../components/ProfilePhotoButton.jsx'
import { AdminOverview } from '../components/admin/AdminOverview.jsx'
import { Button, FormField, Modal, TextArea } from '../components/ui.jsx'
import { Admins, AcademicYears, AuditLogs, CampusLocations, Categories, PlatformSettings, Students, VerificationList } from '../components/admin/AdminManagementSections.jsx'
import { formatDateTime } from '../components/admin/adminFormatting.js'

const Reports = lazy(() => import('../components/admin/Reports.jsx').then((module) => ({ default: module.Reports })))
const AdminListings = lazy(() => import('../components/admin/AdminListings.jsx').then((module) => ({ default: module.AdminListings })))
const ReviewModeration = lazy(() => import('../components/admin/ReviewModeration.jsx').then((module) => ({ default: module.ReviewModeration })))
const AdminNotices = lazy(() => import('../components/admin/AdminNotices.jsx').then((module) => ({ default: module.AdminNotices })))

const sections = [
  ['overview', 'Overview'],
  ['verifications', 'COR reviews'],
  ['reports', 'Reports'],
  ['disputes', 'Transaction disputes'],
  ['listings', 'Listing moderation'],
  ['reviews', 'Review moderation'],
  ['notices', 'Direct notices'],
  ['campus-locations', 'Campus meetup locations'],
  ['academic-years', 'Academic years'],
  ['categories', 'Categories'],
  ['students', 'Students'],
  ['admins', 'Administrators'],
  ['platform-settings', 'Platform settings'],
  ['audit-logs', 'Audit logs'],
]

const subAdminSectionKeys = new Set([
  'overview',
  'verifications',
  'reports',
  'disputes',
  'listings',
  'reviews',
  'notices',
])

function fetchDashboard() {
  return api.get('/api/auth/admin/dashboard').then(({ data }) => data)
}

async function fetchAdminData(section, search, page = 1, isSuperAdmin = false) {
  const paths = {
    verifications: 'verifications',
    'campus-locations': 'campus-locations',
    'academic-years': 'academic-years',
    categories: 'categories',
    students: 'students',
    admins: 'admins',
    listings: 'listings',
    reports: 'reports',
    disputes: 'disputes',
    reviews: 'reviews',
    'platform-settings': 'platform-settings',
    'audit-logs': 'audit-logs',
  }
  const params = {
    ...(section === 'students' && search ? { search } : {}),
    ...(page > 1 ? { page } : {}),
  }
  const [sectionResponse, subcategoryResponse] = await Promise.all([
    paths[section] ? api.get(`/api/auth/admin/${paths[section]}`, { params }) : Promise.resolve({ data: {} }),
    section === 'categories' ? api.get('/api/auth/admin/subcategories') : Promise.resolve({ data: { subcategories: [] } }),
  ])
  const { data } = sectionResponse
  const subcategories = subcategoryResponse.data.subcategories
  let pendingVerifications = []
  let recentAuditLogs = []

  if (section === 'overview') {
    const requests = [api.get('/api/auth/admin/verifications')]
    if (isSuperAdmin) requests.push(api.get('/api/auth/admin/audit-logs'))
    const [verifications, auditLogs] = await Promise.all(requests)
    pendingVerifications = verifications.data.data || []
    recentAuditLogs = auditLogs?.data.data?.slice(0, 5) || []
  }

  return {
    records: data.platform_settings
      ? [data.platform_settings]
      : data.data || data.verifications || data.academic_years || data.campus_locations || data.categories || data.admins || data.listings || [],
    subcategories,
    nextPage: Number.isInteger(data.current_page) && data.current_page < data.last_page
      ? data.current_page + 1
      : null,
    pendingVerifications,
    recentAuditLogs,
  }
}

function AdminPage() {
  const { user: accountUser } = useOutletContext() || {}
  const [user, setUser] = useState(accountUser || null)
  const [dashboard, setDashboard] = useState(null)
  const [section, setSection] = useState('overview')
  const [records, setRecords] = useState([])
  const [subcategories, setSubcategories] = useState([])
  const [pendingVerifications, setPendingVerifications] = useState([])
  const [recentAuditLogs, setRecentAuditLogs] = useState([])
  const [form, setForm] = useState({})
  const [search, setSearch] = useState('')
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [rejectionTarget, setRejectionTarget] = useState(null)
  const [rejectionNotes, setRejectionNotes] = useState('')
  const [rejectionError, setRejectionError] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [sectionLoading, setSectionLoading] = useState(true)
  const [nextPage, setNextPage] = useState(null)
  const [loadingMore, setLoadingMore] = useState(false)
  const sectionRequestId = useRef(0)
  const mutationRequestId = useRef(0)

  const isSuperAdmin = user?.admin_role === 'super_admin'
  const visibleSections = isSuperAdmin
    ? sections
    : sections.filter(([key]) => subAdminSectionKeys.has(key))

  async function load(
    targetSection = section,
    targetSearch = search,
    requestId = sectionRequestId.current,
  ) {
    if (requestId !== sectionRequestId.current) return
    setSectionLoading(true)
    setRecords([])
    setNextPage(null)
    try {
      const [data, summary] = await Promise.all([
        fetchAdminData(targetSection, targetSearch, 1, isSuperAdmin),
        fetchDashboard(),
      ])
      if (requestId !== sectionRequestId.current) return
      setDashboard(summary)
      setRecords(data.records)
      setSubcategories(data.subcategories || [])
      setNextPage(data.nextPage)
      setPendingVerifications(data.pendingVerifications)
      setRecentAuditLogs(data.recentAuditLogs)
    } finally {
      if (requestId === sectionRequestId.current) setSectionLoading(false)
    }
  }

  function navigateSection(nextSection) {
    sectionRequestId.current += 1
    setRecords([])
    setSubcategories([])
    setForm({})
    setNextPage(null)
    setSectionLoading(true)
    setLoadingMore(false)
    setBusy(false)
    setSection(nextSection)
    setMessage('')
    setError('')
  }

  useEffect(() => {
    let active = true
    const requestId = ++sectionRequestId.current
    const loadSummary = section === 'overview'
      ? fetchDashboard()
      : Promise.resolve(null)
    Promise.all([
      loadSummary,
      fetchAdminData(section, search, 1, isSuperAdmin),
    ])
      .then(([summary, data]) => {
        if (!active || requestId !== sectionRequestId.current) return
        if (summary) setDashboard(summary)
        setRecords(data.records)
        setSubcategories(data.subcategories || [])
        setNextPage(data.nextPage)
        setPendingVerifications(data.pendingVerifications)
        setRecentAuditLogs(data.recentAuditLogs)
        setLoading(false)
        setSectionLoading(false)
        setError('')
      })
      .catch((requestError) => {
        if (!active || requestId !== sectionRequestId.current) return
        setRecords([])
        setNextPage(null)
        setSectionLoading(false)
        setError(requestError.response?.status === 401
          ? 'Sign in with an administrator account to continue.'
          : getErrorMessage(requestError))
        setLoading(false)
      })
    return () => { active = false }
  }, [section, search, isSuperAdmin])

  async function loadMore() {
    if (!nextPage || loadingMore || busy) return
    const requestedSection = section
    const requestedSearch = search
    const requestId = sectionRequestId.current
    const requestedPage = nextPage
    setLoadingMore(true)
    setError('')
    try {
      const data = await fetchAdminData(requestedSection, requestedSearch, requestedPage, isSuperAdmin)
      if (requestId !== sectionRequestId.current) return
      setRecords((current) => [...current, ...data.records])
      setNextPage(data.nextPage)
    } catch (requestError) {
      if (requestId === sectionRequestId.current) setError(getErrorMessage(requestError))
    } finally {
      if (requestId === sectionRequestId.current) setLoadingMore(false)
    }
  }

  async function submitForm(event, endpoint, method = 'post', payload = form) {
    event.preventDefault()
    const requestId = sectionRequestId.current
    const mutationId = ++mutationRequestId.current
    setBusy(true)
    setError('')
    setMessage('')
    try {
      await api[method](`/api/auth/admin/${endpoint}`, payload)
      if (requestId !== sectionRequestId.current) return
      setForm({})
      setMessage('Changes saved.')
      await load(section, search, requestId)
    } catch (requestError) {
      if (requestId === sectionRequestId.current) setError(getErrorMessage(requestError))
    } finally {
      if (mutationId === mutationRequestId.current) setBusy(false)
    }
  }

  async function update(endpoint, payload, verb = 'patch', setRequestError = setError) {
    const requestId = sectionRequestId.current
    const mutationId = ++mutationRequestId.current
    setBusy(true)
    setError('')
    setMessage('')
    try {
      const { data: response } = await api[verb](`/api/auth/admin/${endpoint}`, payload)
      if (endpoint.startsWith('admins')) {
        const { data: account } = await getCurrentUser({ refresh: true })
        cacheCurrentUser(account.user)
        const lostSuperAdminAccess = isSuperAdmin && account.user.admin_role !== 'super_admin'
        setUser(account.user)

        if (lostSuperAdminAccess) {
          sectionRequestId.current += 1
          setDashboard(null)
          setRecords([])
          setNextPage(null)
          setPendingVerifications([])
          setRecentAuditLogs([])
          setLoading(true)
          setSectionLoading(true)
          setSection('overview')
          return true
        }
      }

      if (requestId !== sectionRequestId.current) return false
      const statusChanges = []
      if (endpoint.startsWith('students/') && response.cancelled_transactions_count > 0) {
        statusChanges.push(`${response.cancelled_transactions_count} active transaction${response.cancelled_transactions_count === 1 ? '' : 's'} cancelled`)
      }
      if (endpoint.startsWith('students/') && response.transactions_requiring_admin_review_count > 0) {
        statusChanges.push(`${response.transactions_requiring_admin_review_count} transaction${response.transactions_requiring_admin_review_count === 1 ? '' : 's'} still need admin review`)
      }
      const responseMessage = response.warning
        ? `${response.message || 'Changes saved.'} ${response.warning}`
        : response.message || 'Changes saved.'
      setMessage(statusChanges.length > 0 ? `${responseMessage} ${statusChanges.join('; ')}.` : responseMessage)
      await load(section, search, requestId)
      return true
    } catch (requestError) {
      if (requestId === sectionRequestId.current) setRequestError(getErrorMessage(requestError))
      return false
    } finally {
      if (mutationId === mutationRequestId.current) setBusy(false)
    }
  }

  async function remove(endpoint, confirmationMessage = 'Delete this record?') {
    if (!window.confirm(confirmationMessage)) return
    const requestId = sectionRequestId.current
    const mutationId = ++mutationRequestId.current
    setBusy(true)
    setError('')
    setMessage('')
    try {
      const { data } = await api.delete(`/api/auth/admin/${endpoint}`)
      if (requestId !== sectionRequestId.current) return
      setMessage(data.warning ? `${data.message} ${data.warning}` : data.message || 'Record deleted.')
      await load(section, search, requestId)
    } catch (requestError) {
      if (requestId === sectionRequestId.current) setError(getErrorMessage(requestError))
    } finally {
      if (mutationId === mutationRequestId.current) setBusy(false)
    }
  }

  async function review(item, decision) {
    if (decision === 'rejected') {
      setRejectionTarget(item)
      setRejectionNotes('')
      setRejectionError('')
      return
    }

    await update(
      `verifications/${item.id}/attempts/${item.current_attempt_id}/review`,
      { decision, admin_notes: '' },
      'post',
    )
  }

  async function submitRejection(event) {
    event.preventDefault()
    if (!rejectionTarget || !rejectionNotes.trim() || busy) return

    const submitted = await update(
      `verifications/${rejectionTarget.id}/attempts/${rejectionTarget.current_attempt_id}/review`,
      { decision: 'rejected', admin_notes: rejectionNotes.trim() },
      'post',
      setRejectionError,
    )

    if (submitted) {
      setRejectionTarget(null)
      setRejectionNotes('')
      setRejectionError('')
    }
  }

  if (loading) {
    return <main className="page-shell"><section className="status-card"><p role="status">Loading admin dashboard…</p></section></main>
  }

  if (!dashboard) {
    return (
      <main className="page-shell">
        <section className="status-card">
          <h1>Admin dashboard unavailable</h1>
          <p className="form-error" role="alert">{error}</p>
          <Link className="text-link" to="/account">Back to account</Link>
        </section>
      </main>
    )
  }

  return (
    <main className="admin-shell">
      <div className="admin-layout">
        <aside className="admin-sidebar">
          <div className="admin-brand">
            <BrandLogo className="admin-brand-mark" alt="" aria-hidden="true" />
            <span><strong>RECREO</strong><small>ADMIN WORKSPACE</small></span>
          </div>
          <p className="admin-nav-label">WORKSPACE</p>
          <nav className="admin-nav" aria-label="Admin sections">
            {visibleSections.map(([key, title]) => (
              <button key={key} type="button" className={section === key ? 'is-selected' : ''} aria-current={section === key ? 'page' : undefined} onClick={() => navigateSection(key)}>
                <span className="admin-nav-indicator" aria-hidden="true" />
                <span>{title}</span>
                {key === 'verifications' && dashboard.pending_verifications > 0 && <span className="admin-nav-count">{dashboard.pending_verifications}</span>}
                {key === 'reports' && dashboard.pending_reports > 0 && <span className="admin-nav-count">{dashboard.pending_reports}</span>}
                {key === 'disputes' && dashboard.pending_disputes > 0 && <span className="admin-nav-count">{dashboard.pending_disputes}</span>}
              </button>
            ))}
          </nav>
          <div className="admin-sidebar-footer">
            <div className="admin-profile">
              <ProfilePhotoButton
                src={user.profile_photo_url}
                name={`${user.first_name} ${user.last_name}`}
                fallback={user.first_name?.charAt(0) || 'A'}
                className="admin-avatar"
              />
              <span><strong>{user.first_name} {user.last_name}</strong><small>{isSuperAdmin ? 'Super Admin' : 'Sub Admin'}</small></span>
            </div>
            <Link to="/account">Account</Link>
          </div>
        </aside>
        <div className="admin-main">
          <section className="admin-heading">
            <div>
              <p className="eyebrow">{isSuperAdmin ? 'SUPER ADMIN' : 'SUB ADMIN'}</p>
              <h1>{section === 'overview' ? 'Admin dashboard' : sections.find(([key]) => key === section)?.[1]}</h1>
              <p>Manage RECREO’s student marketplace.</p>
            </div>
            <span className="admin-account-email">{user.email}</span>
          </section>
          {error && <p className="form-error admin-notice" role="alert">{error}</p>}
          {message && <p className="form-message admin-notice" role="status">{message}</p>}
          <section className="admin-content" aria-live="polite">
            {sectionLoading ? (
              <p role="status">Loading {sections.find(([key]) => key === section)?.[1].toLowerCase()}…</p>
            ) : (
              <>
                {section === 'overview' && (
                  <AdminOverview
                    dashboard={dashboard}
                    pendingVerifications={pendingVerifications}
                    recentAuditLogs={recentAuditLogs}
                    isSuperAdmin={isSuperAdmin}
                    busy={busy}
                    onReview={review}
                    onNavigate={navigateSection}
                    formatDateTime={formatDateTime}
                  />
                )}
                {section === 'verifications' && (
                  <VerificationList records={records} busy={busy} onReview={review} />
                )}
                {isSuperAdmin && section === 'academic-years' && (
                  <AcademicYears records={records} form={form} setForm={setForm} busy={busy} onSubmit={(event) => submitForm(event, 'academic-years')} onUpdate={update} onDelete={remove} />
                )}
                {isSuperAdmin && section === 'campus-locations' && (
                  <CampusLocations
                    records={records}
                    form={form}
                    setForm={setForm}
                    busy={busy}
                    onSubmit={(event) => submitForm(event, 'campus-locations')}
                    onUpdate={update}
                  />
                )}
                {isSuperAdmin && section === 'categories' && (
                  <Categories records={records} subcategories={subcategories} form={form} setForm={setForm} busy={busy} onSubmitCategory={(event) => submitForm(event, 'categories')} onSubmitSubcategory={(event, payload) => submitForm(event, 'subcategories', 'post', payload)} onUpdate={update} onDelete={remove} />
                )}
                {isSuperAdmin && section === 'students' && (
                  <Students
                    records={records}
                    search={search}
                    setSearch={(value) => {
                      sectionRequestId.current += 1
                      setRecords([])
                      setNextPage(null)
                      setSectionLoading(true)
                      setLoadingMore(false)
                      setBusy(false)
                      setSearch(value)
                    }}
                    busy={busy}
                    onUpdate={update}
                    onDelete={remove}
                  />
                )}
                {isSuperAdmin && section === 'admins' && (
                  <Admins records={records} currentUserId={user.id} form={form} setForm={setForm} busy={busy} onSubmit={(event) => submitForm(event, 'admins')} onUpdate={update} />
                )}
                {section === 'listings' && (
                  <Suspense fallback={<p className="status-detail" role="status">Loading listing tools…</p>}>
                    <AdminListings
                      records={records}
                      busy={busy}
                      onArchive={(listing, reason) => update(`listings/${listing.id}/archive`, { reason })}
                      onRestore={(listing, reason) => update(`listings/${listing.id}/restore`, { reason })}
                    />
                  </Suspense>
                )}
                {(section === 'reports' || section === 'disputes') && (
                  <Suspense fallback={<p className="status-detail" role="status">Loading report tools…</p>}>
                    <Reports
                      records={records}
                      busy={busy}
                      onUpdate={update}
                      onDeleteListingContent={(report, reason) => update(`reports/${report.id}/delete-listing-content`, reason ? { reason } : {})}
                      formatDateTime={formatDateTime}
                      isDisputes={section === 'disputes'}
                    />
                  </Suspense>
                )}
                {section === 'reviews' && (
                  <Suspense fallback={<p className="status-detail" role="status">Loading review tools…</p>}>
                    <ReviewModeration records={records} busy={busy} onUpdate={update} />
                  </Suspense>
                )}
                {section === 'notices' && (
                  <Suspense fallback={<p className="status-detail" role="status">Loading notice tools…</p>}>
                    <AdminNotices isSuperAdmin={isSuperAdmin} />
                  </Suspense>
                )}
                {isSuperAdmin && section === 'platform-settings' && (
                  <PlatformSettings
                    key={records[0]?.seller_unlock_response_hours}
                    records={records}
                    busy={busy}
                    onUpdate={update}
                  />
                )}
                {isSuperAdmin && section === 'audit-logs' && <AuditLogs records={records} />}
                {nextPage && (
                  <div className="admin-pagination">
                    <span>{records.length} records loaded</span>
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
            <Button
              variant="secondary"
              onClick={() => {
                setRejectionTarget(null)
                setRejectionNotes('')
                setRejectionError('')
              }}
              disabled={busy}
            >
              Cancel
            </Button>
            <Button
              type="submit"
              form="admin-rejection-form"
              variant="danger"
              disabled={busy || !rejectionNotes.trim()}
            >
              {busy ? 'Submitting…' : 'Reject submission'}
            </Button>
          </>
        )}
      >
        <form id="admin-rejection-form" className="admin-form" onSubmit={submitRejection}>
          <p>
            Rejection reason for <strong>{rejectionTarget?.user?.first_name} {rejectionTarget?.user?.last_name}</strong>.
          </p>
          {rejectionError && <p className="form-error" role="alert">{rejectionError}</p>}
          <FormField
            label="Reason for rejection"
            hint="This note will be sent to the student."
          >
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

export default AdminPage
