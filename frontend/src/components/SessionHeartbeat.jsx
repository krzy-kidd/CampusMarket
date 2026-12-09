import { useCallback } from 'react'
import api from '../lib/api.js'
import useVisiblePolling from '../lib/useVisiblePolling.js'
import useSession from './useSession.js'

const HEARTBEAT_INTERVAL_MS = 60_000

/**
 * Keeps the current session marked as active while the app is open and visible,
 * so single-device sign-in only blocks other devices while this one is really in use.
 */
export default function SessionHeartbeat() {
  const session = useSession()
  const signedIn = session.status === 'signed-in'

  const heartbeat = useCallback(async (signal) => {
    if (!signedIn) return
    await api.get('/api/auth/sessions/heartbeat', { cache: false, signal })
  }, [signedIn])

  useVisiblePolling(heartbeat, HEARTBEAT_INTERVAL_MS, signedIn ? 'signed-in' : 'signed-out')

  return null
}
