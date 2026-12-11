/**
 * Swiss formatting helpers (locale de-CH): dates «11.12.2026», times «14:30»,
 * thousands separator «1’234». Use these instead of ad-hoc toLocaleString().
 */
const LOCALE = 'de-CH';
const TIME_ZONE = 'Europe/Zurich';

const numberFormat = new Intl.NumberFormat(LOCALE);
const dateFormat = new Intl.DateTimeFormat(LOCALE, {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: TIME_ZONE,
});
const timeFormat = new Intl.DateTimeFormat(LOCALE, {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: TIME_ZONE,
});

type DateInput = Date | string | number;

const toDate = (value: DateInput): Date =>
    value instanceof Date ? value : new Date(value);

export function formatNumber(value: number): string {
    return numberFormat.format(value);
}

export function formatDate(value: DateInput): string {
    return dateFormat.format(toDate(value));
}

export function formatTime(value: DateInput): string {
    return timeFormat.format(toDate(value));
}

export function formatDateTime(value: DateInput): string {
    return `${formatDate(value)}, ${formatTime(value)}`;
}

export function useFormat() {
    return { formatNumber, formatDate, formatTime, formatDateTime };
}
