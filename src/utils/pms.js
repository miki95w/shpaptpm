/**
 * Pure PMS business logic helpers for Solta Hotel Apartment
 */

export function calculateStayNights(arrival, departure) {
  if (!arrival || !departure) return 0;
  const diff = new Date(departure).getTime() - new Date(arrival).getTime();
  if (Number.isNaN(diff) || diff <= 0) return 0;
  return Math.max(1, Math.ceil(diff / 86400000));
}

export function calculateStaySummary(account = {}, reservation = null, unit = null) {
  const entries = account.entries || [];
  const totalContract = entries
    .filter(e => e.kind === 'charge')
    .reduce((sum, e) => sum + Number(e.amount || 0), 0);

  const totalPaid = entries
    .filter(e => e.kind === 'payment')
    .reduce((sum, e) => sum + Number(e.amount || 0), 0);

  const stayNights = calculateStayNights(reservation?.arrival, reservation?.departure);
  const contractAmount = totalContract || Number(reservation?.total_contract_amount || 0) || Number(account.balance || 0);
  const roomRate = Number(unit?.nightly_rate || 0) || (stayNights > 0 ? contractAmount / stayNights : 0);

  return {
    totalContract,
    totalPaid,
    stayNights,
    contractAmount,
    roomRate
  };
}

export function validateBookingCreation(unit, isEarlyBooking) {
  if (unit && unit.occupied && !isEarlyBooking) {
    return {
      allowed: false,
      error: `Apartment ${unit.code} is currently occupied. Early booking only unless the current guest is checked out.`
    };
  }
  return { allowed: true, error: null };
}

export function hasPermission(user, permCode) {
  if (!user || !user.permissions) return true;
  return user.permissions.includes(permCode);
}
