// Number and time formatting shared by the engine pages. A missing value shows as a dash.

const DASH = '–';

export function money(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return value.toLocaleString(undefined, {
        style: 'currency',
        currency: 'USD',
    });
}

export function quantity(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return value.toLocaleString(undefined, { maximumFractionDigits: 8 });
}

export function count(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return value.toLocaleString();
}

export function timeFromMs(value: number | null | undefined): string {
    if (!value) {
        return DASH;
    }

    return new Date(value).toLocaleString();
}

// Green for a gain, red for a loss.
export function profitClass(value: number | null | undefined): string {
    if (!value) {
        return '';
    }

    return value > 0
        ? 'text-green-600 dark:text-green-500'
        : 'text-red-600 dark:text-red-500';
}

export function percent(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return `${value.toLocaleString(undefined, { maximumFractionDigits: 1 })} %`;
}

export function decimal(value: number | null | undefined, digits = 2): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return value.toLocaleString(undefined, { maximumFractionDigits: digits });
}

// "2025-09-30T00:00:00Z" -> the date only.
export function day(value: string | null | undefined): string {
    if (!value) {
        return DASH;
    }

    return new Date(value).toLocaleDateString();
}

export function dateTime(value: string | null | undefined): string {
    if (!value) {
        return DASH;
    }

    return new Date(value).toLocaleString();
}

// Equity minus budget: what an instance has gained (> 0) or lost (< 0) so far; null when either is unknown.
export function equityChange(money: {
    budget: number | null;
    equity: number | null;
}): number | null {
    if (money.budget === null || money.equity === null) {
        return null;
    }

    return money.equity - money.budget;
}
