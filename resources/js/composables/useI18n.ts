import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Translations come from the server (lang/<locale>.json) as a shared Inertia prop,
 * so PHP messages and Vue labels use the same file.
 */
export function useI18n() {
    const page = usePage();
    const locale = computed(() => (page.props.locale as string) ?? 'en');
    const dir = computed(() => (page.props.dir as string) ?? 'ltr');

    function t(key: string, replace: Record<string, string | number> = {}): string {
        let text = ((page.props.translations as Record<string, string>) ?? {})[key] ?? key;
        // Longest names first, so ":n" does not eat the start of ":name"; every occurrence is replaced.
        for (const [k, v] of Object.entries(replace).sort((a, b) => b[0].length - a[0].length)) {
            text = text.split(`:${k}`).join(String(v));
        }
        return text;
    }

    const nf = computed(() => new Intl.NumberFormat(locale.value === 'ar' ? 'ar-u-nu-latn' : 'en'));
    const n = (value: number | string | null | undefined) => (value === null || value === undefined ? '—' : nf.value.format(Number(value)));
    const d = (iso: string | null | undefined) =>
        iso ? new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { dateStyle: 'medium' }).format(new Date(iso)) : '—';
    const dt = (iso: string | null | undefined) =>
        iso
            ? new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso))
            : '—';

    // All amounts are in shekels; the symbol is shown after the number in both languages.
    const symbols: Record<string, string> = { ILS: '₪' };
    const money = (amount: number | string | null | undefined, currency = 'ILS') =>
        amount === null || amount === undefined ? '—' : `${n(amount)} ${symbols[currency] ?? currency}`;

    return { t, locale, dir, n, d, dt, money };
}

export function usePermissions() {
    const page = usePage();
    const can = (permission: string) => ((page.props.auth as { permissions: string[] }).permissions ?? []).includes(permission);
    return { can };
}

/** JSON POST for small in-page actions (e.g. reveal), using Laravel's XSRF cookie. */
export async function postJson<T = any>(url: string, body: Record<string, unknown>): Promise<T> {
    const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return res.json();
}
