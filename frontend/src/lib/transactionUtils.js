export const STATUS_LABELS = {
  pending_agreement: 'Awaiting meetup confirmation',
  meetup_arranged: 'Meetup arranged',
  completed: 'Completed',
  cancelled: 'Cancelled',
  disputed: 'Under review',
}

export const PAYMENT_METHOD_LABELS = {
  cash: 'Cash',
  bank_transfer: 'Bank transfer',
  e_wallet: 'E-wallet',
}

export function signInFor(returnTo, navigate) {
  navigate('/login', { replace: true, state: { returnTo } })
}
