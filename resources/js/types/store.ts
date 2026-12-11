export type Category = {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    image_path?: string | null;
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
