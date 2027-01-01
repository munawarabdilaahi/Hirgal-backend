import { expect, it, vi } from 'vitest';
import { formatZonedTime, zonedTimestamp } from './zoned-time';

it.each([
  ['2026-12-30', '14:30', 'Africa/Mogadishu', '2026-12-30T14:30:00+03:00'],
  ['2026-12-30', '14:30:15', 'UTC', '2026-12-30T14:30:15Z'],
  ['2026-01-15', '09:00', 'America/New_York', '2026-01-15T09:00:00-05:00'],
  ['2026-07-15', '09:00', 'America/New_York', '2026-07-15T09:00:00-04:00'],
  ['2026-11-01', '01:30', 'America/New_York', '2026-11-01T01:30:00-04:00'],
])('resolves %s %s in %s', (date, time, zone, expected) => {
  expect(zonedTimestamp(date, time, zone)).toBe(expected);
});

it.each([
  ['2026-03-08', '02:30', 'America/New_York'],
  ['2026-02-30', '09:00', 'UTC'],
  ['', '09:00', 'UTC'],
])('rejects the unavailable time %s %s in %s', (date, time, zone) => {
  expect(zonedTimestamp(date, time, zone)).toBeNull();
});

it('formats an instant with the offset of its zone', () => {
  expect(formatZonedTime('2026-12-30T11:30:00Z', 'Africa/Mogadishu')).toBe('2026-12-30T14:30:00+03:00');
});

it('writes UTC as Z when the runtime names it GMT+00:00', () => {
  const { formatToParts } = Intl.DateTimeFormat.prototype;
  const spy = vi.spyOn(Intl.DateTimeFormat.prototype, 'formatToParts').mockImplementation(function (this: Intl.DateTimeFormat, date) {
    return formatToParts.call(this, date).map((part) => part.value === 'GMT' ? { ...part, value: 'GMT+00:00' } : part);
  });
  expect(zonedTimestamp('2026-12-30', '14:30', 'UTC')).toBe('2026-12-30T14:30:00Z');
  spy.mockRestore();
});
