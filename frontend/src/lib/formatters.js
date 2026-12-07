const priceFormatter = new Intl.NumberFormat('en-PH', {
  style: 'currency',
  currency: 'PHP',
})

const dateTimeFormatter = new Intl.DateTimeFormat('en-PH', {
  dateStyle: 'medium',
  timeStyle: 'short',
})

export function formatPrice(price) {
  return priceFormatter.format(Number(price))
}

export function formatDateTime(date) {
  return dateTimeFormatter.format(new Date(date))
}
