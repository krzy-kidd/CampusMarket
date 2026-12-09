import axios from 'axios'

const GET_CACHE_TTL_MS = 15000
const GET_CACHE_MAX_ENTRIES = 100
const CACHEABLE_GET_ENDPOINTS = new Set([
  '/api/academic-catalog',
  '/api/campus-locations',
  '/api/categories',
  '/api/health',
  '/api/auth/conversations',
  '/api/auth/favorites',
  '/api/auth/listings',
  '/api/auth/notifications',
  '/api/auth/recommendations',
  '/api/auth/reports',
  '/api/auth/saved-searches',
  '/api/auth/transactions',
  '/api/auth/verification/status',
])
// These viewer-aware detail responses only stay cached until the short TTL or a mutation invalidates the cache.
const CACHEABLE_GET_PATTERNS = [
  /^\/api\/listings\/\d+$/,
  /^\/api\/users\/\d+$/,
]
const getCache = new Map()
const inFlightGets = new Map()
let cacheGeneration = 0

const api = axios.create({
  // Keep local SPA requests on Vite's origin so Sanctum cookies stay first-party.
  // Production builds point directly at the configured API origin.
  baseURL: import.meta.env.DEV
    ? ''
    : import.meta.env.VITE_API_BASE_URL,
  headers: {
    Accept: 'application/json',
  },
  withCredentials: true,
  withXSRFToken: true,
})

export function apiUrl(url, config = {}) {
  return api.getUri({ ...config, url })
}

function requestKey(url, config = {}) {
  const params = config.params || {}
  const sortedParams = Object.fromEntries(
    Object.entries(params).sort(([left], [right]) => left.localeCompare(right)),
  )

  return `${url}?${JSON.stringify(sortedParams)}`
}

function isCacheableEndpoint(url) {
  return CACHEABLE_GET_ENDPOINTS.has(url)
    || url === '/api/listings'
    || CACHEABLE_GET_PATTERNS.some((pattern) => pattern.test(url))
}

export function getCachedGet(url, config = {}) {
  if (!isCacheableEndpoint(url) || config.cache === false || config.responseType || config.signal) {
    return undefined
  }

  const cached = getCache.get(requestKey(url, config))
  if (!cached || Date.now() - cached.cachedAt >= GET_CACHE_TTL_MS) return undefined

  return cached.response
}

const requestGet = api.get.bind(api)
api.get = (url, config = {}) => {
  const cacheable = typeof url === 'string'
    && isCacheableEndpoint(url)
    && !config.responseType
    && !config.signal
    && config.cache !== false

  if (!cacheable) return requestGet(url, config)

  const key = requestKey(url, config)
  const cached = getCache.get(key)
  if (cached && Date.now() - cached.cachedAt < GET_CACHE_TTL_MS) {
    return Promise.resolve({ ...cached.response, config })
  }

  const existingRequest = inFlightGets.get(key)
  if (existingRequest) return existingRequest

  const generation = cacheGeneration
  const request = requestGet(url, config)
    .then((response) => {
      if (generation === cacheGeneration) {
        getCache.set(key, { response, cachedAt: Date.now() })
        if (getCache.size > GET_CACHE_MAX_ENTRIES) {
          getCache.delete(getCache.keys().next().value)
        }
      }
      return response
    })
    .finally(() => {
      if (inFlightGets.get(key) === request) inFlightGets.delete(key)
    })

  inFlightGets.set(key, request)

  return request
}

api.interceptors.request.use((config) => {
  if (!['get', 'head', 'options'].includes((config.method || 'get').toLowerCase())) {
    clearGetCache()
  }

  return config
})

let csrfCookiePromise = null

function refreshCsrfCookie() {
  if (!csrfCookiePromise) {
    csrfCookiePromise = requestGet('/sanctum/csrf-cookie', { cache: false })
      .finally(() => {
        csrfCookiePromise = null
      })
  }
  return csrfCookiePromise
}

function invalidateVolatileGetCache() {
  cacheGeneration += 1
  for (const key of getCache.keys()) {
    if (key.startsWith('/api/auth/conversations') || key.startsWith('/api/auth/notifications')) {
      getCache.delete(key)
    }
  }
  for (const key of inFlightGets.keys()) {
    if (key.startsWith('/api/auth/conversations') || key.startsWith('/api/auth/notifications')) {
      inFlightGets.delete(key)
    }
  }
}

api.interceptors.response.use(
  (response) => {
    const url = response.config?.url || ''
    if (
      response.config?.method?.toLowerCase() === 'get'
      && /^\/api\/auth\/conversations\/\d+(?:\/messages)?(?:\?|$)/.test(url)
    ) {
      invalidateVolatileGetCache()
    }

    return response
  },
  async (error) => {
    const config = error.config
    if (
      error.response?.status === 419
      && config
      && !config._csrfRetried
      && config.url !== '/sanctum/csrf-cookie'
    ) {
      config._csrfRetried = true
      await refreshCsrfCookie()
      return api(config)
    }

    return Promise.reject(error)
  },
)

export function clearGetCache() {
  cacheGeneration += 1
  getCache.clear()
  inFlightGets.clear()
}

export default api
