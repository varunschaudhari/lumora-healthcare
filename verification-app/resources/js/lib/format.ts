/**
 * Dates and times as staff read them, e.g. "Dec 24, 2026, 10:15 AM".
 */
export function formatDateTime(iso: string | null, empty = 'Never'): string {
    return iso
        ? new Date(iso).toLocaleString('en-US', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : empty;
}
