import { useEffect, useRef } from 'react'

export default function useVisiblePolling(callback, intervalMs, dependencyKey = '') {
  const callbackRef = useRef(callback)

  useEffect(() => {
    callbackRef.current = callback
  }, [callback])

  useEffect(() => {
    let active = true
    let inFlight = false
    let controller = null

    async function poll() {
      if (!active || inFlight || document.visibilityState === 'hidden') return
      inFlight = true
      controller = new AbortController()
      try {
        await callbackRef.current(controller.signal)
      } catch {
        // Poll failures leave the current view intact; the next interval retries.
      } finally {
        inFlight = false
      }
    }

    const intervalId = window.setInterval(poll, intervalMs)
    const onVisibilityChange = () => {
      if (document.visibilityState === 'visible') poll()
    }
    document.addEventListener('visibilitychange', onVisibilityChange)

    return () => {
      active = false
      controller?.abort()
      window.clearInterval(intervalId)
      document.removeEventListener('visibilitychange', onVisibilityChange)
    }
  }, [dependencyKey, intervalMs])
}
