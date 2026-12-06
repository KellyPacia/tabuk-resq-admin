/**
 * Every timestamp the dashboard receives is ISO 8601 with an offset. It is
 * always rendered in Philippine time so the screen reads the same whatever
 * timezone the device is set to.
 */
export const APP_TIME_ZONE = 'Asia/Manila';

const dateTimeFormatter = new Intl.DateTimeFormat('en-PH', {
    timeZone: APP_TIME_ZONE,
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

const dateFormatter = new Intl.DateTimeFormat('en-PH', {
    timeZone: APP_TIME_ZONE,
    month: 'short',
    day: 'numeric',
    year: 'numeric',
});

const clockFormatter = new Intl.DateTimeFormat('en-PH', {
    timeZone: APP_TIME_ZONE,
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

function parse(value: string | null | undefined): Date | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatDateTime(
    value: string | null | undefined,
    fallback = '—',
): string {
    const date = parse(value);

    return date === null ? fallback : dateTimeFormatter.format(date);
}

export function formatDate(
    value: string | null | undefined,
    fallback = '—',
): string {
    const date = parse(value);

    return date === null ? fallback : dateFormatter.format(date);
}

export function formatClockTime(
    value: string | null | undefined,
    fallback = '—',
): string {
    const date = parse(value);

    return date === null ? fallback : clockFormatter.format(date);
}
