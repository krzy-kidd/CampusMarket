import { expect, test } from '@playwright/test'

const superAdmin = {
  id: 1,
  first_name: 'Super',
  last_name: 'Admin',
  email: 'super@wmsu.edu.ph',
  account_status: 'active',
  email_verified: true,
  admin_role: 'super_admin',
}

const student = { id: 15, first_name: 'Ana', last_name: 'Cruz', email: 'ana@wmsu.edu.ph', role: 'student' }
const subAdmin = { id: 30, first_name: 'Sub', last_name: 'Admin', email: 'sub@wmsu.edu.ph', role: 'verification_admin' }

async function mockAdminWorkspace(page) {
  await page.route('**/api/auth/me', (route) => route.fulfill({ json: { user: superAdmin } }))
  await page.route('**/api/auth/navigation-summary', (route) => route.fulfill({
    json: { unread_notifications: 0, unread_messages: 0, active_transactions: 0, available_listings: 0 },
  }))
  await page.route('**/api/auth/admin/dashboard', (route) => route.fulfill({
    json: {
      role: 'super_admin',
      current_academic_year: '2026-2027',
      pending_verifications: 0,
      active_students: 2,
      pending_reports: 0,
      pending_disputes: 0,
      categories: 5,
      reviews_by_admin: 0,
      approvals_by_admin: 0,
      rejections_by_admin: 0,
      active_listings: 0,
      monthly_analytics: [],
    },
  }))
  await page.route('**/api/auth/admin/verifications', (route) => route.fulfill({
    json: { data: [], current_page: 1, last_page: 1 },
  }))
  await page.route('**/api/auth/admin/audit-logs', (route) => route.fulfill({
    json: { data: [], current_page: 1, last_page: 1 },
  }))
}

test('super admin separates students from administrators when sending a direct notice', async ({ page }) => {
  const sentPayloads = []

  await mockAdminWorkspace(page)
  await page.route('**/api/auth/admin/notice-recipients**', (route) => {
    const role = new URL(route.request().url()).searchParams.get('role')
    return route.fulfill({
      json: {
        scope: role === 'admin' ? 'admin' : 'student',
        recipients: role === 'admin' ? [subAdmin] : [student],
      },
    })
  })
  await page.route('**/api/auth/admin/notices', (route) => {
    if (route.request().method() === 'POST') {
      const payload = route.request().postDataJSON()
      sentPayloads.push(payload)
      return route.fulfill({
        status: 201,
        json: {
          notice: {
            id: 9,
            subject: payload.subject,
            body: payload.body,
            created_at: '2026-12-10T00:00:00Z',
            sender: superAdmin,
            recipient: student,
          },
          message: 'Notice sent.',
        },
      })
    }

    return route.fulfill({ json: { notices: [] } })
  })

  await page.goto('/admin')
  await page.getByRole('button', { name: 'Direct notices' }).click()

  await expect(page.getByRole('tab', { name: 'Students' })).toHaveAttribute('aria-selected', 'true')
  await page.getByPlaceholder('Search students by name or email').fill('ana')
  await page.getByRole('button', { name: /Ana Cruz/ }).click()
  await expect(page.getByText('ana@wmsu.edu.ph')).toBeVisible()

  await page.getByLabel('Subject').fill('Library meetup reminder')
  await page.getByLabel('Message').fill('Please meet at the Main Library entrance at 3 PM.')
  await page.getByRole('button', { name: 'Send notice' }).click()

  await expect(page.getByText('Notice sent.')).toBeVisible()
  expect(sentPayloads).toEqual([{
    recipient_id: 15,
    subject: 'Library meetup reminder',
    body: 'Please meet at the Main Library entrance at 3 PM.',
  }])

  await page.getByRole('tab', { name: 'Administrators' }).click()
  await expect(page.getByRole('tab', { name: 'Administrators' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByPlaceholder('Search administrators by name or email')).toBeVisible()
  await expect(page.getByRole('button', { name: /Sub Admin/ })).toBeVisible()
})

test('sub admin only sees the student scope in direct notices', async ({ page }) => {
  await page.route('**/api/auth/me', (route) => route.fulfill({
    json: { user: { ...subAdmin, account_status: 'active', email_verified: true, admin_role: 'verification_admin' } },
  }))
  await page.route('**/api/auth/navigation-summary', (route) => route.fulfill({
    json: { unread_notifications: 0, unread_messages: 0, active_transactions: 0, available_listings: 0 },
  }))
  await page.route('**/api/auth/admin/dashboard', (route) => route.fulfill({
    json: {
      role: 'verification_admin',
      current_academic_year: '2026-2027',
      pending_verifications: 0,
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
    json: { data: [], current_page: 1, last_page: 1 },
  }))
  await page.route('**/api/auth/admin/notice-recipients**', (route) => route.fulfill({
    json: { scope: 'student', recipients: [student] },
  }))
  await page.route('**/api/auth/admin/notices', (route) => route.fulfill({ json: { notices: [] } }))

  await page.goto('/admin')
  await page.getByRole('button', { name: 'Direct notices' }).click()

  await expect(page.getByRole('tab', { name: 'Students' })).toHaveCount(0)
  await expect(page.getByPlaceholder('Search students by name or email')).toBeVisible()
})
