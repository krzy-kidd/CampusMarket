import { useEffect, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Badge, Button, Card } from '../components/ui.jsx'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie } from '../lib/http.js'

function getErrorMessage(error) {
  return error.response?.data?.message || error.message
}

export default function FavoritesPage() {
  const navigate = useNavigate()
  const { adminPreview = false } = useOutletContext() || {}
  const [favorites, setFavorites] = useState(() => getCachedGet('/api/auth/favorites')?.data?.favorites || [])
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(() => !getCachedGet('/api/auth/favorites'))
  const [busyId, setBusyId] = useState(null)

  useEffect(() => {
    let active = true
    api.get('/api/auth/favorites')
      .then(({ data }) => { if (active) setFavorites(data.favorites || []) })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) navigate('/login', { replace: true, state: { returnTo: '/favorites' } })
        else setError(getErrorMessage(requestError))
      })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [navigate])

  async function removeFavorite(listing) {
    if (adminPreview || busyId !== null) return
    setBusyId(listing.id)
    setError('')
    try {
      await ensureCsrfCookie()
      await api.delete(`/api/auth/favorites/${listing.id}`)
      setFavorites((current) => current.filter((favorite) => favorite.id !== listing.id))
      window.dispatchEvent(new CustomEvent('recreo:favorites-updated'))
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusyId(null)
    }
  }

  return (
    <main className="marketplace-shell favorites-shell">
      <section className="marketplace-heading">
        <div>
          <p className="eyebrow">CampusTrade discovery</p>
          <h1>Saved items</h1>
          <p>Listings you want to find again.</p>
        </div>
        <Link className="secondary-link" to="/marketplace">Browse marketplace</Link>
      </section>
      {adminPreview && <p className="account-notice" role="status">Read-only admin preview: saved items cannot be changed.</p>}
      {error && <p className="form-error" role="alert">{error}</p>}
      {loading ? <p className="marketplace-loading" role="status">Loading saved items…</p> : favorites.length ? (
        <section className="favorite-list-grid" aria-label="Saved listings">
          {favorites.map((favorite) => (
            <Card className="favorite-listing-card" as="article" key={favorite.id}>
              {favorite.listing_status === 'available' ? (
                <Link to={`/listings/${favorite.id}`} aria-label={`View ${favorite.title}`}>
                  {favorite.image_url ? <img src={favorite.image_url} alt={favorite.title} /> : <span className="favorite-no-image">No photo</span>}
                </Link>
              ) : (
                favorite.image_url ? <img src={favorite.image_url} alt={favorite.title} /> : <span className="favorite-no-image">No photo</span>
              )}
              <div>
                <p className="listing-category">{favorite.category_name}</p>
                <h2>{favorite.listing_status === 'available' ? <Link to={`/listings/${favorite.id}`}>{favorite.title}</Link> : favorite.title}</h2>
                <p className="listing-price">{new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(favorite.price))}</p>
                <p className="listing-meta">{favorite.seller.first_name} {favorite.seller.last_name}</p>
                {favorite.listing_status === 'available'
                  ? <Badge variant="success">Available</Badge>
                  : <Badge variant="neutral">{favorite.listing_status.replaceAll('_', ' ')}</Badge>}
              </div>
              {!adminPreview && (
                <Button variant="secondary" disabled={busyId !== null} onClick={() => removeFavorite(favorite)}>
                  {busyId === favorite.id ? 'Removing…' : 'Remove saved item'}
                </Button>
              )}
            </Card>
          ))}
        </section>
      ) : (
        <section className="marketplace-empty">
          <h2>No saved items yet</h2>
          <p>Use the Save button on a listing to keep it here.</p>
          <Link className="primary-link" to="/marketplace">Browse listings</Link>
        </section>
      )}
    </main>
  )
}
