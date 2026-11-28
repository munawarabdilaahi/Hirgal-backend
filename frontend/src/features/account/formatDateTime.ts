export function formatDateTime(value: string | null | undefined, format?: string, timeFormat?: string): string {
  if (!value) {
    return 'Unavailable';
  }
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) {
    return 'Unavailable';
  }

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  const datePart = format === 'd/m/Y'
    ? `${day}/${month}/${year}`
    : format === 'm/d/Y'
      ? `${month}/${day}/${year}`
      : `${year}-${month}-${day}`;
  const timePart = new Intl.DateTimeFormat('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: timeFormat === '12h',
  }).format(date);

  return `${datePart}, ${timePart}`;
}
