export type Category = {
    id: number;
    parent_id?: number | null;
    name: string;
    slug: string;
    description?: string | null;
    image_path?: string | null;
    preview_image_url?: string | null;
    products_count?: number;
};

export type ShowcaseItem = {
    id: number;
    name: string;
    slug: string;
    image_url: string | null;
};

export type Banner = {
    id: number;
    title: string;
    subtitle?: string | null;
    image_url?: string | null;
    link_url?: string | null;
    button_label?: string | null;
    placement?: 'hero' | 'strip';
};

export type ProductImage = {
    id: number;
    image_path: string;
    image_url?: string | null;
    alt_text?: string | null;
    sort_order: number;
};

export type SaleUnit = {
    id: number;
    name: string;
    kind?: 'wholesale' | 'retail' | null;
    price: string | number | null;
    conversion_factor: number | null;
    contains_label?: string | null;
    min_order_quantity?: number | null;
    order_multiple?: number | null;
    is_available: boolean;
    is_default: boolean;
    pending_approval: boolean;
    is_sellable: boolean;
    available_quantity: number;
    not_sellable_reason?: string | null;
};

export type Product = {
    id: number;
    name: string;
    slug: string;
    sku: string;
    short_description?: string | null;
    description?: string | null;
    specifications?: Record<string, string> | null;
    unit_label: string;
    size_label?: string | null;
    color_label?: string | null;
    pack_quantity?: number | null;
    price_unit_label?: string | null;
    min_order_quantity?: number | null;
    order_multiple?: number | null;
    stock_tracked?: boolean;
    is_purchasable?: boolean;
    minimum_valid_quantity?: number;
    price: string | number | null;
    currency: string;
    price_type: 'inquiry' | 'fixed';
    stock_quantity: number;
    reserved_quantity?: number;
    available_quantity?: number;
    image_url?: string | null;
    status: string;
    is_featured: boolean;
    category?: Category | null;
    images?: ProductImage[];
    sale_units?: SaleUnit[];
    meta_title?: string | null;
    meta_description?: string | null;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    total: number;
};

export type StoreInfo = {
    name?: string;
    englishName?: string;
    currency?: string;
    mode?: string;
    salesEnabled?: boolean;
    demoCommerce?: boolean;
    inquiryEnabled?: boolean;
    legalName?: string | null;
    contact?: {
        phone?: string | null;
        email?: string | null;
        address?: string | null;
    };
};

export type SharedPageProps = {
    appName?: string;
    ownerPreview?: boolean;
    store?: StoreInfo;
    navCategories?: Array<Pick<Category, 'id' | 'name' | 'slug'>>;
    policyPages?: Array<{ id: number; title: string; slug: string }>;
    cartCount?: number;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
};

export type CartLine = {
    key: string;
    product_id: number;
    sale_unit_id?: number | null;
    contains_label?: string | null;
    conversion_factor?: number;
    base_quantity?: number;
    sale_units?: Array<{ id: number; name: string; price: string | null; contains_label?: string | null }>;
    name: string;
    sku?: string | null;
    unit_label?: string | null;
    slug?: string | null;
    image_url?: string | null;
    quantity: number;
    unit_price: string | null;
    price_at_add: string | null;
    price_changed: boolean;
    available_quantity: number;
    min_order_quantity?: number | null;
    order_multiple?: number | null;
    line_total: string;
    issue: string | null;
};

export type CartData = {
    lines: CartLine[];
    subtotal: string;
    has_issues: boolean;
    has_price_changes: boolean;
};
