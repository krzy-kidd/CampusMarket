import { lazy, Suspense, useEffect } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import SiteHeader from './components/SiteHeader.jsx'
import ErrorBoundary from './components/ErrorBoundary.jsx'
import RequireAccount from './components/RequireAccount.jsx'
import SessionHeartbeat from './components/SessionHeartbeat.jsx'
import VerificationLimitNotice from './components/VerificationLimitNotice.jsx'
import { loadRouteModule, prefetchRoute } from './lib/routePrefetch.js'
import './App.css'
import './styles/neo-brutalism.css'

function lazyPage(loader) {
  return lazy(() => loader().then((module) => ({ default: module.default })))
}

function lazyNamedPage(loader, name) {
  return lazy(() => loader().then((module) => ({ default: module[name] })))
}

const HomePage = lazyPage(() => loadRouteModule('home'))
const AccountPage = lazyNamedPage(() => loadRouteModule('account'), 'AccountPage')
const AuthPage = lazyNamedPage(() => loadRouteModule('auth'), 'AuthPage')
const ForgotPasswordPage = lazyNamedPage(() => loadRouteModule('auth'), 'ForgotPasswordPage')
const ResetPasswordPage = lazyNamedPage(() => loadRouteModule('auth'), 'ResetPasswordPage')
const VerifyEmailPage = lazyNamedPage(() => loadRouteModule('auth'), 'VerifyEmailPage')
const AdminPage = lazyPage(() => loadRouteModule('admin'))
const HealthPage = lazyPage(() => loadRouteModule('health'))
const ListingDetailRoute = lazyNamedPage(() => loadRouteModule('listingDetail'), 'ListingDetailRoute')
const ListingFormRoute = lazyNamedPage(() => loadRouteModule('listingForm'), 'ListingFormRoute')
const MarketplacePage = lazyNamedPage(() => loadRouteModule('marketplace'), 'MarketplacePage')
const MyListingsPage = lazyNamedPage(() => loadRouteModule('myListings'), 'MyListingsPage')
const MessageThreadRoute = lazyNamedPage(() => loadRouteModule('messages'), 'MessageThreadRoute')
const MessagesPage = lazyNamedPage(() => loadRouteModule('messages'), 'MessagesPage')
const TransactionDetailRoute = lazyNamedPage(() => loadRouteModule('transactionDetail'), 'TransactionDetailRoute')
const TransactionsPage = lazyNamedPage(() => loadRouteModule('transactions'), 'TransactionsPage')
const NotificationsPage = lazyPage(() => loadRouteModule('notifications'))
const FavoritesPage = lazyPage(() => loadRouteModule('favorites'))
const DashboardPage = lazyPage(() => loadRouteModule('dashboard'))
const SellerProfileRoute = lazyNamedPage(() => loadRouteModule('sellerProfile'), 'SellerProfileRoute')
const ReportHistoryPage = lazyPage(() => loadRouteModule('reportHistory'))

function PageLoading() {
  return (
    <main className="page-shell">
      <section className="status-card"><p role="status">Loading page…</p></section>
    </main>
  )
}

function App() {
  const { pathname, search, hash, key: locationKey } = useLocation()
  const isLanding = pathname === '/'
  const isAdmin = pathname === '/admin'
  const isAuth = ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email'].includes(pathname)
  const isStudentPreview = new URLSearchParams(search).get('preview') === 'student'

  useEffect(() => {
    let idleId
    let timeoutId
    const prefetchInitialRoutes = () => {
      prefetchRoute('/marketplace')
      prefetchRoute('/dashboard')
    }

    if ('requestIdleCallback' in window) {
      idleId = window.requestIdleCallback(prefetchInitialRoutes, { timeout: 1800 })
    } else {
      timeoutId = window.setTimeout(prefetchInitialRoutes, 1200)
    }

    return () => {
      if (idleId !== undefined) window.cancelIdleCallback?.(idleId)
      if (timeoutId !== undefined) window.clearTimeout(timeoutId)
    }
  }, [])

  useEffect(() => {
    if (!hash) return undefined

    const targetId = decodeURIComponent(hash.slice(1))
    if (!targetId) return undefined

    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    let frameId
    let attempts = 0

    const scrollToTarget = () => {
      const target = document.getElementById(targetId)
      if (target) {
        target.scrollIntoView({
          behavior: reduceMotion ? 'auto' : 'smooth',
          block: 'start',
        })
        return
      }

      if (attempts < 30) {
        attempts += 1
        frameId = window.requestAnimationFrame(scrollToTarget)
      }
    }

    frameId = window.requestAnimationFrame(scrollToTarget)
    return () => window.cancelAnimationFrame(frameId)
  }, [hash, locationKey])

  return (
    <div className={`app-shell${isLanding ? ' landing-shell' : ''}${isAdmin ? ' admin-site' : ''}`}>
      <SiteHeader
        variant={isLanding ? 'landing' : isAdmin ? 'admin' : isAuth ? 'auth' : 'default'}
        pathname={pathname}
      />
      <VerificationLimitNotice hidden={isAuth || isAdmin} />
      <SessionHeartbeat />
      <ErrorBoundary resetKey={pathname}>
        <Suspense fallback={<PageLoading />}>
        <div className="route-transition" key={pathname}>
        <Routes>
          <Route element={<RequireAccount studentOnly allowGuest allowAdminPreview />}>
            <Route path="/marketplace" element={<MarketplacePage />} />
            <Route path="/listings/:listingId" element={<ListingDetailRoute />} />
            <Route path="/sellers/:sellerId" element={<SellerProfileRoute />} />
            <Route element={<RequireAccount studentOnly allowGuest allowAdminPreview={isStudentPreview} redirectAuthenticated />}>
              <Route path="/" element={<HomePage />} />
            </Route>
            <Route element={<RequireAccount studentOnly allowGuest />}>
              <Route element={<RequireAccount studentOnly allowGuest redirectAuthenticated />}>
                <Route path="/login" element={<AuthPage mode="login" />} />
                <Route path="/register" element={<AuthPage mode="register" />} />
              </Route>
              <Route path="/forgot-password" element={<ForgotPasswordPage />} />
              <Route path="/reset-password" element={<ResetPasswordPage />} />
              <Route path="/verify-email" element={<VerifyEmailPage />} />
            </Route>
            <Route element={<RequireAccount studentOnly allowAdminPreview />}>
              <Route path="/dashboard" element={<DashboardPage />} />
              <Route path="/listings/new" element={<ListingFormRoute />} />
              <Route path="/listings/:listingId/edit" element={<ListingFormRoute />} />
              <Route path="/my-listings" element={<MyListingsPage />} />
              <Route path="/messages" element={<MessagesPage />} />
              <Route path="/messages/:conversationId" element={<MessageThreadRoute />} />
              <Route path="/transactions" element={<TransactionsPage />} />
              <Route path="/transactions/:transactionId" element={<TransactionDetailRoute />} />
              <Route path="/notifications" element={<NotificationsPage />} />
              <Route path="/favorites" element={<FavoritesPage />} />
              <Route path="/reports" element={<ReportHistoryPage />} />
            </Route>
            <Route element={<RequireAccount />}>
              <Route path="/account" element={<AccountPage />} />
            </Route>
          </Route>
          <Route path="/health" element={<HealthPage />} />
          <Route element={<RequireAccount adminOnly />}>
            <Route path="/admin" element={<AdminPage />} />
            <Route path="/verification-admin" element={<Navigate to="/admin" replace />} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
        </div>
        </Suspense>
      </ErrorBoundary>
      <footer className={`site-footer${isLanding ? ' landing-footer' : ''}`}>
        {isLanding
          ? 'RECREO is a student project for WMSU. It is not run by the university.'
          : 'A student marketplace for the WMSU community'}
      </footer>
    </div>
  )
}

export default App
