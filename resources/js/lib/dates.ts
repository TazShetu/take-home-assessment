// The app runs in UTC. A fixed locale and time zone make the server-rendered
// text and the browser's text identical, so the page never re-renders dates.
const dateTimeFormat = new Intl.DateTimeFormat('en-GB', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'UTC',
});

/**
 * Format an ISO 8601 timestamp for people, e.g. "3 Dec 2026, 10:00 UTC".
 */
export function formatDateTime(isoTimestamp: string): string {
    return `${dateTimeFormat.format(new Date(isoTimestamp))} UTC`;
}
