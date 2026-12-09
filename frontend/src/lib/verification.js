export function needsFullVerification(user) {
  return Boolean(user && !user.admin_role && !user.is_verified_for_current_year)
}
