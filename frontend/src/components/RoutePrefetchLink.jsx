import { Link } from 'react-router-dom'
import { prefetchRoute } from '../lib/routePrefetch.js'

export default function RoutePrefetchLink({ to, onMouseEnter, onFocus, ...props }) {
  function prefetch(event) {
    if (typeof to === 'string') prefetchRoute(to)
    onMouseEnter?.(event)
  }

  function prefetchOnFocus(event) {
    if (typeof to === 'string') prefetchRoute(to)
    onFocus?.(event)
  }

  return (
    <Link
      to={to}
      {...props}
      onMouseEnter={prefetch}
      onFocus={prefetchOnFocus}
    />
  )
}
