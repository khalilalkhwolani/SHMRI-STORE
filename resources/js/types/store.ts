export type Category = {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    image_path?: string | null;
    products_count?: number;
};

export type Banner = {
    id: number;
    title: string;
    subtitle?: string | null;
    image_url?: string | null;
    link_url?: string | null;
};

export type ProductImage = {
    id: number;
    image_path: string;
    image_url?: string | null;
    alt_text?: string | null;
    sort_order: number;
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
    price: string | number | null;
    currency: string;
    price_type: 'inquiry' | 'fixed';
    stock_quantity: number;
    image_url?: string | null;
    status: string;
    is_featured: boolean;
    category?: Category | null;
    images?: ProductImage[];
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
    store?: StoreInfo;
    navCategories?: Array<Pick<Category, 'id' | 'name' | 'slug'>>;
    policyPages?: Array<{ id: number; title: string; slug: string }>;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
};
