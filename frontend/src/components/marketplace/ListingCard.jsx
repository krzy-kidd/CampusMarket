import { memo } from 'react'
import { Link } from 'react-router-dom'
import { Badge } from '../ui.jsx'
import SpotlightCard from '../reactbits/SpotlightCard/SpotlightCard.jsx'
import { CONDITION_LABELS, formatPrice, formatSoldTimeRemaining } from './marketplaceUtils.js'

export function RatingSummary({ seller }) {
  if (!seller.rating_count) return <span className="seller-rating-empty">No ratings yet</span>

  return (
    <span className="seller-rating" aria-label={`${seller.rating_average} out of 5 from ${seller.rating_count} reviews`}>
      ★ {Number(seller.rating_average).toFixed(1)} ({seller.rating_count})
    </span>
  )
}

const ListingCard = memo(function ListingCard({ listing, currentTime, isFavorite, favoriteBusy, onToggleFavorite }) {
  return (
    <SpotlightCard
      className="listing-card"
      theme="light"
      spotlightColor="rgba(216, 50, 88, 0.22)"
      intensity={0.12}
      spotlightSize={280}
      borderGlow={0.3}
      grain={0.04}
    >
      {onToggleFavorite && listing.listing_status === 'available' && (
        <button
          className={`listing-favorite-button${isFavorite ? ' is-favorite' : ''}`}
          type="button"
          aria-pressed={isFavorite}
          aria-label={isFavorite ? `Remove ${listing.title} from saved items` : `Save ${listing.title}`}
          disabled={favoriteBusy}
          onClick={() => onToggleFavorite(listing)}
        >
          {favoriteBusy ? 'Saving…' : isFavorite ? '♥ Saved' : '♡ Save'}
        </button>
      )}
      <Link className="listing-card-image" to={`/listings/${listing.id}`}>
        {listing.images[0] ? (
          <img src={listing.images[0].url} alt={listing.title} loading="lazy" decoding="async" />
        ) : (
          <span>No photo</span>
        )}
      </Link>
      <div className="listing-card-body">
        <p className="listing-category">
          {[listing.category.name, listing.subcategory?.name].filter(Boolean).join(' / ')}
        </p>
        {listing.recommendation_reason && (
          <p className="listing-recommendation-reason">{listing.recommendation_reason}</p>
        )}
        {listing.listing_status === 'sold' && (
          <Badge className="listing-sold-badge" variant="warning">
            Sold · disappears in {formatSoldTimeRemaining(listing.sold_until, currentTime)}
          </Badge>
        )}
        <h2><Link to={`/listings/${listing.id}`}>{listing.title}</Link></h2>
        <p className="listing-price">{formatPrice(listing.price)}</p>
        {listing.listing_status === 'available' && (
          <p className="listing-meta">{listing.quantity_available} available</p>
        )}
        <p className="listing-meta">
          {CONDITION_LABELS[listing.condition_rating]} ·
          {listing.seller.profile_photo_url && <img className="listing-seller-avatar" src={listing.seller.profile_photo_url} alt="" />}
          <Link to={`/sellers/${listing.seller.id}`} onClick={(event) => event.stopPropagation()}>{listing.seller.first_name} {listing.seller.last_name}</Link>
          {listing.seller.is_verified && <Badge variant="success">Verified student</Badge>}
          <RatingSummary seller={listing.seller} />
        </p>
      </div>
    </SpotlightCard>
  )
})

export default ListingCard
