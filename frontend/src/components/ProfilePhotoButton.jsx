import { useState } from 'react'
import { Modal } from './ui.jsx'

export default function ProfilePhotoButton({ src, name, fallback, className }) {
  const [open, setOpen] = useState(false)
  const photoName = name?.trim() || 'User'

  if (!src) {
    return <span className={className} aria-hidden="true">{fallback}</span>
  }

  return (
    <>
      <button
        type="button"
        className={`profile-photo-trigger ${className}`.trim()}
        aria-label={`View ${photoName}'s profile photo`}
        onClick={() => setOpen(true)}
      >
        <img src={src} alt="" />
      </button>
      <Modal
        open={open}
        onClose={() => setOpen(false)}
        title={`${photoName}'s profile photo`}
        className="profile-photo-viewer"
      >
        <img className="profile-photo-viewer-image" src={src} alt={`${photoName}'s profile`} />
      </Modal>
    </>
  )
}
