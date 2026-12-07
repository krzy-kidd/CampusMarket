import { Link, Navigate, Outlet, useLocation } from 'react-router-dom'
import { Button } from './ui.jsx'
import useSession from './useSession.js'

function accessForUser(user, { adminOnly, adminRole, studentOnly, allowAdminPreview }) {
  if (!user || typeof user.account_status !== 'string' || !user.account_status) {
    return {
      status: 'unavailable',
      message: 'Your account status is missing. Refresh the page or ask an administrator to set it.',
    }
  }

  if (user.account_status !== 'active') return { status: 'inactive', user }
  if (adminOnly && !user.admin_role) return { status: 'forbidden' }
  if (adminRole && user.admin_role !== adminRole) return { status: 'wrong_admin_role', user }
  if (studentOnly && user.admin_role && !allowAdminPreview) return { status: 'admin_disallowed', user }

  return { status: 'allowed', user }
}

export default function RequireAccount({
  adminOnly = false,
  adminRole = null,
  studentOnly = false,
  allowGuest = false,
  allowAdminPreview = false,
  redirectAuthenticated = false,
}) {
  const location = useLocation()
  const session = useSession()
  const access = session.status === 'signed-in'
    ? accessForUser(session.user, { adminOnly, adminRole, studentOnly, allowAdminPreview })
    : { status: session.status, user: session.user, message: session.error }

  if (access.status === 'checking' && allowGuest) {
    return <Outlet context={{ adminPreview: false, user: null, sessionStatus: access.status }} />
  }

  if (access.status === 'checking') {
    return <main className="page-shell"><section className="status-card"><p role="status">Checking account access…</p></section></main>
  }

  if (access.status === 'guest') {
    if (allowGuest) {
      return <Outlet context={{ adminPreview: false, user: null, sessionStatus: access.status }} />
    }

    return (
      <Navigate
        to="/login"
        replace
        state={{ returnTo: `${location.pathname}${location.search}${location.hash}` }}
      />
    )
  }

  if (
    access.status === 'allowed'
    && redirectAuthenticated
    && !(allowAdminPreview && access.user.admin_role)
  ) {
    return <Navigate to={access.user.admin_role ? '/admin' : '/marketplace'} replace />
  }

  if (access.status === 'inactive') {
    return (
      <main className="page-shell">
        <section className="status-card" aria-labelledby="inactive-account-title">
          <p className="eyebrow">Account access</p>
          <h1 id="inactive-account-title">Your account is {access.user.account_status}</h1>
          <p className="status-detail">
            Current status: <strong>{access.user.account_status}</strong>. Contact a RECREO administrator if you think this is a mistake.
          </p>
          <div className="status-actions"><Link className="text-link" to="/">Return home</Link></div>
        </section>
      </main>
    )
  }

  if (access.status === 'forbidden') return <Navigate to="/account" replace />
  if (access.status === 'wrong_admin_role' || access.status === 'admin_disallowed') {
    return <Navigate to="/admin" replace />
  }

  if (access.status === 'unavailable') {
    return (
      <main className="page-shell">
        <section className="status-card" aria-labelledby="account-check-title">
          <p className="eyebrow">Account access</p>
          <h1 id="account-check-title">Could not check your access</h1>
          <p className="form-error" role="alert">{access.message}</p>
          <div className="status-actions">
            <Button variant="secondary" onClick={() => session.refreshSession({ force: true }).catch(() => {})}>Try again</Button>
            <Link className="text-link" to="/">Return home</Link>
          </div>
        </section>
      </main>
    )
  }

  return (
    <Outlet
      context={{
        adminPreview: Boolean(allowAdminPreview && access.user?.admin_role),
        user: access.user,
        sessionStatus: access.status,
      }}
    />
  )
}
