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
            <p>هذه هي مناطق التوصيل الحالية. بقية المناطق قريباً ستكون متاحة، والاستلام من المتجر بديل متاح دائمًا.</p>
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
                            <small v-else>رسم التوصيل لم يُعتمد بعد؛ لا يمكن إتمام التوصيل إليها حاليًا.</small>
                        </div>
                    </div>
                </div>
                <p v-else>لا توجد مناطق توصيل معلنة حاليًا؛ يمكنك الاستلام من المتجر أو التواصل مع المؤسسة.</p>

                <p v-if="freeDeliveryEnabled && freeDeliveryThreshold">
                    التوصيل مجاني للطلبات التي يزيد مجموع منتجاتها على {{ formatMoney(freeDeliveryThreshold) }} ر.س في المناطق المشمولة بالتوصيل المجاني.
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
                <p>
                    إذا كانت منطقتك غير مدرجة في مناطق التوصيل الحالية، فالتوصيل إليها قريباً ستكون متاحة،
                    ولا يمكن إتمام طلب توصيل إليها حاليًا.
                </p>
                <p>
                    البديل المتاح دائمًا هو <strong>الاستلام من المتجر</strong> عند إتمام الطلب،
                    أو التواصل مع المؤسسة لبحث إمكانية التوصيل.
                </p>
            </aside>
        </div>
    </section>
</template>
