import { useState } from 'react'
import CorFileViewer from '../CorFileViewer.jsx'
import ProfilePhotoButton from '../ProfilePhotoButton.jsx'
import { formatDateTime } from './adminFormatting.js'

function formatDate(value) {
  if (!value) return 'Date unavailable'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'UTC' }).format(date)
}

export function VerificationList({ records, busy, onReview }) {
  return (
    <>
      <h2>Pending COR reviews</h2>
      {!records.length && <p className="status-detail">There are no pending submissions.</p>}
      <div className="admin-record-list">
        {records.map((item) => (
          <article className="admin-record" key={item.id}>
            <h3>{item.user?.first_name} {item.user?.last_name}</h3>
            <p>{item.user?.email}</p>
            <p>{item.academic_year?.academic_year} · Submitted {formatDateTime(item.current_attempt?.created_at)}</p>
            {item.current_attempt_id && (
              <CorFileViewer attemptId={item.current_attempt_id} label="View private COR" />
            )}
            <div className="admin-actions">
              <button type="button" disabled={busy} onClick={() => onReview(item, 'approved')}>Approve</button>
              <button type="button" className="danger-button" disabled={busy} onClick={() => onReview(item, 'rejected')}>Reject</button>
            </div>
          </article>
        ))}
      </div>
    </>
  )
}

export function AcademicYears({ records, form, setForm, busy, onSubmit, onUpdate, onDelete }) {
  return (
    <>
      <h2>Academic years</h2>
      <form className="admin-form" onSubmit={onSubmit}>
        <label>Academic year<input value={form.academic_year || ''} onChange={(event) => setForm({ ...form, academic_year: event.target.value })} placeholder="2026-2027" required /></label>
        <label>Start date<input type="date" value={form.start_date || ''} onChange={(event) => setForm({ ...form, start_date: event.target.value })} required /></label>
        <label>End date<input type="date" value={form.end_date || ''} onChange={(event) => setForm({ ...form, end_date: event.target.value })} required /></label>
        <label className="admin-checkbox"><input type="checkbox" checked={Boolean(form.is_current)} onChange={(event) => setForm({ ...form, is_current: event.target.checked })} /> Set as current</label>
        <button className="primary-link" disabled={busy}>Add academic year</button>
      </form>
      <div className="admin-record-list">
        {records.map((year) => (
          <article className="admin-record admin-record-row" key={year.id}>
            <div><h3>{year.academic_year} {year.is_current && <span className="status-pill">Current</span>}</h3><p>{formatDate(year.start_date)} to {formatDate(year.end_date)}</p></div>
            <div className="admin-actions">
              {!year.is_current && <button type="button" disabled={busy} onClick={() => onUpdate(`academic-years/${year.id}`, { is_current: true })}>Set current</button>}
              <button type="button" className="danger-button" disabled={busy} onClick={() => onDelete(`academic-years/${year.id}`)}>Delete</button>
            </div>
          </article>
        ))}
      </div>
    </>
  )
}

export function Categories({ records, subcategories, form, setForm, busy, onSubmitCategory, onSubmitSubcategory, onUpdate, onDelete }) {
  return (
    <>
      <h2>Categories</h2>
      <form className="admin-form admin-form--even" onSubmit={onSubmitCategory}>
        <label>Category name<input value={form.category_name || ''} onChange={(event) => setForm({ ...form, category_name: event.target.value })} required maxLength="150" /></label>
        <label>Description<textarea value={form.description || ''} onChange={(event) => setForm({ ...form, description: event.target.value })} rows="2" /></label>
        <button className="primary-link" disabled={busy}>Add category</button>
      </form>
      <div className="admin-record-list">
        {records.map((category) => (
          <article className="admin-record admin-record-row" key={category.id}>
            <div><h3>{category.category_name}</h3><p>{category.listings_count} listings · {category.subcategories_count} subcategories</p></div>
            <div className="admin-actions">
              <button type="button" disabled={busy} onClick={() => { const name = window.prompt('Category name:', category.category_name); if (name?.trim()) onUpdate(`categories/${category.id}`, { category_name: name.trim() }) }}>Rename</button>
              <button type="button" className="danger-button" disabled={busy} onClick={() => onDelete(`categories/${category.id}`)}>Delete</button>
            </div>
          </article>
        ))}
      </div>
      <h3>Subcategories</h3>
      <form className="admin-form admin-form--even" onSubmit={(event) => onSubmitSubcategory(event, {
        category_id: form.category_id,
        subcategory_name: form.subcategory_name,
        description: form.description,
      })}>
        <label>Parent category<select value={form.category_id || ''} onChange={(event) => setForm({ ...form, category_id: event.target.value || '' })} required><option value="">Choose a category</option>{records.map((category) => <option key={category.id} value={category.id}>{category.category_name}</option>)}</select></label>
        <label>Subcategory name<input value={form.subcategory_name || ''} onChange={(event) => setForm({ ...form, subcategory_name: event.target.value })} required maxLength="150" /></label>
        <label>Description<textarea value={form.description || ''} onChange={(event) => setForm({ ...form, description: event.target.value })} rows="2" /></label>
        <button className="primary-link" disabled={busy}>Add subcategory</button>
      </form>
      <div className="admin-record-list">
        {subcategories.map((subcategory) => (
          <article className="admin-record admin-record-row" key={subcategory.id}>
            <div><h3>{subcategory.subcategory_name}</h3><p>{subcategory.category?.category_name} · {subcategory.listings_count} listings</p></div>
            <div className="admin-actions">
              <button type="button" disabled={busy} onClick={() => { const name = window.prompt('Subcategory name:', subcategory.subcategory_name); if (name?.trim()) onUpdate(`subcategories/${subcategory.id}`, { subcategory_name: name.trim() }) }}>Rename</button>
              <button type="button" className="danger-button" disabled={busy} onClick={() => onDelete(`subcategories/${subcategory.id}`)}>Delete</button>
            </div>
          </article>
        ))}
      </div>
    </>
  )
}

export function Students({ records, search, setSearch, busy, onUpdate, onDelete }) {
  return (
    <>
      <h2>Student management</h2>
      <label className="admin-search">Search students<input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Name or email" /></label>
      <div className="admin-record-list">
        {records.map((student) => (
          <article className="admin-record admin-student-record" key={student.id}>
            <div className="admin-student-identity">
              <ProfilePhotoButton
                src={student.profile_photo_url}
                name={`${student.first_name} ${student.last_name}`}
                fallback={student.first_name?.charAt(0) || '?'}
                className="admin-student-avatar"
              />
              <div>
                <h3>{student.first_name} {student.last_name}</h3>
                <p>{student.email}</p>
                <span className={`admin-student-email-state${student.email_verified_at ? ' is-verified' : ''}`}>
                  <span aria-hidden="true">{student.email_verified_at ? '✓' : '!'}</span>
                  {student.email_verified_at ? 'Email verified' : 'Email not verified'}
                </span>
                {student.risk && student.risk.level !== 'clear' && (
                  <div className="admin-student-risk">
                    <span className={`admin-risk-badge is-${student.risk.level}`}>
                      {student.risk.level === 'high' ? 'High risk' : 'Caution'} · score {student.risk.score}
                    </span>
                    {student.risk.reasons?.length > 0 && (
                      <ul className="admin-risk-reasons">
                        {student.risk.reasons.map((reason) => (
                          <li key={reason.key}>
                            {reason.label}
                            {reason.count > 1 ? ` (${reason.count})` : ''}
                          </li>
                        ))}
                      </ul>
                    )}
                  </div>
                )}
              </div>
            </div>
            <label className="admin-inline-field admin-student-status">
              <span>Account status</span>
              <select
                value={student.account_status || ''}
                disabled={busy}
                onChange={(event) => onUpdate(`students/${student.id}`, { account_status: event.target.value })}
              >
                {!student.account_status && <option value="" disabled>Status unavailable</option>}
                {['active', 'restricted', 'suspended', 'deactivated'].map((status) => (
                  <option key={status}>{status}</option>
                ))}
              </select>
            </label>
            <div className="admin-student-actions">
              {student.account_status === 'deactivated' ? (
                <button
                  type="button"
                  className="admin-student-delete"
                  disabled={busy}
                  onClick={() => onDelete(
                    `students/${student.id}`,
                    `Permanently delete ${student.first_name} ${student.last_name}'s account, including listings, messages, transactions, reviews, verification records, and uploaded files? This cannot be undone.`,
                  )}
                >
                  <svg viewBox="0 0 20 20" aria-hidden="true">
                    <path d="M3.5 5.5h13m-11.5 0 .7 11h7.6l.7-11m-7.5 0v-2h4v2m-3 3v5m2-5v5" />
                  </svg>
                  Delete account
                </button>
              ) : (
                <span className="admin-student-delete-placeholder" aria-hidden="true" />
              )}
            </div>
          </article>
        ))}
      </div>
    </>
  )
}

export function Admins({ records, currentUserId, form, setForm, busy, onSubmit, onUpdate }) {
  return (
    <>
      <h2>Administrator accounts</h2>
      <form className="admin-form" onSubmit={onSubmit}>
        <label>First name<input value={form.first_name || ''} onChange={(event) => setForm({ ...form, first_name: event.target.value })} required /></label>
        <label>Last name<input value={form.last_name || ''} onChange={(event) => setForm({ ...form, last_name: event.target.value })} required /></label>
        <label>WMSU email<input type="email" value={form.email || ''} onChange={(event) => setForm({ ...form, email: event.target.value })} required /></label>
        <label>Temporary password<input type="password" minLength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]{8,}" value={form.password || ''} onChange={(event) => setForm({ ...form, password: event.target.value })} required /></label>
        <label>Confirm password<input type="password" value={form.password_confirmation || ''} onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })} required /></label>
        <p className="status-detail">New administrators start as Verification Admins. Transfer Super Admin access from an administrator below.</p>
        <button className="primary-link" disabled={busy}>Create Verification Admin</button>
      </form>
      <div className="admin-record-list">
        {records.map((admin) => (
          <article className="admin-record admin-record-row" key={admin.id}>
            <div><h3>{admin.user?.first_name} {admin.user?.last_name}</h3><p>{admin.user?.email} · {admin.role.replace('_', ' ')}</p><p>Admin: {admin.account_status} · Account: {admin.user?.account_status}</p></div>
            <div className="admin-actions">
              <button type="button" disabled={busy || admin.user_id === currentUserId} onClick={() => {
                if (admin.role !== 'super_admin' && !window.confirm('Transfer Super Admin access to this administrator? Your account will become a Verification Admin.')) return
                onUpdate(`admins/${admin.id}`, { role: admin.role === 'super_admin' ? 'verification_admin' : 'super_admin' })
              }}>{admin.role === 'super_admin' ? 'Demote' : 'Promote to Super Admin'}</button>
              <button type="button" className="danger-button" disabled={busy || admin.user_id === currentUserId} onClick={() => onUpdate(`admins/${admin.id}`, { account_status: admin.account_status === 'active' ? 'deactivated' : 'active' })}>{admin.account_status === 'active' ? 'Deactivate' : 'Reactivate'}</button>
            </div>
          </article>
        ))}
      </div>
    </>
  )
}

export function CampusLocations({ records, form, setForm, busy, onSubmit, onUpdate }) {
  return (
    <>
      <h2>Campus meetup locations</h2>
      <p className="status-detail">Offer public, visible campus meeting spots. Deactivating a location keeps it on existing transactions but removes it from new meetup choices.</p>
      <form className="admin-form admin-form--even" onSubmit={onSubmit}>
        <label>
          Location name
          <input
            value={form.name || ''}
            maxLength="150"
            onChange={(event) => setForm({ ...form, name: event.target.value })}
            required
          />
        </label>
        <label>
          Campus zone
          <input
            value={form.zone || ''}
            maxLength="100"
            onChange={(event) => setForm({ ...form, zone: event.target.value })}
            required
          />
        </label>
        <label>
          Safety detail (optional)
          <textarea
            value={form.description || ''}
            maxLength="500"
            onChange={(event) => setForm({ ...form, description: event.target.value })}
          />
        </label>
        <button className="primary-link" disabled={busy}>Add public meetup spot</button>
      </form>
      <div className="admin-record-list">
        {records.map((location) => (
          <CampusLocationRecord key={location.id} location={location} busy={busy} onUpdate={onUpdate} />
        ))}
        {!records.length && <p className="status-detail">No campus locations have been added.</p>}
      </div>
    </>
  )
}

function CampusLocationRecord({ location, busy, onUpdate }) {
  const isActive = Boolean(Number(location.is_active))

  return (
    <article className="admin-record admin-record-row">
            <div>
              <h3>{location.name}</h3>
              <p>{location.zone}{location.description ? ` · ${location.description}` : ''}</p>
              <span className="status-pill">
                {isActive ? 'Active' : 'Inactive'}
              </span>
            </div>
            <button
              type="button"
              disabled={busy}
              onClick={() => onUpdate(`campus-locations/${location.id}`, { is_active: !isActive })}
            >
              {isActive ? 'Deactivate' : 'Activate'}
            </button>
    </article>
  )
}

export function PlatformSettings({ records, busy, onUpdate }) {
  const setting = records[0]
  const [hours, setHours] = useState(setting?.seller_unlock_response_hours || 24)

  return (
    <>
      <h2>Platform settings</h2>
      <form
        className="admin-form"
        onSubmit={(event) => {
          event.preventDefault()
          onUpdate('platform-settings', { seller_unlock_response_hours: Number(hours) })
        }}
      >
        <label>
          Seller unlock response window (hours)
          <input
            type="number"
            min="1"
            max="168"
            step="1"
            value={hours}
            onChange={(event) => setHours(event.target.value)}
            required
          />
        </label>
        <p className="status-detail">If the buyer does not respond before the deadline, the transaction is cancelled and the listing is released. Allowed range: 1–168 hours.</p>
        <button className="primary-link" disabled={busy}>Save response window</button>
      </form>
    </>
  )
}

export function AuditLogs({ records }) {
  return (
    <>
      <h2>Audit logs</h2>
      <div className="admin-record-list">
        {records.map((log) => (
          <article className="admin-record admin-record-row" key={log.id}>
            <div><h3>{log.action.replaceAll('_', ' ')}</h3><p>{log.admin?.user?.email} · {log.target_type} #{log.target_id ?? '—'}</p></div>
            <time dateTime={log.created_at}>{formatDateTime(log.created_at)}</time>
          </article>
        ))}
        {!records.length && <p className="status-detail">No audit entries yet.</p>}
      </div>
    </>
  )
}
