import { useEffect, useId, useRef, useState } from 'react';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { isCalendarDate } from '@/lib/calendar-date';
import { formatZonedTime, zonedTimestamp } from '@/lib/zoned-time';

interface DateTimeFieldProps {
  defaultValue?: string | undefined;
  label: string;
  name: string;
  timeZone: string;
}

export function DateTimeField({ defaultValue, label, name, timeZone }: DateTimeFieldProps) {
  const id = useId();
  const timeInput = useRef<HTMLInputElement>(null);
  const [initial] = useState(() => {
    if (!defaultValue) return { date: '', time: '', timestamp: '' };
    const timestamp = formatZonedTime(defaultValue, timeZone);
    return { date: timestamp.slice(0, 10), time: timestamp.slice(11, 19).replace(/:00$/, ''), timestamp };
  });
  const [date, setDate] = useState(initial.date);
  const [time, setTime] = useState(initial.time);
  // An untouched value keeps its original offset, which matters for times that occur twice.
  const unchanged = date === initial.date && time === initial.time;
  const timestamp = unchanged ? initial.timestamp : zonedTimestamp(date, time, timeZone) ?? '';
  const unavailable = !timestamp && isCalendarDate(date) && /^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(time);

  useEffect(() => {
    timeInput.current?.setCustomValidity(unavailable ? 'This time does not exist on the chosen date. Choose another time.' : '');
  }, [unavailable]);

  return (
    <fieldset className="min-w-0">
      <legend className="text-sm font-medium">{label}</legend>
      <div className="mt-2 grid grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] gap-2">
        <div className="grid gap-2">
          <label className="text-sm font-medium leading-none" htmlFor={id + '-date'}>Date</label>
          <DateField aria-label={label + ' date'} id={id + '-date'} onValueChange={setDate} required value={date} />
        </div>
        <Input ref={timeInput} aria-label={label + ' time'} label="Time" onChange={(event) => setTime(event.target.value)}
          pattern="(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?" placeholder="HH:MM"
          required title="Enter a 24-hour time as HH:MM." value={time} />
      </div>
      <Input name={name} type="hidden" value={timestamp} />
    </fieldset>
  );
}
