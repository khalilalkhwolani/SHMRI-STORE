<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';

defineOptions({ layout: StoreLayout });
</script>

<template>
    <Head title="من نحن">
        <meta name="description" content="مؤسسة سعود الشمري للبلاستيك — توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف في السعودية." />
    </Head>

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>من نحن</span>
            </div>
            <span class="section-kicker">عن المؤسسة</span>
            <h1>الشمري للبلاستيك</h1>
            <p>مؤسسة سعود الشمري للبلاستيك — <bdi dir="ltr">AL SHAMRI PLASTIC</bdi>.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container about-page-grid">
            <div class="prose-card">
                <span class="section-kicker">الهوية والنشاط</span>
                <h2>توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف</h2>
                <p>
                    تعمل المؤسسة في توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف داخل المملكة العربية السعودية، مع التركيز على وضوح المواصفات والوحدات وتسهيل وصول المنشآت والأعمال إلى المنتج المناسب.
                </p>
                <p>مستلزمات أعمالك، في مكان واحد: تصفح الكتالوج وأكمل طلبك كضيف دون حساب.</p>

                <div class="about-points">
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> تنظيم واضح حسب الفئة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> مواصفات ووحدات عرض دقيقة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> استقبال الاستفسارات مباشرة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> الأسعار بالريال السعودي (ر.س)</div>
                </div>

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
                    <StoreIcon name="shield" :size="22" />
                    <div>
                        <strong>التزام الشفافية</strong>
                        <small>عرض البيانات المعتمدة فقط</small>
                    </div>
                </div>
                <p>
                    نحرص على عرض مواصفات المنتجات وأسعارها المعتمدة بوضوح، حتى تختار الكمية والوحدة المناسبة لعملك بثقة.
                </p>
                <div class="about-side-card__logo">
                    <img src="/brand/al-shamri-logo-v2.svg" alt="شعار مؤسسة سعود الشمري للبلاستيك" width="190" height="96">
                </div>
            </aside>
        </div>
    </section>
</template>

<style scoped>
.prose-card p{color:#43534A}
.about-point{border:1px solid var(--border);border-radius:10px;padding:10px 12px;background:var(--surface-soft)}
.about-page__actions .button{min-height:48px}
</style>
