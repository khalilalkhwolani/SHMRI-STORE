<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

// Derived from the active delivery zones the merchant manages in the
// panel (ADR-018) — this page never hard-codes area names or fees.
defineProps<{
    zones: Array<{
        name: string; fee: string | null; delivery_time_text: string | null;
        free_delivery_included: boolean; checkout_available: boolean;
    }>;
    deliveryEnabled: boolean;
    pickupEnabled: boolean;
    freeDeliveryEnabled: boolean;
    freeDeliveryThreshold: string | null;
}>();
</script>

<template>
    <Head title="مناطق التوصيل">
        <meta name="description" content="مناطق التوصيل الحالية لدى مؤسسة سعود الشمري للبلاستيك، وبقية المناطق قريباً ستكون متاحة، مع إمكانية الاستلام من المتجر دائمًا." />
    </Head>

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>مناطق التوصيل</span>
            </div>
            <span class="section-kicker">التوصيل والاستلام</span>
            <h1>مناطق التوصيل</h1>
            <p>نوصل حاليًا إلى المناطق التالية، وبقية المناطق قريباً ستكون متاحة.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container about-page-grid">
            <div class="prose-card">
                <span class="section-kicker">مناطق التوصيل الحالية</span>
                <h2>نوصل حاليًا إلى</h2>

                <div v-if="zones.length" class="about-points">
                    <div v-for="zone in zones" :key="zone.name" class="about-point">
                        <span><StoreIcon name="truck" :size="14" /></span>
                        <div>
                            <strong>{{ zone.name }}</strong>
                            <small v-if="zone.checkout_available && zone.fee">
                                رسم التوصيل {{ formatMoney(zone.fee) }} ر.س<template v-if="zone.delivery_time_text"> · {{ zone.delivery_time_text }}</template>
                            </small>
                            <small v-else>قريباً ستكون متاحة</small>
                        </div>
                    </div>
                </div>
                <p v-else>لا توجد مناطق توصيل معلنة حاليًا؛ يمكنك الاستلام من المتجر أو التواصل مع المؤسسة.</p>

                <p v-if="freeDeliveryEnabled && freeDeliveryThreshold" class="free-delivery-note">
                    <StoreIcon name="truck" :size="16" />
                    <span>التوصيل <strong>مجاني</strong> للطلبات فوق <span class="numeric">{{ formatMoney(freeDeliveryThreshold) }}</span> ر.س في المناطق المشمولة.</span>
                </p>

                <div class="about-page__actions">
                    <Link href="/products" class="button button-primary">
                        <span>تصفح المنتجات</span>
                        <StoreIcon name="arrow-left" :size="16" />
                    </Link>
                    <Link href="/contact" class="button button-secondary">تواصل مع المؤسسة</Link>
                </div>
            </div>

            <aside class="about-side-card">
                <div class="about-side-card__badge">
                    <StoreIcon name="map-pin" :size="22" />
                    <div>
                        <strong>بقية المناطق</strong>
                        <small>قريباً ستكون متاحة</small>
                    </div>
                </div>
                <p>منطقتك غير مدرجة؟ التوصيل إليها قريباً ستكون متاحة.</p>
                <p>حتى ذلك الحين، اختر <strong>الاستلام من المتجر</strong> عند إتمام الطلب، أو تواصل مع المؤسسة.</p>
            </aside>
        </div>
    </section>
</template>

<style scoped>
.about-points{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.about-point{border:1px solid var(--border);border-radius:12px;padding:14px;background:var(--surface-soft);align-items:flex-start}
.about-point strong{font-size:15px}
.about-point small{display:block;color:#4E5D54;margin-top:2px}
.free-delivery-note{display:flex;gap:8px;align-items:flex-start;background:var(--brand-soft);color:var(--brand-deep)!important;border:1px solid #CBE3D4;border-radius:12px;padding:12px 14px}
.about-page__actions .button{min-height:48px}
</style>
