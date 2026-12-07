export const CONDITION_LABELS = {
  1: 'Very good',
  2: 'Good',
  3: 'Fair',
  4: 'Poor',
}

export const MAX_LISTING_IMAGES = 12

export { formatPrice } from '../../lib/formatters.js'

export function formatSoldTimeRemaining(soldUntil, currentTime) {
  const remainingSeconds = Math.max(0, Math.ceil((Date.parse(soldUntil) - currentTime) / 1000))
  const minutes = Math.floor(remainingSeconds / 60)
  const seconds = String(remainingSeconds % 60).padStart(2, '0')
  return `${minutes}:${seconds}`
}

export function getMarketplaceFilters(searchParams) {
  return {
    search: searchParams.get('search') || '',
    category_id: searchParams.get('category_id') || '',
    subcategory_id: searchParams.get('subcategory_id') || '',
    min_price: searchParams.get('min_price') || '',
    max_price: searchParams.get('max_price') || '',
    condition_rating: searchParams.get('condition_rating') || '',
    sort: searchParams.get('sort') || 'newest',
  }
}
