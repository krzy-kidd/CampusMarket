import { useEffect, useState } from 'react'
import { Link, useNavigate, useOutletContext, useParams } from 'react-router-dom'
import { Badge, Button, FormField, TextArea, TextInput } from '../components/ui.jsx'
import api, { apiUrl } from '../lib/api.js'
import { formatDateTime, formatPrice } from '../lib/formatters.js'
import { getErrorMessage } from '../lib/http.js'
import { PAYMENT_METHOD_LABELS, signInFor, STATUS_LABELS } from '../lib/transactionUtils.js'
import { MeetupForm } from '../components/transaction/MeetupForm.jsx'
import useVisiblePolling from '../lib/useVisiblePolling.js'





function meetupDraft(transaction, campusLocations) {
  const selectedLocation = campusLocations.find((location) => String(location.id) === String(transaction.meetup_location_id))
  const hasCustomLocation = !selectedLocation && Boolean(transaction.meetup_location?.trim())
  return {
    meetup_date: transaction.meetup_date || '',
    meetup_time: transaction.meetup_time || '',
    meetup_location_id: selectedLocation ? String(selectedLocation.id) : (hasCustomLocation ? 'other' : ''),
    meetup_location: selectedLocation ? '' : transaction.meetup_location || '',
  }
}

function hasMeetupTimeArrived(transaction, currentTime) {
  const meetupTimestamp = Date.parse(transaction.meetup_at || '')
  return Number.isFinite(meetupTimestamp) && currentTime >= meetupTimestamp
}

export function TransactionDetailPage() {
  const { transactionId } = useParams()
  const navigate = useNavigate()
  const { adminPreview = false } = useOutletContext() || {}
  const [transaction, setTransaction] = useState(null)
  const [meetup, setMeetup] = useState({ meetup_date: '', meetup_time: '', meetup_location_id: '', meetup_location: '' })
  const [paymentMethodDraft, setPaymentMethodDraft] = useState('')
  const [campusLocations, setCampusLocations] = useState([])
  const [reviewDraft, setReviewDraft] = useState({ rating: '5', comment: '' })
  const [dispute, setDispute] = useState({ reason: '', description: '', evidence: null })
  const [cancellationReason, setCancellationReason] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [cancelOpen, setCancelOpen] = useState(false)
  const [rescheduleOpen, setRescheduleOpen] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)
  const [currentTime, setCurrentTime] = useState(() => Date.now())

  useEffect(() => {
    let active = true
    const controller = new AbortController()
    Promise.all([
      api.get(`/api/auth/transactions/${transactionId}`, { signal: controller.signal }),
      api.get('/api/auth/campus-meetup-locations', { signal: controller.signal }),
    ])
      .then(([{ data }, { data: locationsData }]) => {
        if (!active) return
        setTransaction(data.transaction)
        setPaymentMethodDraft(data.transaction.payment_method || '')
        setCampusLocations(locationsData.campus_locations || [])
        window.dispatchEvent(new CustomEvent('recreo:transactions-updated'))
        setMeetup(meetupDraft(data.transaction, locationsData.campus_locations || []))
        setError('')
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) {
          signInFor(`/transactions/${transactionId}`, navigate)
        } else {
          setError(getErrorMessage(requestError))
        }
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
      controller.abort()
    }
  }, [navigate, reloadKey, transactionId])

  useVisiblePolling(async (signal) => {
    if (busy) return
    const { data } = await api.get(`/api/auth/transactions/${transactionId}`, { cache: false, signal })
    const statusChanged = data.transaction.transaction_status !== transaction?.transaction_status
    setMeetup((current) => {
      const draftMatchesServer = current.meetup_date === (transaction?.meetup_date || '')
        && current.meetup_time === (transaction?.meetup_time || '')
        && (transaction?.meetup_location_id
          ? current.meetup_location_id === String(transaction.meetup_location_id)
          : (current.meetup_location_id === '' || current.meetup_location_id === 'other')
            && current.meetup_location === (transaction?.meetup_location || ''))
      return draftMatchesServer ? meetupDraft(data.transaction, campusLocations) : current
    })
    setTransaction(data.transaction)
    setPaymentMethodDraft((current) => current === (transaction?.payment_method || '')
      ? (data.transaction.payment_method || '')
      : current)
    if (statusChanged) {
      window.dispatchEvent(new CustomEvent('recreo:transactions-updated'))
    }
  }, 12000, transactionId)

  useEffect(() => {
    const meetupTimestamp = Date.parse(transaction?.meetup_at || '')
    if (!Number.isFinite(meetupTimestamp)) return undefined

    const updateCurrentTime = () => setCurrentTime(Date.now())
    const timerId = window.setTimeout(updateCurrentTime, Math.max(0, meetupTimestamp - Date.now()) + 1000)
    window.addEventListener('focus', updateCurrentTime)
    document.addEventListener('visibilitychange', updateCurrentTime)

    return () => {
      window.clearTimeout(timerId)
      window.removeEventListener('focus', updateCurrentTime)
      document.removeEventListener('visibilitychange', updateCurrentTime)
    }
  }, [transaction?.meetup_at])

  async function performAction(action, payload = {}) {
    if (adminPreview) return
    setBusy(true)
    setError('')
    try {
      const { data } = await api.post(
        `/api/auth/transactions/${transactionId}/${action}`,
        payload,
        action === 'dispute' ? { headers: { 'Content-Type': 'multipart/form-data' } } : undefined,
      )
      setTransaction(data.transaction)
      setPaymentMethodDraft(data.transaction.payment_method || '')
      window.dispatchEvent(new CustomEvent('recreo:transactions-updated'))
      setMeetup(meetupDraft(data.transaction, campusLocations))
      if (action === 'reviews') setReviewDraft({ rating: '5', comment: '' })
      if (action === 'dispute') setDispute({ reason: '', description: '', evidence: null })
      setCancelOpen(false)
      setCancellationReason('')
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/transactions/${transactionId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setBusy(false)
    }
  }

  async function hideCompletedTransaction() {
    if (adminPreview) return
    if (busy || !window.confirm('Remove this completed transaction from your history? It will remain visible to the other participant.')) {
      return
    }

    setBusy(true)
    setError('')
    try {
      await api.post(`/api/auth/transactions/${transactionId}/hide-from-history`)
      window.dispatchEvent(new CustomEvent('recreo:transactions-updated'))
      navigate('/transactions', { replace: true })
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/transactions/${transactionId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setBusy(false)
    }
  }

  if (loading) {
    return <main className="marketplace-shell"><p className="marketplace-loading" role="status">Loading transaction…</p></main>
  }
  if (error && !transaction) {
    return (
      <main className="marketplace-shell transaction-shell">
        <section className="marketplace-empty marketplace-error-state">
          <h1>Transaction unavailable</h1>
          <p role="alert">{error}</p>
          <Button
            variant="secondary"
            onClick={() => {
              setError('')
              setLoading(true)
              setReloadKey((key) => key + 1)
            }}
          >
            Try again
          </Button>
          <Link className="secondary-link" to="/transactions">Back to transactions</Link>
        </section>
      </main>
    )
  }
  if (!transaction) return null

  const isPending = transaction.transaction_status === 'pending_agreement'
  const isMeetupArranged = transaction.transaction_status === 'meetup_arranged'
  const isSeller = transaction.current_user_role === 'seller'
  const hasUnlockRequest = Boolean(transaction.seller_unlock_requested_at && transaction.buyer_unlock_response_deadline)
  const participantId = isSeller ? transaction.seller.id : transaction.buyer.id
  const hasCancellationRequest = transaction.cancellation_requested_by !== null
  const cancellationRequestedByMe = Number(transaction.cancellation_requested_by) === Number(participantId)
  const canCancel = !hasCancellationRequest
    && !hasUnlockRequest
    && !transaction.buyer_completion_confirmed_at
    && !transaction.seller_completion_confirmed_at
    && !transaction.buyer_payment_confirmed_at
    && !transaction.seller_payment_confirmed_at
    && (isPending || (isMeetupArranged && !isSeller))
  const ownMeetupConfirmed = Boolean(
    isSeller ? transaction.seller_meetup_confirmed_at : transaction.buyer_meetup_confirmed_at,
  )
  const otherMeetupConfirmed = Boolean(
    isSeller ? transaction.buyer_meetup_confirmed_at : transaction.seller_meetup_confirmed_at,
  )
  const ownCompletionConfirmed = Boolean(
    isSeller ? transaction.seller_completion_confirmed_at : transaction.buyer_completion_confirmed_at,
  )
  const anyCompletionConfirmed = Boolean(
    transaction.buyer_completion_confirmed_at || transaction.seller_completion_confirmed_at,
  )
  const ownPaymentMethodConfirmed = Boolean(
    isSeller ? transaction.seller_payment_method_confirmed_at : transaction.buyer_payment_method_confirmed_at,
  )
  const buyerPaymentMethodConfirmed = Boolean(transaction.buyer_payment_method_confirmed_at)
  const sellerPaymentMethodConfirmed = Boolean(transaction.seller_payment_method_confirmed_at)
  const bothPaymentMethodsConfirmed = buyerPaymentMethodConfirmed && sellerPaymentMethodConfirmed
  const ownPaymentConfirmed = Boolean(
    isSeller ? transaction.seller_payment_confirmed_at : transaction.buyer_payment_confirmed_at,
  )
  const buyerPaymentConfirmed = Boolean(transaction.buyer_payment_confirmed_at)
  const sellerPaymentConfirmed = Boolean(transaction.seller_payment_confirmed_at)
  const anyPaymentConfirmed = buyerPaymentConfirmed || sellerPaymentConfirmed
  const bothPaymentConfirmed = buyerPaymentConfirmed && sellerPaymentConfirmed
  const meetupTimeArrived = hasMeetupTimeArrived(transaction, currentTime)
  const displayStatus = hasCancellationRequest
    ? 'Cancellation requested'
    : isMeetupArranged && meetupTimeArrived && !hasUnlockRequest
      ? 'Scheduled meetup time arrived'
      : STATUS_LABELS[transaction.transaction_status] || transaction.transaction_status
  const otherParticipant = isSeller ? transaction.buyer : transaction.seller
  const ownReview = transaction.reviews.find((review) => Number(review.reviewer_id) === Number(participantId))
  const otherReview = transaction.reviews.find((review) => Number(review.reviewer_id) !== Number(participantId))
  const reviewedParticipant = isSeller ? transaction.buyer : transaction.seller

  return (
    <main className="marketplace-shell transaction-shell">
      <section className="transaction-detail">
        <header className="transaction-detail-header">
          <div>
            <p className="eyebrow">Purchase agreement</p>
            <h1>{transaction.listing.title}</h1>
            <p className="transaction-other-participant">
              <span className="transaction-participant-avatar" aria-hidden="true">
                {otherParticipant.profile_photo_url
                  ? <img src={otherParticipant.profile_photo_url} alt="" />
                  : otherParticipant.first_name?.charAt(0) || '?'}
              </span>
              {transaction.current_user_role === 'buyer' ? 'Seller: ' : 'Buyer: '}
              <Link to={`/sellers/${otherParticipant.id}`}>
                {otherParticipant.first_name} {otherParticipant.last_name}
              </Link>
            </p>
          </div>
          <Badge variant={transaction.transaction_status === 'completed' ? 'success' : 'neutral'}>
            {displayStatus}
          </Badge>
        </header>

        {adminPreview && (
          <p className="account-notice" role="status">
            Read-only admin preview: transaction controls are disabled. This record is visible only because your admin account is a participant.
          </p>
        )}
        <fieldset
          className="preview-readonly-controls"
          disabled={adminPreview}
          aria-label="Transaction details and actions"
        >
        <section className="transaction-summary">
          <span>Agreed fixed price</span>
          <strong>{formatPrice(transaction.agreed_price)}</strong>
        </section>

        {error && <p className="form-error" role="alert">{error}</p>}

        {hasCancellationRequest && (
          <section className="transaction-notice" role="status">
            {cancellationRequestedByMe ? (
              <>
                <strong>You requested cancellation.</strong>
                <p>Waiting for {otherParticipant.first_name} to respond. The transaction remains active and the listing stays reserved.</p>
              </>
            ) : (
              <>
                <strong>{otherParticipant.first_name} requested cancellation.</strong>
                <p>
                  Reason: {transaction.cancellation_request_reason || 'No reason provided.'}
                  {' '}Accepting releases the listing; declining keeps the transaction active.
                </p>
                <div className="transaction-form-actions">
                  <Button
                    disabled={busy}
                    onClick={() => performAction('cancel-response', { decision: 'accept' })}
                  >
                    {busy ? 'Saving…' : 'Accept cancellation'}
                  </Button>
                  <Button
                    variant="secondary"
                    disabled={busy}
                    onClick={() => performAction('cancel-response', { decision: 'decline' })}
                  >
                    Decline and continue
                  </Button>
                </div>
              </>
            )}
          </section>
        )}

        {!hasCancellationRequest && isPending && (
          <section className="transaction-step">
            <h2>Arrange a meetup</h2>
            <p>
              {ownMeetupConfirmed
                ? `Your confirmation is saved. Waiting for ${otherParticipant.first_name} to confirm these same details.`
                : 'Choose a future time and a public campus meetup spot. Both participants must confirm the same details.'}
            </p>
            {(transaction.meetup_date || transaction.meetup_time || transaction.meetup_location) && (
              <div className="transaction-confirmations">
                <p>Buyer: {transaction.buyer_meetup_confirmed_at ? 'Confirmed' : 'Needs to confirm'}</p>
                <p>Seller: {transaction.seller_meetup_confirmed_at ? 'Confirmed' : 'Needs to confirm'}</p>
                {otherMeetupConfirmed && !ownMeetupConfirmed && (
                  <p>{otherParticipant.first_name} confirmed these details. Your confirmation is needed next.</p>
                )}
              </div>
            )}
            <MeetupForm
              meetup={meetup}
              setMeetup={setMeetup}
              campusLocations={campusLocations}
              performAction={performAction}
              busy={busy}
              ownMeetupConfirmed={ownMeetupConfirmed}
            />
          </section>
        )}

        {!hasCancellationRequest && isMeetupArranged && (
          <section className="transaction-step">
            <h2>{meetupTimeArrived ? 'Scheduled meetup time arrived' : 'Meetup arranged'}</h2>
            <p>Meet at the agreed time and public location. If you did not meet, either participant can propose a new plan; both must confirm it before handoff confirmation is available.</p>
            <dl className="meetup-details">
              <div><dt>Date</dt><dd>{transaction.meetup_date}</dd></div>
              <div><dt>Time</dt><dd>{transaction.meetup_time}</dd></div>
              <div><dt>Location</dt><dd>{transaction.meetup_location}</dd></div>
            </dl>
            <section className="transaction-payment-plan" aria-labelledby="transaction-payment-heading">
              <h3 id="transaction-payment-heading">Payment plan</h3>
              <p>RECREO does not process, hold, or guarantee payments. Pay the other participant directly and verify any transfer in your own bank or e-wallet app. Never share passwords, PINs, one-time codes, or full card details.</p>
              <p>
                {transaction.payment_method
                  ? `Proposed method: ${PAYMENT_METHOD_LABELS[transaction.payment_method] || transaction.payment_method}`
                  : 'Choose a payment method. Both participants must confirm the same method.'}
              </p>
              <div className="transaction-confirmations">
                <p>Buyer payment method: {buyerPaymentMethodConfirmed ? 'Confirmed' : 'Waiting'}</p>
                <p>Seller payment method: {sellerPaymentMethodConfirmed ? 'Confirmed' : 'Waiting'}</p>
              </div>
              {!anyPaymentConfirmed && !anyCompletionConfirmed && (
                <form
                  className="transaction-form"
                  onSubmit={(event) => {
                    event.preventDefault()
                    performAction('payment-method', { payment_method: paymentMethodDraft })
                  }}
                >
                  <FormField label="Payment method">
                    <select
                      className="ui-input ui-select"
                      value={paymentMethodDraft}
                      onChange={(event) => setPaymentMethodDraft(event.target.value)}
                      required
                    >
                      <option value="">Choose a method</option>
                      <option value="cash">Cash at meetup</option>
                      <option value="bank_transfer">Bank transfer</option>
                      <option value="e_wallet">E-wallet</option>
                    </select>
                  </FormField>
                  {transaction.payment_method && transaction.payment_method !== paymentMethodDraft && (
                    <p className="transaction-handoff-note">Changing the proposed method resets the other participant’s method confirmation.</p>
                  )}
                  <Button type="submit" disabled={busy || !paymentMethodDraft || (ownPaymentMethodConfirmed && paymentMethodDraft === transaction.payment_method)}>
                    {busy
                      ? 'Saving…'
                      : ownPaymentMethodConfirmed && paymentMethodDraft === transaction.payment_method
                        ? 'Payment method confirmed'
                        : paymentMethodDraft === transaction.payment_method
                          ? 'Confirm payment method'
                          : 'Propose payment method'}
                  </Button>
                </form>
              )}
              {bothPaymentMethodsConfirmed && (
                <>
                  <div className="transaction-confirmations">
                    <p>Buyer payment: {buyerPaymentConfirmed ? 'Confirmed sent' : 'Waiting'}</p>
                    <p>Seller payment: {sellerPaymentConfirmed ? 'Confirmed received' : 'Waiting'}</p>
                  </div>
                  {!ownPaymentConfirmed && (
                    <Button disabled={busy} onClick={() => performAction('payment-confirmation')}>
                      {isSeller ? 'Confirm I received payment' : 'Confirm I sent payment'}
                    </Button>
                  )}
                  {ownPaymentConfirmed && !bothPaymentConfirmed && (
                    <p className="transaction-handoff-note" role="status">
                      {isSeller ? 'You confirmed receipt of payment.' : 'You confirmed sending payment.'} Waiting for {otherParticipant.first_name} to confirm their side.
                    </p>
                  )}
                </>
              )}
            </section>
            {!anyCompletionConfirmed && !anyPaymentConfirmed && !hasUnlockRequest && (
              <>
                {!rescheduleOpen ? (
                  <Button
                    variant="secondary"
                    disabled={busy}
                    onClick={() => setRescheduleOpen(true)}
                  >
                    Change meetup details
                  </Button>
                ) : (
                  <>
                    <p>Proposing a change reopens meetup confirmation. The other participant must confirm the new details before the transaction returns to Meetup arranged.</p>
                    <MeetupForm
                      meetup={meetup}
                      setMeetup={setMeetup}
                      campusLocations={campusLocations}
                      performAction={performAction}
                      busy={busy}
                      ownMeetupConfirmed={ownMeetupConfirmed}
                      rescheduling
                    />
                    <Button
                      type="button"
                      variant="secondary"
                      disabled={busy}
                      onClick={() => {
                        setRescheduleOpen(false)
                        setMeetup(meetupDraft(transaction, campusLocations))
                      }}
                    >
                      Keep current meetup
                    </Button>
                  </>
                )}
              </>
            )}
            {anyCompletionConfirmed && (
              <p className="transaction-handoff-note" role="status">
                A participant has already confirmed the handoff, so meetup details cannot be changed. Report a problem if the exchange did not happen as planned.
              </p>
            )}
            {anyPaymentConfirmed && !anyCompletionConfirmed && (
              <p className="transaction-handoff-note" role="status">
                A participant has confirmed payment, so meetup details cannot be changed. Report a problem if the exchange plan needs attention.
              </p>
            )}
            <div className="transaction-confirmations">
              <p>Buyer completion: {transaction.buyer_completion_confirmed_at ? 'Confirmed' : 'Waiting'}</p>
              <p>Seller completion: {transaction.seller_completion_confirmed_at ? 'Confirmed' : 'Waiting'}</p>
            </div>
            <p>
              {ownCompletionConfirmed
                ? `You confirmed the handoff. Waiting for ${otherParticipant.first_name} to confirm.`
                : 'After meeting and exchanging the item, confirm the handoff here. Both participants must confirm the handoff and payment to complete the transaction.'}
            </p>
            {anyCompletionConfirmed && bothPaymentConfirmed && (
              <p className="transaction-handoff-note" role="status">Both payment confirmations are recorded. The transaction will complete after both handoff confirmations.</p>
            )}
            {anyCompletionConfirmed && !bothPaymentConfirmed && (
              <p className="transaction-handoff-note" role="status">Handoff confirmations alone do not complete this transaction. Both participants must also confirm payment.</p>
            )}
            {!bothPaymentMethodsConfirmed && !anyCompletionConfirmed && (
              <p className="transaction-handoff-note" role="status">Both participants must agree on the payment method before confirming item handoff.</p>
            )}
            {!meetupTimeArrived && !ownCompletionConfirmed && (
              <p className="transaction-handoff-note" role="status">
                Handoff confirmation becomes available at or after the scheduled meetup date and time.
              </p>
            )}
            <Button
              disabled={busy || ownCompletionConfirmed || hasUnlockRequest || !meetupTimeArrived || !bothPaymentMethodsConfirmed}
              onClick={() => performAction('complete')}
            >
              {busy ? 'Saving…' : ownCompletionConfirmed ? 'Handoff confirmed' : meetupTimeArrived ? 'Confirm item handoff' : 'Available at meetup time'}
            </Button>

            <div className="transaction-unlock">
              <h3>Listing release request</h3>
              {hasUnlockRequest ? (
                transaction.current_user_role === 'buyer' ? (
                  <>
                    <p>The seller asked to release the listing. Respond by {formatDateTime(transaction.buyer_unlock_response_deadline)}. Accepting releases the listing; declining keeps the meetup arranged. No response by the deadline cancels the transaction.</p>
                    <div className="transaction-form-actions">
                      <Button disabled={busy} onClick={() => performAction('unlock-response', { decision: 'accept' })}>Accept release</Button>
                      <Button variant="secondary" disabled={busy} onClick={() => performAction('unlock-response', { decision: 'decline' })}>Decline and keep meetup</Button>
                    </div>
                  </>
                ) : (
                  <p>Your release request is awaiting the buyer until {formatDateTime(transaction.buyer_unlock_response_deadline)}. If the buyer does not respond by then, the listing will be released automatically.</p>
                )
              ) : isSeller && !anyCompletionConfirmed && !anyPaymentConfirmed ? (
                <>
                  <p>Requesting release gives the buyer the configured response window to decline and keep the meetup. Acceptance or no response cancels the transaction and releases the listing.</p>
                  <Button variant="secondary" disabled={busy} onClick={() => performAction('unlock-request')}>Request to release listing</Button>
                </>
              ) : (
                <p>A payment or handoff confirmation prevents release requests. Report a problem if the transaction cannot continue.</p>
              )}
            </div>

            <form
              className="transaction-form transaction-dispute-form"
              onSubmit={(event) => {
                event.preventDefault()
                const evidenceForm = new FormData()
                evidenceForm.append('reason', dispute.reason)
                evidenceForm.append('description', dispute.description)
                if (dispute.evidence) evidenceForm.append('evidence', dispute.evidence)
                performAction('dispute', evidenceForm)
              }}
            >
              <h3>Report a problem</h3>
              <p>Reporting pauses this transaction until an administrator reviews it.</p>
              <FormField label="Reason">
                <TextInput
                  value={dispute.reason}
                  onChange={(event) => setDispute({ ...dispute, reason: event.target.value })}
                  minLength="3"
                  maxLength="150"
                  required
                />
              </FormField>
              <FormField label="What happened?">
                <TextArea
                  value={dispute.description}
                  onChange={(event) => setDispute({ ...dispute, description: event.target.value })}
                  minLength="10"
                  maxLength="5000"
                  rows="4"
                  required
                />
              </FormField>
              <FormField label="Evidence photo or PDF (optional)">
                <input
                  type="file"
                  accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                  onChange={(event) => setDispute({ ...dispute, evidence: event.target.files?.[0] || null })}
                />
              </FormField>
              <p className="status-detail">Evidence is private and available to both transaction participants and authorized admins. JPG, PNG, or PDF up to 5 MB.</p>
              <Button type="submit" variant="danger" disabled={busy}>
                {busy ? 'Submitting…' : 'Submit dispute'}
              </Button>
            </form>
          </section>
        )}

        {transaction.transaction_status === 'disputed' && (
          <section className="transaction-step" role="status">
            <h2>Transaction under review</h2>
            <p>The listing remains reserved while an administrator reviews the report. Transaction actions are paused.</p>
            {transaction.dispute && (
              <div className="transaction-dispute-summary">
                <strong>{transaction.dispute.reason}</strong>
                <p>{transaction.dispute.description}</p>
                <p>Report status: {transaction.dispute.report_status.replaceAll('_', ' ')}</p>
                {transaction.dispute.has_evidence && (
                  <a href={apiUrl(`/api/auth/transactions/${transaction.id}/dispute/evidence`)} target="_blank" rel="noreferrer">
                    Open private dispute evidence
                  </a>
                )}
              </div>
            )}
          </section>
        )}

        {transaction.dispute?.resolution_notes && transaction.transaction_status !== 'disputed' && (
          <p className="transaction-notice" role="status">
            Dispute review: {transaction.dispute.resolution_notes}
          </p>
        )}

        {transaction.transaction_status === 'completed' && (
          <>
            <p className="transaction-notice" role="status">
              Both participants confirmed payment and item handoff. This listing is now marked as sold. RECREO does not process or guarantee payment.
            </p>
            <section className="transaction-reviews" aria-labelledby="transaction-reviews-heading">
              <h2 id="transaction-reviews-heading">Transaction reviews</h2>
              {ownReview ? (
                <article className="transaction-review-card">
                  {ownReview.moderation_status === 'visible' ? (
                    <>
                      <strong>Your review: {renderStars(ownReview.rating)} ({ownReview.rating}/5)</strong>
                      {ownReview.comment && <p>{ownReview.comment}</p>}
                    </>
                  ) : (
                    <>
                      <strong>Your review is not visible on public profiles.</strong>
                      <p>Status: {ownReview.moderation_status === 'removed' ? 'Removed' : 'Hidden'}</p>
                      <p>Reason: {ownReview.moderation_reason || 'Contact an administrator for details.'}</p>
                    </>
                  )}
                </article>
              ) : (
                <form
                  className="transaction-form transaction-review-form"
                  onSubmit={(event) => {
                    event.preventDefault()
                    performAction('reviews', {
                      rating: Number(reviewDraft.rating),
                      comment: reviewDraft.comment,
                    })
                  }}
                >
                  <h3>Review {reviewedParticipant.first_name}</h3>
                  <p>Your rating helps other students make informed decisions. You can submit one review for this completed transaction.</p>
                  <FormField label="Rating">
                    <select
                      className="ui-input ui-select"
                      value={reviewDraft.rating}
                      onChange={(event) => setReviewDraft({ ...reviewDraft, rating: event.target.value })}
                      required
                    >
                      <option value="5">5 - Excellent</option>
                      <option value="4">4 - Good</option>
                      <option value="3">3 - Okay</option>
                      <option value="2">2 - Poor</option>
                      <option value="1">1 - Very poor</option>
                    </select>
                  </FormField>
                  <FormField label="Comment (optional)">
                    <TextArea
                      value={reviewDraft.comment}
                      onChange={(event) => setReviewDraft({ ...reviewDraft, comment: event.target.value })}
                      maxLength="1000"
                      rows="3"
                    />
                  </FormField>
                  <Button type="submit" disabled={busy}>
                    {busy ? 'Submitting…' : 'Submit review'}
                  </Button>
                </form>
              )}
              {otherReview && (
                <article className="transaction-review-card">
                  <strong>
                    {otherReview.reviewer?.first_name || reviewedParticipant.first_name}’s review: {renderStars(otherReview.rating)} ({otherReview.rating}/5)
                  </strong>
                  {otherReview.comment && <p>{otherReview.comment}</p>}
                </article>
              )}
              {!otherReview && (
                <p className="transaction-review-note">The other participant has not submitted a review yet.</p>
              )}
            </section>
            <section className="transaction-cancel">
              <p>Remove this completed transaction from your history. It will remain in the other participant’s history.</p>
              <Button variant="secondary" disabled={busy} onClick={hideCompletedTransaction}>
                {busy ? 'Removing…' : 'Remove from my history'}
              </Button>
            </section>
          </>
        )}
        {transaction.transaction_status === 'cancelled' && (
          <p className="transaction-notice" role="status">
            This transaction was cancelled: {transaction.cancellation_reason}
          </p>
        )}

        {canCancel && (
          <section className="transaction-cancel">
            {!cancelOpen ? (
              <>
                <p>Cancellation needs approval from the other participant. The listing stays reserved until they respond.</p>
                <Button variant="secondary" onClick={() => setCancelOpen(true)}>
                  Request cancellation
                </Button>
              </>
              ) : (
              <form
                className="transaction-form"
                onSubmit={(event) => {
                  event.preventDefault()
                  performAction('cancel', { cancellation_reason: cancellationReason.trim() })
                }}
              >
                <FormField label="Reason for cancellation">
                  <TextArea
                    value={cancellationReason}
                    onChange={(event) => setCancellationReason(event.target.value)}
                    maxLength="1000"
                    rows="3"
                    required
                  />
                </FormField>
                <div className="transaction-form-actions">
                  <Button type="submit" variant="danger" disabled={busy || !cancellationReason.trim()}>
                    {busy ? 'Sending…' : 'Send cancellation request'}
                  </Button>
                  <Button type="button" variant="secondary" onClick={() => setCancelOpen(false)}>
                    Keep transaction
                  </Button>
                </div>
              </form>
            )}
          </section>
        )}

        <section className="transaction-history">
          <h2>Activity</h2>
          {transaction.events.length ? (
            <ol>
              {transaction.events.map((event) => (
                <li key={event.id}>
                  <strong>{event.actor ? `${event.actor.first_name} ${event.actor.last_name}` : 'RECREO'}</strong>
                  <p>{event.event_description}</p>
                  <time dateTime={event.created_at}>{formatDateTime(event.created_at)}</time>
                </li>
              ))}
            </ol>
          ) : <p>No activity recorded yet.</p>}
        </section>
        </fieldset>
      </section>
    </main>
  )
}

export function TransactionDetailRoute() {
  const { transactionId } = useParams()
  return <TransactionDetailPage key={transactionId} />
}

function renderStars(rating) {
  return `${'★'.repeat(rating)}${'☆'.repeat(5 - rating)}`
}
