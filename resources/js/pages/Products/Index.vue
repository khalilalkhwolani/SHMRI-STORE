<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { Category, Paginated, Product } from '../../types/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    products: Paginated<Product>;
    categories: Category[];
    filters: { q?: string; category?: string; sort?: string };
    heading?: string;
}>();

const mobileFiltersOpen = ref(false);
const form = reactive({
    q: props.filters.q || '',
    category: props.filters.category || '',
    sort: props.filters.sort || 'latest',
});

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters,
    (next) => {
        form.q = next.q || '';
        form.category = next.category || '';
        form.sort = next.sort || 'latest';
    },
);

onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
});

const activeCategoryName = computed(() => {
    if (!form.category) return null;
    return props.categories.find((c) => c.slug === form.category)?.name ?? form.category;
});

const hasActiveFilters = computed(() => Boolean(form.q.trim() || form.category || (form.sort && form.sort !== 'latest')));

function buildParams() {
    const params: Record<string, string> = {};
    if (form.q.trim()) params.q = form.q.trim();
    if (form.category) params.category = form.category;
    if (form.sort && form.sort !== 'latest') params.sort = form.sort;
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
</script>

<template>
    <Head :title="heading || 'المنتجات'" />

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <Link v-if="heading" href="/products">المنتجات</Link>
                <span v-if="heading">/</span>
                <span>{{ heading || 'المنتجات' }}</span>
            </div>
            <span class="section-kicker">كتالوج الشمري</span>
            <h1>{{ heading || 'جميع المنتجات' }}</h1>
            <p>تصفح المنتجات المتاحة ومواصفاتها، واستخدم البحث والتصنيفات للوصول لما تحتاجه.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container">
            <div v-if="categories.length" class="category-chips" role="navigation" aria-label="تصفية سريعة بالتصنيف">
                <button
                    type="button"
                    :class="['chip', { active: !form.category }]"
                    @click="selectCategory('')"
                >
                    جميع التصنيفات
                </button>
                <button
                    v-for="cat in categories"
                    :key="`chip-${cat.id}`"
                    type="button"
                    :class="['chip', { active: form.category === cat.slug }]"
                    @click="selectCategory(cat.slug)"
                >
                    <span>{{ cat.name }}</span>
                    <span v-if="typeof cat.products_count === 'number'" class="chip__count">{{ cat.products_count }}</span>
                </button>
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
                                placeholder="اسم المنتج أو رمز SKU"
                                @input="onSearchInput"
                            >
                        </label>

                        <label class="form-field">
                            <span>التصنيف</span>
                            <select v-model="form.category" @change="applyFilters">
                                <option value="">جميع التصنيفات</option>
                                <option v-for="category in categories" :key="category.id" :value="category.slug">
                                    {{ category.name }}
                                </option>
                            </select>
                        </label>

                        <label class="form-field">
                            <span>ترتيب حسب</span>
                            <select v-model="form.sort" @change="applyFilters">
                                <option value="latest">الأحدث</option>
                                <option value="name">الاسم (أ - ي)</option>
                                <option value="price_asc">السعر: الأقل أولًا</option>
                                <option value="price_desc">السعر: الأعلى أولًا</option>
                            </select>
                        </label>

                        <button class="button button-primary filter-submit" type="submit">تطبيق التصفية</button>
                        <Link v-if="hasActiveFilters" href="/products" class="clear-filters">مسح جميع الفلاتر</Link>
                    </form>
                </aside>

                <div class="catalog-results">
                    <div class="catalog-results__bar">
                        <span class="catalog-results__count">
                            عرض <strong>{{ products.data.length }}</strong> من أصل <strong>{{ products.total }}</strong> منتج
                        </span>

                        <div v-if="form.q || activeCategoryName" class="active-filters">
                            <button v-if="form.q" type="button" class="active-filter-pill" @click="clearQuery">
                                <span>بحث: {{ form.q }}</span>
                                <StoreIcon name="x" :size="13" />
                            </button>
                            <button v-if="activeCategoryName" type="button" class="active-filter-pill" @click="selectCategory('')">
                                <span>التصنيف: {{ activeCategoryName }}</span>
                                <StoreIcon name="x" :size="13" />
                            </button>
                        </div>
                    </div>

                    <div v-if="products.data.length" class="product-grid product-grid--catalog">
                        <ProductCard v-for="product in products.data" :key="product.id" :product="product" />
                    </div>

                    <div v-else class="empty-catalog">
                        <div class="empty-icon"><StoreIcon name="search" :size="26" /></div>
                        <h2>لا توجد منتجات مطابقة</h2>
                        <p>جرّب تغيير كلمات البحث أو اختيار تصنيف مختلف، أو تواصل معنا للاستفسار عن طلب خاص.</p>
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
