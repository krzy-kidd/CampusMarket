import api, { clearGetCache } from './api.js'

const SESSION_CACHE_DURATION_MS = 30000

let currentUserRequest = null
let currentUserCachedAt = 0
let currentUserRequestPending = false
let currentUserValue = null

function sameSessionContext(previousUser, nextUser) {
  return previousUser?.id === nextUser?.id
    && previousUser?.admin_role === nextUser?.admin_role
    && previousUser?.account_status === nextUser?.account_status
    && previousUser?.email_verified === nextUser?.email_verified
}

function notifySessionChanged(user) {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('recreo:session-changed', { detail: { user } }))
  }
}

export function getCachedCurrentUser() {
  const cacheIsFresh = Date.now() - currentUserCachedAt < SESSION_CACHE_DURATION_MS

  return cacheIsFresh ? currentUserValue : null
}

export function getCurrentUser({ refresh = false } = {}) {
  const cacheIsFresh = Date.now() - currentUserCachedAt < SESSION_CACHE_DURATION_MS
  if (currentUserRequest && currentUserRequestPending) {
    return currentUserRequest
  }

  if (!refresh && currentUserRequest && cacheIsFresh) {
    return currentUserRequest
  }

  const request = api.get('/api/auth/me', refresh ? { cache: false } : undefined)
  currentUserRequest = request
  currentUserRequestPending = true

  request.then(
    ({ data }) => {
      if (currentUserRequest === request) {
        if (!sameSessionContext(currentUserValue, data.user)) clearGetCache()
        currentUserValue = data.user
        currentUserCachedAt = Date.now()
        currentUserRequestPending = false
      }
    },
    (error) => {
      if (currentUserRequest !== request) return
      currentUserRequestPending = false
      if (error.response?.status === 401) {
        clearGetCache()
        currentUserRequest = null
        currentUserCachedAt = 0
        currentUserValue = null
      } else {
        currentUserRequest = null
        currentUserCachedAt = 0
        currentUserValue = null
      }
    },
  )

  return request
}

export function cacheCurrentUser(user) {
  clearGetCache()
  currentUserRequest = Promise.resolve({ data: { user } })
  currentUserCachedAt = Date.now()
  currentUserRequestPending = false
  currentUserValue = user
  notifySessionChanged(user)
}

export function clearCurrentUserCache() {
  currentUserRequest = null
  currentUserCachedAt = 0
  currentUserRequestPending = false
  currentUserValue = null
  clearGetCache()
  notifySessionChanged(null)
}
