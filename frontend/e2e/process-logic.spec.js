import { expect, test } from '@playwright/test'

function json(route, body, status = 200) {
  return route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  })
}

function mockAuthenticatedUser(page, user) {
  return page.route('**/api/auth/me', (route) => json(route, { user }))
}

test('buyer can start another purchase request after completing a multi-quantity listing transaction', async ({ page }) => {
  const buyer = {
    id: 1,
    first_name: 'Ana',
    last_name: 'Buyer',
    email: 'ana@wmsu.edu.ph',
    account_status: 'active',
    is_admin: false,
    is_verified_for_current_year: true,
    verification: { submission_status: 'approved' },
  }
  let createdRepeatRequest = false

  await mockAuthenticatedUser(page, buyer)
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_messages: 0,
    unread_notifications: 0,
    active_transactions: 0,
  }))
  await page.route('**/api/auth/conversations/41', (route) => json(route, {
    conversation: {
      id: 41,
      current_user_role: 'buyer',
      messaging_blocked: false,
      blocked_by_me: false,
      participant: {
        id: 2,
        first_name: 'Ben',
        last_name: 'Seller',
        profile_photo_url: null,
      },
      listing: {
        id: 9,
        title: 'Chemistry Lab Coat',
        price: '350.00',
        listing_status: 'available',
        quantity_available: 2,
      },
      transaction: {
        id: 30,
        transaction_status: 'completed',
        agreed_price: '350.00',
      },
    },
    messages: [],
    next_cursor: null,
  }))
  await page.route('**/api/auth/conversations/41/transactions', async (route) => {
    createdRepeatRequest = true
    return json(route, { transaction: { id: 31 } }, 201)
  })
  await page.route('**/api/auth/transactions/31', (route) => json(route, {
    transaction: {
      id: 31,
      transaction_status: 'pending_agreement',
      current_user_role: 'buyer',
      agreed_price: '350.00',
      listing: { id: 9, title: 'Chemistry Lab Coat', price: '350.00' },
      buyer: buyer,
      seller: { id: 2, first_name: 'Ben', last_name: 'Seller' },
      events: [],
      reviews: [],
    },
  }))
  await page.route('**/api/campus-meetup-locations', (route) => json(route, { campus_locations: [] }))
  await page.route('**/api/auth/campus-meetup-locations', (route) => json(route, { campus_locations: [] }))
  await page.route('**/api/campus-locations', (route) => json(route, { campus_locations: [] }))

  await page.goto('/messages/41')
  await expect(page.getByText(/Previous purchase completed/i)).toBeVisible()
  await page.getByRole('button', { name: 'Start a new purchase request' }).click()
  await expect.poll(() => createdRepeatRequest).toBe(true)
})

test('custom other meetup location stays selected and date/time confirmation tracks edited values', async ({ page }) => {
  const buyer = {
    id: 1,
    first_name: 'Ana',
    last_name: 'Buyer',
    email: 'ana@wmsu.edu.ph',
    account_status: 'active',
    is_admin: false,
    is_verified_for_current_year: true,
    verification: { submission_status: 'approved' },
  }

  await mockAuthenticatedUser(page, buyer)
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_messages: 0,
    unread_notifications: 0,
    active_transactions: 1,
  }))
  await page.route('**/api/auth/campus-meetup-locations', (route) => json(route, {
    campus_locations: [
      { id: 10, name: 'Main Library', zone: 'Ground Floor', description: 'Front lobby' },
    ],
  }))
  await page.route('**/api/auth/transactions/77', (route) => json(route, {
    transaction: {
      id: 77,
      transaction_status: 'pending_agreement',
      current_user_role: 'buyer',
      agreed_price: '200.00',
      meetup_date: '2099-05-01',
      meetup_time: '14:00',
      meetup_location_id: null,
      meetup_location: 'Student Union Gazebo',
      buyer_meetup_confirmed_at: null,
      seller_meetup_confirmed_at: null,
      meetup_reschedule_proposed_by: null,
      payment_method: null,
      buyer_payment_method_confirmed_at: null,
      seller_payment_method_confirmed_at: null,
      buyer_payment_confirmed_at: null,
      seller_payment_confirmed_at: null,
      buyer_completion_confirmed_at: null,
      seller_completion_confirmed_at: null,
      cancellation_status: 'none',
      cancellation_requested_by: null,
      cancellation_reason: null,
      unlock_status: 'none',
      unlock_requested_by: null,
      listing: { id: 9, title: 'Calculator', price: '200.00' },
      buyer,
      seller: { id: 2, first_name: 'Ben', last_name: 'Seller' },
      events: [],
      reviews: [],
      dispute: null,
    },
  }))

  await page.goto('/transactions/77')
  const locationSelect = page.getByLabel('Public campus meetup location')
  await expect(locationSelect).toHaveValue('other')
  await expect(page.getByPlaceholder('Describe a public, well-lit campus location')).toHaveValue('Student Union Gazebo')

  await page.getByRole('button', { name: 'Confirm date' }).click()
  await expect(page.getByRole('button', { name: 'Date confirmed' })).toBeVisible()

  await page.getByLabel('Meetup date').fill('2099-05-02')
  await expect(page.getByRole('button', { name: 'Confirm date' })).toBeVisible()
})

test('seller profile prevents duplicate report submissions while request is in flight', async ({ page }) => {
  const viewer = {
    id: 1,
    first_name: 'Ana',
    last_name: 'Buyer',
    email: 'ana@wmsu.edu.ph',
    account_status: 'active',
    is_admin: false,
    is_verified_for_current_year: true,
    verification: { submission_status: 'approved' },
  }
  let postCount = 0

  await mockAuthenticatedUser(page, viewer)
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_messages: 0,
    unread_notifications: 0,
    active_transactions: 0,
  }))
  await page.route('**/api/users/5', (route) => json(route, {
    seller: {
      id: 5,
      name: 'Carl Vendor',
      profile_photo_url: null,
      college: 'Engineering',
      course: 'BSCS',
      year_level: '3rd Year',
      is_verified: true,
      can_report: true,
      rating_average: null,
      rating_count: 0,
      completed_sales_count: 0,
      completed_purchases_count: 0,
      cancelled_transactions_count: 0,
      is_repeat_seller: false,
      listings: [],
      reviews: [],
    },
  }))
  await page.route('**/api/auth/reports', async (route) => {
    postCount += 1
    await new Promise((resolve) => setTimeout(resolve, 1000))
    return json(route, { message: 'Created' }, 201)
  })

  await page.goto('/sellers/5')
  await page.getByLabel('Report this seller').selectOption('Safety concern')
  await page.getByRole('textbox', { name: 'Describe what happened' }).fill('Checking double-submit prevention.')

  const submitButton = page.getByRole('button', { name: 'Submit report' })
  await submitButton.click()
  await expect(page.getByRole('button', { name: 'Submitting report…' })).toBeDisabled()
  await expect(page.getByText('Your report was submitted for admin review.')).toBeVisible()
  expect(postCount).toBe(1)
})

test('my listings hides admin-moderated listings as soon as moderation is detected', async ({ page }) => {
  const seller = {
    id: 1,
    first_name: 'Ana',
    last_name: 'Seller',
    email: 'ana@wmsu.edu.ph',
    account_status: 'active',
    email_verified: true,
    is_verified_for_current_year: true,
    admin_role: null,
  }
  const listings = [
    {
      id: 91,
      title: 'Chemistry Book',
      price: '250.00',
      quantity_available: 1,
      listing_status: 'available',
      images: [],
      admin_moderated_at: null,
      admin_content_deletion_started_at: null,
      admin_content_deleted_at: null,
    },
    {
      id: 92,
      title: 'Archived Notebook',
      price: '50.00',
      quantity_available: 1,
      listing_status: 'archived',
      images: [],
      admin_moderated_at: null,
      admin_content_deletion_started_at: null,
      admin_content_deleted_at: null,
    },
  ]
  let listingRequests = 0

  await mockAuthenticatedUser(page, seller)
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_messages: 0,
    unread_notifications: 0,
    active_transactions: 0,
  }))
  await page.route('**/api/auth/listings', (route) => {
    listingRequests += 1
    if (listingRequests > 1) {
      listings[0].listing_status = 'archived'
      listings[0].admin_moderated_at = '2026-12-09T12:00:00Z'
    }
    return json(route, { listings })
  })

  await page.goto('/my-listings')
  await expect(page.getByRole('heading', { name: 'Chemistry Book' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Archived Notebook' })).toBeVisible()
  await expect.poll(() => listingRequests, { timeout: 10000 }).toBeGreaterThan(1)
  await expect(page.getByRole('heading', { name: 'Chemistry Book' })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Archived Notebook' })).toBeVisible()
})
