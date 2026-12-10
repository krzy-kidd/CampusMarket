import { useCallback, useEffect, useState } from 'react'
import api from '../../lib/api.js'
import { formatDateTime } from '../../lib/formatters.js'
import { getErrorMessage } from '../../lib/http.js'

const ROLE_LABELS = {
  student: 'Student',
  verification_admin: 'Sub admin',
  super_admin: 'Super Admin',
}

const ROLE_PILLS = {
  student: 'is-student',
  verification_admin: 'is-admin',
  super_admin: 'is-admin',
}

function displayName(user) {
  return `${user.first_name} ${user.last_name}`.trim()
}

function roleLabel(role) {
  return ROLE_LABELS[role] || role
}

export function AdminNotices({ isSuperAdmin }) {
  const [notices, setNotices] = useState([])
  const [scope, setScope] = useState('student')
  const [search, setSearch] = useState('')
  const [recipients, setRecipients] = useState(null)
  const [recipient, setRecipient] = useState(null)
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  const loadNotices = useCallback(async () => {
    const { data } = await api.get('/api/auth/admin/notices')
    setNotices(data.notices || [])
  }, [])

  useEffect(() => {
    let active = true
    loadNotices().catch((requestError) => { // eslint-disable-line react/set-state-in-effect -- initial notices fetch is async and synchronizes with the admin API.
      if (active) setError(getErrorMessage(requestError))
    })

    return () => {
      active = false
    }
  }, [loadNotices])

  useEffect(() => {
    if (recipient) return undefined

    let active = true
    const timer = window.setTimeout(() => {
      api.get('/api/auth/admin/notice-recipients', {
        params: { role: scope, ...(search ? { search } : {}) },
      })
        .then(({ data }) => {
          if (active) setRecipients(data.recipients || [])
        })
        .catch((requestError) => {
          if (active) {
            setRecipients([])
            setError(getErrorMessage(requestError))
          }
        })
    }, 250)

    return () => {
      active = false
      window.clearTimeout(timer)
    }
  }, [scope, search, recipient])

  function chooseScope(nextScope) {
    if (nextScope === scope) return
    setScope(nextScope)
    setRecipient(null)
    setSearch('')
    setRecipients(null)
  }

  function changeRecipient() {
    setRecipient(null)
    setSearch('')
    setRecipients(null)
  }

  async function send(event) {
    event.preventDefault()
    if (!recipient) {
      setError('Choose a recipient first.')
      return
    }

    setBusy(true)
    setError('')
    setMessage('')
    try {
      const { data } = await api.post('/api/auth/admin/notices', {
        recipient_id: recipient.id,
        subject,
        body,
      })
      setMessage(data.message || 'Notice sent.')
      setSubject('')
      setBody('')
      changeRecipient()
      await loadNotices()
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  const recipientNoun = scope === 'admin' ? 'administrators' : 'students'

  return (
    <>
      <h2>Direct notices</h2>
      <p className="status-detail">
        Send an in-app notification and an email copy to a student
        {isSuperAdmin ? ' or administrator' : ''}.
      </p>
      {error && <p className="form-error admin-notice" role="alert">{error}</p>}
      {message && <p className="form-message admin-notice" role="status">{message}</p>}

      <form className="admin-form admin-notice-compose" onSubmit={send}>
        <fieldset className="admin-notice-recipient">
          <legend>Recipient</legend>
          {isSuperAdmin && (
            <div className="admin-notice-tabs" role="tablist" aria-label="Recipient type">
              <button
                type="button"
                role="tab"
                aria-selected={scope === 'student'}
                onClick={() => chooseScope('student')}
              >
                Students
              </button>
              <button
                type="button"
                role="tab"
                aria-selected={scope === 'admin'}
                onClick={() => chooseScope('admin')}
              >
                Administrators
              </button>
            </div>
          )}
          {recipient ? (
            <div className="admin-notice-selected">
              <span className={`status-pill ${ROLE_PILLS[recipient.role] || ''}`}>
                {roleLabel(recipient.role)}
              </span>
              <span><strong>{displayName(recipient)}</strong><small>{recipient.email}</small></span>
              <button type="button" onClick={changeRecipient}>Change</button>
            </div>
          ) : (
            <>
              <div className="admin-search">
                <input
                  value={search}
                  onChange={(event) => {
                    setRecipients(null)
                    setSearch(event.target.value)
                  }}
                  placeholder={`Search ${recipientNoun} by name or email`}
                  aria-label={`Search ${recipientNoun}`}
                  autoComplete="off"
                />
              </div>
              <div aria-live="polite">
                {recipients === null ? (
                  <p className="status-detail">Searching…</p>
                ) : recipients.length > 0 ? (
                  <ul className="admin-notice-results">
                    {recipients.map((item) => (
                      <li key={item.id}>
                        <button
                          type="button"
                          onClick={() => {
                            setRecipient(item)
                            setRecipients(null)
                          }}
                        >
                          <span className={`status-pill ${ROLE_PILLS[item.role] || ''}`}>
                            {roleLabel(item.role)}
                          </span>
                          <span>
                            <strong>{displayName(item)}</strong>
                            <small>{item.email}</small>
                          </span>
                        </button>
                      </li>
                    ))}
                  </ul>
                ) : (
                  <p className="status-detail">No matching {recipientNoun}.</p>
                )}
              </div>
            </>
          )}
        </fieldset>
        <div className="admin-notice-fields">
          <label>
            Subject
            <input
              value={subject}
              onChange={(event) => setSubject(event.target.value)}
              maxLength={150}
              required
            />
          </label>
          <label>
            Message
            <textarea
              value={body}
              onChange={(event) => setBody(event.target.value)}
              maxLength={2000}
              rows={4}
              required
            />
          </label>
          <div className="admin-actions">
            <button type="submit" disabled={busy || !recipient || !subject.trim() || !body.trim()}>
              {busy ? 'Sending…' : 'Send notice'}
            </button>
          </div>
        </div>
      </form>

      <h2>Sent notices</h2>
      {!notices.length && <p className="status-detail">No notices have been sent yet.</p>}
      <div className="admin-record-list">
        {notices.map((notice) => (
          <article className="admin-record" key={notice.id}>
            <div className="admin-notice-history-heading">
              <h3>{notice.subject}</h3>
              {notice.recipient && (
                <span className={`status-pill ${ROLE_PILLS[notice.recipient.role] || ''}`}>
                  {roleLabel(notice.recipient.role)}
                </span>
              )}
            </div>
            <p>
              To {notice.recipient ? `${displayName(notice.recipient)} (${notice.recipient.email})` : 'a deleted account'}
              {notice.created_at ? ` · ${formatDateTime(notice.created_at)}` : ''}
              {isSuperAdmin && notice.sender ? ` · from ${displayName(notice.sender)}` : ''}
            </p>
            <p>{notice.body}</p>
          </article>
        ))}
      </div>
    </>
  )
}
