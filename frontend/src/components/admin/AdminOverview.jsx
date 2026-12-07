import CorFileViewer from '../CorFileViewer.jsx'
import ProfilePhotoButton from '../ProfilePhotoButton.jsx'

export function AdminOverview({ dashboard, pendingVerifications, recentAuditLogs, isSuperAdmin, busy, onReview, onNavigate, formatDateTime }) {
  const metrics = [
    { label: 'Pending COR reviews', value: dashboard.pending_verifications, section: 'verifications', tone: 'green' },
    ...(isSuperAdmin ? [
      { label: 'Active students', value: dashboard.active_students, section: 'students', tone: 'blue' },
      { label: 'Open reports', value: dashboard.pending_reports, section: 'reports', tone: 'amber' },
      { label: 'Marketplace categories', value: dashboard.categories, section: 'categories', tone: 'violet' },
    ] : [
      { label: 'COR decisions by you', value: dashboard.reviews_by_admin, tone: 'blue' },
      { label: 'Approved by you', value: dashboard.approvals_by_admin, tone: 'green' },
      { label: 'Rejected by you', value: dashboard.rejections_by_admin, tone: 'amber' },
      { label: 'Open reports', value: dashboard.pending_reports, section: 'reports', tone: 'blue' },
      { label: 'Open disputes', value: dashboard.pending_disputes, section: 'disputes', tone: 'violet' },
      { label: 'Active listings', value: dashboard.active_listings, section: 'listings', tone: 'green' },
    ]),
  ]

  return (
    <>
      <div className="admin-overview-heading">
        <div>
          <h2>Welcome to your workspace</h2>
          <p>Here’s what needs your attention today.</p>
        </div>
        <span className="admin-year-badge">{dashboard.current_academic_year || 'No current academic year'}</span>
      </div>
      <div className="admin-metrics">
        {metrics.map(({ label, value, section, tone }) => {
          const content = (
            <>
              <span>{label}</span>
              <strong>{value ?? 0}</strong>
              <small>{section ? <>View details <span aria-hidden="true">→</span></> : 'All time'}</small>
            </>
          )

          return section ? (
            <button type="button" className={`admin-metric admin-metric-${tone}`} key={label} onClick={() => onNavigate(section)}>
              {content}
            </button>
          ) : (
            <article className={`admin-metric admin-metric-${tone} admin-metric-static`} key={label}>
              {content}
            </article>
          )
        })}
      </div>
      <MonthlyAnalytics data={dashboard.monthly_analytics || []} />
      <div className="admin-overview-grid">
        <section className="admin-panel">
          <div className="admin-panel-heading">
            <div><h3>COR priority queue</h3><p>Review the latest student submissions.</p></div>
            <button type="button" className="admin-text-button" onClick={() => onNavigate('verifications')}>View all</button>
          </div>
          {pendingVerifications.length ? (
            <div className="admin-queue">
              {pendingVerifications.slice(0, 4).map((item) => (
                <article className="admin-queue-item" key={item.id}>
                  <div className="admin-queue-student">
                    <ProfilePhotoButton
                      src={item.user?.profile_photo_url}
                      name={`${item.user?.first_name || ''} ${item.user?.last_name || ''}`}
                      fallback={item.user?.first_name?.charAt(0) || 'S'}
                      className="admin-avatar"
                    />
                    <div>
                      <strong>{item.user?.first_name} {item.user?.last_name}</strong>
                      <span>{item.user?.email} · {item.academic_year?.academic_year}</span>
                      {item.current_attempt_id && (
                        <CorFileViewer attemptId={item.current_attempt_id} label="View private COR" />
                      )}
                    </div>
                  </div>
                  <div className="admin-queue-actions">
                    <button type="button" disabled={busy} onClick={() => onReview(item, 'approved')}>Approve</button>
                    <button type="button" className="danger-button" disabled={busy} onClick={() => onReview(item, 'rejected')}>Reject</button>
                  </div>
                </article>
              ))}
            </div>
          ) : (
            <p className="admin-empty">You’re all caught up. There are no pending COR submissions.</p>
          )}
        </section>
        <section className="admin-panel admin-activity-panel">
          <div className="admin-panel-heading">
            <div><h3>{isSuperAdmin ? 'Recent admin activity' : 'Your admin workspace'}</h3><p>{isSuperAdmin ? 'Latest recorded actions.' : 'Tools available to your role.'}</p></div>
            {isSuperAdmin && <button type="button" className="admin-text-button" onClick={() => onNavigate('audit-logs')}>View all</button>}
          </div>
          {isSuperAdmin ? (
            recentAuditLogs.length ? (
              <div className="admin-activity-list">
                {recentAuditLogs.map((log) => (
                  <article className="admin-activity-item" key={log.id}>
                    <span className="admin-activity-dot" aria-hidden="true" />
                    <div><strong>{log.action.replaceAll('_', ' ')}</strong><span>{log.admin?.user?.first_name} {log.admin?.user?.last_name} · {log.target_type} #{log.target_id ?? '—'}</span><time>{formatDateTime(log.created_at)}</time></div>
                  </article>
                ))}
              </div>
            ) : <p className="admin-empty">No admin activity has been recorded yet.</p>
          ) : (
            <div className="admin-role-summary">
              <span className="admin-role-icon" aria-hidden="true">✓</span>
              <strong>Sub Admin</strong>
              <p>You can review COR submissions, handle reports and transaction disputes, moderate listings and reviews, and view marketplace analytics. Super Admins manage administrator accounts, academic years, platform settings, and audit logs.</p>
              <button type="button" className="admin-text-button" onClick={() => onNavigate('verifications')}>Open COR reviews →</button>
            </div>
          )}
        </section>
      </div>
    </>
  )
}

function MonthlyAnalytics({ data }) {
  const width = 720
  const height = 260
  const padding = { top: 16, right: 20, bottom: 42, left: 42 }
  const plotWidth = width - padding.left - padding.right
  const plotHeight = height - padding.top - padding.bottom
  const maximum = Math.max(1, ...data.flatMap((month) => [month.students, month.listings]))
  const x = (index) => padding.left + (data.length > 1 ? (index * plotWidth) / (data.length - 1) : plotWidth / 2)
  const y = (value) => padding.top + plotHeight - (value / maximum) * plotHeight
  const series = [
    { key: 'students', label: 'Student registrations', color: '#7a1c2e' },
    { key: 'listings', label: 'New listings', color: '#087a50' },
  ]

  return (
    <section className="admin-panel admin-analytics" aria-labelledby="admin-analytics-title">
      <div className="admin-panel-heading">
        <div><h3 id="admin-analytics-title">Marketplace growth</h3><p>Student registrations and new listings by month.</p></div>
        <span className="admin-analytics-range">Last 6 months</span>
      </div>
      <div className="admin-chart-legend" aria-hidden="true">
        {series.map((item) => <span key={item.key}><i style={{ backgroundColor: item.color }} />{item.label}</span>)}
      </div>
      <svg className="admin-chart" viewBox={`0 0 ${width} ${height}`} role="img" aria-labelledby="admin-chart-title admin-chart-description">
        <title id="admin-chart-title">Monthly student registrations and new listings</title>
        <desc id="admin-chart-description">A line chart showing the number of student registrations and new listings for each of the last six months.</desc>
        {[0, 0.5, 1].map((fraction) => {
          const value = Math.round(maximum * fraction)
          const gridY = y(value)
          return (
            <g key={fraction}>
              <line x1={padding.left} x2={width - padding.right} y1={gridY} y2={gridY} className="admin-chart-gridline" />
              <text x={padding.left - 10} y={gridY + 4} textAnchor="end" className="admin-chart-label">{value}</text>
            </g>
          )
        })}
        {data.map((month, index) => (
          <text key={month.month} x={x(index)} y={height - 12} textAnchor="middle" className="admin-chart-label">{month.month}</text>
        ))}
        {series.map((item) => (
          <g key={item.key}>
            {data.length > 1 && <polyline
              points={data.map((month, index) => `${x(index)},${y(month[item.key])}`).join(' ')}
              fill="none"
              stroke={item.color}
              strokeWidth="3"
              strokeLinejoin="round"
              strokeLinecap="round"
            />}
            {data.map((month, index) => (
              <circle key={month.month} cx={x(index)} cy={y(month[item.key])} r="4.5" fill={item.color}>
                <title>{`${month.month}: ${month[item.key]} ${item.label.toLowerCase()}`}</title>
              </circle>
            ))}
          </g>
        ))}
      </svg>
      <table className="admin-chart-data">
        <caption>Monthly analytics data</caption>
        <thead><tr><th scope="col">Month</th>{series.map((item) => <th scope="col" key={item.key}>{item.label}</th>)}</tr></thead>
        <tbody>{data.map((month) => <tr key={month.month}><th scope="row">{month.month}</th>{series.map((item) => <td key={item.key}>{month[item.key]}</td>)}</tr>)}</tbody>
      </table>
    </section>
  )
}

