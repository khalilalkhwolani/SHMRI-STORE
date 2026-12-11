<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Product } from '../types/store';

defineProps<{ product: Product }>();
</script>

<template>
    <article class="product-card">
        <Link :href="`/products/${product.slug}`" class="product-card__image" :aria-label="`عرض ${product.name}`">
            <img v-if="product.image_url" :src="product.image_url" :alt="product.name" loading="lazy">
            <div v-else class="product-placeholder" aria-hidden="true">
                <svg viewBox="0 0 64 64" fill="none"><path d="M14 22h36l-3 30H17l-3-30Z" stroke="currentColor" stroke-width="2"/><path d="M10 22h44M23 22v-5a9 9 0 0 1 18 0v5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M23 34h18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
            <span v-if="product.is_featured" class="product-card__tag">منتج مميز</span>
        </Link>
        <div class="product-card__body">
            <span class="product-card__category">{{ product.category?.name || 'منتجات الشمري' }}</span>
            <h3><Link :href="`/products/${product.slug}`">{{ product.name }}</Link></h3>
            <p>{{ product.short_description || 'تفاصيل المنتج ومواصفاته متاحة في صفحة المنتج.' }}</p>
            <div class="product-card__bottom">
                <strong v-if="product.price_type === 'fixed' && product.price !== null">{{ Number(product.price).toFixed(2) }} <small>ر.س</small></strong>
                <strong v-else class="inquiry-price">السعر عند الاستفسار</strong>
                <Link :href="`/products/${product.slug}`" class="product-card__link">التفاصيل <span aria-hidden="true">←</span></Link>
            </div>
        </div>
    </article>
</template>
