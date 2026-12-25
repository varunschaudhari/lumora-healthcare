import type { Option } from '@/types/verification';

/**
 * The label for an option value, e.g. "terminated" → "Terminated".
 */
export function optionLabel(
    options: Option[],
    value: string | null | undefined,
): string | null {
    if (value === null || value === undefined) {
        return null;
    }

    return options.find((option) => option.value === value)?.label ?? value;
}

/**
 * A stored amount as US dollars. Blank stays blank: it means the payer
 * didn't state it, which is not the same as $0.
 */
export function formatMoney(value: string | null): string | null {
    if (value === null || value === '') {
        return null;
    }

    return Number(value).toLocaleString('en-US', {
        style: 'currency',
        currency: 'USD',
    });
}

/**
 * A Y-m-d date as staff read it, e.g. "Dec 24, 2026". Shown as entered,
 * without moving it across timezones.
 */
export function formatDate(value: string | null): string | null {
    if (!value) {
        return null;
    }

    const [year, month, day] = value.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(
        'en-US',
        { dateStyle: 'medium', timeZone: 'UTC' },
    );
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
