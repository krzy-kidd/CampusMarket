import { useState } from 'react'
import api from '../../lib/api.js'
import { getErrorMessage } from '../../lib/http.js'

export function ReviewModeration({ records, busy, onUpdate }) {
  const [historyByReview, setHistoryByReview] = useState({})
  const [historyErrorByReview, setHistoryErrorByReview] = useState({})
  const [loadingHistoryId, setLoadingHistoryId] = useState(null)

  async function showHistory(reviewId) {
    setLoadingHistoryId(reviewId)
    setHistoryErrorByReview((current) => ({ ...current, [reviewId]: '' }))
    try {
      const { data } = await api.get(`/api/auth/admin/reviews/${reviewId}/history`)
      setHistoryByReview((current) => ({ ...current, [reviewId]: data.history }))
    } catch (requestError) {
      setHistoryErrorByReview((current) => ({ ...current, [reviewId]: getErrorMessage(requestError) }))
    } finally {
      setLoadingHistoryId(null)
    }
  }

  function moderate(review, action) {
    const reason = window.prompt(`Reason to ${action} this review:`)
    if (!reason?.trim()) return
    onUpdate(`reviews/${review.id}`, { action, reason: reason.trim() })
  }

  return (
    <>
      <h2>Review moderation</h2>
      <div className="admin-record-list">
        {records.map((review) => (
          <article className="admin-record" key={review.id}>
            <h3>{review.rating}/5 <span className="status-pill">{review.moderation_status}</span></h3>
            <p>From {review.reviewer?.first_name} {review.reviewer?.last_name} to {review.reviewed_user?.first_name} {review.reviewed_user?.last_name}</p>
            <p>{review.comment || 'No written comment.'}</p>
            {review.moderation_reason && <p>Moderation note: {review.moderation_reason}</p>}
            <p>{review.moderation_history_count || 0} moderation actions recorded</p>
            <div className="admin-actions">
              {review.moderation_status !== 'hidden' && review.moderation_status !== 'removed' && <button type="button" disabled={busy} onClick={() => moderate(review, 'hidden')}>Hide</button>}
              {review.moderation_status !== 'removed' && <button type="button" className="danger-button" disabled={busy} onClick={() => moderate(review, 'removed')}>Remove</button>}
              {review.moderation_status !== 'visible' && <button type="button" disabled={busy} onClick={() => moderate(review, 'restored')}>Restore</button>}
              <button type="button" disabled={busy || loadingHistoryId === review.id} onClick={() => showHistory(review.id)}>
                {loadingHistoryId === review.id ? 'Loading history…' : 'View history'}
              </button>
            </div>
            {historyErrorByReview[review.id] && <p className="form-error" role="alert">{historyErrorByReview[review.id]}</p>}
            {historyByReview[review.id]?.map((entry, index) => (
              <p key={`${entry.created_at}-${index}`}>{entry.action} by {entry.admin_first_name} {entry.admin_last_name}: {entry.reason}</p>
            ))}
          </article>
        ))}
        {!records.length && <p className="status-detail">No reviews found.</p>}
      </div>
    </>
  )
}

