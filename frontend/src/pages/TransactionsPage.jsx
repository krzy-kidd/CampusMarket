import { useEffect, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Badge, Button } from '../components/ui.jsx'
import api, { getCachedGet } from '../lib/api.js'
import { formatPrice } from '../lib/formatters.js'
import { getErrorMessage } from '../lib/http.js'
import { signInFor, STATUS_LABELS } from '../lib/transactionUtils.js'
import useVisiblePolling from '../lib/useVisiblePolling.js'

export function TransactionsPage() {
  const navigate = useNavigate()
  const { adminPreview = false } = useOutletContext() || {}
  const [transactions, setTransactions] = useState(() => getCachedGet('/api/auth/transactions')?.data?.transactions || [])
  const [nextCursor, setNextCursor] = useState(() => getCachedGet('/api/auth/transactions')?.data?.next_cursor || null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(() => !getCachedGet('/api/auth/transactions'))
  const [loadingOlder, setLoadingOlder] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    let active = true
    api.get('/api/auth/transactions')
      .then(({ data }) => {
        if (!active) return
        setTransactions(data.transactions)
        setNextCursor(data.next_cursor)
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) signInFor('/transactions', navigate)
        else setError(getErrorMessage(requestError))
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => { active = false }
  }, [navigate, reloadKey])

  useVisiblePolling(async (signal) => {
    const { data } = await api.get('/api/auth/transactions', { cache: false, signal })
    setTransactions((current) => {
      const existing = new Map(current.map((transaction) => [transaction.id, transaction]))
      for (const transaction of data.transactions) existing.set(transaction.id, transaction)
      return [...existing.values()].sort((left, right) => new Date(right.updated_at || 0) - new Date(left.updated_at || 0))
    })
  }, 15000, 'transaction-list')

  async function loadOlder() {
    if (!nextCursor || loadingOlder) return
    setLoadingOlder(true)
    setError('')
    try {
      const { data } = await api.get('/api/auth/transactions', {
        params: { cursor: nextCursor },
      })
      setTransactions((current) => {
        const existingIds = new Set(current.map((transaction) => transaction.id))
        return [
          ...current,
          ...data.transactions.filter((transaction) => !existingIds.has(transaction.id)),
        ]
      })
      setNextCursor(data.next_cursor)
    } catch (requestError) {
      if (requestError.response?.status === 401) signInFor('/transactions', navigate)
      else setError(getErrorMessage(requestError))
    } finally {
      setLoadingOlder(false)
    }
  }

  return (
    <main className="marketplace-shell transaction-shell">
      <div className="messages-heading">
        <div>
          <p className="eyebrow">{adminPreview ? 'Admin account activity' : 'Purchases and sales'}</p>
          <h1>Transactions</h1>
          <p>{adminPreview ? 'Only transactions involving your admin account are shown.' : 'Track purchase requests, meetup plans, and completed sales.'}</p>
        </div>
        <Link className="secondary-link" to="/messages">Messages</Link>
      </div>
      {adminPreview && (
        <p className="account-notice" role="status">
          Read-only admin preview: meetup, cancellation, dispute, review, and history actions are disabled.
        </p>
      )}
      {loading ? (
        <p className="marketplace-loading" role="status">Loading transactions…</p>
      ) : error && !transactions.length ? (
        <section className="marketplace-empty marketplace-error-state">
          <h2>Transactions unavailable</h2>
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
        </section>
      ) : transactions.length ? (
        <>
          {error && <p className="form-error" role="alert">{error}</p>}
          <section className="transaction-list" aria-label="Your transactions">
            {transactions.map((transaction) => (
              <Link
                className="transaction-card"
                key={transaction.id}
                to={`/transactions/${transaction.id}`}
              >
                <span>
                  <strong>{transaction.listing.title}</strong>
                  <small>
                    {transaction.current_user_role === 'buyer' ? 'Buying from ' : 'Selling to '}
                    {transaction.current_user_role === 'buyer'
                      ? `${transaction.seller.first_name} ${transaction.seller.last_name}`
                      : `${transaction.buyer.first_name} ${transaction.buyer.last_name}`}
                  </small>
                </span>
                <span className="transaction-card-meta">
                  <strong>{formatPrice(transaction.agreed_price)}</strong>
                  <Badge variant={transaction.transaction_status === 'completed' ? 'success' : 'neutral'}>
                    {transaction.cancellation_requested_by !== null
                      ? 'Cancellation requested'
                      : STATUS_LABELS[transaction.transaction_status] || transaction.transaction_status}
                  </Badge>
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
              {loadingOlder ? 'Loading…' : 'Load older transactions'}
            </Button>
          )}
        </>
      ) : (
        <section className="marketplace-empty">
          <BrandLogo className="marketplace-empty-mark" alt="" aria-hidden="true" />
          <h2>No transactions yet</h2>
          <p>{adminPreview ? 'There are no transactions for this admin account.' : 'Choose Buy now on a listing to start a request, then confirm the meetup details together.'}</p>
          <Link className="primary-link" to="/marketplace">Browse listings</Link>
        </section>
      )}
    </main>
  )
}
