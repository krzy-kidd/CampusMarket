import { useEffect, useState } from 'react'
import { Badge, Button, Card } from './ui.jsx'
import api from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'

function describeDevice(userAgent) {
  if (!userAgent) return 'Unknown device'

  const browser = /Edg\//.test(userAgent) ? 'Edge'
    : /Chrome\//.test(userAgent) ? 'Chrome'
      : /Firefox\//.test(userAgent) ? 'Firefox'
        : /Safari\//.test(userAgent) ? 'Safari'
          : 'Browser'
  const platform = /Windows/.test(userAgent) ? 'Windows'
    : /Macintosh|Mac OS X/.test(userAgent) ? 'macOS'
      : /Android/.test(userAgent) ? 'Android'
        : /iPhone|iPad/.test(userAgent) ? 'iOS'
          : /Linux/.test(userAgent) ? 'Linux'
            : 'Unknown OS'

  return `${browser} on ${platform}`
}

function formatLastActive(value) {
  if (!value) return 'Unknown'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

export default function ActiveSessions() {
  const [sessions, setSessions] = useState(null)
  const [loadFailed, setLoadFailed] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)
  const [sessionsAreStored, setSessionsAreStored] = useState(null)
  const [singleDevice, setSingleDevice] = useState(false)
  const [settingsBusy, setSettingsBusy] = useState(false)
  const [settingsFeedback, setSettingsFeedback] = useState({ error: '', message: '' })
  const [busyId, setBusyId] = useState('')
  const [feedback, setFeedback] = useState({ error: '', message: '' })

  useEffect(() => {
    let active = true
    api.get('/api/auth/sessions', { cache: false })
      .then(({ data }) => {
        if (!active) return
        setSessions(data.sessions)
        setSessionsAreStored(Boolean(data.sessions_are_stored))
        setSingleDevice(Boolean(data.single_device_session))
      })
      .catch(() => {
        if (active) setLoadFailed(true)
      })

    return () => { active = false }
  }, [reloadKey])

  async function revoke(id) {
    setBusyId(id)
    setFeedback({ error: '', message: '' })
    try {
      await ensureCsrfCookie()
      const { data } = await api.delete(`/api/auth/sessions/${encodeURIComponent(id)}`)
      setSessions((current) => current?.filter((session) => session.id !== id) ?? current)
      setFeedback({ error: '', message: data.message })
    } catch (requestError) {
      setFeedback({ error: getErrorMessage(requestError), message: '' })
    } finally {
      setBusyId('')
    }
  }

  async function saveSessionSettings() {
    setSettingsBusy(true)
    setSettingsFeedback({ error: '', message: '' })
    try {
      await ensureCsrfCookie()
      const { data } = await api.patch('/api/auth/sessions/settings', { single_device_session: singleDevice })
      setSingleDevice(Boolean(data.single_device_session))
      if (data.single_device_session) {
        setSessions((current) => current?.filter((session) => session.is_current) ?? current)
      }
      setSettingsFeedback({ error: '', message: data.message })
    } catch (requestError) {
      setSettingsFeedback({ error: getErrorMessage(requestError), message: '' })
    } finally {
      setSettingsBusy(false)
    }
  }

  if (sessionsAreStored === false) return null

  return (
    <Card as="section" className="verification-panel" aria-labelledby="sessions-heading">
      <div className="verification-panel-heading">
        <div>
          <p className="eyebrow">Account security</p>
          <h2 id="sessions-heading">Signed-in devices</h2>
        </div>
      </div>
      <p>These devices currently have an active session. Revoking one also clears its saved sign-in.</p>
      {sessions === null && loadFailed ? (
        <>
          <p className="form-error" role="alert">Couldn’t load your signed-in devices. Check your connection and try again.</p>
          <Button type="button" variant="secondary" onClick={() => { setLoadFailed(false); setReloadKey((key) => key + 1) }}>
            Retry
          </Button>
        </>
      ) : sessions === null ? (
        <p role="status">Loading devices…</p>
      ) : sessions.length === 0 ? (
        <p>You're not signed in anywhere else.</p>
      ) : (
        <ul className="device-session-list">
          {sessions.map((session) => (
            <li key={session.id}>
              <div>
                <strong>{describeDevice(session.user_agent)}</strong>
                {session.is_current && <Badge variant="success">This device</Badge>}
                <p>
                  {session.ip_address || 'Unknown address'} · Last active {formatLastActive(session.last_active_at)}
                </p>
              </div>
              {!session.is_current && (
                <Button
                  type="button"
                  variant="secondary"
                  disabled={busyId === session.id}
                  onClick={() => revoke(session.id)}
                >
                  {busyId === session.id ? 'Revoking…' : 'Revoke'}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      <div className="session-protection">
        <h3>Sign-in protection</h3>
        <ul className="notification-preference-list">
          <li>
            <label>
              <input
                type="checkbox"
                checked={singleDevice}
                onChange={(event) => setSingleDevice(event.target.checked)}
              />
              <span>
                <strong>Only one active device</strong>
                <small>When on, a new sign-in is blocked while this account is actively in use elsewhere.</small>
              </span>
            </label>
          </li>
        </ul>
        <Button type="button" variant="secondary" onClick={saveSessionSettings} disabled={settingsBusy}>
          {settingsBusy ? 'Saving…' : 'Save sign-in protection'}
        </Button>
        {settingsFeedback.error && <p className="form-error" role="alert">{settingsFeedback.error}</p>}
        {settingsFeedback.message && <p className="form-message" role="status">{settingsFeedback.message}</p>}
      </div>
      {feedback.error && <p className="form-error" role="alert">{feedback.error}</p>}
      {feedback.message && <p className="form-message" role="status">{feedback.message}</p>}
    </Card>
  )
}
