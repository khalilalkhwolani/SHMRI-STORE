<script setup lang="ts">
import { Head, router, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import type { Category, Paginated, Product } from '../../types/store';

defineOptions({ layout: StoreLayout });
const props = defineProps<{ products: Paginated<Product>; categories: Category[]; filters: { q?: string; category?: string; sort?: string }; heading?: string }>();
const form = reactive({ q: props.filters.q || '', category: props.filters.category || '', sort: props.filters.sort || 'latest' });
function applyFilters() { router.get('/products', form, { preserveState: true, replace: true }); }
</script>

<template>
    <Head :title="heading || 'المنتجات'" />
    <section class="page-intro"><div class="container"><div class="breadcrumbs"><Link href="/">الرئيسية</Link><span>/</span><span>المنتجات</span></div><span class="section-kicker">كتالوج الشمري</span><h1>{{ heading || 'جميع المنتجات' }}</h1><p>تصفح المنتجات المتاحة ومواصفاتها، واستخدم البحث للوصول لما تحتاجه.</p></div></section>
    <section class="section-block"><div class="container catalog-layout">
        <aside class="catalog-filters"><h2>تصفية المنتجات</h2><form @submit.prevent="applyFilters">
            <label>ابحث عن منتج<input v-model="form.q" type="search" placeholder="اسم المنتج أو الرمز"></label>
            <label>التصنيف<select v-model="form.category"><option value="">جميع التصنيفات</option><option v-for="category in categories" :key="category.id" :value="category.slug">{{ category.name }}</option></select></label>
            <label>ترتيب حسب<select v-model="form.sort"><option value="latest">الأحدث</option><option value="name">الاسم</option><option value="price_asc">السعر: الأقل أولًا</option><option value="price_desc">السعر: الأعلى أولًا</option></select></label>
            <button class="button button-primary filter-submit" type="submit">تطبيق التصفية</button>
            <Link href="/products" class="clear-filters">مسح التصفية</Link>
        </form></aside>
        <div class="catalog-results"><div class="catalog-results__top"><span>عرض {{ products.data.length }} من {{ products.total }} منتج</span></div>
            <div v-if="products.data.length" class="product-grid"><ProductCard v-for="product in products.data" :key="product.id" :product="product" /></div>
            <div v-else class="empty-catalog"><div class="empty-icon">⌕</div><h2>لا توجد منتجات مطابقة</h2><p>جرّب تغيير كلمات البحث أو التصفية.</p><Link href="/products" class="button button-secondary">عرض جميع المنتجات</Link></div>
            <nav v-if="products.last_page > 1" class="pagination" aria-label="صفحات المنتجات"><template v-for="(link, index) in products.links" :key="index"><Link v-if="link.url" :href="link.url" :class="{ active: link.active }" v-html="link.label" /><span v-else class="disabled" v-html="link.label" /></template></nav>
        </div>
    </div></section>
</template>
