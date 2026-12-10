import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useOutletContext, useSearchParams } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Button } from '../components/ui.jsx'
import ListingCard from '../components/marketplace/ListingCard.jsx'
import MarketplaceFilters from '../components/marketplace/MarketplaceFilters.jsx'
import SpotlightCard from '../components/reactbits/SpotlightCard/SpotlightCard.jsx'
import BlurText from '../components/reactbits/BlurText/BlurText.jsx'
import { CONDITION_LABELS, formatPrice, getMarketplaceFilters } from '../components/marketplace/marketplaceUtils.js'
import './MarketplacePage.css'
import api, { getCachedGet } from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'

export function MarketplacePage() {
  const { adminPreview = false, user = null } = useOutletContext() || {}
  const userId = user?.id
  const [searchParams, setSearchParams] = useSearchParams()
  const queryString = searchParams.toString()
  const cachedListingResponse = getCachedGet('/api/listings', {
    params: Object.fromEntries(new URLSearchParams(queryString).entries()),
  })
  const cachedCategories = getCachedGet('/api/categories')?.data
  const cachedCampusLocations = getCachedGet('/api/campus-locations')?.data
  const cachedFavorites = getCachedGet('/api/auth/favorites')?.data
  const cachedSavedSearches = getCachedGet('/api/auth/saved-searches')?.data?.saved_searches
  const cachedRecommendations = getCachedGet('/api/auth/recommendations')?.data
  const [listings, setListings] = useState(() => cachedListingResponse?.data?.listings || [])
  const [currentTime, setCurrentTime] = useState(() => Date.now())
  const [categories, setCategories] = useState(() => cachedCategories?.categories || [])
  const [subcategories, setSubcategories] = useState(() => cachedCategories?.subcategories || [])
  const [popularCategories, setPopularCategories] = useState(() => cachedCategories?.popular_categories || [])
  const [campusLocations, setCampusLocations] = useState(() => cachedCampusLocations?.campus_locations || [])
  const [recommendations, setRecommendations] = useState(() => cachedRecommendations || null)
  const [recommendationsUserId, setRecommendationsUserId] = useState(() => cachedRecommendations ? userId : null)
  const [favoriteIds, setFavoriteIds] = useState(() => new Set((cachedFavorites?.favorite_listing_ids || []).map(Number)))
  const [favoriteBusyIds, setFavoriteBusyIds] = useState(() => new Set())
  const [savedSearches, setSavedSearches] = useState(() => cachedSavedSearches || [])
  const [savedSearchesUserId, setSavedSearchesUserId] = useState(() => cachedSavedSearches ? userId : null)
  const [savedSearchError, setSavedSearchError] = useState('')
  const [savedSearchBusy, setSavedSearchBusy] = useState(false)
  const [categoryError, setCategoryError] = useState('')
  const [pagination, setPagination] = useState(() => cachedListingResponse?.data?.pagination || {
    current_page: 1,
    last_page: 1,
    total: 0,
    from: null,
    to: null,
  })
  const [error, setError] = useState('')
  const [filterError, setFilterError] = useState(false)
  const [loading, setLoading] = useState(() => !cachedListingResponse)
  const [reloadKey, setReloadKey] = useState(0)
  const recommendationsTargetRef = useRef(null)
  const expiredListingIds = useRef(new Set())

  useEffect(() => {
    let active = true
    api.get('/api/categories')
      .then(({ data }) => {
        if (active) {
          setCategories(data.categories)
          setSubcategories(data.subcategories)
          setPopularCategories(data.popular_categories || [])
        }
      })
      .catch((requestError) => {
        if (active) setCategoryError(getErrorMessage(requestError))
      })
    return () => { active = false }
  }, [])

  useEffect(() => {
    let active = true
    api.get('/api/campus-locations')
      .then(({ data }) => { if (active) setCampusLocations(data.campus_locations || []) })
      .catch(() => { if (active) setCampusLocations([]) })
    return () => { active = false }
  }, [])

  useEffect(() => {
    let active = true
    if (!userId || adminPreview) {
      return () => { active = false }
    }

    Promise.all([
      api.get('/api/auth/favorites'),
      api.get('/api/auth/saved-searches'),
    ])
      .then(([favoriteResponse, searchResponse]) => {
        if (!active) return
        setFavoriteIds(new Set((favoriteResponse.data.favorite_listing_ids || []).map(Number)))
        setSavedSearches(searchResponse.data.saved_searches || [])
        setSavedSearchesUserId(userId)
      })
      .catch((requestError) => {
        if (active && requestError.response?.status !== 401) {
          setSavedSearchError(getErrorMessage(requestError))
        }
      })

    return () => { active = false }
  }, [adminPreview, userId])

  useEffect(() => {
    if (!userId || adminPreview) return undefined

    let active = true
    let requested = false
    const loadRecommendations = () => {
      if (requested) return
      requested = true
      api.get('/api/auth/recommendations')
        .then(({ data }) => {
          if (!active) return
          setRecommendations(data)
          setRecommendationsUserId(userId)
        })
        .catch(() => {
          if (active) setRecommendations(null)
        })
    }

    if (!('IntersectionObserver' in window) || !recommendationsTargetRef.current) {
      loadRecommendations()
      return () => { active = false }
    }

    const observer = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return
      observer.disconnect()
      loadRecommendations()
    }, { rootMargin: '400px 0px' })
    observer.observe(recommendationsTargetRef.current)

    return () => {
      active = false
      observer.disconnect()
    }
  }, [adminPreview, userId])

  useEffect(() => {
    let active = true
    const params = Object.fromEntries(new URLSearchParams(queryString).entries())
    api.get('/api/listings', { params })
      .then(({ data }) => {
        if (!active) return
        setListings(data.listings)
        setPagination(data.pagination)
        setError('')
        setFilterError(false)
      })
      .catch((requestError) => {
        if (active) {
          setError(getErrorMessage(requestError))
          setFilterError(requestError.response?.status === 422)
        }
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => { active = false }
  }, [queryString, reloadKey])

  useEffect(() => {
    if (!listings.some((listing) => listing.listing_status === 'sold' && listing.sold_until)) return undefined

    const refreshTime = () => {
      if (!document.hidden) setCurrentTime(Date.now())
    }
    const intervalId = window.setInterval(refreshTime, 1000)
    document.addEventListener('visibilitychange', refreshTime)

    return () => {
      window.clearInterval(intervalId)
      document.removeEventListener('visibilitychange', refreshTime)
    }
  }, [listings])

  useEffect(() => {
    const hasNewlyExpiredListing = listings.some((listing) => {
      if (
        listing.listing_status !== 'sold'
        || !listing.sold_until
        || Date.parse(listing.sold_until) > currentTime
        || expiredListingIds.current.has(listing.id)
      ) {
        return false
      }

      expiredListingIds.current.add(listing.id)
      return true
    })

    if (hasNewlyExpiredListing) setReloadKey((key) => key + 1)
  }, [currentTime, listings])

  function retry() {
    setError('')
    setFilterError(false)
    setLoading(true)
    setReloadKey((key) => key + 1)
  }

  function applyFilters(filters) {
    const params = new URLSearchParams()
    Object.entries(filters).forEach(([key, value]) => {
      const cleanValue = String(value).trim()
      if (cleanValue && !(key === 'sort' && cleanValue === 'newest')) {
        params.set(key, cleanValue)
      }
    })
    setError('')
    setFilterError(false)
    setLoading(true)
    if (params.toString() === queryString) {
      setReloadKey((key) => key + 1)
    } else {
      setSearchParams(params)
    }
  }

  function clearFilters() {
    setError('')
    setFilterError(false)
    setLoading(true)
    if (queryString) setSearchParams({})
    else setReloadKey((key) => key + 1)
  }

  const toggleFavorite = useCallback(async (listing) => {
    if (!user || adminPreview || favoriteBusyIds.has(listing.id)) return
    setFavoriteBusyIds((current) => new Set(current).add(listing.id))
    setError('')
    try {
      await ensureCsrfCookie()
      if (favoriteIds.has(Number(listing.id))) {
        await api.delete(`/api/auth/favorites/${listing.id}`)
        setFavoriteIds((current) => {
          const next = new Set(current)
          next.delete(Number(listing.id))
          return next
        })
      } else {
        await api.post(`/api/auth/favorites/${listing.id}`)
        setFavoriteIds((current) => new Set(current).add(Number(listing.id)))
      }
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setFavoriteBusyIds((current) => {
        const next = new Set(current)
        next.delete(listing.id)
        return next
      })
    }
  }, [adminPreview, favoriteBusyIds, favoriteIds, user])

  async function saveCurrentSearch() {
    if (!user || adminPreview || savedSearchBusy) return
    const currentFilters = getMarketplaceFilters(searchParams)
    const hasFilter = Object.entries(currentFilters).some(([key, value]) => key !== 'sort' && value !== '')
    if (!hasFilter) return
    const name = window.prompt('Name this saved search:')?.trim()
    if (!name) return

    setSavedSearchBusy(true)
    setSavedSearchError('')
    try {
      await ensureCsrfCookie()
      const { data } = await api.post('/api/auth/saved-searches', {
        name,
        search_term: currentFilters.search || null,
        category_id: currentFilters.category_id || null,
        subcategory_id: currentFilters.subcategory_id || null,
        min_price: currentFilters.min_price || null,
        max_price: currentFilters.max_price || null,
        condition_rating: currentFilters.condition_rating || null,
        sort: currentFilters.sort || 'newest',
      })
      setSavedSearches((current) => [data.saved_search, ...current])
    } catch (requestError) {
      setSavedSearchError(getErrorMessage(requestError))
    } finally {
      setSavedSearchBusy(false)
    }
  }

  async function removeSavedSearch(savedSearch) {
    if (savedSearchBusy) return
    setSavedSearchBusy(true)
    setSavedSearchError('')
    try {
      await ensureCsrfCookie()
      await api.delete(`/api/auth/saved-searches/${savedSearch.id}`)
      setSavedSearches((current) => current.filter((item) => item.id !== savedSearch.id))
    } catch (requestError) {
      setSavedSearchError(getErrorMessage(requestError))
    } finally {
      setSavedSearchBusy(false)
    }
  }

  function applySavedSearch(savedSearch) {
    const params = new URLSearchParams(savedSearch.filters)
    setLoading(true)
    setError('')
    setFilterError(false)
    if (params.toString() === queryString) setReloadKey((key) => key + 1)
    else setSearchParams(params)
  }

  function goToPage(page) {
    const params = new URLSearchParams(searchParams)
    if (page === 1) params.delete('page')
    else params.set('page', String(page))
    setError('')
    setFilterError(false)
    setLoading(true)
    setSearchParams(params)
  }

  const filters = getMarketplaceFilters(searchParams)
  const visibleSavedSearches = savedSearchesUserId === userId && !adminPreview ? savedSearches : []
  const visibleFavoriteIds = savedSearchesUserId === userId && !adminPreview ? favoriteIds : new Set()
  const visibleRecommendations = recommendationsUserId === userId && !adminPreview
    ? recommendations
    : null
  const visibleListings = listings.filter((listing) => (
    listing.listing_status !== 'sold'
    || !listing.sold_until
    || Date.parse(listing.sold_until) > currentTime
  ))
  const hasActiveFilters = ['search', 'category_id', 'subcategory_id', 'min_price', 'max_price', 'condition_rating']
    .some((key) => searchParams.has(key))
  const activeFilterChips = [
    filters.search && { key: 'search', label: `Search: ${filters.search}` },
    filters.category_id && {
      key: 'category_id',
      label: categories.find((item) => String(item.id) === filters.category_id)?.category_name || 'Selected category',
    },
    filters.subcategory_id && {
      key: 'subcategory_id',
      label: subcategories.find((item) => String(item.id) === filters.subcategory_id)?.subcategory_name || 'Selected subcategory',
    },
    filters.min_price && { key: 'min_price', label: `From ${formatPrice(filters.min_price)}` },
    filters.max_price && { key: 'max_price', label: `Up to ${formatPrice(filters.max_price)}` },
    filters.condition_rating && {
      key: 'condition_rating',
      label: CONDITION_LABELS[filters.condition_rating],
    },
  ].filter(Boolean)

  function removeActiveFilter(key) {
    const nextFilters = { ...filters, [key]: '' }
    if (key === 'category_id') nextFilters.subcategory_id = ''
    applyFilters(nextFilters)
  }

  return (
    <main className="marketplace-shell">
      <section className="marketplace-heading">
        <div>
          <p className="eyebrow">WMSU student marketplace</p>
          <h1><BlurText text="Find your next campus essential." /></h1>
          <p>Good finds, fair fixed prices, and a campus community you know.</p>
        </div>
        <div className="marketplace-heading-actions">
          {user && !adminPreview && <Link className="secondary-link" to="/favorites">Saved items</Link>}
          <Link className="secondary-link" to="/my-listings">My listings</Link>
          <Link className="primary-link" to="/listings/new">
            {adminPreview ? 'Preview selling form' : 'Sell an item'}
          </Link>
        </div>
      </section>
      {popularCategories.length > 0 && (
        <section className="marketplace-discovery-strip" aria-labelledby="popular-categories-heading">
          <div>
            <h2 id="popular-categories-heading">Popular categories</h2>
            <p>Based on currently available campus listings.</p>
          </div>
          <div className="marketplace-discovery-chips">
            {popularCategories.map((category) => (
              <SpotlightCard
                key={category.id}
                className={`marketplace-discovery-spotlight${filters.category_id === String(category.id) ? ' is-active' : ''}`}
                theme="light"
                spotlightColor="rgba(255, 218, 88, 0.48)"
                intensity={0.3}
                spotlightSize={150}
                borderGlow={0.22}
              >
                <button
                  className="marketplace-discovery-chip"
                  type="button"
                  aria-pressed={filters.category_id === String(category.id)}
                  onClick={() => applyFilters({ ...filters, category_id: String(category.id), subcategory_id: '' })}
                >
                  <span>{category.category_name}</span>
                  <span className="marketplace-discovery-count">{category.listing_count}</span>
                </button>
              </SpotlightCard>
            ))}
          </div>
        </section>
      )}
      {adminPreview && (
        <p className="account-notice" role="status">
          Admin preview: listings are view-only. Buying, messaging, and reporting are unavailable.
        </p>
      )}
      <div className="marketplace-browse-layout">
        <aside className="marketplace-sidebar" aria-label="Marketplace filters and meetup information">
          <section className="marketplace-safety-card" aria-labelledby="marketplace-safety-title">
            <span className="marketplace-safety-mark" aria-hidden="true">01</span>
            <div>
              <h2 id="marketplace-safety-title">Campus-first exchange</h2>
              <p>Meet in a public campus spot. Agree on payment directly; RECREO does not process payments.</p>
            </div>
          </section>
      {user && !adminPreview && (
        <section className="saved-search-toolbar" aria-label="Saved searches">
          <div>
            <Button type="button" variant="secondary" disabled={savedSearchBusy} onClick={saveCurrentSearch}>
              {savedSearchBusy ? 'Saving…' : 'Save current search'}
            </Button>
            {visibleSavedSearches.length > 0 && (
              <div className="saved-search-list">
                <span>Saved searches:</span>
                {visibleSavedSearches.map((savedSearch) => (
                  <span className="saved-search-chip" key={savedSearch.id}>
                    <button type="button" onClick={() => applySavedSearch(savedSearch)}>{savedSearch.name}</button>
                    <button type="button" aria-label={`Delete saved search ${savedSearch.name}`} disabled={savedSearchBusy} onClick={() => removeSavedSearch(savedSearch)}>×</button>
                  </span>
                ))}
              </div>
            )}
          </div>
          {savedSearchError && <p className="form-error" role="alert">{savedSearchError}</p>}
        </section>
      )}
        <MarketplaceFilters
          key={queryString}
          categories={categories}
          subcategories={subcategories}
          initialFilters={filters}
          categoryError={categoryError}
          onApply={applyFilters}
          onClear={clearFilters}
        />

        </aside>
        <section className="marketplace-results" aria-label="Marketplace listings">
        {campusLocations.length > 0 && (
          <details className="campus-pickup-directory campus-pickup-directory--top" open>
            <summary>Public campus meetup and pickup spots</summary>
            <p>Choose a visible campus location when arranging an exchange. Do not share your live location or meet privately.</p>
            <div
              className="campus-pickup-list"
              role="group"
              aria-label="Campus meetup locations"
              tabIndex={0}
            >
              {campusLocations.map((location) => (
                <article key={location.id}>
                  <strong>{location.name}</strong>
                  <span>{location.zone}</span>
                  {location.description && <small>{location.description}</small>}
                </article>
              ))}
            </div>
          </details>
        )}
        {activeFilterChips.length > 0 && (
          <section className="marketplace-active-filters" aria-label="Active filters">
            <span className="marketplace-active-filters-label">Filtering by</span>
            <div className="marketplace-active-filter-chips">
              {activeFilterChips.map((chip) => (
                <button
                  className="marketplace-active-filter-chip"
                  key={chip.key}
                  type="button"
                  aria-label={`Remove filter: ${chip.label}`}
                  onClick={() => removeActiveFilter(chip.key)}
                >
                  <span>{chip.label}</span><span aria-hidden="true">×</span>
                </button>
              ))}
              <button className="marketplace-clear-active-filters" type="button" onClick={clearFilters}>
                Clear all
              </button>
            </div>
          </section>
        )}
        {error ? (
          <section className="marketplace-empty marketplace-error-state">
            <h2>{filterError ? 'Check your filters' : 'Marketplace unavailable'}</h2>
            <p role="alert">{error}</p>
            {filterError
              ? <Button variant="secondary" onClick={clearFilters}>Clear filters</Button>
              : <Button variant="secondary" onClick={retry}>Try again</Button>}
        </section>
      ) : loading ? (
        <p className="marketplace-loading" role="status">Loading available listings…</p>
      ) : visibleListings.length ? (
        <>
          <p className="marketplace-result-count" role="status">
            Showing {pagination.from}–{pagination.to} of {pagination.total} {pagination.total === 1 ? 'listing' : 'listings'}
          </p>
          <section className="listing-grid" aria-label="Available products">
            {visibleListings.map((listing) => (
              <ListingCard
                key={listing.id}
                listing={listing}
                currentTime={listing.listing_status === 'sold' ? currentTime : null}
                isFavorite={visibleFavoriteIds.has(Number(listing.id))}
                favoriteBusy={favoriteBusyIds.has(listing.id)}
                onToggleFavorite={user && !adminPreview ? toggleFavorite : null}
              />
            ))}
          </section>
          {pagination.last_page > 1 && (
            <nav className="marketplace-pagination" aria-label="Marketplace pages">
              <Button
                variant="secondary"
                disabled={pagination.current_page <= 1 || loading}
                onClick={() => goToPage(pagination.current_page - 1)}
              >
                Previous
              </Button>
              <span aria-live="polite">Page {pagination.current_page} of {pagination.last_page}</span>
              <Button
                variant="secondary"
                disabled={pagination.current_page >= pagination.last_page || loading}
                onClick={() => goToPage(pagination.current_page + 1)}
              >
                Next
              </Button>
            </nav>
          )}
        </>
      ) : pagination.total > 0 ? (
        <section className="marketplace-empty">
          <BrandLogo className="marketplace-empty-mark" alt="" aria-hidden="true" />
          <h2>This marketplace page is unavailable</h2>
          <p>There are listings on other pages. Return to the last available page to continue browsing.</p>
          <Button variant="secondary" onClick={() => goToPage(pagination.last_page)}>
            Go to page {pagination.last_page}
          </Button>
        </section>
      ) : (
        <section className="marketplace-empty">
          <BrandLogo className="marketplace-empty-mark" alt="" aria-hidden="true" />
          <h2>{hasActiveFilters ? 'No listings match your filters' : 'No available listings yet'}</h2>
          <p>
            {hasActiveFilters
              ? 'Try a different keyword or broaden your filters.'
              : adminPreview
                ? 'There are no items for sale right now. Check back later.'
                : 'There are no items for sale right now. Check back later or share something with the campus community.'}
          </p>
          {hasActiveFilters
            ? <Button variant="secondary" onClick={clearFilters}>Clear filters</Button>
            : <Link className="primary-link" to="/listings/new">
                {adminPreview ? 'Preview selling form' : 'Create a listing'}
              </Link>}
        </section>
      )}

        </section>
      </div>
      <div ref={recommendationsTargetRef} className="marketplace-recommendations-sentinel" aria-hidden="true" />
      {visibleRecommendations?.recommendations.length > 0 && (
        <section className="marketplace-discovery-strip marketplace-recommendations" aria-labelledby="program-recommendations-heading">
          <div>
            <h2 id="program-recommendations-heading">Picked for you</h2>
            <p>Suggestions use your saved searches and items, campus popularity, and your selected program where available. Program matching uses signup details.</p>
          </div>
          <section className="listing-grid" aria-label="Personalized recommendations">
            {visibleRecommendations.recommendations.map((listing) => (
              <ListingCard
                key={listing.id}
                listing={listing}
                currentTime={null}
                isFavorite={visibleFavoriteIds.has(Number(listing.id))}
                favoriteBusy={favoriteBusyIds.has(listing.id)}
                onToggleFavorite={user && !adminPreview ? toggleFavorite : null}
              />
            ))}
          </section>
        </section>
      )}
    </main>
  )
}
