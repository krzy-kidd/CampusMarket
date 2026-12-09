import { Link } from 'react-router-dom'
import useSession from './useSession.js'

export default function VerificationLimitNotice({ hidden = false }) {
  const session = useSession()

  if (
    hidden
    || session.status !== 'signed-in'
    || session.user.admin_role
    || session.user.is_verified_for_current_year
  ) {
    return null
  }

  return (
    <aside className="verification-limit-notice" aria-label="Account verification reminder">
      <p>
        {session.user.email_verified
          ? 'Your account is limited until your COR is approved for the current academic year. You can browse, but messaging, listing, and transacting are locked.'
          : 'Your account is limited until your WMSU email is verified. You can browse, but messaging, listing, and transacting are locked.'}
      </p>
      <div className="verification-limit-actions">
        {!session.user.email_verified && <Link to="/verify-email">Verify email</Link>}
        <Link to="/account">Complete verification</Link>
      </div>
    </aside>
  )
}
