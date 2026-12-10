import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api, { getCachedGet } from '../lib/api.js'
import { Badge, Button, Card } from '../components/ui.jsx'

const STATUS_LABELS = {
  pending: 'Pending review',
  in_review: 'In review',
  resolved: 'Resolved',
  dismissed: 'Dismissed',
}

const STATUS_VARIANTS = {
  pending: 'warning',
  in_review: 'info',
  resolved: 'success',
  dismissed: 'neutral',
}

function formatDateTime(value) {
  if (!value) return 'Date unavailable'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString()
}

export default function ReportHistoryPage() {
  const navigate = useNavigate()
  const cachedReports = getCachedGet('/api/auth/reports')
  const [reports, setReports] = useState(() => cachedReports?.data?.data || [])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(() => !cachedReports)

  useEffect(() => {
    let active = true
    api.get('/api/auth/reports')
      .then(({ data }) => { if (active) setReports(data.data || []) })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) {
          navigate('/login', { replace: true, state: { returnTo: '/reports' } })
        } else {
          setError('Your report history could not be loaded.')
        }
      })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [navigate])

  return (
    <main className="page-shell report-history-page">
      <header className="report-history-heading">
        <p className="eyebrow">Your account</p>
        <h1>My reports</h1>
        <p>Reports you have submitted and how the moderation team handled them.</p>
      </header>
      {error && <p className="form-error" role="alert">{error}</p>}
      {loading && <p className="marketplace-loading" role="status">Loading your reports…</p>}
      {!loading && reports.length > 0 && (
        <div className="report-history-list">
          {reports.map((report) => {
            const status = report.report_status || 'pending'
            return (
              <Card as="article" className="report-card" key={report.id}>
                <header className="report-card-header">
                  <h2>{report.reason}</h2>
                  <Badge variant={STATUS_VARIANTS[status] || 'neutral'}>
                    {STATUS_LABELS[status] || status.replaceAll('_', ' ')}
                  </Badge>
                </header>
                {report.description && (
                  <p className="report-card-description">{report.description}</p>
                )}
                <dl className="report-card-meta">
                  {report.listing && (
                    <div>
                      <dt>Listing</dt>
                      <dd><Link to={`/listings/${report.listing_id}`}>{report.listing.title}</Link></dd>
                    </div>
                  )}
                  {report.reported_user && (
                    <div>
                      <dt>Reported user</dt>
                      <dd>{report.reported_user.first_name} {report.reported_user.last_name}</dd>
                    </div>
                  )}
                  <div>
                    <dt>Submitted</dt>
                    <dd><time dateTime={report.created_at}>{formatDateTime(report.created_at)}</time></dd>
                  </div>
                </dl>
                {report.resolution_notes && (
                  <div className="report-card-response">
                    <strong>Admin response</strong>
                    <p>{report.resolution_notes}</p>
                  </div>
                )}
              </Card>
            )
          })}
        </div>
      )}
      {!loading && !reports.length && !error && (
        <section className="marketplace-empty">
          <h2>No reports yet</h2>
          <p>When you report a listing or a user, you can follow its status here.</p>
          <Button to="/marketplace" variant="secondary">Browse marketplace</Button>
        </section>
      )}
    </main>
  )
}
