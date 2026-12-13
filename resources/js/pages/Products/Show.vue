<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import ProductPlaceholder from '../../components/ProductPlaceholder.vue';
import InquiryForm from '../../components/InquiryForm.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { Product, SharedPageProps } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    product: Product;
    relatedProducts: Product[];
}>();

const copiedSku = ref(false);
const lightboxOpen = ref(false);

const page = usePage<SharedPageProps>();
const inquiryEnabled = computed(() => page.props.store?.inquiryEnabled !== false);
const salesEnabled = computed(() => page.props.store?.salesEnabled === true);
const canBuy = computed(() => salesEnabled.value && props.product.is_purchasable === true
    && (props.product.available_quantity ?? props.product.stock_quantity) > 0);
const pimRows = computed(() => [
    props.product.size_label ? ['المقاس', props.product.size_label] : null,
    props.product.color_label ? ['اللون', props.product.color_label] : null,
    props.product.pack_quantity ? ['عدد القطع بالعبوة', String(props.product.pack_quantity)] : null,
    props.product.min_order_quantity ? ['الحد الأدنى للطلب', `${props.product.min_order_quantity} ${props.product.unit_label}`] : null,
    props.product.order_multiple ? ['مضاعفات الطلب', `${props.product.order_multiple} ${props.product.unit_label}`] : null,
].filter((row): row is [string, string] => row !== null));
const showSku = computed(() => !/^(DRAFT-|DEMO-|PRES-)/.test(props.product.sku));
const availabilityLabel = computed(() => {
    if (props.product.stock_tracked === false) return 'التوفر والكمية يُؤكدان عند الاستفسار';
    if ((props.product.available_quantity ?? props.product.stock_quantity) > 0) return 'متوفر';
    return props.product.price_type === 'inquiry' ? 'التوفر والكمية يُؤكدان عند الاستفسار' : 'غير متوفر حاليًا';
});
const saleUnits = computed(() => props.product.sale_units ?? []);
const sellableUnits = computed(() => saleUnits.value.filter((unit) => unit.is_sellable));
const selectedUnitId = ref<number | null>(
    (sellableUnits.value.find((unit) => unit.is_default)
        ?? sellableUnits.value.find((unit) => unit.conversion_factor === 1)
        ?? sellableUnits.value[0])?.id ?? null,
);
const selectedUnit = computed(() =>
    saleUnits.value.find((unit) => unit.id === selectedUnitId.value) ?? null);
const displayPrice = computed(() => selectedUnit.value?.price ?? props.product.price);
const displayUnitLabel = computed(() =>
    selectedUnit.value?.name ?? props.product.price_unit_label ?? props.product.unit_label);
const buyQuantity = ref(props.product.minimum_valid_quantity ?? 1);
const adding = ref(false);
const quantityIssue = computed(() => {
    const qty = buyQuantity.value;
    const unit = selectedUnit.value;
    const min = unit?.min_order_quantity ?? props.product.min_order_quantity ?? null;
    const multiple = unit?.order_multiple ?? props.product.order_multiple ?? null;
    const available = unit
        ? unit.available_quantity
        : (props.product.available_quantity ?? props.product.stock_quantity);
    const label = displayUnitLabel.value;
    if (saleUnits.value.length && !unit?.is_sellable) return 'اختر وحدة بيع معتمدة.';
    if (!Number.isInteger(qty) || qty < 1) return 'أدخل كمية صحيحة.';
    if (min !== null && qty < min) return `الحد الأدنى للطلب ${min} ${label}.`;
    if (multiple !== null && qty % multiple !== 0) return `يُطلب هذا المنتج بمضاعفات ${multiple} ${label}.`;
    if (qty > available) return `المتاح حاليًا ${available} ${label} فقط.`;
    return null;
});

function addToCart() {
    if (adding.value || quantityIssue.value) return;
    adding.value = true;
    router.post('/cart', {
        product_id: props.product.id,
        quantity: buyQuantity.value,
        sale_unit_id: selectedUnitId.value,
    }, {
        onFinish: () => { adding.value = false; },
    });
}

const gallery = computed(() => {
    const items: Array<{ url: string; alt: string }> = [];
    if (props.product.image_url) {
        items.push({ url: props.product.image_url, alt: props.product.name });
    }
    for (const image of props.product.images ?? []) {
        if (image.image_url && image.image_url !== props.product.image_url) {
            items.push({ url: image.image_url, alt: image.alt_text || props.product.name });
        }
    }
    return items;
});
const selectedImage = ref(0);
const currentImage = computed(() => gallery.value[selectedImage.value] ?? null);

const seoTitle = computed(() => props.product.meta_title || props.product.name);
const seoDescription = computed(
    () => props.product.meta_description || props.product.short_description || props.product.description || '',
);
const canonicalUrl = computed(() =>
    typeof window !== 'undefined' ? `${window.location.origin}/products/${props.product.slug}` : '',
);
const jsonLd = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Product',
        name: props.product.name,
        sku: props.product.sku,
        description: seoDescription.value || undefined,
        image: gallery.value.map((item) => item.url),
        ...(props.product.price_type === 'fixed' && props.product.price !== null
            ? {
                  offers: {
                      '@type': 'Offer',
                      priceCurrency: props.product.currency || 'SAR',
                      price: String(props.product.price),
                      availability:
                          props.product.stock_quantity > 0
                              ? 'https://schema.org/InStock'
                              : 'https://schema.org/OutOfStock',
                  },
              }
            : {}),
    }),
);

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
    <Head :title="seoTitle">
        <meta name="description" :content="seoDescription" />
        <link rel="canonical" :href="canonicalUrl" />
        <meta property="og:type" content="product" />
        <meta property="og:title" :content="seoTitle" />
        <meta property="og:description" :content="seoDescription" />
        <meta v-if="currentImage" property="og:image" :content="currentImage.url" />
        <meta name="twitter:card" content="summary_large_image" />
        <component :is="'script'" type="application/ld+json">{{ jsonLd }}</component>
    </Head>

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
                        :class="['product-detail__visual', { 'is-zoomable': Boolean(currentImage) }]"
                        @click="currentImage ? (lightboxOpen = true) : undefined"
                    >
                        <img v-if="currentImage" :src="currentImage.url" :alt="currentImage.alt">
                        <ProductPlaceholder v-else large />

                        <span v-if="product.is_featured" class="product-card__badge">
                            <StoreIcon name="sparkles" :size="13" />
                            <span>منتج مميز</span>
                        </span>

                        <button
                            v-if="currentImage"
                            type="button"
                            class="product-detail__zoom"
                            aria-label="تكبير صورة المنتج"
                            @click.stop="lightboxOpen = true"
                        >
                            <StoreIcon name="zoom-in" :size="18" />
                        </button>
                    </div>

                    <div v-if="gallery.length > 1" class="product-gallery__thumbs" role="tablist" aria-label="صور المنتج">
                        <button
                            v-for="(item, index) in gallery"
                            :key="item.url"
                            type="button"
                            :class="['product-gallery__thumb', { 'is-active': index === selectedImage }]"
                            :aria-label="`صورة ${index + 1} من ${gallery.length}`"
                            @click="selectedImage = index"
                        >
                            <img :src="item.url" :alt="item.alt" loading="lazy">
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

                        <span v-if="product.status === 'draft'" class="product-status-pill">
                            قيد المراجعة — ظاهر للمالك فقط
                        </span>

                        <button v-if="showSku" type="button" class="sku-copy-btn" @click="copySku">
                            <span>رمز المنتج: <bdi dir="ltr">{{ product.sku }}</bdi></span>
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
                                <small>وحدة البيع</small>
                                <b>{{ displayUnitLabel }}</b>
                            </div>
                        </div>
                        <div class="detail-meta-card">
                            <span class="detail-meta-card__icon"><StoreIcon :name="product.stock_quantity > 0 ? 'check-circle' : 'info'" :size="18" /></span>
                            <div>
                                <small>حالة التوفر</small>
                                <b>{{ availabilityLabel }}</b>
                            </div>
                        </div>
                    </div>

                    <div class="detail-price-box">
                        <div class="detail-price">
                            <strong v-if="displayPrice !== null && (selectedUnit || product.price_type === 'fixed')" class="numeric">
                                {{ formatMoney(displayPrice) }} <small>ر.س / {{ displayUnitLabel }}</small>
                            </strong>
                            <strong v-else>السعر عند الاستفسار</strong>
                            <span v-if="canBuy">شاملًا وحدة البيع الموضحة؛ تُؤكَّد الكمية عند إتمام الطلب.</span>
                            <span v-else>نؤكد لك السعر والكمية بعد استلام استفسارك.</span>
                            <span class="detail-delivery-note">
                                <StoreIcon name="truck" :size="15" />
                                توصيل مجاني للطلبات فوق <b class="numeric">500</b> ر.س في الحمدانية والرحيلي وأبحر والريان
                            </span>
                        </div>
                        <fieldset v-if="saleUnits.length" class="sale-units">
                            <legend>اختر وحدة البيع</legend>
                            <label
                                v-for="unit in saleUnits"
                                :key="unit.id"
                                :class="['sale-unit-option', { 'is-selected': unit.id === selectedUnitId, 'is-disabled': !unit.is_sellable }]"
                            >
                                <input
                                    v-model="selectedUnitId"
                                    type="radio"
                                    name="sale-unit"
                                    :value="unit.id"
                                    :disabled="!unit.is_sellable"
                                >
                                <span class="sale-unit-option__main">
                                    <b>{{ unit.name }}</b>
                                    <small v-if="unit.kind === 'wholesale'">جملة</small>
                                    <small v-else-if="unit.kind === 'retail'">تجزئة</small>
                                    <small v-if="unit.contains_label">يحتوي: {{ unit.contains_label }}</small>
                                    <small v-if="!unit.is_sellable" class="sale-unit-option__reason">{{ unit.not_sellable_reason }}</small>
                                </span>
                                <span v-if="unit.is_sellable && unit.price !== null" class="sale-unit-option__price numeric">
                                    {{ formatMoney(unit.price) }} ر.س
                                </span>
                            </label>
                        </fieldset>
                        <div v-if="canBuy" class="buy-box">
                            <label>الكمية
                                <input v-model.number="buyQuantity" type="number" :min="product.minimum_valid_quantity ?? 1" :step="product.order_multiple ?? 1" class="buy-qty">
                            </label>
                            <button type="button" class="button button-primary" :disabled="adding || Boolean(quantityIssue)" @click="addToCart">
                                {{ adding ? 'جارٍ الإضافة...' : 'أضف إلى السلة' }}
                            </button>
                            <p v-if="quantityIssue" class="commerce-error" role="alert">{{ quantityIssue }}</p>
                        </div>
                        <a
                            v-if="inquiryEnabled && product.status === 'published'"
                            href="#inquiry"
                            class="button button-primary"
                        >
                            <span>اطلب تفاصيل أو عرض سعر</span>
                            <StoreIcon name="arrow-left" :size="17" />
                        </a>
                        <a
                            v-else-if="product.status === 'draft'"
                            :href="`/admin/products/${product.id}/edit`"
                            class="button button-primary"
                        >
                            <span>مراجعة ونشر في لوحة التحكم</span>
                            <StoreIcon name="arrow-left" :size="17" />
                        </a>
                    </div>

                    <div v-if="pimRows.length || (product.specifications && Object.keys(product.specifications).length)" class="specifications">
                        <h2>مواصفات المنتج</h2>
                        <dl>
                            <div v-for="[label, value] in pimRows" :key="label">
                                <dt>{{ label }}</dt>
                                <dd>{{ value }}</dd>
                            </div>
                            <div v-for="(value, key) in product.specifications" :key="key">
                                <dt>{{ key }}</dt>
                                <dd>{{ value }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <section v-if="inquiryEnabled && product.status === 'published'" id="inquiry" class="inquiry-panel">
                <div class="inquiry-panel__copy">
                    <span class="section-kicker">استفسار عن المنتج</span>
                    <h2>هل تحتاج إلى عرض سعر أو تفاصيل إضافية؟</h2>
                    <p>أرسل بيانات التواصل والكمية المطلوبة وسيتواصل معك فريق المؤسسة.</p>
                    <ul class="inquiry-panel__list">
                        <li><StoreIcon name="check" :size="15" /><span>المنتج المحدد: <strong>{{ product.name }}</strong></span></li>
                        <li><StoreIcon name="check" :size="15" /><span>وحدة البيع: <strong>{{ product.unit_label }}</strong></span></li>
                        <li><StoreIcon name="check" :size="15" /><span>بدون حساب — أرسل استفسارك مباشرة</span></li>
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
        v-if="lightboxOpen && currentImage"
        class="lightbox-backdrop"
        role="dialog"
        aria-modal="true"
        :aria-label="`عرض صورة ${product.name}`"
        @click="lightboxOpen = false"
    >
        <div class="lightbox-dialog" @click.stop>
            <button type="button" class="lightbox-close" aria-label="إغلاق العرض" @click="lightboxOpen = false">
                <StoreIcon name="x" :size="20" />
            </button>
            <img :src="currentImage.url" :alt="currentImage.alt">
        </div>
    </div>
</template>
