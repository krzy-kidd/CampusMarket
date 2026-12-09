import { expect, test } from '@playwright/test'

function json(route, body, status = 200) {
  return route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  })
}

function baseUser(overrides = {}) {
  return {
    id: 10,
    first_name: 'Test',
    last_name: 'Student',
    email: 'student@wmsu.edu.ph',
    account_status: 'active',
    email_verified: true,
    is_verified_for_current_year: true,
    admin_role: null,
    ...overrides,
  }
}

async function mockMarketplaceEndpoints(page) {
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/categories', (route) => json(route, {
    categories: [],
    subcategories: [],
    popular_categories: [],
  }))
  await page.route('**/api/campus-locations', (route) => json(route, { campus_locations: [] }))
  await page.route('**/api/auth/favorites', (route) => json(route, { favorite_listing_ids: [] }))
  await page.route('**/api/auth/saved-searches', (route) => json(route, { saved_searches: [] }))
  await page.route('**/api/auth/recommendations', (route) => json(route, { recommendations: [] }))
  await page.route('**/api/listings*', (route) => json(route, {
    listings: [],
    pagination: { current_page: 1, last_page: 1, total: 0, from: 0, to: 0 },
  }))
}

function listingResponse() {
  return {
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
      seller: {
        id: 20,
        first_name: 'Seller',
        last_name: 'Test',
        is_verified: true,
        rating_average: null,
        rating_count: 0,
      },
      images: [],
    },
  }
}

test('unverified student is prompted to verify before messaging or buying', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, {
    user: baseUser({ is_verified_for_current_year: false }),
  }))
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/listings/7', (route) => json(route, listingResponse()))
  let conversationPosts = 0
  let purchasePosts = 0
  await page.route('**/api/auth/conversations', (route) => {
    if (route.request().method() === 'POST') conversationPosts += 1
    return json(route, {}, 201)
  })
  await page.route('**/api/auth/listings/7/purchase', (route) => {
    purchasePosts += 1
    return json(route, {}, 201)
  })

  await page.goto('/listings/7')

  await expect(page.getByText(/account is limited to browsing/i)).toBeVisible()

  await page.getByRole('button', { name: 'Message seller' }).click()
  const dialog = page.getByRole('dialog', { name: 'Verify your account first' })
  await expect(dialog).toBeVisible()
  expect(conversationPosts).toBe(0)

  await dialog.getByRole('button', { name: 'Keep browsing' }).click()
  await expect(dialog).toHaveCount(0)

  await page.getByRole('button', { name: /Buy now/ }).click()
  await expect(dialog).toBeVisible()
  expect(purchasePosts).toBe(0)
})

test('signed-in student is redirected away from the sign-in page', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, { user: baseUser() }))
  await mockMarketplaceEndpoints(page)

  await page.goto('/login')

  await expect(page).toHaveURL(/\/marketplace$/)
})

test('sign-in promo photo fills the background', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, {}, 401))

  await page.goto('/login')

  const promoPhoto = page.locator('.auth-promo-background')
  await expect(promoPhoto).toBeVisible()
  await expect.poll(() => promoPhoto.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0)
  const brandLogo = page.locator('.auth-promo-brand-logo')
  await expect(brandLogo).toBeVisible()
  await expect.poll(() => brandLogo.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0)
  await expect(page.locator('.auth-promo-brand')).toContainText('RECREO')
  const imageLayout = await promoPhoto.evaluate((image) => ({
    image: image.getBoundingClientRect(),
    panel: image.parentElement.getBoundingClientRect(),
    opacity: getComputedStyle(image).opacity,
    objectFit: getComputedStyle(image).objectFit,
  }))
  expect(imageLayout.image.width).toBeGreaterThan(imageLayout.panel.width * 0.95)
  expect(imageLayout.image.height).toBeGreaterThan(imageLayout.panel.height * 0.95)
  expect(imageLayout.opacity).toBe('1')
  expect(imageLayout.objectFit).toBe('cover')
})

test('remember me stays compact and is sent with the login request', async ({ page }) => {
  let loginPayload
  await page.route('**/api/auth/me', (route) => json(route, {}, 401))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/auth/login', async (route) => {
    loginPayload = route.request().postDataJSON()
    return json(route, { user: baseUser(), message: 'Signed in successfully.' })
  })
  await mockMarketplaceEndpoints(page)

  await page.goto('/login')

  const rememberCheckbox = page.getByRole('checkbox', { name: 'Remember me' })
  const checkboxBounds = await rememberCheckbox.boundingBox()
  expect(checkboxBounds).not.toBeNull()
  expect(checkboxBounds.width).toBeLessThan(24)
  expect(checkboxBounds.height).toBeLessThan(24)
  await page.setViewportSize({ width: 390, height: 844 })
  const mobileCheckboxBounds = await rememberCheckbox.boundingBox()
  expect(mobileCheckboxBounds).not.toBeNull()
  expect(mobileCheckboxBounds.width).toBeLessThan(24)
  expect(mobileCheckboxBounds.height).toBeLessThan(24)
  await rememberCheckbox.check()

  await page.getByRole('textbox', { name: 'WMSU email address' }).fill('student@wmsu.edu.ph')
  await page.getByLabel('Password', { exact: true }).fill('Password2026')
  await page.getByRole('button', { name: 'Sign in' }).click()

  await expect(page).toHaveURL(/\/marketplace$/)
  expect(loginPayload).toEqual({
    email: 'student@wmsu.edu.ph',
    password: 'Password2026',
    remember: true,
  })
})

test('verify email page offers account navigation instead of sign-in when signed in', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, {
    user: baseUser({ email_verified: false, is_verified_for_current_year: false }),
  }))

  await page.goto('/verify-email')

  await expect(page.getByRole('link', { name: 'Account' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Back to sign in' })).toHaveCount(0)
})

test('sign out asks for confirmation and cancelling keeps the session', async ({ page }) => {
  let signedIn = true
  let logoutPosts = 0
  await page.route('**/api/auth/me', (route) => (signedIn
    ? json(route, { user: baseUser() })
    : route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Unauthenticated.' }),
      })))
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/auth/verification/status', (route) => json(route, {
    status: 'not_submitted',
    academic_year: '2026-2027',
    attempts: [],
  }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/auth/logout', (route) => {
    logoutPosts += 1
    signedIn = false
    return json(route, { message: 'Signed out successfully.' })
  })

  await page.goto('/account')

  await page.getByRole('button', { name: 'Sign out' }).click()
  const dialog = page.getByRole('dialog', { name: 'Sign out of RECREO?' })
  await expect(dialog).toBeVisible()
  expect(logoutPosts).toBe(0)

  await dialog.getByRole('button', { name: 'Cancel' }).click()
  await expect(dialog).toHaveCount(0)
  expect(logoutPosts).toBe(0)

  await page.getByRole('button', { name: 'Sign out' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Sign out' }).click()
  await expect.poll(() => logoutPosts).toBe(1)
  await expect(page).toHaveURL(/\/login$/)
})

test('account security hides signed-in devices when sessions are not stored', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, { user: baseUser() }))
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/auth/verification/status', (route) => json(route, {
    status: 'not_submitted',
    academic_year: '2026-2027',
    attempts: [],
  }))
  await page.route('**/api/auth/sessions', (route) => json(route, {
    sessions: [],
    sessions_are_stored: false,
  }))

  await page.goto('/account')

  await expect(page.getByRole('heading', { name: 'Signed-in devices' })).toHaveCount(0)
  await expect(page.getByText(/keeps sessions outside the database/i)).toHaveCount(0)
})

test('account security lists signed-in devices when sessions are stored', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, { user: baseUser() }))
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/auth/verification/status', (route) => json(route, {
    status: 'not_submitted',
    academic_year: '2026-2027',
    attempts: [],
  }))
  await page.route('**/api/auth/sessions', (route) => json(route, {
    sessions: [{
      id: 'other-session',
      ip_address: '10.0.0.5',
      user_agent: 'Mozilla/5.0 (Windows NT 10.0) Chrome/120',
      last_active_at: '2026-12-10T08:00:00+08:00',
      is_current: false,
    }],
    sessions_are_stored: true,
    single_device_session: false,
  }))

  await page.goto('/account')

  await expect(page.getByRole('heading', { name: 'Signed-in devices' })).toBeVisible()
  await expect(page.getByText('Chrome on Windows')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Revoke' })).toBeVisible()
  await expect(page.getByRole('checkbox', { name: /only one active device/i })).not.toBeChecked()
})

test('account security saves the single-device setting', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => json(route, { user: baseUser() }))
  await page.route('**/api/auth/navigation-summary', (route) => json(route, {
    unread_notifications: 0,
    unread_messages: 0,
    active_transactions: 0,
    available_listings: 0,
  }))
  await page.route('**/api/auth/verification/status', (route) => json(route, {
    status: 'not_submitted',
    academic_year: '2026-2027',
    attempts: [],
  }))
  await page.route('**/api/auth/sessions', (route) => json(route, {
    sessions: [{
      id: 'other-session',
      ip_address: '10.0.0.5',
      user_agent: 'Mozilla/5.0 (Windows NT 10.0) Chrome/120',
      last_active_at: '2026-12-10T08:00:00+08:00',
      is_current: false,
    }],
    sessions_are_stored: true,
    single_device_session: false,
  }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  let patchedBody = null
  await page.route('**/api/auth/sessions/settings', (route) => {
    patchedBody = route.request().postDataJSON()
    return json(route, {
      message: 'Only one active device is allowed. Your other devices were signed out.',
      single_device_session: true,
    })
  })

  await page.goto('/account')

  await page.getByRole('checkbox', { name: /only one active device/i }).check()
  await page.getByRole('button', { name: 'Save sign-in protection' }).click()

  await expect(page.getByText('Only one active device is allowed. Your other devices were signed out.')).toBeVisible()
  expect(patchedBody).toEqual({ single_device_session: true })
  await expect(page.getByText('Chrome on Windows')).toHaveCount(0)
})
