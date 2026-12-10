import { expect, test } from '@playwright/test'

async function mockStudentSession(page, profilePhotoUrl) {
  await page.route('**/api/auth/me', (route) => route.fulfill({
    json: {
      user: {
        id: 10,
        first_name: 'Test',
        last_name: 'Student',
        email: 'student@example.test',
        account_status: 'active',
        email_verified: true,
        is_verified_for_current_year: true,
        admin_role: null,
        student_level: 'undergraduate',
        college: 'College of Computing Studies',
        course: 'Bachelor of Science in Information Technology',
        year_level: 'First year',
        section: 'BSIT-1A',
        ...(profilePhotoUrl ? { profile_photo_url: profilePhotoUrl } : {}),
      },
    },
  }))
  await page.route('**/api/auth/navigation-summary', (route) => route.fulfill({
    json: { unread_notifications: 0, unread_messages: 0, active_transactions: 0, available_listings: 0 },
  }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
}

function transactionResponse(id, title) {
  return {
    transaction: {
      id,
      current_user_role: 'buyer',
      listing: { id, title, listing_status: 'available', quantity_available: 1 },
      buyer: { id: 10, first_name: 'Test', last_name: 'Student', profile_photo_url: null },
      seller: { id: 20 + id, first_name: 'Seller', last_name: String(id), profile_photo_url: null },
      transaction_status: 'cancelled',
      agreed_price: '100.00',
      updated_at: '2026-12-02T10:00:00Z',
      meetup_date: null,
      meetup_time: null,
      meetup_at: null,
      meetup_location: null,
      meetup_location_id: null,
      buyer_meetup_confirmed_at: null,
      seller_meetup_confirmed_at: null,
      buyer_completion_confirmed_at: null,
      seller_completion_confirmed_at: null,
      payment_method: null,
      buyer_payment_method_confirmed_at: null,
      seller_payment_method_confirmed_at: null,
      buyer_payment_confirmed_at: null,
      seller_payment_confirmed_at: null,
      seller_unlock_requested_at: null,
      buyer_unlock_response_deadline: null,
      cancellation_reason: 'The meetup could not be arranged.',
      cancellation_requested_by: null,
      cancellation_request_reason: null,
      dispute: null,
      reviews: [],
      events: [],
    },
  }
}

test('public landing page presents the campus marketplace and entry points', async ({ page }) => {
  await page.goto('/')

  const siteLogo = page.locator('.wordmark-logo')
  await expect(siteLogo).toBeVisible()
  await expect.poll(() => siteLogo.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0)
  await expect(page.locator('.wordmark')).toContainText('RECREO')
  await expect(page.getByRole('heading', { name: /buy and sell within your campus community/i })).toBeVisible()
  await expect(page.getByRole('link', { name: /browse marketplace/i })).toHaveAttribute('href', '/marketplace')
  await expect(page.getByRole('link', { name: /create account/i })).toHaveAttribute('href', '/register')
  const campusImage = page.locator('.landing-campus-image')
  await expect(campusImage).toBeVisible()
  await expect.poll(() => campusImage.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0)
  await expect(page.getByText('Meet on campus')).toBeVisible()
  await expect(page.locator('.landing-category-spotlight')).toHaveCount(5)
  await expect(page.getByRole('link', { name: /textbooks and educational materials/i })).toHaveAttribute('href', '/marketplace')
})

test('homepage category shortcuts stay compact on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/')

  const firstCategory = page.locator('.landing-category-spotlight').first()
  await expect(firstCategory).toBeVisible()
  const box = await firstCategory.boundingBox()
  const pageWidth = await page.locator('body').evaluate((body) => ({
    clientWidth: body.clientWidth,
    scrollWidth: body.scrollWidth,
  }))

  expect(box.height).toBeGreaterThanOrEqual(44)
  expect(box.height).toBeLessThan(80)
  expect(pageWidth.scrollWidth).toBeLessThanOrEqual(pageWidth.clientWidth)
})

test('student can open their profile photo from account settings', async ({ page }) => {
  await mockStudentSession(page, '/profile-photos/student.jpg')
  await page.route('**/api/auth/verification/status', (route) => route.fulfill({
    json: { status: 'not_submitted', academic_year: '2026-2027', attempts: [] },
  }))
  await page.route('**/profile-photos/student.jpg', (route) => route.fulfill({
    contentType: 'image/svg+xml',
    body: '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><circle cx="32" cy="32" r="32" fill="#7a1530"/></svg>',
  }))

  await page.goto('/account')

  await page.getByRole('button', { name: "View Test Student's profile photo" }).click()
  await expect(page.getByRole('dialog', { name: "Test Student's profile photo" })).toBeVisible()
  await expect(page.getByRole('dialog').getByRole('img', { name: "Test Student's profile" })).toBeVisible()
})

test('student account shows registration details in the editable profile form', async ({ page }) => {
  await mockStudentSession(page)
  await page.route('**/api/auth/verification/status', (route) => route.fulfill({
    json: { status: 'not_submitted', academic_year: '2026-2027', attempts: [] },
  }))

  await page.goto('/account')

  const details = page.getByRole('region', { name: 'Student details' })
  await expect(details.getByText('Undergraduate')).toBeVisible()
  await expect(details.getByText('College of Computing Studies')).toBeVisible()
  await expect(details.getByText('Bachelor of Science in Information Technology')).toBeVisible()
  await expect(details.locator('dd').getByText('First year')).toBeVisible()
  await expect(details.locator('dd').getByText('BSIT-1A')).toBeVisible()
  await expect(details.getByLabel('Year level')).toHaveValue('First year')
  await expect(details.getByLabel('Section')).toHaveValue('BSIT-1A')
})

test('seller verification badge does not overlap the name on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 })
  await page.route('**/api/users/99', (route) => route.fulfill({
    json: {
      seller: {
        id: 99,
        name: 'Student Name',
        profile_photo_url: null,
        college: 'College of Computing Studies',
        course: 'BSIT',
        year_level: 'First year',
        is_verified: true,
        rating_count: 0,
        completed_sales_count: 0,
        completed_purchases_count: 0,
        cancelled_transactions_count: 0,
        is_repeat_seller: false,
        can_report: false,
        listings: [],
        reviews: [],
      },
    },
  }))

  await page.goto('/sellers/99')

  const name = page.locator('.seller-profile-name')
  const badge = page.locator('.seller-profile-badge')
  await expect(name).toBeVisible()
  await expect(badge).toBeVisible()

  const nameBox = await name.boundingBox()
  const badgeBox = await badge.boundingBox()
  expect(
    badgeBox.x >= nameBox.x + nameBox.width
    || badgeBox.y >= nameBox.y + nameBox.height,
  ).toBe(true)
  await expect(badge).toHaveCSS('letter-spacing', 'normal')
})

test('marketplace cards expand to fill the results grid when there are few listings', async ({ page }) => {
  await page.setViewportSize({ width: 1365, height: 768 })
  await mockStudentSession(page)
  await page.route('**/api/categories', (route) => route.fulfill({
    json: {
      categories: [{ id: 1, category_name: 'Clothing and Accessories' }],
      subcategories: [],
      popular_categories: [{ id: 1, category_name: 'Clothing and Accessories', listing_count: 2 }],
    },
  }))
  await page.route('**/api/campus-locations', (route) => route.fulfill({
    json: { campus_locations: [] },
  }))
  await page.route('**/api/auth/favorites', (route) => route.fulfill({
    json: { favorite_listing_ids: [] },
  }))
  await page.route('**/api/auth/saved-searches', (route) => route.fulfill({
    json: { saved_searches: [] },
  }))
  await page.route('**/api/auth/recommendations', (route) => route.fulfill({
    json: { recommendations: [] },
  }))
  await page.route('**/api/listings*', (route) => route.fulfill({
    json: {
      listings: [1, 2].map((id) => ({
        id,
        title: `Listing ${id}`,
        price: '100.00',
        quantity_available: 1,
        condition_rating: 2,
        listing_status: 'available',
        category: { name: 'Books' },
        subcategory: null,
        seller: {
          id: 20,
          first_name: 'Seller',
          last_name: 'Test',
          is_verified: true,
          rating_average: null,
          rating_count: 0,
        },
        images: [{ url: '/product-photos/listing.jpg' }],
      })),
      pagination: { current_page: 1, last_page: 1, total: 2, from: 1, to: 2 },
    },
  }))
  await page.route('**/product-photos/listing.jpg', (route) => route.fulfill({
    contentType: 'image/svg+xml',
    body: '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="200"><rect width="100" height="200" fill="#7a1530"/></svg>',
  }))

  await page.goto('/marketplace')

  const popularCategory = page.getByRole('button', { name: 'Clothing and Accessories 2' })
  const popularCategoryBox = await popularCategory.boundingBox()
  expect(popularCategoryBox.height).toBeGreaterThanOrEqual(44)
  await popularCategory.click()
  await expect(popularCategory).toHaveAttribute('aria-pressed', 'true')

  const grid = page.getByRole('region', { name: 'Available products' })
  const cards = grid.locator('.listing-card')
  await expect(cards).toHaveCount(2)
  await expect(cards.first().locator('.listing-card-image img')).toHaveCSS('object-fit', 'contain')
  const gridWidth = await grid.evaluate((element) => element.getBoundingClientRect().width)
  const cardWidths = await cards.evaluateAll((elements) => elements.map((element) => element.getBoundingClientRect().width))
  expect(Math.min(...cardWidths) / gridWidth).toBeGreaterThan(0.4)
})

test('marketplace pagination preserves URL filters and reuses a cached page on revisit', async ({ page }) => {
  await mockStudentSession(page)
  await page.route('**/api/categories', (route) => route.fulfill({
    json: { categories: [], subcategories: [], popular_categories: [] },
  }))
  await page.route('**/api/campus-locations', (route) => route.fulfill({
    json: { campus_locations: [] },
  }))
  await page.route('**/api/auth/favorites', (route) => route.fulfill({
    json: { favorite_listing_ids: [] },
  }))
  await page.route('**/api/auth/saved-searches', (route) => route.fulfill({
    json: { saved_searches: [] },
  }))
  await page.route('**/api/auth/recommendations', (route) => route.fulfill({
    json: { recommendations: [] },
  }))
  const listingRequests = []
  await page.route('**/api/listings*', (route) => {
    const url = new URL(route.request().url())
    const currentPage = Number(url.searchParams.get('page') || 1)
    listingRequests.push(url.searchParams.toString())
    const id = currentPage
    return route.fulfill({
      json: {
        listings: [{
          id,
          title: currentPage === 1 ? 'Physics page one item' : 'Physics page two item',
          price: '100.00',
          quantity_available: 1,
          condition_rating: 2,
          listing_status: 'available',
          category: { name: 'Books' },
          subcategory: null,
          seller: {
            id: 20,
            first_name: 'Seller',
            last_name: 'Test',
            is_verified: true,
            rating_average: null,
            rating_count: 0,
          },
          images: [],
        }],
        pagination: { current_page: currentPage, last_page: 2, total: 2, from: currentPage, to: currentPage },
      },
    })
  })

  await page.goto('/marketplace?search=physics')
  await expect(page.getByRole('searchbox', { name: 'Search by keyword' })).toHaveValue('physics')
  await expect(page.getByText('Physics page one item')).toBeVisible()
  await page.getByRole('button', { name: 'Next' }).click()
  await expect(page).toHaveURL(/search=physics&page=2/)
  await expect(page.getByText('Physics page two item')).toBeVisible()
  await page.getByRole('button', { name: 'Previous' }).click()
  await expect(page).toHaveURL(/search=physics(?:&|$)/)
  await expect(page.getByText('Physics page one item')).toBeVisible()
  await page.getByRole('button', { name: 'Next' }).click()
  await expect(page).toHaveURL(/search=physics&page=2/)
  await expect(page.getByText('Physics page two item')).toBeVisible()

  expect(listingRequests.filter((query) => query === 'search=physics&page=2')).toHaveLength(1)
})

test('student can submit a listing report from listing details', async ({ page }) => {
  await mockStudentSession(page)
  await page.route('**/api/listings/7', (route) => route.fulfill({
    json: {
      listing: {
        id: 7,
        title: 'Test listing',
        description: 'Test description',
        price: '125.00',
        quantity_available: 1,
        condition_rating: 2,
        listing_status: 'available',
        category: { id: 1, name: 'Books' },
        subcategory: null,
        seller: { id: 20, first_name: 'Seller', last_name: 'Test', is_verified: true, rating_average: null, rating_count: 0 },
        images: [],
      },
    },
  }))
  let reportSubmitted = false
  await page.route('**/api/auth/reports', async (route) => {
    if (route.request().method() === 'POST') {
      reportSubmitted = true
      await route.fulfill({ status: 201, json: { message: 'Submitted' } })
      return
    }
    await route.continue()
  })

  await page.goto('/listings/7')
  await page.getByRole('button', { name: 'Report listing' }).click()
  await page.locator('#listing-report-form select').selectOption('Safety concern')
  await page.locator('#listing-report-form textarea').fill('This listing raises a campus safety concern.')
  await page.getByRole('button', { name: 'Submit report' }).click()

  await expect(page.getByRole('status')).toContainText('report has been sent')
  expect(reportSubmitted).toBe(true)
})

test('student report history shows status and admin resolution notes', async ({ page }) => {
  await mockStudentSession(page)
  await page.route('**/api/auth/reports', (route) => route.fulfill({
    json: {
      data: [{
        id: 4,
        reason: 'Safety concern',
        description: 'A report from this test student.',
        report_status: 'resolved',
        resolution_notes: 'Reviewed by the admin team.',
        listing_id: 7,
        listing: { id: 7, title: 'Test listing' },
        reported_user: null,
        created_at: '2026-12-01T10:00:00Z',
      }],
      current_page: 1,
      last_page: 1,
    },
  }))

  await page.goto('/reports')

  await expect(page.getByRole('heading', { name: 'My reports' })).toBeVisible()
  await expect(page.getByText('Reviewed by the admin team.')).toBeVisible()
  await expect(page.getByText('resolved')).toBeVisible()
})

test('sub-admin workspace exposes moderation tools but hides super-admin controls', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => route.fulfill({
    json: {
      user: {
        id: 30,
        first_name: 'Sub',
        last_name: 'Admin',
        email: 'subadmin@example.test',
        account_status: 'active',
        email_verified: true,
        admin_role: 'verification_admin',
        profile_photo_url: '/profile-photos/sub-admin.jpg',
      },
    },
  }))
  await page.route('**/api/auth/admin/dashboard', (route) => route.fulfill({
    json: {
      role: 'verification_admin',
      current_academic_year: '2026-2027',
      pending_verifications: 1,
      reviews_by_admin: 0,
      approvals_by_admin: 0,
      rejections_by_admin: 0,
      pending_reports: 0,
      pending_disputes: 0,
      active_listings: 0,
      monthly_analytics: [],
    },
  }))
  await page.route('**/api/auth/admin/verifications', (route) => route.fulfill({
    json: {
      data: [{
        id: 8,
        user: {
          first_name: 'Student',
          last_name: 'Test',
          email: 'student@example.test',
          profile_photo_url: '/profile-photos/student.jpg',
        },
        academic_year: { academic_year: '2026-2027' },
        current_attempt_id: null,
      }],
      current_page: 1,
      last_page: 1,
    },
  }))

  await page.goto('/admin')

  await page.getByRole('button', { name: "View Sub Admin's profile photo" }).click()
  await expect(page.getByRole('dialog', { name: "Sub Admin's profile photo" })).toBeVisible()
  await expect(page.getByRole('dialog').locator('img')).toHaveAttribute('src', '/profile-photos/sub-admin.jpg')
  await page.getByRole('button', { name: 'Close dialog' }).click()

  await page.getByRole('button', { name: "View Student Test's profile photo" }).click()
  await expect(page.getByRole('dialog', { name: "Student Test's profile photo" })).toBeVisible()
  await expect(page.getByRole('dialog').getByRole('img', { name: "Student Test's profile" })).toBeVisible()
  await page.getByRole('button', { name: 'Close dialog' }).click()

  const navigation = page.getByRole('navigation', { name: 'Admin sections' })
  await expect(navigation.getByRole('button', { name: 'Reports' })).toBeVisible()
  await expect(navigation.getByRole('button', { name: 'Transaction disputes' })).toBeVisible()
  await expect(navigation.getByRole('button', { name: 'Listing moderation' })).toBeVisible()
  await expect(navigation.getByRole('button', { name: 'Review moderation' })).toBeVisible()
  await expect(navigation.getByRole('button', { name: 'Academic years' })).toHaveCount(0)
  await expect(navigation.getByRole('button', { name: 'Administrators' })).toHaveCount(0)
  await expect(navigation.getByRole('button', { name: 'Platform settings' })).toHaveCount(0)
  await expect(navigation.getByRole('button', { name: 'Audit logs' })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Marketplace growth' })).toBeVisible()
})

test('message threads stay chronological and clear prior conversation data when the ID changes', async ({ page }) => {
  await mockStudentSession(page)
  const conversationResponse = (id, title, messages) => ({
    conversation: {
      id,
      listing: { id, title, price: '100.00', listing_status: 'available' },
      participant: { id: 20 + id, first_name: 'Seller', last_name: String(id), profile_photo_url: null },
      messaging_blocked: false,
      blocked_by_me: false,
      current_user_role: 'buyer',
      transaction: null,
    },
    messages,
    next_cursor: null,
  })
  await page.route('**/api/auth/conversations/1', (route) => route.fulfill({
    json: conversationResponse(1, 'First listing', [
      { id: 2, sender_id: 21, message_text: 'Newer message', sent_at: '2026-12-02T10:01:00Z', read_at: null },
      { id: 1, sender_id: 10, message_text: 'Older message', sent_at: '2026-12-02T10:00:00Z', read_at: null },
    ]),
  }))
  await page.route('**/api/auth/conversations/2', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 400))
    await route.fulfill({
      json: conversationResponse(2, 'Second listing', [
        { id: 4, sender_id: 22, message_text: 'Second thread message', sent_at: '2026-12-02T11:00:00Z', read_at: null },
      ]),
    })
  })

  await page.goto('/messages/1')
  await expect(page.getByRole('heading', { name: 'First listing' })).toBeVisible()
  await expect(page.locator('.message-bubble p')).toHaveText(['Older message', 'Newer message'])

  await page.evaluate(() => {
    window.history.pushState({}, '', '/messages/2')
    window.dispatchEvent(new PopStateEvent('popstate'))
  })

  await expect(page.getByText(/Loading conversation/)).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Second listing' })).toBeVisible()
  await expect(page.getByText('Older message')).toHaveCount(0)
  await expect(page.getByText('Second thread message')).toBeVisible()
})

test('transaction details clear the previous record while a different ID loads', async ({ page }) => {
  await mockStudentSession(page)
  await page.route('**/api/auth/campus-meetup-locations', (route) => route.fulfill({
    json: { campus_locations: [] },
  }))
  await page.route('**/api/auth/transactions/1', (route) => route.fulfill({
    json: transactionResponse(1, 'First transaction item'),
  }))
  await page.route('**/api/auth/transactions/2', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 400))
    await route.fulfill({
      json: transactionResponse(2, 'Second transaction item'),
    })
  })

  await page.goto('/transactions/1')
  await expect(page.getByRole('heading', { name: 'First transaction item' })).toBeVisible()
  await page.evaluate(() => {
    window.history.pushState({}, '', '/transactions/2')
    window.dispatchEvent(new PopStateEvent('popstate'))
  })

  await expect(page.getByText(/Loading transaction/)).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Second transaction item' })).toBeVisible()
  await expect(page.getByText('First transaction item')).toHaveCount(0)
})

test('unchanged transaction polls do not repeatedly refresh navigation counts', async ({ page }) => {
  await mockStudentSession(page)
  let navigationSummaryRequests = 0
  let transactionRequests = 0
  await page.route('**/api/auth/navigation-summary', (route) => {
    navigationSummaryRequests += 1
    return route.fulfill({
      json: { unread_notifications: 0, unread_messages: 0, active_transactions: 0, available_listings: 0 },
    })
  })
  await page.route('**/api/auth/campus-meetup-locations', (route) => route.fulfill({
    json: { campus_locations: [] },
  }))
  await page.route('**/api/auth/transactions/3', (route) => {
    transactionRequests += 1
    return route.fulfill({ json: transactionResponse(3, 'Polling test item') })
  })

  await page.goto('/transactions/3')
  await expect(page.getByRole('heading', { name: 'Polling test item' })).toBeVisible()
  await page.waitForTimeout(500)
  const requestsAfterInitialLoad = navigationSummaryRequests
  await page.waitForTimeout(12500)

  expect(transactionRequests).toBeGreaterThan(1)
  expect(navigationSummaryRequests).toBe(requestsAfterInitialLoad)
})

test('super admin categories section loads subcategories and review moderation renders', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => route.fulfill({
    json: {
      user: {
        id: 1,
        first_name: 'Super',
        last_name: 'Admin',
        email: 'super@wmsu.edu.ph',
        account_status: 'active',
        email_verified: true,
        admin_role: 'super_admin',
      },
    },
  }))
  await page.route('**/api/auth/admin/dashboard', (route) => route.fulfill({
    json: {
      role: 'super_admin',
      current_academic_year: '2026-2027',
      pending_verifications: 0,
      pending_reports: 0,
      pending_disputes: 0,
      active_listings: 0,
      total_students: 0,
      active_students: 0,
      categories: 1,
      active_admins: 1,
      monthly_analytics: [],
    },
  }))
  await page.route('**/api/auth/admin/verifications', (route) => route.fulfill({
    json: { data: [], current_page: 1, last_page: 1 },
  }))
  await page.route('**/api/auth/admin/audit-logs', (route) => route.fulfill({
    json: { data: [], current_page: 1, last_page: 1 },
  }))
  await page.route('**/api/auth/admin/categories', (route) => route.fulfill({
    json: {
      categories: [{ id: 10, category_name: 'Textbooks', listings_count: 2, subcategories_count: 1 }],
    },
  }))
  await page.route('**/api/auth/admin/subcategories', (route) => route.fulfill({
    json: {
      subcategories: [{ id: 20, category_id: 10, subcategory_name: 'STEM Reviewers', listings_count: 2, category: { id: 10, category_name: 'Textbooks' } }],
    },
  }))
  await page.route('**/api/auth/admin/reviews', (route) => route.fulfill({
    json: {
      data: [{
        id: 5,
        rating: 5,
        comment: 'Smooth meetup on campus.',
        moderation_status: 'visible',
        moderation_reason: null,
        moderation_history_count: 0,
        reviewer: { first_name: 'Ana', last_name: 'Cruz' },
        reviewed_user: { first_name: 'Ben', last_name: 'Lee' },
      }],
      current_page: 1,
      last_page: 1,
    },
  }))

  await page.goto('/admin')
  const navigation = page.getByRole('navigation', { name: 'Admin sections' })

  await navigation.getByRole('button', { name: 'Categories' }).click()
  await expect(page.getByRole('heading', { name: 'STEM Reviewers' })).toBeVisible()

  await navigation.getByRole('button', { name: 'Review moderation' }).click()
  await expect(page.getByText('Smooth meetup on campus.')).toBeVisible()
})

test('landing, auth, and marketplace pages render without uncaught runtime errors', async ({ page }) => {
  const pageErrors = []
  page.on('pageerror', (error) => pageErrors.push(error.message))

  await page.route('**/api/auth/me', (route) => route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } }))
  await page.route('**/api/academic-catalog', (route) => route.fulfill({ json: { colleges: [] } }))
  await page.route('**/api/categories', (route) => route.fulfill({ json: { categories: [], subcategories: [], popular_categories: [] } }))
  await page.route('**/api/campus-locations', (route) => route.fulfill({ json: { campus_locations: [] } }))
  await page.route('**/api/listings*', (route) => route.fulfill({
    json: { listings: [], pagination: { current_page: 1, last_page: 1, total: 0, from: 0, to: 0 } },
  }))

  await page.goto('/')
  await expect(page.getByRole('heading', { name: /buy and sell within your campus community/i })).toBeVisible()

  await page.goto('/login')
  await expect(page.getByRole('heading', { name: /sign in/i })).toBeVisible()

  await page.goto('/register')
  await expect(page.getByRole('heading', { name: /create your account/i })).toBeVisible()

  await page.goto('/marketplace')
  await expect(page.getByRole('heading', { name: /find your next campus essential/i })).toBeVisible()

  expect(pageErrors).toEqual([])
})
