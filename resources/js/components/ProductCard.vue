<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProductPlaceholder from './ProductPlaceholder.vue';
import StoreIcon from './StoreIcon.vue';
import type { Product, SharedPageProps } from '../types/store';
import { formatMoney } from '../utils/store';

const props = defineProps<{ product: Product }>();
const page = usePage<SharedPageProps>();
const showSku = computed(() => !/^(DRAFT-|DEMO-)/.test(props.product.sku));
const showUnit = computed(() => props.product.unit_label && props.product.unit_label !== 'حسب الاستفسار');
const canBuy = computed(() => page.props.store?.salesEnabled === true
    && props.product.price_type === 'fixed' && props.product.price !== null
    && (props.product.available_quantity ?? props.product.stock_quantity) > 0);
function addToCart() {
    router.post('/cart', { product_id: props.product.id, quantity: 1 }, { preserveScroll: true });
}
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
            <span v-if="showUnit" class="product-card__unit">{{ product.unit_label }}</span>
        </Link>

        <div class="product-card__body">
            <div class="product-card__meta">
                <span class="product-card__category">{{ product.category?.name || 'منتجات الشمري' }}</span>
                <bdi v-if="showSku" class="product-card__sku" dir="ltr">{{ product.sku }}</bdi>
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

                <button v-if="canBuy" type="button" class="product-card__cta" @click="addToCart">
                    <span>أضف للسلة</span>
                </button>
                <Link v-else :href="`/products/${product.slug}#inquiry`" class="product-card__cta">
                    <StoreIcon name="message" :size="14" />
                    <span>استفسر عن المنتج</span>
                </Link>
            </div>
        </div>
    </article>
</template>
