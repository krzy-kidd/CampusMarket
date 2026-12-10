export default function TrustWarning({ risk, compact = false }) {
  if (!risk || risk.level === 'clear') return null

  const high = risk.level === 'high'

  return (
    <section
      className={`trust-warning${high ? ' is-high' : ''}${compact ? ' is-compact' : ''}`}
      role="note"
      aria-label="Account caution"
    >
      <h2 className="trust-warning-title">
        <span aria-hidden="true">!</span>
        {high ? 'High-risk account' : 'Use caution with this account'}
      </h2>
      <p>{risk.summary}</p>
      {risk.reasons?.length > 0 && (
        <ul className="trust-warning-reasons">
          {risk.reasons.map((reason) => (
            <li key={reason.key}>
              {reason.label}
              {reason.count > 1 ? ` (${reason.count})` : ''}
            </li>
          ))}
        </ul>
      )}
      <p className="trust-warning-disclaimer">
        RECREO is not obligated to guarantee this deal. Agree on the payment method and meetup
        location inside the transaction, and do not pay outside it.
      </p>
    </section>
  )
}
