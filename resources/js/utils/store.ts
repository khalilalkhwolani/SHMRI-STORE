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

export function formatMoney(value: string | number): string {
    const num = Number(value);
    if (Number.isNaN(num)) {
        return String(value);
    }

    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(num);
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
