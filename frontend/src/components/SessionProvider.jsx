import { useCallback, useEffect, useState } from 'react'
import { getCachedCurrentUser, getCurrentUser } from '../lib/session.js'
import { SessionContext } from './sessionContext.js'

function sessionForUser(user) {
  return {
    status: user?.account_status === 'active' ? 'signed-in' : 'inactive',
    user,
    error: '',
  }
}

export function SessionProvider({ children }) {
  const [session, setSession] = useState(() => {
    const user = getCachedCurrentUser()

    return user ? sessionForUser(user) : { status: 'checking', user: null, error: '' }
  })

  const refreshSession = useCallback(async ({ force = false } = {}) => {
    try {
      const { data } = await getCurrentUser({ refresh: force })
      const nextSession = sessionForUser(data.user)
      setSession(nextSession)
      return data.user
    } catch (error) {
      const nextSession = error.response?.status === 401
        ? { status: 'guest', user: null, error: '' }
        : {
            status: 'unavailable',
            user: null,
            error: error.response?.status === 403
              ? 'Your account cannot access this section.'
              : 'We could not confirm your account access. Check your connection and try again.',
          }
      setSession(nextSession)
      throw error
    }
  }, [])

  useEffect(() => {
    const handleSessionChanged = (event) => {
      if (event.detail?.user) {
        setSession(sessionForUser(event.detail.user))
        return
      }

      setSession({ status: 'checking', user: null, error: '' })
      refreshSession().catch(() => {})
    }

    window.addEventListener('recreo:session-changed', handleSessionChanged)
    refreshSession().catch(() => {}) // eslint-disable-line react/set-state-in-effect -- session refresh is async and synchronizes with the auth API.

    return () => window.removeEventListener('recreo:session-changed', handleSessionChanged)
  }, [refreshSession])

  return (
    <SessionContext.Provider value={{ ...session, refreshSession }}>
      {children}
    </SessionContext.Provider>
  )
}
