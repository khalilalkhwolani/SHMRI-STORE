<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import ProductPlaceholder from '../../components/ProductPlaceholder.vue';
import InquiryForm from '../../components/InquiryForm.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { Product } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    product: Product;
    relatedProducts: Product[];
}>();

const copiedSku = ref(false);
const lightboxOpen = ref(false);

async function copySku() {
    try {
        await navigator.clipboard.writeText(props.product.sku);
        copiedSku.value = true;
        setTimeout(() => {
            copiedSku.value = false;
        }, 2000);
    } catch {
        // Ignore clipboard errors in restricted browser contexts.
    }
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && lightboxOpen.value) {
        lightboxOpen.value = false;
    }
}

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Head :title="product.name" />

    <section class="section-block product-show-section">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <Link href="/products">المنتجات</Link>
                <template v-if="product.category">
                    <span>/</span>
                    <Link :href="`/categories/${product.category.slug}`">{{ product.category.name }}</Link>
                </template>
                <span>/</span>
                <span>{{ product.name }}</span>
            </div>

            <div class="product-detail">
                <div class="product-detail__visual-wrap">
                    <div
                        :class="['product-detail__visual', { 'is-zoomable': Boolean(product.image_url) }]"
                        @click="product.image_url ? (lightboxOpen = true) : undefined"
                    >
                        <img v-if="product.image_url" :src="product.image_url" :alt="product.name">
                        <ProductPlaceholder v-else large />

                        <span v-if="product.is_featured" class="product-card__badge">
                            <StoreIcon name="sparkles" :size="13" />
                            <span>منتج مميز</span>
                        </span>

                        <button
                            v-if="product.image_url"
                            type="button"
                            class="product-detail__zoom"
                            aria-label="تكبير صورة المنتج"
                            @click.stop="lightboxOpen = true"
                        >
                            <StoreIcon name="zoom-in" :size="18" />
                        </button>
                    </div>
                </div>

                <div class="product-detail__content">
                    <div class="product-detail__top-tags">
                        <Link
                            v-if="product.category"
                            :href="`/categories/${product.category.slug}`"
                            class="category-pill-link"
                        >
                            {{ product.category.name }}
                        </Link>
                        <span v-else class="category-pill-link">منتجات الشمري</span>

                        <button type="button" class="sku-copy-btn" @click="copySku">
                            <span>SKU: <bdi dir="ltr">{{ product.sku }}</bdi></span>
                            <StoreIcon :name="copiedSku ? 'check' : 'copy'" :size="13" />
                            <small v-if="copiedSku">تم النسخ</small>
                        </button>
                    </div>

                    <h1>{{ product.name }}</h1>

                    <p class="product-description">
                        {{ product.description || product.short_description || 'تواصل معنا للحصول على تفاصيل ومواصفات المنتج.' }}
                    </p>

                    <div class="detail-meta-cards">
                        <div class="detail-meta-card">
                            <span class="detail-meta-card__icon"><StoreIcon name="package" :size="18" /></span>
                            <div>
                                <small>وحدة العرض</small>
                                <b>{{ product.unit_label }}</b>
                            </div>
                        </div>
                        <div class="detail-meta-card">
                            <span class="detail-meta-card__icon"><StoreIcon :name="product.stock_quantity > 0 ? 'check-circle' : 'info'" :size="18" /></span>
                            <div>
                                <small>حالة التوفر</small>
                                <b>{{ product.stock_quantity > 0 ? 'متوفر حسب الرصيد المسجل' : 'يرجى الاستفسار عن التوفر' }}</b>
                            </div>
                        </div>
                    </div>

                    <div class="detail-price-box">
                        <div class="detail-price">
                            <strong v-if="product.price_type === 'fixed' && product.price !== null" class="numeric">
                                {{ formatMoney(product.price) }} <small>ر.س</small>
                            </strong>
                            <strong v-else>السعر عند الاستفسار</strong>
                            <span>السعر النهائي وتأكيد الكميات يتمان بعد مراجعة الاستفسار من المؤسسة.</span>
                        </div>
                        <a href="#inquiry" class="button button-primary">
                            <span>اطلب تفاصيل أو عرض سعر</span>
                            <StoreIcon name="arrow-left" :size="17" />
                        </a>
                    </div>

                    <div v-if="product.specifications && Object.keys(product.specifications).length" class="specifications">
                        <h2>المواصفات الفنية</h2>
                        <dl>
                            <div v-for="(value, key) in product.specifications" :key="key">
                                <dt>{{ key }}</dt>
                                <dd>{{ value }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <section id="inquiry" class="inquiry-panel">
                <div class="inquiry-panel__copy">
                    <span class="section-kicker">استفسار عن المنتج</span>
                    <h2>هل تحتاج إلى عرض سعر أو تفاصيل إضافية؟</h2>
                    <p>أرسل بيانات التواصل والكمية المطلوبة وسيتواصل معك فريق المؤسسة.</p>
                    <ul class="inquiry-panel__list">
                        <li><StoreIcon name="check" :size="15" /><span>المنتج المحدد: <strong>{{ product.name }}</strong></span></li>
                        <li><StoreIcon name="check" :size="15" /><span>وحدة العرض: <strong>{{ product.unit_label }}</strong></span></li>
                        <li><StoreIcon name="check" :size="15" /><span>لا يلزم وجود حساب عميل لإرسال الاستفسار</span></li>
                    </ul>
                </div>

                <InquiryForm :product-id="product.id" :message-rows="3" />
            </section>

            <section v-if="relatedProducts.length" class="section-block related-products">
                <div class="section-heading">
                    <div>
                        <span class="section-kicker">قد يهمك أيضًا</span>
                        <h2>منتجات ذات صلة</h2>
                    </div>
                    <Link v-if="product.category" :href="`/categories/${product.category.slug}`" class="text-link">
                        <span>المزيد من {{ product.category.name }}</span>
                        <StoreIcon name="arrow-left" :size="16" />
                    </Link>
                </div>
                <div class="product-grid">
                    <ProductCard v-for="item in relatedProducts" :key="item.id" :product="item" />
                </div>
            </section>
        </div>
    </section>

    <div
        v-if="lightboxOpen && product.image_url"
        class="lightbox-backdrop"
        role="dialog"
        aria-modal="true"
        :aria-label="`معاينة صورة ${product.name}`"
        @click="lightboxOpen = false"
    >
        <div class="lightbox-dialog" @click.stop>
            <button type="button" class="lightbox-close" aria-label="إغلاق المعاينة" @click="lightboxOpen = false">
                <StoreIcon name="x" :size="20" />
            </button>
            <img :src="product.image_url" :alt="product.name">
        </div>
    </div>
</template>
