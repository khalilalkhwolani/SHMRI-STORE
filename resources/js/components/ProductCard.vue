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

const sellableUnits = computed(() => (props.product.sale_units ?? []).filter((unit) => unit.is_sellable));
const cheapestUnit = computed(() =>
    sellableUnits.value.reduce<typeof sellableUnits.value[number] | null>(
        (best, unit) => (best === null || Number(unit.price) < Number(best.price) ? unit : best), null));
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

            <p v-if="pimSummary" class="product-card__pim">{{ pimSummary }}</p>
            <p v-else-if="product.short_description" class="product-card__desc">{{ product.short_description }}</p>

            <div class="product-card__info-bar">
                <strong v-if="cheapestUnit" class="product-card__price">
                    <small v-if="sellableUnits.length > 1">من</small>
                    <span class="numeric">{{ formatMoney(cheapestUnit.price ?? 0) }}</span>
                    <small>ر.س / {{ cheapestUnit.name }}</small>
                </strong>
                <strong v-else-if="product.price_type === 'fixed' && product.price !== null" class="product-card__price">
                    <span class="numeric">{{ formatMoney(product.price) }}</span>
                    <small>ر.س / {{ product.price_unit_label || product.unit_label }}</small>
                </strong>
                <strong v-else class="product-card__price product-card__price--inquiry">السعر عند الاستفسار</strong>
                <span v-if="sellableUnits.length > 1" class="product-card__unit-pill">
                    {{ sellableUnits.map((unit) => unit.name).join(' · ') }}
                </span>
                <span v-else-if="product.unit_label && !product.unit_label.includes('استفسار')" class="product-card__unit-pill">
                    وحدة البيع: {{ product.unit_label }}
                </span>
            </div>

            <div class="product-card__cta-row">
                <Link v-if="canBuy && sellableUnits.length > 1" :href="`/products/${product.slug}`" class="product-card__cta">
                    <StoreIcon name="cart" :size="15" />
                    <span>اختر وحدة البيع</span>
                </Link>
                <button v-else-if="canBuy" type="button" class="product-card__cta" :disabled="adding" @click="addToCart">
                    <StoreIcon name="cart" :size="15" />
                    <span>{{ adding ? 'جارٍ الإضافة...' : 'أضف إلى السلة' }}</span>
                </button>
                <Link v-else :href="`/products/${product.slug}`" class="product-card__cta">
                    <span>عرض التفاصيل</span>
                    <StoreIcon name="arrow-left" :size="15" />
                </Link>
            </div>
        </div>
    </article>
</template>
