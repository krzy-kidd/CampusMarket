import { Button, Modal } from './ui.jsx'

export default function VerificationRequiredModal({
  open,
  onClose,
  emailVerified,
  action = 'message sellers or start a purchase',
}) {
  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Verify your account first"
      actions={(
        <>
          <Button variant="secondary" onClick={onClose}>Keep browsing</Button>
          <Button to="/account">Complete verification</Button>
        </>
      )}
    >
      <p>You can browse RECREO, but you need a fully verified account before you can {action}.</p>
      <p>
        {emailVerified
          ? 'Your WMSU email is verified. Submit your COR for the current academic year and wait for admin approval.'
          : 'Verify your WMSU email address first, then submit your COR for the current academic year.'}
      </p>
    </Modal>
  )
}
