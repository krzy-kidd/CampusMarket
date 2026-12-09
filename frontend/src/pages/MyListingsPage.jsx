import { useEffect, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Badge, Button, Modal } from '../components/ui.jsx'
import { formatPrice } from '../components/marketplace/marketplaceUtils.js'
import './MarketplacePage.css'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'
import useVisiblePolling from '../lib/useVisiblePolling.js'

function listingStatusLabel(status) {
  if (status === 'available') return 'Available'
  if (status === 'archived') return 'Archived'
  return status.replaceAll('_', ' ')
}

function visibleOwnerListings(listings) {
  return listings.filter((listing) => (
    !listing.admin_moderated_at
    && !listing.admin_content_deletion_started_at
    && !listing.admin_content_deleted_at
  ))
}

export function MyListingsPage() {
  const { adminPreview = false } = useOutletContext() || {}
  const navigate = useNavigate()
  const [listings, setListings] = useState(() => visibleOwnerListings(getCachedGet('/api/auth/listings')?.data?.listings || []))
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(() => !getCachedGet('/api/auth/listings'))
  const [busyId, setBusyId] = useState(null)
  const [archiveTarget, setArchiveTarget] = useState(null)
  const [reloadKey, setReloadKey] = useState(0)

  async function loadListings() {
    const { data } = await api.get('/api/auth/listings')
    setListings(visibleOwnerListings(data.listings))
  }

  useEffect(() => {
    let active = true
    api.get('/api/auth/listings')
      .then(({ data }) => {
        if (active) setListings(visibleOwnerListings(data.listings))
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) navigate('/login', { replace: true })
        else setError(getErrorMessage(requestError))
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => { active = false }
  }, [navigate, reloadKey])

  useVisiblePolling(async (signal) => {
    const { data } = await api.get('/api/auth/listings', { cache: false, signal })
    setListings(visibleOwnerListings(data.listings))
  }, 5000, 'my-listings')

  function retry() {
    setError('')
    setLoading(true)
    setReloadKey((key) => key + 1)
  }

  async function changeStatus(listing, action) {
    if (adminPreview) return
    setBusyId(listing.id)
    setError('')
    setMessage('')
    try {
      await ensureCsrfCookie()
      if (action === 'archive') {
        await api.delete(`/api/auth/listings/${listing.id}`)
      } else {
        await api.post(`/api/auth/listings/${listing.id}/relist`)
      }
      window.dispatchEvent(new CustomEvent('recreo:listings-updated'))
      setMessage(action === 'archive' ? 'Listing archived.' : 'Listing relisted.')
    } catch (requestError) {
      setError(getErrorMessage(requestError))
      setBusyId(null)
      return false
    }
    try {
      await loadListings()
    } catch (requestError) {
      setError(`The listing was updated, but the list could not be refreshed: ${getErrorMessage(requestError)}`)
    } finally {
      setBusyId(null)
    }
    return true
  }

  async function confirmArchive() {
    if (!archiveTarget) return
    const archived = await changeStatus(archiveTarget, 'archive')
    if (archived) setArchiveTarget(null)
  }

  return (
    <main className="marketplace-shell">
      <section className="marketplace-heading">
        <div>
          <p className="eyebrow">{adminPreview ? 'Seller workspace preview' : 'Seller workspace'}</p>
          <h1>My listings</h1>
          <p>{adminPreview ? 'Only listings owned by your admin account are shown.' : 'Update your items and manage their marketplace status.'}</p>
        </div>
        <Link className="primary-link" to="/listings/new">
          {adminPreview ? 'Preview create form' : 'Create listing'}
        </Link>
      </section>
      {adminPreview && (
        <p className="account-notice" role="status">
          Read-only admin preview: listing changes and status actions are disabled.
        </p>
      )}
      {error && listings.length > 0 && <p className="form-error" role="alert">{error}</p>}
      {message && <p className="form-message" role="status">{message}</p>}
      {loading ? <p className="marketplace-loading" role="status">Loading your listings…</p> : listings.length ? (
        <section className="seller-listing-grid">
          {listings.map((listing) => (
            <article className="seller-listing" key={listing.id}>
              {listing.listing_status === 'available' ? (
                <Link className="seller-listing-image" to={`/listings/${listing.id}`}>
                  {listing.images[0] ? <img src={listing.images[0].url} alt={listing.title} loading="lazy" decoding="async" /> : <span>No photo</span>}
                </Link>
              ) : (
                <div className="seller-listing-image">
                  {listing.images[0] ? <img src={listing.images[0].url} alt={listing.title} loading="lazy" decoding="async" /> : <span>No photo</span>}
                </div>
              )}
              <div className="seller-listing-info">
                <Badge variant={
                  listing.listing_status === 'available'
                    ? 'success'
                    : listing.listing_status === 'archived' ? 'neutral' : 'warning'
                }>
                  {listingStatusLabel(listing.listing_status)}
                </Badge>
                <h2>{listing.title}</h2>
                <p className="listing-price">{formatPrice(listing.price)}</p>
                <p className="listing-meta">{listing.quantity_available} available</p>
                {listing.admin_report_review_hidden_at && (
                  <p className="account-notice" role="status">
                    This listing is temporarily hidden while an administrator reviews a report. You will be notified when the review is updated.
                  </p>
                )}
                {listing.admin_content_deletion_started_at && !listing.admin_content_deleted_at && (
                  <p className="account-notice" role="status">
                    An administrator has resolved a report and is removing this listing. Photo cleanup is in progress.
                  </p>
                )}
                {listing.admin_content_deleted_at && (
                  <p className="account-notice" role="status">
                    An administrator removed this listing’s photos after a report was resolved. Listing details are retained for moderation records.
                  </p>
                )}
                {listing.admin_moderation_reason && !listing.admin_report_review_hidden_at && (
                  <p className="account-notice" role="status">
                    This listing was archived by moderation. Reason: {listing.admin_moderation_reason}
                  </p>
                )}
                {listing.listing_status === 'available' && (
                  <div className="listing-actions">
                    <Link className="secondary-link" to={`/listings/${listing.id}/edit`}>
                      {adminPreview ? 'View edit form' : 'Edit'}
                    </Link>
                    {!adminPreview && (
                      <button className="text-button danger-text" type="button" disabled={busyId === listing.id} onClick={() => setArchiveTarget(listing)}>
                        {busyId === listing.id ? 'Please wait…' : 'Archive'}
                      </button>
                    )}
                  </div>
                )}
                {listing.listing_status === 'archived' && !listing.admin_moderated_at && (
                  adminPreview
                    ? <Link className="secondary-link" to={`/listings/${listing.id}/edit`}>View listing form</Link>
                    : <button className="secondary-link" type="button" disabled={busyId === listing.id} onClick={() => changeStatus(listing, 'relist')}>
                        {busyId === listing.id ? 'Please wait…' : 'Relist'}
                      </button>
                )}
              </div>
            </article>
          ))}
        </section>
      ) : error ? (
        <section className="marketplace-empty marketplace-error-state">
          <h2>Could not load your listings</h2>
          <p role="alert">{error}</p>
          <Button variant="secondary" onClick={retry}>Try again</Button>
        </section>
      ) : (
        <section className="marketplace-empty">
          <BrandLogo className="marketplace-empty-mark" alt="" aria-hidden="true" />
          <h2>You have no listings</h2>
          <p>{adminPreview ? 'This admin account has no listings.' : 'Create a listing to offer an item to WMSU students. You can manage or archive it here.'}</p>
          <Link className="primary-link" to="/listings/new">
            {adminPreview ? 'Preview create form' : 'Create a listing'}
          </Link>
        </section>
      )}
      {!adminPreview && <Modal
        open={Boolean(archiveTarget)}
        onClose={() => setArchiveTarget(null)}
        title="Archive this listing?"
        className="archive-listing-dialog"
        actions={(
          <>
            <Button variant="secondary" onClick={() => setArchiveTarget(null)} disabled={busyId !== null}>Keep listing</Button>
            <Button variant="danger" onClick={confirmArchive} disabled={busyId !== null}>
              {busyId !== null ? 'Archiving…' : 'Archive listing'}
            </Button>
          </>
        )}
      >
        <p>
          <strong>{archiveTarget?.title}</strong> will no longer appear in the marketplace. The listing and its history will be kept, and you can relist it later.
        </p>
      </Modal>}
    </main>
  )
}

