import { useEffect, useState } from 'react'
import { Link, useOutletContext, useParams } from 'react-router-dom'
import api, { getCachedGet } from '../lib/api.js'
import { Badge, Button, Card, TextArea } from '../components/ui.jsx'
import TrustWarning from '../components/TrustWarning.jsx'

export default function SellerProfilePage() {
  const { sellerId } = useParams()
  const { adminPreview = false } = useOutletContext() || {}
  const cachedSeller = getCachedGet(`/api/users/${sellerId}`)?.data?.seller || null
  const [sellerState, setSellerState] = useState(() => ({ sellerId, seller: cachedSeller, error: '' }))
  const seller = sellerState.sellerId === sellerId ? sellerState.seller : cachedSeller
  const error = sellerState.sellerId === sellerId ? sellerState.error : ''
  const [reportReason, setReportReason] = useState('')
  const [reportDescription, setReportDescription] = useState('')
  const [reportEvidence, setReportEvidence] = useState(null)
  const [reportMessage, setReportMessage] = useState('')
  const [reportError, setReportError] = useState('')
  const [submittingReport, setSubmittingReport] = useState(false)

  useEffect(() => {
    let active = true
    api.get(`/api/users/${sellerId}`)
      .then(({ data }) => {
        if (active) setSellerState({ sellerId, seller: data.seller, error: '' })
      })
      .catch(() => {
        if (active) setSellerState({ sellerId, seller: null, error: 'This seller profile is unavailable.' })
      })
    return () => { active = false }
  }, [sellerId])

  async function submitReport(event) {
    event.preventDefault()
    if (submittingReport) return
    setReportError('')
    setReportMessage('')
    setSubmittingReport(true)
    try {
      const payload = new FormData()
      payload.append('reported_user_id', Number(sellerId))
      payload.append('reason', reportReason)
      payload.append('description', reportDescription.trim())
      if (reportEvidence) payload.append('evidence', reportEvidence)
      await api.post('/api/auth/reports', payload)
      setReportMessage('Your report was submitted for admin review.')
    } catch (requestError) {
      setReportError(requestError.response?.data?.message || 'The report could not be submitted.')
    } finally {
      setSubmittingReport(false)
    }
  }

  if (error) return <main className="page-shell"><Card><p role="alert">{error}</p></Card></main>
  if (!seller) return <main className="page-shell"><Card><p role="status">Loading seller profile…</p></Card></main>

  return (
    <main className="page-shell seller-profile-page">
      <Card as="section">
        <div className="seller-profile-heading">
          <div className="seller-profile-avatar">
            {seller.profile_photo_url
              ? <img src={seller.profile_photo_url} alt={`${seller.name}'s profile`} />
              : <span aria-hidden="true">{seller.name.split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('')}</span>}
          </div>
          <div>
            <h1>
              <span className="seller-profile-name">{seller.name}</span>
              {seller.is_verified && <Badge className="seller-profile-badge" variant="success">Verified WMSU student</Badge>}
            </h1>
            <p>{[seller.college, seller.course, seller.year_level].filter(Boolean).join(' · ') || 'WMSU student'}</p>
          </div>
        </div>
        <p>{seller.rating_count ? `★ ${Number(seller.rating_average).toFixed(1)} · ${seller.rating_count} reviews` : 'No reviews yet'}</p>
        <section className="seller-profile-trust" aria-label="Marketplace history">
          <h2>Marketplace history</h2>
          <dl>
            <div><dt>Completed sales</dt><dd>{seller.completed_sales_count}</dd></div>
            <div><dt>Completed purchases</dt><dd>{seller.completed_purchases_count}</dd></div>
            <div><dt>Cancelled transactions</dt><dd>{seller.cancelled_transactions_count}</dd></div>
          </dl>
          <p>Cancellation totals include transactions cancelled by either participant. RECREO does not assign fault.</p>
          {seller.is_repeat_seller && <Badge variant="success">Repeat seller · 2+ completed sales</Badge>}
        </section>
        <TrustWarning risk={seller.risk} />
        {!adminPreview && seller.can_report && !reportMessage && (
          <form onSubmit={submitReport}>
            <label>Report this seller
              <select value={reportReason} onChange={(event) => setReportReason(event.target.value)} required>
                <option value="">Choose a reason</option>
                {['Spam or misleading listing', 'Prohibited item', 'Inappropriate content', 'Safety concern', 'Other'].map((reason) => <option key={reason}>{reason}</option>)}
              </select>
            </label>
            <TextArea value={reportDescription} onChange={(event) => setReportDescription(event.target.value)} minLength={3} maxLength={5000} placeholder="Describe what happened" required />
            <label>Evidence file (optional)<input type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(event) => setReportEvidence(event.target.files?.[0] || null)} /></label>
            {reportError && <p role="alert">{reportError}</p>}
            <Button type="submit" disabled={submittingReport || !reportReason || !reportDescription.trim()}>
              {submittingReport ? 'Submitting report…' : 'Submit report'}
            </Button>
          </form>
        )}
        {reportMessage && <p role="status">{reportMessage}</p>}
      </Card>
      <section><h2>Available listings</h2><div className="seller-profile-listings">
        {seller.listings.map((listing) => (
          <Link className="seller-profile-listing" key={listing.id} to={`/listings/${listing.id}`}>
            {listing.images[0] && <img src={listing.images[0]} alt="" />}
            <strong>{listing.title}</strong><span>₱{Number(listing.price).toLocaleString()}</span>
          </Link>
        ))}
        {!seller.listings.length && <p>No active listings right now.</p>}
      </div></section>
      <section><h2>Reviews</h2><div className="seller-profile-reviews">
        {seller.reviews.map((review) => (
          <Card as="article" key={review.id}>
            <strong>{review.reviewer} · {review.rating}/5</strong>
            {review.comment && <p>{review.comment}</p>}
            <small>{new Date(review.created_at).toLocaleDateString()}</small>
          </Card>
        ))}
        {!seller.reviews.length && <p>No public reviews yet.</p>}
      </div></section>
    </main>
  )
}

export function SellerProfileRoute() {
  const { sellerId } = useParams()
  return <SellerProfilePage key={sellerId} />
}
