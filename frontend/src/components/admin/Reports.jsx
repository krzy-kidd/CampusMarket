import { formatPrice } from '../marketplace/marketplaceUtils.js'
import { apiUrl } from '../../lib/api.js'

export function Reports({ records, busy, onUpdate, onDeleteListingContent, formatDateTime, isDisputes = false }) {
  function resolve(report, reportStatus, transactionResolution) {
    const notes = window.prompt('Add resolution notes:')
    if (!notes?.trim()) return
    onUpdate(`reports/${report.id}`, {
      report_status: reportStatus,
      resolution_notes: notes.trim(),
      ...(report.transaction_id ? { transaction_resolution: transactionResolution } : {}),
    })
  }

  return (
    <>
      <div className="admin-section-heading">
        <h2>{isDisputes ? 'Transaction disputes' : 'Marketplace reports'}</h2>
        <p>{records.length} {records.length === 1 ? 'record' : 'records'}</p>
      </div>
      <div className="admin-record-list">
        {records.map((report) => {
          const reportedListing = report.transaction?.listing || report.listing
          const status = report.report_status
          return (
          <article className="admin-record admin-report-record" key={report.id}>
            <header className="admin-report-header">
              <h3>{report.reason}</h3>
              <span className={`status-pill status-pill-${status}`}>{status.replaceAll('_', ' ')}</span>
            </header>
            <p className="admin-record-meta">Reported by {report.reporter?.first_name} {report.reporter?.last_name} · <time dateTime={report.created_at}>{formatDateTime(report.created_at)}</time></p>
            {report.description && <p className="admin-report-description">{report.description}</p>}
            {reportedListing && (
              <div className="admin-report-listing">
                {(reportedListing.images || []).slice(0, 1).map((image) => (
                  <img key={image.id} src={image.public_url} alt={reportedListing.title} loading="lazy" decoding="async" />
                ))}
                <div className="admin-report-listing-summary">
                  <p className="admin-report-listing-title">Listing: {reportedListing.title}</p>
                  <p>Listed by: {reportedListing.seller?.first_name} {reportedListing.seller?.last_name} ({reportedListing.seller?.email})</p>
                </div>
              </div>
            )}
            {!isDisputes && reportedListing && reportedListing.listing_status !== 'sold' && (
              <div className="admin-report-moderation">
                {reportedListing.admin_content_deleted_at ? (
                  <span className="status-pill">Photos deleted; listing record retained</span>
                ) : reportedListing.admin_content_deletion_started_at ? (
                  <>
                    <span className="status-pill">Photo cleanup pending; listing hidden</span>
                    <button
                      type="button"
                      className="danger-button"
                      disabled={busy}
                      onClick={() => onDeleteListingContent(report)}
                    >
                      Retry photo cleanup
                    </button>
                  </>
                ) : reportedListing.admin_report_review_hidden_at && report.report_status !== 'resolved' ? (
                  <span className="status-pill">Hidden while report is under review</span>
                ) : report.report_status === 'dismissed' ? (
                  <small>This report was dismissed; it will not remove the listing.</small>
                ) : report.report_status !== 'resolved' ? (
                  <small>Resolve this report to enable listing removal. Dismissing it leaves the listing in place.</small>
                ) : (
                  <button
                    type="button"
                    className="danger-button"
                    disabled={busy}
                    onClick={() => {
                      const reason = window.prompt(`Why should "${reportedListing.title}" and its photos be removed? This reason will be sent to the seller.`)
                      if (!reason?.trim()) return
                      if (window.confirm(`Remove "${reportedListing.title}" from the marketplace and permanently delete its uploaded photos? The item details and this resolved report will remain for moderation records. The seller will be notified.`)) {
                        onDeleteListingContent(report, reason.trim())
                      }
                    }}
                  >
                    Delete listing photos & remove listing
                  </button>
                )}
                <small>The item’s text details and report history stay available to admins; uploaded photos are permanently deleted.</small>
              </div>
            )}
            {report.transaction && (
              <>
                <p>
                  Transaction #{report.transaction.id} · {report.transaction.transaction_status.replaceAll('_', ' ')}
                  {' · '}{report.transaction.buyer?.first_name} {report.transaction.buyer?.last_name}
                  {' / '}{report.transaction.seller?.first_name} {report.transaction.seller?.last_name}
                </p>
                <p>Agreed price: {formatPrice(report.transaction.agreed_price)}</p>
                <p>Payment method: {report.transaction.payment_method || 'Not agreed'}</p>
                <p>
                  Payment acknowledgments: buyer {report.transaction.buyer_payment_confirmed_at ? 'confirmed sent' : 'waiting'};
                  {' '}seller {report.transaction.seller_payment_confirmed_at ? 'confirmed received' : 'waiting'}.
                </p>
                <p>
                  Handoff acknowledgments: buyer {report.transaction.buyer_completion_confirmed_at ? 'confirmed' : 'waiting'};
                  {' '}seller {report.transaction.seller_completion_confirmed_at ? 'confirmed' : 'waiting'}.
                </p>
                <p className="status-detail">Payment status is reported by participants. RECREO does not process, verify, or reverse off-platform payments.</p>
              </>
            )}
            {report.resolution_notes && (
              <div className="admin-report-resolution">
                <strong>Resolution</strong>
                <p>{report.resolution_notes}</p>
              </div>
            )}
            {report.has_evidence && <a href={apiUrl(`/api/auth/admin/reports/${report.id}/evidence`)} target="_blank" rel="noreferrer">Open private report evidence</a>}
            {!['resolved', 'dismissed'].includes(report.report_status) && (
              <div className="admin-actions">
                <button type="button" disabled={busy} onClick={() => onUpdate(`reports/${report.id}`, { report_status: 'in_review' })}>Mark in review</button>
                {report.transaction_id ? (
                  <>
                    <button type="button" disabled={busy} onClick={() => resolve(report, 'resolved', 'resume')}>Resolve and resume</button>
                    <button type="button" className="danger-button" disabled={busy} onClick={() => resolve(report, 'resolved', 'cancel')}>Resolve and cancel</button>
                    <button type="button" disabled={busy} onClick={() => resolve(report, 'dismissed', 'resume')}>Dismiss and resume</button>
                  </>
                ) : (
                  <>
                    <button type="button" disabled={busy} onClick={() => resolve(report, 'resolved')}>Resolve</button>
                    <button type="button" disabled={busy} onClick={() => resolve(report, 'dismissed')}>Dismiss</button>
                  </>
                )}
              </div>
            )}
          </article>
          )
        })}
        {!records.length && <p className="status-detail">No reports found.</p>}
      </div>
    </>
  )
}

