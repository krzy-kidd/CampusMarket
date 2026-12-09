export function AdminListings({ records, busy, onArchive, onRestore }) {
  return (
    <>
      <h2>Marketplace listings</h2>
      {!records.length && <p className="status-detail">There are no listings to review.</p>}
      <div className="admin-record-list">
        {records.map((listing) => {
          const thumbnail = listing.images?.[0]
          return (
            <article className="admin-record admin-record-row" key={listing.id}>
              <div className="admin-listing-summary">
                {thumbnail ? (
                  <img
                    className="admin-listing-thumb"
                    src={thumbnail.public_url}
                    alt={`Photo of ${listing.title}`}
                    loading="lazy"
                    decoding="async"
                  />
                ) : (
                  <span className="admin-listing-thumb admin-listing-thumb-empty" aria-hidden="true">
                    No photo
                  </span>
                )}
                <div>
                  <h3>{listing.title} <span className="status-pill">{listing.listing_status.replaceAll('_', ' ')}</span></h3>
                  <p>{listing.category?.category_name} · PHP {listing.price} · {listing.seller?.first_name} {listing.seller?.last_name} ({listing.seller?.email})</p>
                  {listing.admin_moderation_reason && <p>Moderation reason: {listing.admin_moderation_reason}</p>}
                  {listing.admin_content_deleted_at && <p>Photos deleted by moderation; listing details are retained for reports and transaction history.</p>}
                </div>
              </div>
              {listing.listing_status !== 'archived' && listing.listing_status !== 'sold' && (
                <div className="admin-actions">
                  <button
                    type="button"
                    className="danger-button"
                    disabled={busy}
                    onClick={() => {
                      const reason = window.prompt(`Why is "${listing.title}" being archived? This reason will be sent to the seller.`)
                      if (reason?.trim() && window.confirm(`Archive "${listing.title}" and notify the seller of this reason?`)) {
                        onArchive(listing, reason.trim())
                      }
                    }}
                  >
                    Archive listing
                  </button>
                </div>
              )}
              {(listing.admin_moderated_at || listing.admin_report_review_hidden_at) && listing.listing_status === 'archived' && !listing.admin_content_deleted_at && !listing.admin_content_deletion_started_at && (
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => {
                    const reason = window.prompt(`Reason for restoring "${listing.title}"?`)
                    if (reason?.trim()) onRestore(listing, reason.trim())
                  }}
                >
                  Restore listing
                </button>
              )}
            </article>
          )
        })}
      </div>
    </>
  )
}

