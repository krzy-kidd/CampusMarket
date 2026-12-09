import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useOutletContext, useParams } from 'react-router-dom'
import { Button } from '../components/ui.jsx'
import { CONDITION_LABELS, MAX_LISTING_IMAGES } from '../components/marketplace/marketplaceUtils.js'
import './MarketplacePage.css'
import api from '../lib/api.js'
import { ensureCsrfCookie, getErrorMessage } from '../lib/http.js'

export function ListingFormPage() {
  const { adminPreview = false, user = null } = useOutletContext() || {}
  const { listingId } = useParams()
  const navigate = useNavigate()
  const isEditing = Boolean(listingId)
  const [form, setForm] = useState({
    category_id: '',
    subcategory_id: '',
    title: '',
    description: '',
    price: '',
    quantity_available: '1',
    condition_rating: '2',
  })
  const [categories, setCategories] = useState([])
  const [subcategories, setSubcategories] = useState([])
  const [existingImages, setExistingImages] = useState([])
  const [removeImageIds, setRemoveImageIds] = useState([])
  const [isVerified, setIsVerified] = useState(false)
  const [error, setError] = useState('')
  const [loadError, setLoadError] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [retryKey, setRetryKey] = useState(0)
  const [selectedPhotos, setSelectedPhotos] = useState([])
  const imageInputRef = useRef(null)
  const selectedPhotoUrlsRef = useRef(new Set())

  useEffect(() => {
    const selectedPhotoUrls = selectedPhotoUrlsRef.current
    return () => selectedPhotoUrls.forEach((url) => URL.revokeObjectURL(url))
  }, [])

  useEffect(() => {
    let active = true
    const listingRequest = new AbortController()
    async function loadForm() {
      try {
        const [categoryResponse, verificationResponse] = await Promise.all([
          api.get('/api/categories'),
          api.get('/api/auth/verification/status'),
        ])
        let currentListing = null
        if (isEditing) {
          const { data } = await api.get(`/api/auth/listings/${listingId}`, { signal: listingRequest.signal })
          currentListing = data.listing
        }
        if (!active) return
        setCategories(categoryResponse.data.categories)
        setSubcategories(categoryResponse.data.subcategories)
        setIsVerified(
          user?.account_status === 'active'
          && user?.email_verified
          && verificationResponse.data.is_verified,
        )
        if (currentListing) {
          setForm({
            category_id: String(currentListing.category.id),
            subcategory_id: String(currentListing.subcategory?.id || ''),
            title: currentListing.title,
            description: currentListing.description,
            price: currentListing.price,
            quantity_available: String(currentListing.quantity_available ?? 1),
            condition_rating: String(currentListing.condition_rating),
          })
          setExistingImages(currentListing.images)
        }
      } catch (requestError) {
        if (!active) return
        if (requestError.response?.status === 401) navigate('/login', { replace: true })
        else setLoadError(getErrorMessage(requestError))
      } finally {
        if (active) setLoading(false)
      }
    }
    loadForm()
    return () => {
      active = false
      listingRequest.abort()
    }
  }, [isEditing, listingId, navigate, retryKey, user])

  function update(event) {
    setForm({ ...form, [event.target.name]: event.target.value })
  }

  function toggleImageRemoval(imageId) {
    setRemoveImageIds((current) => current.includes(imageId)
      ? current.filter((id) => id !== imageId)
      : [...current, imageId])
  }

  function selectPhotos(files) {
    const photos = Array.from(files || [])
    if (photos.length === 0) return

    const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/webp'])
    const remainingImageCount = existingImages.length - removeImageIds.length + selectedPhotos.length
    const validationMessage = photos.some((file) => !allowedTypes.has(file.type))
      ? 'Choose JPG, PNG, or WebP photos only.'
      : photos.some((file) => file.size > 5 * 1024 * 1024)
        ? 'Each photo must be 5 MB or smaller.'
        : remainingImageCount + photos.length > MAX_LISTING_IMAGES
          ? `A listing can have no more than ${MAX_LISTING_IMAGES} photos in total.`
          : ''

    if (validationMessage) {
      setError(validationMessage)
      return
    }

    const newPhotos = photos.map((file) => {
      const previewUrl = URL.createObjectURL(file)
      selectedPhotoUrlsRef.current.add(previewUrl)
      return { file, previewUrl }
    })
    setSelectedPhotos((current) => [...current, ...newPhotos])
    setError('')
  }

  function removeSelectedPhoto(indexToRemove) {
    setSelectedPhotos((current) => {
      const target = current[indexToRemove]
      if (target?.previewUrl) {
        URL.revokeObjectURL(target.previewUrl)
        selectedPhotoUrlsRef.current.delete(target.previewUrl)
      }
      return current.filter((_, index) => index !== indexToRemove)
    })
  }

  async function submit(event) {
    event.preventDefault()
    if (adminPreview) return
    const remainingImageCount = existingImages.length - removeImageIds.length
    const totalImageCount = remainingImageCount + selectedPhotos.length
    if (totalImageCount < 1 || totalImageCount > MAX_LISTING_IMAGES) {
      setError(`A listing must have between 1 and ${MAX_LISTING_IMAGES} photos. Add at least one photo, remove a current photo, or choose fewer new photos.`)
      return
    }
    if (selectedPhotos.some(({ file }) => file.size > 5 * 1024 * 1024)) {
      setError('Each photo must be 5 MB or smaller.')
      return
    }
    setBusy(true)
    setError('')
    try {
      await ensureCsrfCookie()
      const body = new FormData()
      Object.entries(form).forEach(([key, value]) => body.append(key, value))
      selectedPhotos.forEach(({ file }) => body.append('images[]', file))
      removeImageIds.forEach((id) => body.append('remove_image_ids[]', id))
      if (isEditing) {
        body.append('_method', 'PATCH')
        await api.post(`/api/auth/listings/${listingId}`, body)
      } else {
        await api.post('/api/auth/listings', body)
      }
      navigate('/my-listings', { replace: true })
    } catch (requestError) {
      setError(getErrorMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  if (loading) {
    return <main className="marketplace-shell"><p role="status">Loading listing form…</p></main>
  }

  if (loadError) {
    return (
      <main className="marketplace-shell">
        <section className="marketplace-empty marketplace-error-state">
          <h1>Listing form unavailable</h1>
          <p role="alert">{loadError}</p>
          <Button
            variant="secondary"
            onClick={() => {
              setLoadError('')
              setLoading(true)
              setRetryKey((key) => key + 1)
            }}
          >
            Try again
          </Button>
          <Link className="secondary-link" to={isEditing ? '/my-listings' : '/marketplace'}>
            Back to {isEditing ? 'my listings' : 'marketplace'}
          </Link>
        </section>
      </main>
    )
  }

  return (
    <main className="marketplace-shell listing-form-shell">
      <section className="listing-form-card">
        <p className="eyebrow">Fixed-price selling</p>
        <h1>{isEditing ? 'Edit listing' : 'Create a listing'}</h1>
        <p className="listing-form-intro">
          {isEditing
            ? 'Keep your item details and photos up to date.'
            : 'Share a useful item with WMSU students. Add clear photos and a fair fixed price.'}
        </p>
        {adminPreview ? (
          <p className="account-notice" role="status">
            Read-only admin preview: this form is for inspection only; no listing changes can be saved.
          </p>
        ) : !isVerified && (
          <p className="account-notice">
            Your email and current academic-year COR must be approved before you can publish or relist an item. <Link className="text-link" to="/account">Check verification</Link>
          </p>
        )}
        {error && <p className="form-error" role="alert">{error}</p>}
        <form className="listing-form" onSubmit={submit}>
          <fieldset
            className="preview-readonly-controls"
            disabled={adminPreview}
            aria-label="Listing form controls"
          >
          <label>
            Product title
            <input name="title" value={form.title} onChange={update} required maxLength="120" />
          </label>
          <label>
            Category
            <select name="category_id" value={form.category_id} onChange={(event) => setForm({ ...form, category_id: event.target.value, subcategory_id: '' })} required>
              <option value="">Choose a category</option>
              {categories.map((category) => (
                <option key={category.id} value={category.id}>{category.category_name}</option>
              ))}
            </select>
          </label>
          <label>
            Subcategory
            <select
              name="subcategory_id"
              value={form.subcategory_id || ''}
              onChange={update}
              required
              disabled={!form.category_id}
            >
              <option value="">Choose a subcategory</option>
              {subcategories.filter((subcategory) => String(subcategory.category_id) === String(form.category_id))
                .map((subcategory) => (
                  <option key={subcategory.id} value={subcategory.id}>{subcategory.subcategory_name}</option>
                ))}
            </select>
          </label>
          <label>
            Description
            <textarea name="description" value={form.description} onChange={update} required maxLength="800" rows="6" />
          </label>
          <div className="listing-form-row listing-form-row-inventory">
            <label>
              <span>Fixed price per item (PHP)</span>
              <input name="price" type="number" value={form.price} onChange={update} min="0.01" max="99999999.99" step="0.01" required />
            </label>
            <label>
              <span>Quantity available</span>
              <input
                name="quantity_available"
                type="number"
                value={form.quantity_available}
                onChange={update}
                min="1"
                max="9999"
                step="1"
                required
              />
            </label>
            <label>
              <span>Condition</span>
              <select name="condition_rating" value={form.condition_rating} onChange={update} required>
                {Object.entries(CONDITION_LABELS).map(([rating, label]) => (
                  <option key={rating} value={rating}>{label}</option>
                ))}
              </select>
            </label>
          </div>
          <p className="listing-form-hint">Set how many identical items you have for sale. Buyers request one item per purchase.</p>
          {isEditing && existingImages.length > 0 && (
            <fieldset className="existing-images">
              <legend>Current photos</legend>
              <div className="existing-image-grid">
                {existingImages.map((image) => (
                  <label key={image.id} className={removeImageIds.includes(image.id) ? 'existing-image is-removed' : 'existing-image'}>
                    <img src={image.url} alt="" loading="lazy" decoding="async" />
                    <span><input type="checkbox" checked={removeImageIds.includes(image.id)} onChange={() => toggleImageRemoval(image.id)} /> Remove</span>
                  </label>
                ))}
              </div>
            </fieldset>
          )}
          <label>
            {isEditing ? 'Add photos' : `Product photos (1–${MAX_LISTING_IMAGES} required)`}
            <input
              ref={imageInputRef}
              name="images"
              type="file"
              accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
              multiple
              aria-required={!isEditing}
              onChange={(event) => {
                selectPhotos(event.target.files)
                event.target.value = ''
              }}
            />
          </label>
          <p className="listing-form-hint">Select multiple photos at once, or add more later. At least 1 and no more than {MAX_LISTING_IMAGES} photos are required per listing. JPG, PNG, or WebP; maximum 5 MB per photo.</p>
          {selectedPhotos.length > 0 && (
            <section className="selected-image-preview" aria-label="Selected photo previews">
              <div className="selected-image-preview-heading">
                <h2>New photos ({selectedPhotos.length})</h2>
                <button
                  type="button"
                  className="text-button"
                  onClick={() => {
                    selectedPhotoUrlsRef.current.forEach((url) => URL.revokeObjectURL(url))
                    selectedPhotoUrlsRef.current.clear()
                    setSelectedPhotos([])
                    if (imageInputRef.current) imageInputRef.current.value = ''
                  }}
                >
                  Clear selection
                </button>
              </div>
              <div className="existing-image-grid">
                {selectedPhotos.map(({ file, previewUrl }, index) => (
                  <figure className="selected-image" key={`${file.name}-${file.lastModified}-${index}`}>
                    <img src={previewUrl} alt={`Preview ${index + 1}: ${file.name}`} />
                    <figcaption>
                      <span>{file.name}</span>
                      <button
                        type="button"
                        className="text-button danger-text"
                        onClick={() => removeSelectedPhoto(index)}
                      >
                        Remove
                      </button>
                    </figcaption>
                  </figure>
                ))}
              </div>
            </section>
          )}
          {!adminPreview && (
            <button className="primary-link" type="submit" disabled={busy || (!isVerified && !isEditing)}>
              {busy ? 'Please wait…' : isEditing ? 'Save changes' : 'Publish listing'}
            </button>
          )}
          </fieldset>
        </form>
      </section>
    </main>
  )
}

export function ListingFormRoute() {
  const { listingId } = useParams()
  return <ListingFormPage key={listingId || 'new'} />
}
