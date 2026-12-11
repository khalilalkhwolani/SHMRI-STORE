<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ProductPlaceholder from './ProductPlaceholder.vue';
import StoreIcon from './StoreIcon.vue';
import type { Product } from '../types/store';
import { formatMoney } from '../utils/store';

defineProps<{ product: Product }>();
</script>

<template>
    <article class="product-card">
        <Link
            :href="`/products/${product.slug}`"
            class="product-card__media"
            :aria-label="`عرض ${product.name}`"
        >
            <img v-if="product.image_url" :src="product.image_url" :alt="product.name" loading="lazy">
            <ProductPlaceholder v-else />
            <span v-if="product.is_featured" class="product-card__badge">
                <StoreIcon name="sparkles" :size="12" />
                <span>منتج مميز</span>
            </span>
            <span class="product-card__unit">{{ product.unit_label }}</span>
        </Link>

        <div class="product-card__body">
            <div class="product-card__meta">
                <span class="product-card__category">{{ product.category?.name || 'منتجات الشمري' }}</span>
                <bdi class="product-card__sku" dir="ltr">{{ product.sku }}</bdi>
            </div>

            <h3>
                <Link :href="`/products/${product.slug}`">{{ product.name }}</Link>
            </h3>

            <p>{{ product.short_description || 'تفاصيل المنتج ومواصفاته متاحة في صفحة المنتج.' }}</p>

            <div class="product-card__bottom">
                <strong v-if="product.price_type === 'fixed' && product.price !== null" class="product-card__price numeric">
                    {{ formatMoney(product.price) }} <small>ر.س</small>
                </strong>
                <span v-else class="product-card__inquiry-pill">السعر عند الاستفسار</span>

                <Link :href="`/products/${product.slug}`" class="product-card__link">
                    <span>التفاصيل</span>
                    <StoreIcon name="arrow-left" :size="14" />
                </Link>
            </div>
        </div>
    </article>
</template>
