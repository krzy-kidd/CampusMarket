import { useState } from 'react'
import { Button, FormField, SelectInput, TextInput } from '../ui.jsx'
import { CONDITION_LABELS } from './marketplaceUtils.js'

export default function MarketplaceFilters({ categories, subcategories, initialFilters, categoryError, onApply, onClear }) {
  const [filters, setFilters] = useState(initialFilters)
  const [priceError, setPriceError] = useState('')
  const selectedSubcategories = subcategories.filter(
    (subcategory) => String(subcategory.category_id) === filters.category_id,
  )

  function update(event) {
    const { name, value } = event.target
    setPriceError('')
    setFilters((current) => ({
      ...current,
      [name]: value,
      ...(name === 'category_id' ? { subcategory_id: '' } : {}),
    }))
  }

  function submit(event) {
    event.preventDefault()
    if (
      filters.min_price !== ''
      && filters.max_price !== ''
      && Number(filters.max_price) < Number(filters.min_price)
    ) {
      setPriceError('Maximum price must be at least the minimum price.')
      return
    }
    onApply(filters)
  }

  function clear() {
    setFilters({
      search: '',
      category_id: '',
      subcategory_id: '',
      min_price: '',
      max_price: '',
      condition_rating: '',
      sort: 'newest',
    })
    setPriceError('')
    onClear()
  }

  return (
    <section className="marketplace-filters" aria-label="Search and filter listings">
      <form className="marketplace-filter-form" onSubmit={submit}>
        <FormField label="Search by keyword" className="marketplace-filter-search">
          <TextInput
            type="search"
            name="search"
            value={filters.search}
            onChange={update}
            placeholder="Try textbooks or calculators"
            maxLength="100"
          />
        </FormField>
        <div className="marketplace-filter-grid">
          <FormField label="Category">
            <SelectInput name="category_id" value={filters.category_id} onChange={update}>
              <option value="">All categories</option>
              {categories.map((category) => (
                <option key={category.id} value={category.id}>{category.category_name}</option>
              ))}
            </SelectInput>
          </FormField>
          <FormField label="Subcategory">
            <SelectInput
              name="subcategory_id"
              value={filters.subcategory_id}
              onChange={update}
              disabled={!filters.category_id || selectedSubcategories.length === 0}
            >
              <option value="">All subcategories</option>
              {selectedSubcategories.map((subcategory) => (
                <option key={subcategory.id} value={subcategory.id}>{subcategory.subcategory_name}</option>
              ))}
            </SelectInput>
          </FormField>
          <FormField label="Minimum price (PHP)">
            <TextInput name="min_price" type="number" min="0" max="99999999.99" step="0.01" value={filters.min_price} onChange={update} />
          </FormField>
          <FormField label="Maximum price (PHP)">
            <TextInput name="max_price" type="number" min="0" max="99999999.99" step="0.01" value={filters.max_price} onChange={update} />
          </FormField>
          <FormField label="Condition">
            <SelectInput name="condition_rating" value={filters.condition_rating} onChange={update}>
              <option value="">All conditions</option>
              {Object.entries(CONDITION_LABELS).map(([rating, label]) => (
                <option key={rating} value={rating}>{label}</option>
              ))}
            </SelectInput>
          </FormField>
          <FormField label="Sort by">
            <SelectInput name="sort" value={filters.sort} onChange={update}>
              <option value="newest">Newest listings</option>
              <option value="price_asc">Price: low to high</option>
              <option value="price_desc">Price: high to low</option>
            </SelectInput>
          </FormField>
        </div>
        {categoryError && <p className="form-error marketplace-filter-error" role="alert">{categoryError}</p>}
        {priceError && <p className="form-error marketplace-filter-error" role="alert">{priceError}</p>}
        <div className="marketplace-filter-actions">
          <Button type="submit">Apply filters</Button>
          <Button type="button" variant="secondary" onClick={clear}>Clear filters</Button>
        </div>
      </form>
    </section>
  )
}
