import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useOutletContext, useParams } from 'react-router-dom'
import { Badge, Button, FormField, Modal, SelectInput, TextArea } from '../components/ui.jsx'
import { RatingSummary } from '../components/marketplace/ListingCard.jsx'
import VerificationRequiredModal from '../components/VerificationRequiredModal.jsx'
import TrustWarning from '../components/TrustWarning.jsx'
import { needsFullVerification } from '../lib/verification.js'
import { CONDITION_LABELS, formatPrice } from '../components/marketplace/marketplaceUtils.js'
import './MarketplacePage.css'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'

export function ListingDetailPage() {
  const { adminPreview = false, user: viewer = null, sessionStatus = 'checking' } = useOutletContext() || {}
  const { listingId } = useParams()
  const navigate = useNavigate()
  const isPageActive = useRef(false)
  const cachedListing = getCachedGet(`/api/listings/${listingId}`)?.data?.listing || null
  const [listingState, setListingState] = useState(() => ({
    listingId,
    listing: cachedListing,
    error: '',
    loading: !cachedListing,
  }))
  const isCurrentListingState = listingState.listingId === listingId
  const listing = isCurrentListingState ? listingState.listing : cachedListing
  const viewerChecked = sessionStatus !== 'checking'
  const needsVerification = needsFullVerification(viewer)
  const error = isCurrentListingState ? listingState.error : ''
  const loading = isCurrentListingState ? listingState.loading : !cachedListing
  const [selectedImage, setSelectedImage] = useState(null)
  const [messageText, setMessageText] = useState('Hi, is this item still available?')
  const [messageError, setMessageError] = useState('')
  const [sendingMessage, setSendingMessage] = useState(false)
  const [purchaseOpen, setPurchaseOpen] = useState(false)
  const [verificationPromptOpen, setVerificationPromptOpen] = useState(false)
  const [buying, setBuying] = useState(false)
  const [reportOpen, setReportOpen] = useState(false)
  const [reportReason, setReportReason] = useState('')
  const [reportDescription, setReportDescription] = useState('')
  const [reportEvidence, setReportEvidence] = useState(null)
  const [reportError, setReportError] = useState('')
  const [reportSubmitted, setReportSubmitted] = useState(false)
  const [sendingReport, setSendingReport] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    let active = true
    isPageActive.current = true

    api.get(`/api/listings/${listingId}`)
      .then(({ data }) => {
        if (active) setListingState({ listingId, listing: data.listing, error: '', loading: false })
      })
      .catch((requestError) => {
        if (active) {
          setListingState({ listingId, listing: null, error: getErrorMessage(requestError), loading: false })
        }
      })
    return () => {
      active = false
      isPageActive.current = false
    }
  }, [listingId, reloadKey])

  async function startConversation(event) {
    event.preventDefault()
    if (!viewer) {
      navigate('/login', { state: { returnTo: `/listings/${listingId}` } })
      return
    }
    if (needsVerification) {
      setVerificationPromptOpen(true)
      return
    }
    setMessageError('')
    setSendingMessage(true)
    try {
      const { data } = await api.post('/api/auth/conversations', {
        listing_id: listing.id,
        message_text: messageText.trim(),
      })
      navigate(`/messages/${data.conversation_id}`)
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        navigate('/login', {
          state: { returnTo: `/listings/${listingId}` },
        })
      } else {
        setMessageError(getErrorMessage(requestError))
      }
    } finally {
      setSendingMessage(false)
    }
  }

  async function startPurchase() {
    if (!viewer) {
      navigate('/login', { state: { returnTo: `/listings/${listingId}` } })
      return
    }

    setMessageError('')
    setBuying(true)
    try {
      await ensureCsrfCookie()
      const { data } = await api.post(`/api/auth/listings/${listing.id}/purchase`)
      navigate(`/transactions/${data.transaction.id}`)
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        navigate('/login', { state: { returnTo: `/listings/${listingId}` } })
      } else {
        setMessageError(getErrorMessage(requestError))
      }
    } finally {
      setBuying(false)
    }
  }

  function openPurchaseDialog() {
    if (!viewer) {
      navigate('/login', { state: { returnTo: `/listings/${listingId}` } })
      return
    }

    if (needsVerification) {
      setVerificationPromptOpen(true)
      return
    }

    setPurchaseOpen(true)
  }

  async function submitListingReport(event) {
    event.preventDefault()
    const submittedListingId = listing.id
    setReportError('')
    setSendingReport(true)
    try {
      await ensureCsrfCookie()
      const payload = new FormData()
      payload.append('listing_id', submittedListingId)
      payload.append('reason', reportReason)
      payload.append('description', reportDescription.trim())
      if (reportEvidence) payload.append('evidence', reportEvidence)
      await api.post('/api/auth/reports', payload)
      if (isPageActive.current) setReportSubmitted(true)
    } catch (requestError) {
      if (requestError.response?.status === 401 && isPageActive.current) {
        navigate('/login', { state: { returnTo: `/listings/${listingId}` } })
      } else if (isPageActive.current) {
        setReportError(getErrorMessage(requestError))
      }
    } finally {
      if (isPageActive.current) setSendingReport(false)
    }
  }

  function closeReport() {
    if (sendingReport) return
    setReportOpen(false)
    setReportError('')
    setReportSubmitted(false)
    setReportReason('')
    setReportDescription('')
    setReportEvidence(null)
  }

  function retryListing() {
    setListingState({ listingId, listing: null, error: '', loading: true })
    setReloadKey((key) => key + 1)
  }

  if (loading) {
    return <main className="marketplace-shell"><p role="status">Loading listing…</p></main>
  }
  if (error || !listing) {
    return (
      <main className="marketplace-shell">
        <section className="marketplace-empty marketplace-error-state">
          <h1>Listing unavailable</h1>
          <p role="alert">{error || 'This listing is not available.'}</p>
          <Button variant="secondary" onClick={retryListing}>Try again</Button>
          <Link className="secondary-link" to="/marketplace">Back to marketplace</Link>
        </section>
      </main>
    )
  }

  return (
    <main className="marketplace-shell">
      <p className="listing-breadcrumb"><Link className="text-link" to="/marketplace">← Marketplace</Link></p>
      <article className="listing-detail">
        <div className="listing-gallery">
          {listing.images.length ? listing.images.map((image) => (
            <button
              className="listing-gallery-image-button"
              key={image.id}
              type="button"
              aria-label={`View photo of ${listing.title}`}
              onClick={() => setSelectedImage(image)}
            >
              <img src={image.url} alt={listing.title} loading="lazy" decoding="async" />
            </button>
          )) : <div className="listing-gallery-empty">No photos available</div>}
        </div>
        <div className="listing-detail-copy">
          <p className="listing-category">
          {[listing.category.name, listing.subcategory?.name].filter(Boolean).join(' / ')}
          </p>
          <h1>{listing.title}</h1>
          {listing.listing_status === 'sold' && (
            <Badge className="listing-sold-badge" variant="warning">Sold · recently</Badge>
          )}
          <p className="listing-price">{formatPrice(listing.price)}</p>
          <p className="listing-meta">
            Condition: {CONDITION_LABELS[listing.condition_rating]}
            {listing.listing_status === 'available' && ` · ${listing.quantity_available} available`}
          </p>
          <p className="listing-description">{listing.description}</p>
          <div className="seller-summary">
            <Link className="seller-summary-avatar" to={`/sellers/${listing.seller.id}`} aria-label={`View ${listing.seller.first_name}'s profile`}>
              {listing.seller.profile_photo_url
                ? <img src={listing.seller.profile_photo_url} alt="" />
                : <span aria-hidden="true">{listing.seller.first_name?.charAt(0) || '?'}</span>}
            </Link>
            <Link className="seller-summary-name" to={`/sellers/${listing.seller.id}`}><strong>{listing.seller.first_name} {listing.seller.last_name}</strong></Link>
            {listing.seller.is_verified && <Badge variant="success">Verified WMSU student</Badge>}
            <RatingSummary seller={listing.seller} />
          </div>
          <TrustWarning risk={listing.seller.risk} compact />
          {adminPreview && (
            <p className="account-notice" role="status">
              Admin preview: this listing is view-only. Buying, messaging, and reporting are unavailable.
            </p>
          )}
          {!adminPreview && viewerChecked && needsVerification && (
            <p className="account-notice" role="note">
              Your account is limited to browsing until it is fully verified.
              {' '}
              <Link className="text-link" to="/account">Complete verification</Link>
              {' '}to message sellers or buy items.
            </p>
          )}
          {!adminPreview && messageError && !purchaseOpen && <p className="form-error" role="alert">{messageError}</p>}
          {!adminPreview && viewerChecked && Number(listing.seller.id) !== Number(viewer?.id) && (
            listing.listing_status === 'available' ? (
              <>
                <section className="listing-purchase-action" aria-labelledby="listing-purchase-heading">
                  <h2 id="listing-purchase-heading">Ready to buy?</h2>
                  <p>Each request is for one item at the listed price. {listing.quantity_available} available.</p>
                  <Button onClick={openPurchaseDialog} disabled={buying}>
                    Buy now · {formatPrice(listing.price)}
                  </Button>
                </section>
                <form className="listing-message-form" onSubmit={startConversation}>
                  <p>Have a question first? Message the seller before starting a purchase.</p>
                  <FormField label="Your message">
                    <TextArea
                      name="message_text"
                      value={messageText}
                      onChange={(event) => setMessageText(event.target.value)}
                      placeholder="Hi, is this item still available?"
                      maxLength="2000"
                      rows="3"
                      required
                    />
                  </FormField>
                  <Button type="submit" disabled={sendingMessage || !messageText.trim()}>
                    {sendingMessage ? 'Opening conversation…' : 'Message seller'}
                  </Button>
                  <Button variant="ghost" className="listing-report-button" onClick={() => setReportOpen(true)}>Report listing</Button>
                </form>
                <Modal
                  open={purchaseOpen}
                  onClose={() => {
                    if (!buying) setPurchaseOpen(false)
                  }}
                  title="Start purchase request?"
                  actions={(
                    <>
                      <Button variant="secondary" onClick={() => setPurchaseOpen(false)} disabled={buying}>Not yet</Button>
                      <Button onClick={startPurchase} disabled={buying}>
                        {buying ? 'Starting request…' : 'Confirm purchase request'}
                      </Button>
                    </>
                  )}
                >
                  <p>
                    This requests one item for <strong>{formatPrice(listing.price)}</strong>. No payment is taken.
                    You and the seller will confirm the same meetup details before meeting.
                  </p>
                  {messageError && <p className="form-error" role="alert">{messageError}</p>}
                </Modal>
                <Modal
                  open={reportOpen}
                  onClose={() => {
                    if (!sendingReport) closeReport()
                  }}
                  title={reportSubmitted ? 'Report submitted' : 'Report this listing'}
                  actions={!reportSubmitted && (
                    <>
                      <Button variant="secondary" onClick={closeReport} disabled={sendingReport}>Cancel</Button>
                      <Button type="submit" form="listing-report-form" disabled={sendingReport || !reportReason || !reportDescription.trim()}>
                        {sendingReport ? 'Submitting…' : 'Submit report'}
                      </Button>
                    </>
                  )}
                >
                  {reportSubmitted ? (
                    <p role="status">Thank you. Your report has been sent to the admin team for review.</p>
                  ) : (
                    <form id="listing-report-form" onSubmit={submitListingReport}>
                      <p>Use this form to flag a listing that may violate campus marketplace rules. Admins will review your report.</p>
                      <FormField label="Reason">
                        <SelectInput value={reportReason} onChange={(event) => setReportReason(event.target.value)} required>
                          <option value="">Choose a reason</option>
                          <option value="Spam or misleading listing">Spam or misleading listing</option>
                          <option value="Prohibited item">Prohibited item</option>
                          <option value="Inappropriate content">Inappropriate content</option>
                          <option value="Safety concern">Safety concern</option>
                          <option value="Other">Other</option>
                        </SelectInput>
                      </FormField>
                      <FormField label="Details" hint="Do not include private contact or account information.">
                        <TextArea
                          value={reportDescription}
                          onChange={(event) => setReportDescription(event.target.value)}
                          maxLength="5000"
                          rows="5"
                          required
                        />
                      </FormField>
                      <FormField label="Evidence file (optional)">
                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(event) => setReportEvidence(event.target.files?.[0] || null)} />
                      </FormField>
                      {reportError && <p className="form-error" role="alert">{reportError}</p>}
                    </form>
                  )}
                  {reportSubmitted && <Button onClick={closeReport}>Done</Button>}
                </Modal>
              </>
            ) : (
              <p className="status-detail" role="status">
                This item has been sold. Its marketplace listing will be removed after the 10-minute visibility period.
              </p>
            )
          )}
          {!adminPreview && viewerChecked && Number(listing.seller.id) === Number(viewer?.id) && (
            <p className="status-detail">This is your listing.</p>
          )}
        </div>
      </article>
      <Modal
        open={selectedImage !== null}
        onClose={() => setSelectedImage(null)}
        title={`${listing.title} photo`}
        className="listing-image-modal"
      >
        {selectedImage && <img src={selectedImage.url} alt={listing.title} />}
      </Modal>
      <VerificationRequiredModal
        open={verificationPromptOpen}
        onClose={() => setVerificationPromptOpen(false)}
        emailVerified={Boolean(viewer?.email_verified)}
      />
    </main>
  )
}

export function ListingDetailRoute() {
  const { listingId } = useParams()
  return <ListingDetailPage key={listingId} />
}

