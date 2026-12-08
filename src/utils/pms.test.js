import { describe, it, expect } from 'vitest';
import {
  calculateStayNights,
  calculateStaySummary,
  validateBookingCreation,
  hasPermission
} from './pms.js';

describe('Solta PMS Business Logic', () => {
  it('calculates stay nights accurately', () => {
    expect(calculateStayNights('2026-12-01', '2026-12-05')).toBe(4);
    expect(calculateStayNights('2026-12-01', '2026-12-01')).toBe(0);
    expect(calculateStayNights(null, '2026-12-05')).toBe(0);
  });

  it('calculates stay account totals and nightly rate', () => {
    const account = {
      balance: 10000,
      entries: [
        { kind: 'charge', amount: 14000 },
        { kind: 'payment', amount: 4000 }
      ]
    };
    const reservation = { arrival: '2026-12-01', departure: '2026-12-05' };
    const unit = { nightly_rate: 3500 };

    const summary = calculateStaySummary(account, reservation, unit);
    expect(summary.stayNights).toBe(4);
    expect(summary.contractAmount).toBe(14000);
    expect(summary.totalPaid).toBe(4000);
    expect(summary.roomRate).toBe(3500);
  });

  it('enforces early-booking-only rule on occupied apartments', () => {
    const occupiedUnit = { id: 'u1', code: 'SOLTA-101', occupied: true };
    const vacantUnit = { id: 'u2', code: 'SOLTA-102', occupied: false };

    expect(validateBookingCreation(occupiedUnit, false).allowed).toBe(false);
    expect(validateBookingCreation(occupiedUnit, true).allowed).toBe(true);
    expect(validateBookingCreation(vacantUnit, false).allowed).toBe(true);
  });

  it('checks user permissions correctly', () => {
    const staff = { permissions: ['dashboard.view', 'apartments.view'] };
    expect(hasPermission(staff, 'dashboard.view')).toBe(true);
    expect(hasPermission(staff, 'finance.view')).toBe(false);
  });
});
