import { useEffect, useState } from 'react'
import { Button, Card } from './ui.jsx'
import useSession from './useSession.js'
import api from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'

const STUDENT_OPTIONS = [
  {
    key: 'email_transaction_updates',
    label: 'Transaction update emails',
    description: 'Sent when a meetup, payment, or transaction status changes.',
  },
  {
    key: 'email_unread_message_reminders',
    label: 'Unread message reminder emails',
    description: 'Sent when a message stays unread for a while.',
  },
]

const ADMIN_OPTIONS = [
  {
    key: 'email_admin_verification_submissions',
    label: 'Verification submission alerts',
    description: 'Sent when a student COR submission is ready for review.',
  },
  {
    key: 'email_admin_marketplace_reports',
    label: 'Marketplace report alerts',
    description: 'Sent when a new listing or user report is submitted.',
  },
  {
    key: 'email_admin_dispute_reviews',
    label: 'Dispute review alerts',
    description: 'Sent when a transaction is reported and needs dispute review.',
  },
  {
    key: 'email_admin_student_account_alerts',
    label: 'Student account alerts',
    description: 'Sent when a transaction involving a non-active student account needs review.',
  },
]

export default function NotificationPreferences() {
  const session = useSession()
  const isAdmin = Boolean(session.user?.admin_role)
  const options = isAdmin ? ADMIN_OPTIONS : STUDENT_OPTIONS
  const [preferences, setPreferences] = useState(null)
  const [loadFailed, setLoadFailed] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState({ error: '', message: '' })

  useEffect(() => {
    let active = true
    api.get('/api/auth/notification-preferences', { cache: false })
      .then(({ data }) => {
        if (active) setPreferences(data.preferences)
      })
      .catch(() => {
        if (active) setLoadFailed(true)
      })

    return () => { active = false }
  }, [reloadKey])

  function toggle(key) {
    setPreferences((current) => ({ ...current, [key]: !current?.[key] }))
  }

  async function save() {
    setBusy(true)
    setFeedback({ error: '', message: '' })
    try {
      await ensureCsrfCookie()
      const { data } = await api.patch('/api/auth/notification-preferences', preferences)
      setPreferences(data.preferences)
      setFeedback({ error: '', message: data.message })
    } catch (requestError) {
      setFeedback({ error: getErrorMessage(requestError), message: '' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card as="section" className="verification-panel" aria-labelledby="notification-preferences-heading">
      <div className="verification-panel-heading">
        <div>
          <p className="eyebrow">Notifications</p>
          <h2 id="notification-preferences-heading">Email preferences</h2>
        </div>
      </div>
      <p>
        {isAdmin
          ? 'Admin review alerts are sent while your administrator account is active. Security emails such as verification codes and password resets are always sent.'
          : 'Security emails such as verification codes and password resets are always sent.'}
      </p>
      {preferences === null && loadFailed ? (
        <>
          <p className="form-error" role="alert">Couldn’t load your email preferences. Check your connection and try again.</p>
          <Button type="button" variant="secondary" onClick={() => { setLoadFailed(false); setReloadKey((key) => key + 1) }}>
            Retry
          </Button>
        </>
      ) : preferences === null ? (
        <p role="status">Loading preferences…</p>
      ) : (
        <>
          <ul className="notification-preference-list">
            {options.map((option) => (
              <li key={option.key}>
                <label>
                  <input
                    type="checkbox"
                    checked={Boolean(preferences[option.key])}
                    onChange={() => toggle(option.key)}
                  />
                  <span>
                    <strong>{option.label}</strong>
                    <small>{option.description}</small>
                  </span>
                </label>
              </li>
            ))}
          </ul>
          <Button type="button" onClick={save} disabled={busy}>
            {busy ? 'Saving…' : 'Save preferences'}
          </Button>
        </>
      )}
      {feedback.error && <p className="form-error" role="alert">{feedback.error}</p>}
      {feedback.message && <p className="form-message" role="status">{feedback.message}</p>}
    </Card>
  )
}
