<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ProductPlaceholder from './ProductPlaceholder.vue';
import StoreIcon from './StoreIcon.vue';
import type { Product, SharedPageProps } from '../types/store';
import { formatMoney } from '../utils/store';

const props = withDefaults(
    defineProps<{
        product: Product;
        view?: 'grid' | 'list';
    }>(),
    {
        view: 'grid',
    },
);

const page = usePage<SharedPageProps>();

const canBuy = computed(() => page.props.store?.salesEnabled === true
    && props.product.is_purchasable === true
    && (props.product.available_quantity ?? props.product.stock_quantity) > 0);
const pimSummary = computed(() => [
    props.product.size_label ? `المقاس: ${props.product.size_label}` : null,
    props.product.color_label ? `اللون: ${props.product.color_label}` : null,
    props.product.pack_quantity ? `${props.product.pack_quantity} قطعة بالعبوة` : null,
].filter(Boolean).join(' · '));

const adding = ref(false);

function addToCart() {
    if (adding.value) return;
    adding.value = true;
    router.post('/cart', { product_id: props.product.id, quantity: props.product.minimum_valid_quantity ?? 1 }, {
        preserveScroll: true,
        onFinish: () => { adding.value = false; },
    });
}
</script>

<template>
    <article :class="['product-card', { 'product-card--list': view === 'list' }]">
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
            <span v-if="product.status === 'draft'" class="product-card__draft-badge">
                قيد المراجعة
            </span>
        </Link>

        <div class="product-card__body">
            <div class="product-card__meta">
                <span class="product-card__category">{{ product.category?.name || 'منتجات الشمري' }}</span>
            </div>

            <h3>
                <Link :href="`/products/${product.slug}`">{{ product.name }}</Link>
            </h3>

            <p>{{ product.short_description || 'تفاصيل المنتج ومواصفاته متاحة في صفحة المنتج.' }}</p>
            <p v-if="pimSummary" class="product-card__pim">{{ pimSummary }}</p>

            <div class="product-card__info-bar">
                <span class="product-card__unit-pill">{{ product.unit_label }}</span>
                <strong v-if="product.price_type === 'fixed' && product.price !== null" class="product-card__price numeric">
                    {{ formatMoney(product.price) }} <small>ر.س / {{ product.price_unit_label || product.unit_label }}</small>
                </strong>
                <span v-else class="product-card__inquiry-tag">
                    <StoreIcon name="alert-circle" :size="13" />
                    <span>السعر عند الاستفسار</span>
                </span>
            </div>

            <div class="product-card__cta-row">
                <button v-if="canBuy" type="button" class="product-card__cta" :disabled="adding" @click="addToCart">
                    <StoreIcon name="cart" :size="15" />
                    <span>{{ adding ? 'جارٍ الإضافة...' : 'أضف إلى السلة' }}</span>
                </button>
                <Link v-else :href="`/products/${product.slug}`" class="product-card__cta">
                    <span>التفاصيل والاستفسار</span>
                    <StoreIcon name="arrow-left" :size="15" />
                </Link>
            </div>
        </div>
    </article>
</template>
