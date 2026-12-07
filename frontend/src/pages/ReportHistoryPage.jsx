import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api, { getCachedGet } from '../lib/api.js'
import { Card } from '../components/ui.jsx'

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
      <h1>My reports</h1>
      {error && <p role="alert">{error}</p>}
      {loading && <p role="status">Loading your reports…</p>}
      {!loading && reports.map((report) => (
        <Card as="article" key={report.id}>
          <h2>{report.reason}</h2>
          <p>Status: {report.report_status.replaceAll('_', ' ')}</p>
          <p>{report.description}</p>
          {report.listing && <p>Listing: <Link to={`/listings/${report.listing_id}`}>{report.listing.title}</Link></p>}
          {report.reported_user && <p>Reported user: {report.reported_user.first_name} {report.reported_user.last_name}</p>}
          {report.resolution_notes && <p>Admin response: {report.resolution_notes}</p>}
          <small>Submitted {new Date(report.created_at).toLocaleString()}</small>
        </Card>
      ))}
      {!loading && !reports.length && !error && <p>You have not submitted any reports.</p>}
    </main>
  )
}
