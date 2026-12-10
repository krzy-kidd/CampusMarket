import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useOutletContext, useParams } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Button, FormField, TextArea } from '../components/ui.jsx'
import api, { getCachedGet } from '../lib/api.js'
import { formatDateTime as formatMessageDate, formatPrice } from '../lib/formatters.js'
import { getErrorMessage } from '../lib/http.js'
import useVisiblePolling from '../lib/useVisiblePolling.js'
import useSession from '../components/useSession.js'
import VerificationRequiredModal from '../components/VerificationRequiredModal.jsx'
import { needsFullVerification } from '../lib/verification.js'
import { STATUS_LABELS, signInFor } from '../lib/transactionUtils.js'

const QUICK_REPLIES = [
  'Would you be available to meet at a public campus spot? Please suggest a time.',
  'I can meet at the Main Library Entrance. What date and time work for you?',
  'Could we reschedule? Please suggest another public campus location, date, and time.',
  'Can you confirm the item condition and what is included?',
]

export function MessagesPage() {
  const navigate = useNavigate()
  const { adminPreview = false } = useOutletContext() || {}
  const [conversations, setConversations] = useState(() => getCachedGet('/api/auth/conversations')?.data?.conversations || [])
  const [nextCursor, setNextCursor] = useState(() => getCachedGet('/api/auth/conversations')?.data?.next_cursor || null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(() => !getCachedGet('/api/auth/conversations'))
  const [loadingOlder, setLoadingOlder] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    let active = true
    api.get('/api/auth/conversations')
      .then(({ data }) => {
        if (active) {
          setConversations(data.conversations)
          setNextCursor(data.next_cursor)
        }
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) signInFor('/messages', navigate)
        else setError(getErrorMessage(requestError))
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => { active = false }
  }, [navigate, reloadKey])

  useVisiblePolling(async (signal) => {
    const { data } = await api.get('/api/auth/conversations', { cache: false, signal })
    setConversations((current) => {
      const existing = new Map(current.map((conversation) => [conversation.id, conversation]))
      for (const conversation of data.conversations) existing.set(conversation.id, conversation)
      return [...existing.values()].sort((left, right) => new Date(right.updated_at || right.last_message?.sent_at || 0) - new Date(left.updated_at || left.last_message?.sent_at || 0))
    })
  }, 15000, 'conversation-list')

  function retry() {
    setError('')
    setLoading(true)
    setReloadKey((key) => key + 1)
  }

  async function loadOlder() {
    if (!nextCursor || loadingOlder) return
    setLoadingOlder(true)
    setError('')
    try {
      const { data } = await api.get('/api/auth/conversations', {
        params: { cursor: nextCursor },
      })
      setConversations((current) => {
        const existingIds = new Set(current.map((conversation) => conversation.id))
        return [
          ...current,
          ...data.conversations.filter((conversation) => !existingIds.has(conversation.id)),
        ]
      })
      setNextCursor(data.next_cursor)
    } catch (requestError) {
      if (requestError.response?.status === 401) signInFor('/messages', navigate)
      else setError(getErrorMessage(requestError))
    } finally {
      setLoadingOlder(false)
    }
  }

  return (
    <main className="marketplace-shell messages-shell">
      <div className="messages-heading">
        <div>
          <p className="eyebrow">{adminPreview ? 'Admin account conversations' : 'Private conversations'}</p>
          <h1>Messages</h1>
          <p>{adminPreview ? 'Only conversations involving your admin account are shown.' : 'Talk directly with students about marketplace listings.'}</p>
        </div>
        <Link className="secondary-link" to="/marketplace">Browse marketplace</Link>
      </div>
      {adminPreview && (
        <p className="account-notice" role="status">
          Read-only admin preview: messages cannot be sent and opening conversations will not mark messages as read.
        </p>
      )}
      {loading ? (
        <p className="marketplace-loading" role="status">Loading your conversations…</p>
      ) : error && !conversations.length ? (
        <section className="marketplace-empty marketplace-error-state">
          <h2>Messages unavailable</h2>
          <p role="alert">{error}</p>
          <Button variant="secondary" onClick={retry}>Try again</Button>
        </section>
      ) : conversations.length ? (
        <>
          <section className="conversation-list" aria-label="Your conversations">
            {conversations.map((conversation) => (
              <Link
                className="conversation-card"
                key={conversation.id}
                to={`/messages/${conversation.id}`}
              >
                <span className="conversation-avatar" aria-hidden="true">
                  {conversation.participant.profile_photo_url
                    ? <img src={conversation.participant.profile_photo_url} alt="" />
                    : conversation.participant.first_name.slice(0, 1)}
                </span>
                <span className="conversation-copy">
                  <span className="conversation-card-heading">
                    <strong>{conversation.participant.first_name} {conversation.participant.last_name}</strong>
                    {conversation.unread_count > 0 && (
                      <span className="conversation-unread">
                        {conversation.unread_count} unread
                      </span>
                    )}
                  </span>
                  <span className="conversation-listing-title">
                    {conversation.listing.title}
                    {conversation.listing.listing_status !== 'available' && ' · No longer available'}
                  </span>
                  <span className="conversation-preview">
                    {conversation.last_message?.message_text || 'No messages yet'}
                  </span>
                </span>
                <span className="conversation-date">
                  {conversation.last_message && formatMessageDate(conversation.last_message.sent_at)}
                </span>
              </Link>
            ))}
          </section>
          {nextCursor && (
            <Button
              className="load-older-conversations"
              variant="secondary"
              disabled={loadingOlder}
              onClick={loadOlder}
            >
              {loadingOlder ? 'Loading…' : 'Load older conversations'}
            </Button>
          )}
          {error && <p className="form-error" role="alert">{error}</p>}
        </>
      ) : (
        <section className="marketplace-empty">
          <BrandLogo className="marketplace-empty-mark" alt="" aria-hidden="true" />
          <h2>No conversations yet</h2>
          <p>{adminPreview ? 'There are no conversations for this admin account.' : 'Open a listing and send the seller a message to start a private conversation.'}</p>
          <Link className="primary-link" to="/marketplace">Browse listings</Link>
        </section>
      )}
    </main>
  )
}

function MessageThreadPage() {
  const { conversationId } = useParams()
  const navigate = useNavigate()
  const { adminPreview = false } = useOutletContext() || {}
  const session = useSession()
  const [verificationPromptOpen, setVerificationPromptOpen] = useState(false)
  const [conversation, setConversation] = useState(null)
  const [messages, setMessages] = useState([])
  const [nextCursor, setNextCursor] = useState(null)
  const [messageText, setMessageText] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [loadingOlder, setLoadingOlder] = useState(false)
  const [requestingPurchase, setRequestingPurchase] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)
  const messagesEndRef = useRef(null)
  const shouldScrollToBottom = useRef(true)
  const hasActiveTransaction = Boolean(
    conversation?.transaction
    && ['pending_agreement', 'meetup_arranged', 'disputed'].includes(conversation.transaction.transaction_status),
  )
  const needsVerification = needsFullVerification(session.user) && !hasActiveTransaction

  useEffect(() => {
    let active = true
    const controller = new AbortController()
    api.get(`/api/auth/conversations/${conversationId}`, { signal: controller.signal })
      .then(({ data }) => {
        if (!active) return
        shouldScrollToBottom.current = true
        setConversation(data.conversation)
        setMessages([...data.messages].sort((left, right) => Number(left.id) - Number(right.id)))
        setNextCursor(data.next_cursor)
        setError('')
        window.dispatchEvent(new CustomEvent('recreo:messages-updated'))
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) {
          signInFor(`/messages/${conversationId}`, navigate)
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
  }, [conversationId, navigate, reloadKey])

  useVisiblePolling(async (signal) => {
    if (!conversation) return
    const { data } = await api.get(`/api/auth/conversations/${conversationId}`, { cache: false, signal })
    const existingMessageIds = new Set(messages.map((message) => Number(message.id)))
    const hasNewIncomingMessage = data.messages.some((message) => (
      Number(message.sender_id) === Number(data.conversation.participant.id)
      && !existingMessageIds.has(Number(message.id))
    ))
    setConversation(data.conversation)
    setMessages((current) => {
      const existing = new Map(current.map((message) => [message.id, message]))
      for (const message of data.messages) existing.set(message.id, message)
      return [...existing.values()].sort((left, right) => left.id - right.id)
    })
    if (hasNewIncomingMessage) {
      window.dispatchEvent(new CustomEvent('recreo:messages-updated'))
    }
  }, 10000, conversationId)

  useEffect(() => {
    if (!shouldScrollToBottom.current) return
    messagesEndRef.current?.scrollIntoView({ behavior: 'instant', block: 'end' })
    shouldScrollToBottom.current = false
  }, [messages])

  async function loadOlder() {
    if (!nextCursor || loadingOlder) return
    setLoadingOlder(true)
    setError('')
    try {
      const { data } = await api.get(
        `/api/auth/conversations/${conversationId}/messages`,
        { params: { cursor: nextCursor } },
      )
      setMessages((current) => {
        const existing = new Map(current.map((message) => [Number(message.id), message]))
        for (const message of data.messages) existing.set(Number(message.id), message)
        return [...existing.values()].sort((left, right) => Number(left.id) - Number(right.id))
      })
      setNextCursor(data.next_cursor)
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/messages/${conversationId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setLoadingOlder(false)
    }
  }

  async function sendMessage(event) {
    event.preventDefault()
    if (adminPreview) return
    if (needsVerification) {
      setVerificationPromptOpen(true)
      return
    }
    const cleanMessage = messageText.trim()
    if (!cleanMessage || busy) return

    setBusy(true)
    setError('')
    try {
      const { data } = await api.post(
        `/api/auth/conversations/${conversationId}/messages`,
        { message_text: cleanMessage },
      )
      shouldScrollToBottom.current = true
      setMessages((current) => [...current, data.message])
      setMessageText('')
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/messages/${conversationId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setBusy(false)
    }
  }

  async function requestPurchase() {
    if (adminPreview) return
    if (needsVerification) {
      setVerificationPromptOpen(true)
      return
    }
    setRequestingPurchase(true)
    setError('')
    try {
      const { data } = await api.post(`/api/auth/conversations/${conversationId}/transactions`)
      window.dispatchEvent(new CustomEvent('recreo:transactions-updated'))
      navigate(`/transactions/${data.transaction.id}`)
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/messages/${conversationId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setRequestingPurchase(false)
    }
  }

  async function updateBlock() {
    if (adminPreview || busy) return
    setBusy(true)
    setError('')
    try {
      const path = `/api/auth/conversations/${conversationId}/block`
      const { data } = conversation.blocked_by_me
        ? await api.delete(path)
        : await api.post(path)
      setConversation((current) => ({ ...current, ...data }))
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        signInFor(`/messages/${conversationId}`, navigate)
      } else {
        setError(getErrorMessage(requestError))
      }
    } finally {
      setBusy(false)
    }
  }

  if (loading) {
    return <main className="marketplace-shell"><p className="marketplace-loading" role="status">Loading conversation…</p></main>
  }
  if (error && !conversation) {
    return (
      <main className="marketplace-shell">
        <section className="marketplace-empty marketplace-error-state">
          <h1>Conversation unavailable</h1>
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
          <Link className="secondary-link" to="/messages">Back to messages</Link>
        </section>
      </main>
    )
  }
  if (!conversation) return null

  return (
    <main className="marketplace-shell messages-shell">
      <section className="message-thread">
        <header className="message-thread-header">
          <span className="conversation-avatar" aria-hidden="true">
            {conversation.participant.profile_photo_url
              ? <img src={conversation.participant.profile_photo_url} alt="" />
              : conversation.participant.first_name.slice(0, 1)}
          </span>
          <div>
            <p className="eyebrow">Conversation about</p>
            <h1>{conversation.listing.title}</h1>
            <p>
              With {conversation.participant.first_name} {conversation.participant.last_name}
              {conversation.listing.listing_status !== 'available' && ' · Listing no longer available'}
            </p>
          </div>
          <div className="message-thread-header-actions">
            {!adminPreview && (
              <Button variant="secondary" disabled={busy} onClick={updateBlock}>
                {busy ? 'Saving…' : conversation.blocked_by_me ? 'Unblock participant' : 'Block participant'}
              </Button>
            )}
            <Button
              variant="secondary"
              onClick={() => {
                setError('')
                setLoading(true)
                shouldScrollToBottom.current = true
                setReloadKey((key) => key + 1)
              }}
            >
              Refresh
            </Button>
          </div>
        </header>
        {adminPreview && (
          <p className="account-notice" role="status">
            Read-only admin preview: messages cannot be sent, purchase requests are disabled, and viewing this conversation does not mark messages as read.
          </p>
        )}
        {conversation.transaction && !['cancelled', 'completed'].includes(conversation.transaction.transaction_status) ? (
          <div className="conversation-transaction-banner">
            <p>
              Purchase request · {formatPrice(conversation.transaction.agreed_price)} ·{' '}
              {STATUS_LABELS[conversation.transaction.transaction_status] || conversation.transaction.transaction_status}
            </p>
            <Button to={`/transactions/${conversation.transaction.id}`} variant="secondary">
              View transaction
            </Button>
          </div>
        ) : conversation.transaction?.transaction_status === 'completed'
          && conversation.current_user_role === 'buyer'
          && conversation.listing.listing_status === 'available'
          && !conversation.messaging_blocked ? (
          <div className="conversation-transaction-banner">
            <p>
              Previous purchase completed · This listing is still available at {formatPrice(conversation.listing.price)}.
            </p>
            <Button to={`/transactions/${conversation.transaction.id}`} variant="secondary">
              View completed transaction
            </Button>
            {!adminPreview && (
              <Button disabled={requestingPurchase} onClick={requestPurchase}>
                {requestingPurchase ? 'Creating request…' : 'Start a new purchase request'}
              </Button>
            )}
          </div>
        ) : conversation.transaction?.transaction_status === 'completed' ? (
          <div className="conversation-transaction-banner">
            <p>
              Purchase request · {formatPrice(conversation.transaction.agreed_price)} · Completed
            </p>
            <Button to={`/transactions/${conversation.transaction.id}`} variant="secondary">
              View transaction
            </Button>
          </div>
        ) : conversation.transaction?.transaction_status === 'cancelled'
          && conversation.current_user_role === 'buyer'
          && conversation.listing.listing_status === 'available' ? (
          <div className="conversation-transaction-banner">
            <p>Your previous request was cancelled. This listing is available again at {formatPrice(conversation.listing.price)}.</p>
            <Button to={`/transactions/${conversation.transaction.id}`} variant="secondary">
              View cancelled request
            </Button>
            {!adminPreview && (
              <Button disabled={requestingPurchase} onClick={requestPurchase}>
                {requestingPurchase ? 'Creating request…' : 'Start a new purchase request'}
              </Button>
            )}
          </div>
          ) : !conversation.messaging_blocked && conversation.current_user_role === 'buyer' && conversation.listing.listing_status === 'available' ? (
          <div className="conversation-transaction-banner">
            <p>Request to purchase at the listed price of {formatPrice(conversation.listing.price)}.</p>
            {!adminPreview && (
              <Button disabled={requestingPurchase} onClick={requestPurchase}>
                {requestingPurchase ? 'Creating request…' : 'Request purchase'}
              </Button>
            )}
          </div>
        ) : conversation.transaction?.transaction_status === 'cancelled' ? (
          <div className="conversation-transaction-banner">
            <p>Previous purchase request · Cancelled</p>
            <Button to={`/transactions/${conversation.transaction.id}`} variant="secondary">
              View cancelled request
            </Button>
          </div>
        ) : (
          <p className="conversation-purchase-note">
            {conversation.listing.listing_status === 'available'
              ? 'The buyer can start a purchase request for this listing.'
              : 'This listing is not available for a new purchase request.'}
          </p>
        )}
        <div className="message-thread-history" aria-label="Conversation messages" aria-live="polite">
          {nextCursor && (
            <Button
              variant="ghost"
              className="load-older-messages"
              disabled={loadingOlder}
              onClick={loadOlder}
            >
              {loadingOlder ? 'Loading…' : 'Load older messages'}
            </Button>
          )}
          {messages.map((message) => {
            const isOwnMessage = Number(message.sender_id) !== Number(conversation.participant.id)
            return (
              <article
                className={`message-bubble${isOwnMessage ? ' message-bubble-own' : ''}`}
                key={message.id}
              >
                <p>{message.message_text}</p>
                <time dateTime={message.sent_at}>{formatMessageDate(message.sent_at)}</time>
              </article>
            )
          })}
          <div ref={messagesEndRef} />
        </div>
          {error && <p className="form-error message-form-error" role="alert">{error}</p>}
        {conversation.messaging_blocked && !adminPreview && (
          <p className="account-notice" role="status">
            Messaging is unavailable in this conversation. Blocking does not change any active transaction; use its report and cancellation options if needed.
          </p>
        )}
        {needsVerification && !adminPreview && !conversation.messaging_blocked && (
          <p className="account-notice" role="note">
            Your account is limited to browsing until it is fully verified.
            {' '}
            <Link className="text-link" to="/account">Complete verification</Link>
            {' '}to send messages or request purchases.
          </p>
        )}
        {adminPreview ? (
          <p className="conversation-purchase-note">Message composition is disabled in this preview.</p>
        ) : conversation.messaging_blocked ? null : (
          <form className="message-compose" onSubmit={sendMessage}>
            <p className="conversation-purchase-note" role="note">
              Never share passwords, PINs, one-time codes, or card security codes. RECREO does not process payments; verify any transfer in your own bank or e-wallet app.
            </p>
            <div className="message-quick-replies" aria-label="Quick replies">
              <span>Quick replies</span>
              {QUICK_REPLIES.map((reply) => (
                <button key={reply} type="button" onClick={() => setMessageText(reply)}>
                  {reply}
                </button>
              ))}
            </div>
            <FormField label="Your message">
              <TextArea
                name="message_text"
                value={messageText}
                onChange={(event) => setMessageText(event.target.value)}
                placeholder="Write a message about this listing…"
                maxLength="2000"
                rows="3"
                required
              />
            </FormField>
            <div className="message-compose-actions">
              <span>{messageText.length}/2000</span>
              <Button type="submit" disabled={busy || !messageText.trim()}>
                {busy ? 'Sending…' : 'Send message'}
              </Button>
            </div>
          </form>
        )}
      </section>
      <VerificationRequiredModal
        open={verificationPromptOpen}
        onClose={() => setVerificationPromptOpen(false)}
        emailVerified={Boolean(session.user?.email_verified)}
        action="send messages or request a purchase"
      />
    </main>
  )
}

export function MessageThreadRoute() {
  const { conversationId } = useParams()
  return <MessageThreadPage key={conversationId} />
}
