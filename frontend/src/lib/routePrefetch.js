const routeImporters = {
  home: () => import('../pages/HomePage.jsx'),
  account: () => import('../pages/AccountPage.jsx'),
  admin: () => import('../pages/AdminPage.jsx'),
  auth: () => import('../pages/AuthPages.jsx'),
  dashboard: () => import('../pages/DashboardPage.jsx'),
  favorites: () => import('../pages/FavoritesPage.jsx'),
  listingDetail: () => import('../pages/ListingDetailPage.jsx'),
  listingForm: () => import('../pages/ListingFormPage.jsx'),
  marketplace: () => import('../pages/MarketplacePage.jsx'),
  messages: () => import('../pages/MessagesPage.jsx'),
  myListings: () => import('../pages/MyListingsPage.jsx'),
  notifications: () => import('../pages/NotificationsPage.jsx'),
  reportHistory: () => import('../pages/ReportHistoryPage.jsx'),
  sellerProfile: () => import('../pages/SellerProfilePage.jsx'),
  transactionDetail: () => import('../pages/TransactionDetailPage.jsx'),
  transactions: () => import('../pages/TransactionsPage.jsx'),
  health: () => import('../pages/HealthPage.jsx'),
}

const modulePromises = new Map()

export function loadRouteModule(name) {
  if (!modulePromises.has(name)) {
    const importer = routeImporters[name]
    if (!importer) return Promise.reject(new Error(`Unknown route chunk: ${name}`))
    modulePromises.set(name, importer().catch((error) => {
      modulePromises.delete(name)
      throw error
    }))
  }

  return modulePromises.get(name)
}

function routeChunkForPath(path) {
  if (path === '/') return 'home'
  if (path === '/marketplace') return 'marketplace'
  if (path === '/dashboard') return 'dashboard'
  if (path === '/messages' || path.startsWith('/messages/')) return 'messages'
  if (path === '/notifications') return 'notifications'
  if (path === '/my-listings') return 'myListings'
  if (path === '/admin') return 'admin'
  if (path === '/account') return 'account'
  if (path === '/health') return 'health'
  if (path === '/favorites') return 'favorites'
  if (path === '/reports') return 'reportHistory'
  if (path === '/transactions') return 'transactions'
  if (path.startsWith('/transactions/')) return 'transactionDetail'
  if (path === '/listings/new' || /^\/listings\/[^/]+\/edit$/.test(path)) return 'listingForm'
  if (/^\/listings\/[^/]+$/.test(path)) return 'listingDetail'
  if (/^\/sellers\/[^/]+$/.test(path)) return 'sellerProfile'
  if (['/login', '/register', '/forgot-password', '/reset-password', '/verify-email'].includes(path)) return 'auth'
  return null
}

export function prefetchRoute(path) {
  const routeChunk = typeof path === 'string' ? routeChunkForPath(path) : null
  if (routeChunk) loadRouteModule(routeChunk).catch(() => {})
}
