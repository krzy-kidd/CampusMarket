import { useEffect, useState } from 'react'
import RoutePrefetchLink from './RoutePrefetchLink.jsx'
import BrandLogo from './BrandLogo.jsx'
import api from '../lib/api.js'
import useSession from './useSession.js'

let navigationSummaryRequest = null
let navigationSummaryUserId = null
let navigationSummaryData = null
let navigationSummaryFetchedAt = 0

function getNavigationSummary(userId, force = false) {
  if (navigationSummaryUserId !== userId) {
    navigationSummaryRequest = null
    navigationSummaryData = null
    navigationSummaryFetchedAt = 0
    navigationSummaryUserId = userId
  }

  if (!force && navigationSummaryData && Date.now() - navigationSummaryFetchedAt < 8000) {
    return Promise.resolve({ data: navigationSummaryData })
  }

  if (!navigationSummaryRequest) {
    const request = api.get('/api/auth/navigation-summary', { cache: false })
      .then(({ data }) => {
        if (navigationSummaryUserId === userId) {
          navigationSummaryData = data
          navigationSummaryFetchedAt = Date.now()
        }
        return { data }
      })
    navigationSummaryRequest = request

    const clearRequest = () => {
      if (navigationSummaryRequest === request) {
        navigationSummaryRequest = null
      }
    }
    request.then(clearRequest, clearRequest)
  }

  return navigationSummaryRequest
}

export default function SiteHeader({ variant = 'default', pathname = '' }) {
  const isAuth = variant === 'auth'
  const isAdmin = variant === 'admin'
  const session = useSession()
  const adminHome = '/admin'
  const [unreadNotifications, setUnreadNotifications] = useState(0)
  const [unreadMessages, setUnreadMessages] = useState(0)
  const [activeTransactionCount, setActiveTransactionCount] = useState(0)
  const [availableListingCount, setAvailableListingCount] = useState(null)
  const isLanding = variant === 'landing' && session.status === 'guest'
  const landingSessionChecking = variant === 'landing' && session.status === 'checking'
  const [menuOpen, setMenuOpen] = useState(false)
  const authAction = session.status === 'signed-in'
    ? { to: '/account', label: 'Account' }
    : pathname === '/login'
      ? { to: '/register', label: 'Create account' }
      : pathname === '/register'
        ? { to: '/login', label: 'Sign in' }
        : { to: '/login', label: 'Back to sign in' }
  const isMarketplace = pathname === '/marketplace'
    || pathname === '/listings/new'
    || (/^\/listings\/[^/]+$/.test(pathname) && !/^\/listings\/[^/]+\/edit$/.test(pathname))
  const isCurrent = (to) => pathname === to
    || (to === '/marketplace' && isMarketplace)
    || (to === '/my-listings' && /^\/listings\/[^/]+\/edit$/.test(pathname))
    || (!['/admin', '/marketplace'].includes(to) && pathname.startsWith(`${to}/`))
  const isAdminPreview = Boolean(
    session.status === 'signed-in'
    && session.user.admin_role
    && !isAdmin
    && pathname !== '/account'
    && !isAuth,
  )

  useEffect(() => {
    if (isAuth || session.status !== 'signed-in' || session.user.admin_role) {
      return undefined
    }

    let active = true
    const updateUnreadCount = (event) => {
      setUnreadNotifications(Number(event.detail?.unreadCount) || 0)
    }
    let refreshTimer = null
    const loadNavigationSummary = (force = false) => {
      if (document.visibilityState !== 'visible') return

      getNavigationSummary(session.user.id, force)
        .then(({ data }) => {
          if (!active) return
          setUnreadNotifications(Number(data.unread_notifications) || 0)
          setUnreadMessages(Number(data.unread_messages) || 0)
          setActiveTransactionCount(Number(data.active_transactions) || 0)
          setAvailableListingCount(Number(data.available_listings) || 0)
        })
        .catch((error) => {
          if (active && error.response?.status !== 401) {
            console.error('Could not load navigation counts.', error)
          }
        })
    }
    const scheduleNavigationSummary = (force = true) => {
      window.clearTimeout(refreshTimer)
      refreshTimer = window.setTimeout(() => loadNavigationSummary(force), 300)
    }
    const refreshWhenVisible = () => {
      if (document.visibilityState === 'visible') scheduleNavigationSummary(false)
    }

    loadNavigationSummary()
    const intervalId = window.setInterval(() => {
      if (!document.hidden) loadNavigationSummary(true)
    }, 60000)
    const handleForceRefresh = () => scheduleNavigationSummary(true)
    window.addEventListener('focus', refreshWhenVisible)
    document.addEventListener('visibilitychange', refreshWhenVisible)
    window.addEventListener('recreo:notifications-updated', updateUnreadCount)
    window.addEventListener('recreo:messages-updated', handleForceRefresh)
    window.addEventListener('recreo:transactions-updated', handleForceRefresh)
    window.addEventListener('recreo:listings-updated', handleForceRefresh)

    return () => {
      active = false
      window.clearTimeout(refreshTimer)
      window.clearInterval(intervalId)
      window.removeEventListener('focus', refreshWhenVisible)
      document.removeEventListener('visibilitychange', refreshWhenVisible)
      window.removeEventListener('recreo:notifications-updated', updateUnreadCount)
      window.removeEventListener('recreo:messages-updated', handleForceRefresh)
      window.removeEventListener('recreo:transactions-updated', handleForceRefresh)
      window.removeEventListener('recreo:listings-updated', handleForceRefresh)
    }
  }, [isAuth, session.status, session.user?.id, session.user?.admin_role])

  return (
    <header className={`site-header${isLanding ? ' landing-header' : ' app-site-header'}${menuOpen ? ' is-open' : ''}`}>
      <RoutePrefetchLink className="wordmark" to="/" aria-label="RECREO home">
        <BrandLogo className="wordmark-logo" alt="" aria-hidden="true" />
        <span>RECREO</span>
      </RoutePrefetchLink>
      {!isLanding && !landingSessionChecking && (
        <button
          className="nav-menu-toggle"
          type="button"
          aria-expanded={menuOpen}
          aria-controls="primary-navigation"
          onClick={() => setMenuOpen((open) => !open)}
        >
          <span className="nav-menu-icon" aria-hidden="true"><span /><span /><span /></span>
          <span>{menuOpen ? 'Close' : 'Menu'}</span>
        </button>
      )}
      <nav id="primary-navigation" className={isLanding ? '' : 'app-navigation'} aria-label="Main navigation">
        {landingSessionChecking ? null : isLanding ? (
          <>
            <div className="landing-nav-primary">
              <RoutePrefetchLink to="/" aria-current={pathname === '/' ? 'page' : undefined}>Home</RoutePrefetchLink>
              <RoutePrefetchLink to="/marketplace" aria-current={isMarketplace ? 'page' : undefined}>Browse</RoutePrefetchLink>
              <RoutePrefetchLink to="/#categories">Categories</RoutePrefetchLink>
              <RoutePrefetchLink to="/#how-it-works">About</RoutePrefetchLink>
            </div>
            <div className="landing-nav-actions">
              <RoutePrefetchLink className="landing-nav-login" to="/login">Log in</RoutePrefetchLink>
              <RoutePrefetchLink className="landing-nav-signup" to="/register">Sign up</RoutePrefetchLink>
            </div>
          </>
        ) : isAuth ? (
          <>
            <RoutePrefetchLink to="/marketplace" onClick={() => setMenuOpen(false)}>Browse marketplace</RoutePrefetchLink>
            <RoutePrefetchLink
              to={authAction.to}
              aria-current={pathname === authAction.to ? 'page' : undefined}
              onClick={() => setMenuOpen(false)}
            >
              {authAction.label}
            </RoutePrefetchLink>
          </>
        ) : session.status === 'signed-in' ? (
          (isAdmin || session.user.admin_role
            ? [
                { label: 'Admin dashboard', to: adminHome },
                ...(isAdminPreview
                  ? [
                      { label: 'Student home', to: '/?preview=student' },
                      { label: 'Dashboard', to: '/dashboard' },
                      { label: 'Marketplace', to: '/marketplace' },
                      { label: 'Sell preview', to: '/listings/new' },
                      { label: 'My listings', to: '/my-listings' },
                      { label: 'Messages', to: '/messages' },
                      { label: 'Transactions', to: '/transactions' },
                      { label: 'Notifications', to: '/notifications' },
                      { label: 'My reports', to: '/reports' },
                    ]
                  : [
                      { label: 'Preview student site', to: '/?preview=student' },
                      { label: 'Account', to: '/account' },
                    ]),
              ]
            : [
                { label: 'Dashboard', to: '/dashboard' },
                { label: 'Marketplace', to: '/marketplace' },
              { label: 'Sell', to: '/listings/new' },
              { label: 'My listings', to: '/my-listings' },
              { label: 'Messages', to: '/messages' },
                { label: 'Transactions', to: '/transactions' },
                { label: 'Notifications', to: '/notifications' },
                { label: 'My reports', to: '/reports' },
                ...(session.user.admin_role ? [{ label: 'Admin dashboard', to: adminHome }] : []),
                { label: 'Account', to: '/account' },
              ]
          ).map(({ label, to }) => {
            const isActive = isCurrent(to)
            return (
              <RoutePrefetchLink
                key={to}
                to={to}
                className={[
                  isActive ? 'is-active' : '',
                  to === '/listings/new' ? 'nav-sell-link' : '',
                ].filter(Boolean).join(' ') || undefined}
                aria-current={isActive ? 'page' : undefined}
                onClick={() => setMenuOpen(false)}
              >
                {label}
                {to === '/my-listings' && availableListingCount > 0 && (
                  <span key={availableListingCount} className="notification-nav-count" aria-label={`${availableListingCount} available listings`}>
                    {availableListingCount > 99 ? '99+' : availableListingCount}
                  </span>
                )}
                {to === '/messages' && unreadMessages > 0 && (
                  <span key={unreadMessages} className="notification-nav-count" aria-label={`${unreadMessages} unread messages`}>
                    {unreadMessages > 99 ? '99+' : unreadMessages}
                  </span>
                )}
                {to === '/transactions' && activeTransactionCount > 0 && (
                  <span key={activeTransactionCount} className="notification-nav-count" aria-label={`${activeTransactionCount} active transactions`}>
                    {activeTransactionCount > 99 ? '99+' : activeTransactionCount}
                  </span>
                )}
                {to === '/notifications' && unreadNotifications > 0 && (
                  <span key={unreadNotifications} className="notification-nav-count" aria-label={`${unreadNotifications} unread`}>
                    {unreadNotifications > 99 ? '99+' : unreadNotifications}
                  </span>
                )}
              </RoutePrefetchLink>
            )
          })
        ) : session.status === 'inactive' ? (
          <RoutePrefetchLink to="/account" aria-current={isCurrent('/account') ? 'page' : undefined} onClick={() => setMenuOpen(false)}>Account status</RoutePrefetchLink>
        ) : (
          <>
            <RoutePrefetchLink to="/marketplace" onClick={() => setMenuOpen(false)}>Marketplace</RoutePrefetchLink>
            <RoutePrefetchLink to="/login" onClick={() => setMenuOpen(false)}>Sign in</RoutePrefetchLink>
            <RoutePrefetchLink to="/register" onClick={() => setMenuOpen(false)}>Create account</RoutePrefetchLink>
          </>
        )}
      </nav>
    </header>
  )
}
