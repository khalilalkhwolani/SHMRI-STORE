export type IconName =
    | 'search'
    | 'arrow-left'
    | 'package'
    | 'layers'
    | 'cup'
    | 'box'
    | 'paper'
    | 'plate'
    | 'bag'
    | 'check'
    | 'check-circle'
    | 'message'
    | 'sliders'
    | 'x'
    | 'menu'
    | 'copy'
    | 'zoom-in'
    | 'info'
    | 'tag'
    | 'sparkles'
    | 'file-text'
    | 'alert-circle'
    | 'phone'
    | 'mail'
    | 'map-pin'
    | 'shield'
    | 'cart'
    | 'truck'
    | 'eye'
    | 'credit-card'
    | 'printer'
    | 'trash'
    | 'plus'
    | 'minus';

/**
 * Display formatting for money strings ("1234.50" -> "1,234.50") using
 * string manipulation only — money is never converted to a float.
 */
export function formatMoney(value: string | number): string {
    const raw = String(value).trim();
    const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(raw);
    if (!match) {
        return raw;
    }
    const [, sign, whole, fraction = ''] = match;
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    return `${sign}${grouped}.${fraction.padEnd(2, '0')}`;
}

export function resolveCategoryIcon(name?: string | null, slug?: string | null): IconName {
    const text = `${name ?? ''} ${slug ?? ''}`.toLowerCase();

    if (/كوب|أكواب|cup/.test(text)) return 'cup';
    if (/كرتون|كراتين|تغليف|box|carton/.test(text)) return 'box';
    if (/علب|عبو|صوص|container|tub/.test(text)) return 'package';
    if (/ورق|رول|منديل|مناديل|paper|roll/.test(text)) return 'paper';
    if (/طبق|أطباق|أدوات|شوك|ملاعق|plate|cutlery/.test(text)) return 'plate';
    if (/كيس|أكياس|bag/.test(text)) return 'bag';

    return 'layers';
}
