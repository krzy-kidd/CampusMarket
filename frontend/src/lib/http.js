import api from './api.js'

export function getErrorMessage(error) {
  const validationErrors = Object.values(error.response?.data?.errors || {}).flat()

  return validationErrors[0] || error.response?.data?.message || error.message
}

export async function ensureCsrfCookie() {
  await api.get('/sanctum/csrf-cookie')
}
