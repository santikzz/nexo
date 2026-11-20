import i18n from '@/i18n';

// currencies a project can be billed in. extend as needed.
export const CURRENCIES = ['USD', 'EUR', 'ARS', 'GBP'] as const;

export type Currency = (typeof CURRENCIES)[number];

// localized currency symbol for a code, e.g. "$", "€".
export function currencySymbol(code: string, locale = i18n.language): string {
    try {
        const parts = new Intl.NumberFormat(locale, { style: 'currency', currency: code, currencyDisplay: 'narrowSymbol' }).formatToParts(0);
        return parts.find((p) => p.type === 'currency')?.value ?? code;
    } catch {
        return code;
    }
}

// localized "name (symbol)" label, e.g. "US Dollar ($)".
export function currencyLabel(code: string, locale = i18n.language): string {
    try {
        const name = new Intl.DisplayNames([locale], { type: 'currency' }).of(code) ?? code;
        return `${name} (${currencySymbol(code, locale)})`;
    } catch {
        return code;
    }
}

// select options for the supported currencies, sorted by label.
export function currencyOptions(locale = i18n.language) {
    return CURRENCIES.map((code) => ({ value: code, label: currencyLabel(code, locale) })).sort((a, b) =>
        a.label.localeCompare(b.label, locale),
    );
}

// format a numeric/string amount as money in the given currency.
export function formatMoney(amount: number | string, currency = 'USD'): string {
    const value = typeof amount === 'string' ? parseFloat(amount) : amount;
    const safe = Number.isFinite(value) ? value : 0;

    try {
        return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(safe);
    } catch {
        // unknown currency code: fall back to a plain number with the code suffixed.
        return `${safe.toFixed(2)} ${currency}`;
    }
}
