<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import StudioShowcase from '../../components/StudioShowcase.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { Category, Paginated, Product, ShowcaseItem } from '../../types/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    products: Paginated<Product>;
    categories: Category[];
    showcaseImages?: ShowcaseItem[];
    filters: { q?: string; category?: string; sort?: string; price_type?: string; availability?: string };
    categoryDescription?: string | null;
    heading?: string;
}>();

const safeSort = (value: unknown) => (typeof value === 'string' && value ? value : 'latest');

const mobileFiltersOpen = ref(false);
const loading = ref(false);
let stopLoadingListeners: Array<() => void> = [];

onMounted(() => {
    stopLoadingListeners = [
        router.on('start', () => { loading.value = true; }),
        router.on('finish', () => { loading.value = false; }),
    ];
});
const viewMode = ref<'grid' | 'list'>('grid');

const form = reactive({
    q: props.filters.q || '',
    category: props.filters.category || '',
    sort: safeSort(props.filters.sort),
    price_type: props.filters.price_type || '',
    availability: props.filters.availability || '',
});

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters,
    (next) => {
        form.q = next.q || '';
        form.category = next.category || '';
        form.sort = safeSort(next.sort);
        form.price_type = next.price_type || '';
        form.availability = next.availability || '';
    },
);

onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
    stopLoadingListeners.forEach((stop) => stop());
});

const activeCategoryName = computed(() => {
    if (!form.category) return null;
    return props.categories.find((c) => c.slug === form.category)?.name ?? form.category;
});

const totalCategoryCount = computed(() => {
    const roots = props.categories.filter((c) => !c.parent_id);
    const source = roots.length ? roots : props.categories;
    return source.reduce((sum, cat) => sum + (cat.products_count ?? 0), 0);
});

const hasActiveFilters = computed(() => Boolean(
    form.q.trim()
    || form.category
    || form.price_type
    || form.availability
    || (form.sort && form.sort !== 'latest'),
));

function buildParams() {
    const params: Record<string, string> = {};
    if (form.q.trim()) params.q = form.q.trim();
    if (form.category) params.category = form.category;
    if (form.sort && form.sort !== 'latest') params.sort = form.sort;
    if (form.price_type) params.price_type = form.price_type;
    if (form.availability) params.availability = form.availability;
    return params;
}

function applyFilters() {
    router.get('/products', buildParams(), { preserveState: true, replace: true });
}

function onSearchInput() {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        applyFilters();
    }, 350);
}

function selectCategory(slug: string) {
    form.category = slug;
    applyFilters();
}

function clearQuery() {
    form.q = '';
    applyFilters();
}

const availabilityLabel = computed(() => form.availability === 'in_stock'
    ? 'متوفر'
    : form.availability === 'out_of_stock' ? 'غير متوفر حاليًا' : null);
const priceTypeLabel = computed(() => form.price_type === 'fixed'
    ? 'سعر محدد'
    : form.price_type === 'inquiry' ? 'السعر عند الاستفسار' : null);

function clearAvailability() { form.availability = ''; applyFilters(); }
function clearPriceType() { form.price_type = ''; applyFilters(); }
</script>

<template>
    <Head :title="heading || 'المنتجات'">
        <meta name="description" :content="categoryDescription || 'تصفح منتجات الشمري للبلاستيك: أكواب ورقية وبلاستيكية، علب تغليف وصوص، أكياس ورقية وورقيات.'" />
        <meta property="og:type" content="website" />
        <meta property="og:title" :content="heading || 'المنتجات'" />
    </Head>

    <section class="catalog-hero">
        <div class="catalog-hero__wrap">
            <div class="catalog-hero__copy">
                <div class="catalog-hero__copy-inner">
                    <div class="breadcrumbs breadcrumbs--compact">
                        <Link href="/">الرئيسية</Link>
                        <span>/</span>
                        <Link v-if="heading" href="/products">المنتجات</Link>
                        <span v-if="heading">/</span>
                        <span>{{ heading || 'جميع المنتجات' }}</span>
                    </div>

                    <h1>{{ heading || 'جميع المنتجات' }}</h1>
                    <p>{{ categoryDescription || 'بلاستيك وورقيات ومستلزمات تغليف للمنشآت والأعمال.' }}</p>

                    <div class="catalog-hero__highlights">
                        <span><StoreIcon name="truck" :size="15" /> توصيل مجاني فوق <b class="numeric">500</b> ر.س</span>
                        <span><StoreIcon name="map-pin" :size="15" /> الحمدانية · الرحيلي · أبحر · الريان</span>
                    </div>
                </div>

                <svg class="catalog-hero__curve" viewBox="0 0 90 220" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M90 0 H14 C44 65 44 155 8 220 H90 Z" fill="#008B49" />
                    <path d="M90 0 H28 C58 65 58 155 22 220 H90 Z" fill="#FFFFFF" />
                </svg>
            </div>

            <div class="catalog-hero__visual">
                <StudioShowcase variant="catalog" />
            </div>
        </div>
    </section>

    <section class="section-catalog">
        <div class="container">
            <div class="catalog-toolbar-box">
                <div class="catalog-toolbar-box__start">
                    <div class="view-switcher" role="group" aria-label="طريقة عرض المنتجات">
                        <button
                            type="button"
                            :class="['view-switcher__btn', { active: viewMode === 'grid' }]"
                            aria-label="عرض شبكي"
                            @click="viewMode = 'grid'"
                        >
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <rect x="1" y="1" width="6" height="6" rx="1.2" />
                                <rect x="9" y="1" width="6" height="6" rx="1.2" />
                                <rect x="1" y="9" width="6" height="6" rx="1.2" />
                                <rect x="9" y="9" width="6" height="6" rx="1.2" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            :class="['view-switcher__btn', { active: viewMode === 'list' }]"
                            aria-label="عرض قائمة"
                            @click="viewMode = 'list'"
                        >
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <rect x="1" y="2" width="14" height="2.6" rx="1" />
                                <rect x="1" y="6.7" width="14" height="2.6" rx="1" />
                                <rect x="1" y="11.4" width="14" height="2.6" rx="1" />
                            </svg>
                        </button>
                    </div>

                    <span class="catalog-results__count">
                        عرض <strong>{{ products.data.length }}</strong> من أصل <strong>{{ products.total }}</strong> منتج
                    </span>

                    <div v-if="form.q || activeCategoryName || availabilityLabel || priceTypeLabel" class="active-filters">
                        <button v-if="form.q" type="button" class="active-filter-pill" @click="clearQuery">
                            <span>بحث: {{ form.q }}</span>
                            <StoreIcon name="x" :size="13" />
                        </button>
                        <button v-if="activeCategoryName" type="button" class="active-filter-pill" @click="selectCategory('')">
                            <span>{{ activeCategoryName }}</span>
                            <StoreIcon name="x" :size="13" />
                        </button>
                        <button v-if="availabilityLabel" type="button" class="active-filter-pill" @click="clearAvailability">
                            <span>{{ availabilityLabel }}</span>
                            <StoreIcon name="x" :size="13" />
                        </button>
                        <button v-if="priceTypeLabel" type="button" class="active-filter-pill" @click="clearPriceType">
                            <span>{{ priceTypeLabel }}</span>
                            <StoreIcon name="x" :size="13" />
                        </button>
                    </div>
                </div>

                <label class="inline-sort">
                    <span>الترتيب:</span>
                    <select v-model="form.sort" aria-label="ترتيب المنتجات" @change="applyFilters">
                        <option value="latest">الأحدث</option>
                        <option value="featured">المميزة أولًا</option>
                        <option value="name">الاسم (أ - ي)</option>
                        <option value="price_asc">السعر: الأقل أولًا</option>
                        <option value="price_desc">السعر: الأعلى أولًا</option>
                    </select>
                </label>
            </div>

            <div class="catalog-layout">
                <aside class="catalog-filters">
                    <div class="catalog-filters__header">
                        <h2>
                            <StoreIcon name="sliders" :size="17" />
                            <span>تصفية المنتجات</span>
                        </h2>
                        <button
                            type="button"
                            class="catalog-filters__toggle"
                            :aria-expanded="mobileFiltersOpen"
                            @click="mobileFiltersOpen = !mobileFiltersOpen"
                        >
                            {{ mobileFiltersOpen ? 'إخفاء' : 'خيارات التصفية' }}
                        </button>
                    </div>

                    <form :class="['catalog-filters__form', { 'is-open': mobileFiltersOpen }]" @submit.prevent="applyFilters">
                        <label class="form-field">
                            <span>ابحث عن منتج</span>
                            <input
                                v-model="form.q"
                                type="search"
                                placeholder="اسم المنتج أو رمزه..."
                                @input="onSearchInput"
                            >
                        </label>

                        <div class="filter-group">
                            <span class="filter-group__title">التصنيف</span>
                            <div class="filter-radio-list">
                                <label :class="['filter-radio-row', { active: form.category === '' }]">
                                    <input
                                        v-model="form.category"
                                        type="radio"
                                        name="filter_category"
                                        value=""
                                        @change="applyFilters"
                                    >
                                    <span class="filter-radio-row__label">جميع التصنيفات</span>
                                    <span class="filter-radio-row__count numeric">({{ totalCategoryCount || products.total }})</span>
                                </label>
                                <label
                                    v-for="category in categories"
                                    :key="category.id"
                                    :class="[
                                        'filter-radio-row',
                                        category.parent_id ? 'filter-radio-row--child' : 'filter-radio-row--parent',
                                        { active: form.category === category.slug },
                                    ]"
                                >
                                    <input
                                        v-model="form.category"
                                        type="radio"
                                        name="filter_category"
                                        :value="category.slug"
                                        @change="applyFilters"
                                    >
                                    <span class="filter-radio-row__label">{{ category.name }}</span>
                                    <span v-if="typeof category.products_count === 'number'" class="filter-radio-row__count numeric">
                                        ({{ category.products_count }})
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="filter-group">
                            <span class="filter-group__title">توفر المنتج</span>
                            <div class="filter-radio-list">
                                <label :class="['filter-radio-row', { active: form.availability === '' }]">
                                    <input v-model="form.availability" type="radio" name="filter_availability" value="" @change="applyFilters">
                                    <span class="filter-radio-row__label">جميع المنتجات</span>
                                </label>
                                <label :class="['filter-radio-row', { active: form.availability === 'in_stock' }]">
                                    <input v-model="form.availability" type="radio" name="filter_availability" value="in_stock" @change="applyFilters">
                                    <span class="filter-radio-row__label">متوفر</span>
                                </label>
                                <label :class="['filter-radio-row', { active: form.availability === 'out_of_stock' }]">
                                    <input v-model="form.availability" type="radio" name="filter_availability" value="out_of_stock" @change="applyFilters">
                                    <span class="filter-radio-row__label">غير متوفر حاليًا</span>
                                </label>
                            </div>
                        </div>

                        <div class="filter-group">
                            <span class="filter-group__title">طريقة عرض السعر</span>
                            <div class="filter-radio-list">
                                <label :class="['filter-radio-row', { active: form.price_type === '' }]">
                                    <input v-model="form.price_type" type="radio" name="filter_price_type" value="" @change="applyFilters">
                                    <span class="filter-radio-row__label">الكل</span>
                                </label>
                                <label :class="['filter-radio-row', { active: form.price_type === 'fixed' }]">
                                    <input v-model="form.price_type" type="radio" name="filter_price_type" value="fixed" @change="applyFilters">
                                    <span class="filter-radio-row__label">سعر محدد</span>
                                </label>
                                <label :class="['filter-radio-row', { active: form.price_type === 'inquiry' }]">
                                    <input v-model="form.price_type" type="radio" name="filter_price_type" value="inquiry" @change="applyFilters">
                                    <span class="filter-radio-row__label">السعر عند الاستفسار</span>
                                </label>
                            </div>
                        </div>

                        <button class="button button-secondary filter-submit" type="submit">تطبيق التصفية</button>
                        <Link v-if="hasActiveFilters" href="/products" class="clear-filters">مسح جميع الفلاتر</Link>
                    </form>
                </aside>

                <div :class="['catalog-results', { 'is-loading': loading }]" :aria-busy="loading">
                    <p v-if="loading" class="catalog-loading-note" role="status">
                        <StoreIcon name="search" :size="15" />
                        <span>جارٍ تحديث النتائج...</span>
                    </p>
                    <div
                        v-if="products.data.length"
                        :class="viewMode === 'list' ? 'product-list-catalog' : 'product-grid product-grid--catalog'"
                    >
                        <ProductCard
                            v-for="product in products.data"
                            :key="product.id"
                            :product="product"
                            :view="viewMode"
                        />
                    </div>

                    <div v-else class="empty-catalog">
                        <div class="empty-icon"><StoreIcon name="search" :size="26" /></div>
                        <h2>لا توجد منتجات مطابقة</h2>
                        <p>جرّب كلمة أخرى أو تصنيفًا مختلفًا، أو اسألنا عن المنتج مباشرة.</p>
                        <div class="empty-catalog__actions">
                            <Link href="/products" class="button button-secondary">عرض جميع المنتجات</Link>
                            <Link href="/contact" class="button button-primary">إرسال استفسار</Link>
                        </div>
                    </div>

                    <nav v-if="products.last_page > 1" class="pagination" aria-label="صفحات المنتجات">
                        <template v-for="(link, index) in products.links" :key="index">
                            <Link v-if="link.url" :href="link.url" :class="{ active: link.active }" v-html="link.label" />
                            <span v-else class="disabled" v-html="link.label" />
                        </template>
                    </nav>
                </div>
            </div>
        </div>
    </section>
</template>
