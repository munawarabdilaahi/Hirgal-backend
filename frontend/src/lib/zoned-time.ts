/** Format an instant as an RFC 3339 wall time carrying the offset the zone uses at that instant. */
export function formatZonedTime(value: string | number, timeZone: string): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
    timeZoneName: 'longOffset',
  }).formatToParts(new Date(value));
  const get = (type: Intl.DateTimeFormatPartTypes) => parts.find((part) => part.type === type)?.value;
  // Runtimes name the zero offset either "GMT" or "GMT+00:00".
  const offset = get('timeZoneName')?.slice(3).replace('+00:00', '') || 'Z';
  return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}:${get('second')}${offset}`;
}

/**
 * Resolve a wall time chosen in a zone. Returns null when the time is invalid or skipped by a clock change;
 * a time that occurs twice resolves to its first occurrence.
 */
export function zonedTimestamp(date: string, time: string, timeZone: string): string | null {
  const wallTime = `${date}T${time.length === 5 ? `${time}:00` : time}`;
  const reference = Date.parse(`${wallTime}Z`);
  if (Number.isNaN(reference)) return null;
  for (const nearby of [reference - 86_400_000, reference + 86_400_000]) {
    const candidate = wallTime + formatZonedTime(nearby, timeZone).slice(19);
    if (formatZonedTime(candidate, timeZone) === candidate) return candidate;
  }
  return null;
}

/** The instant a calendar date begins in the zone; some zones skip midnight when clocks change. */
export function startOfDay(date: string, timeZone: string): string {
  const start = zonedTimestamp(date, '00:00', timeZone) ?? zonedTimestamp(date, '01:00', timeZone) ?? `${date}T00:00:00Z`;
  return new Date(start).toISOString().replace(/\.\d{3}Z$/, 'Z');
}

export function timeZoneLabel(timeZone: string): string {
  return timeZone.replace(/_/g, ' ');
}
