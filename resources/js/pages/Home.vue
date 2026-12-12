<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../layouts/StoreLayout.vue';
import ProductCard from '../components/ProductCard.vue';
import StudioShowcase from '../components/StudioShowcase.vue';
import StoreIcon from '../components/StoreIcon.vue';
import type { Banner, Category, Product, ShowcaseItem } from '../types/store';
import { resolveCategoryIcon } from '../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    categories: Category[];
    showcaseImages?: ShowcaseItem[];
    featuredProducts: Product[];
    latestProducts: Product[];
    banners: Banner[];
    heroBanner?: Banner | null;
}>();

// The main banner is managed content (Filament: البنرات والعروض). When no
// active hero banner exists, the approved default headline is shown.
const heroTitle = () => props.heroBanner?.title || 'مستلزمات أعمالك، في مكان واحد';
const heroSubtitle = () => props.heroBanner?.subtitle
    || 'توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف، بمواصفات ووحدات واضحة لكل منتج.';
const heroLink = () => props.heroBanner?.link_url || '/products';
const heroButton = () => props.heroBanner?.button_label || 'تصفح المنتجات';
</script>

<template>
    <Head title="الرئيسية">
        <meta name="description" content="مؤسسة سعود الشمري للبلاستيك — توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف في السعودية." />
        <meta property="og:type" content="website" />
        <meta property="og:title" content="الشمري للبلاستيك" />
        <meta property="og:description" content="مستلزمات أعمالك، في مكان واحد: منتجات بلاستيكية وورقية ومستلزمات تعبئة وتغليف." />
    </Head>

    <section class="hero-banner">
        <div class="hero-banner__wrap">
            <div class="hero-banner__copy-side">
                <div class="hero-banner__copy-inner">
                    <h1>{{ heroTitle() }}</h1>
                    <p>{{ heroSubtitle() }}</p>
                    <div class="hero-actions">
                        <Link :href="heroLink()" class="button button-hero-primary">
                            <StoreIcon name="package" :size="17" />
                            <span>{{ heroButton() }}</span>
                        </Link>
                        <Link href="/contact" class="button button-light">
                            <StoreIcon name="message" :size="17" />
                            <span>تواصل معنا</span>
                        </Link>
                    </div>
                </div>
                <svg class="hero-banner__curve" viewBox="0 0 120 400" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M120 0 H74 C22 128 6 264 0 400 H120 Z" fill="#4ADE80" opacity="0.72" />
                    <path d="M120 0 H88 C36 130 18 265 10 400 H120 Z" fill="#008B49" />
                    <path d="M120 0 H102 C54 134 36 266 26 400 H120 Z" fill="#00522D" />
                </svg>
            </div>

            <div class="hero-banner__visual-side">
                <img
                    v-if="heroBanner?.image_url"
                    :src="heroBanner.image_url"
                    :alt="heroBanner.title"
                    class="hero-banner__managed-image"
                >
                <StudioShowcase v-else variant="hero" />
            </div>
        </div>
    </section>

    <section class="benefit-row" aria-label="مميزات المتجر">
        <div class="container benefits benefits--4">
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="package" :size="20" /></span>
                <div>
                    <b>تشكيلة واسعة من المنتجات</b>
                    <small>البلاستيك والورقيات والتغليف</small>
                </div>
            </div>
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="search" :size="20" /></span>
                <div>
                    <b>بحث وتصفية سريعة</b>
                    <small>بالاسم أو التصنيف أو رمز المنتج</small>
                </div>
            </div>
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="file-text" :size="20" /></span>
                <div>
                    <b>مواصفات ووحدات واضحة</b>
                    <small>تفاصيل دقيقة لكل منتج</small>
                </div>
            </div>
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="message" :size="20" /></span>
                <div>
                    <b>استفسارات وعروض أسعار</b>
                    <small>تواصل مباشر مع فريق المؤسسة</small>
                </div>
            </div>
        </div>
    </section>

    <section v-if="banners.length" class="banner-strip" aria-label="الإعلانات والعروض">
        <div class="container banner-strip__grid">
            <a
                v-for="banner in banners"
                :key="banner.id"
                :href="banner.link_url || '/products'"
                class="promo-banner"
            >
                <img v-if="banner.image_url" :src="banner.image_url" :alt="banner.title" loading="lazy">
                <span v-else class="promo-banner__icon">
                    <StoreIcon name="sparkles" :size="22" />
                </span>
                <span class="promo-banner__copy">
                    <b>{{ banner.title }}</b>
                    <small v-if="banner.subtitle">{{ banner.subtitle }}</small>
                </span>
                <span class="promo-banner__arrow">
                    <StoreIcon name="arrow-left" :size="16" />
                </span>
            </a>
        </div>
    </section>

    <section v-if="categories.length" class="section-block section-compact">
        <div class="container">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">تصفح حسب التصنيف</span>
                    <h2>التصنيفات الرئيسية</h2>
                </div>
                <Link href="/products" class="text-link">
                    <span>عرض جميع المنتجات</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>

            <div class="category-photo-grid">
                <Link
                    v-for="category in categories"
                    :key="category.id"
                    :href="`/categories/${category.slug}`"
                    class="category-photo-card"
                >
                    <div class="category-photo-card__media">
                        <img
                            v-if="category.preview_image_url"
                            :src="category.preview_image_url"
                            :alt="category.name"
                            loading="lazy"
                        >
                        <span v-else class="category-photo-card__icon">
                            <StoreIcon :name="resolveCategoryIcon(category.name, category.slug)" :size="28" />
                        </span>
                    </div>
                    <div class="category-photo-card__footer">
                        <b>{{ category.name }}</b>
                        <span v-if="typeof category.products_count === 'number'" class="category-photo-card__count">
                            {{ category.products_count }} منتج
                        </span>
                    </div>
                </Link>
            </div>
        </div>
    </section>

    <section v-if="featuredProducts.length" class="section-block section-tinted">
        <div class="container">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">اختيارات من الكتالوج</span>
                    <h2>منتجات مختارة</h2>
                </div>
                <Link href="/products" class="text-link">
                    <span>كل المنتجات</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>
            <div class="product-grid">
                <ProductCard v-for="product in featuredProducts" :key="product.id" :product="product" />
            </div>
        </div>
    </section>

    <section v-if="latestProducts.length" :class="['section-block', { 'section-tinted': !featuredProducts.length }]">
        <div class="container">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">كتالوج المؤسسة</span>
                    <h2>أحدث المنتجات</h2>
                </div>
                <Link href="/products" class="text-link">
                    <span>تصفح الكتالوج كاملًا</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>
            <div class="product-grid">
                <ProductCard v-for="product in latestProducts" :key="product.id" :product="product" />
            </div>
        </div>
    </section>

    <section v-if="!categories.length && !latestProducts.length" class="section-block section-tinted">
        <div class="container">
            <div class="catalog-onboarding">
                <div class="catalog-onboarding__head">
                    <span class="empty-icon"><StoreIcon name="layers" :size="24" /></span>
                    <div>
                        <span class="section-kicker">حالة الكتالوج</span>
                        <h2>نعمل على تجهيز ومراجعة المنتجات للنشر</h2>
                        <p>تتم مراجعة الأسعار والمواصفات من إدارة المؤسسة لتظهر المنتجات المعتمدة هنا مباشرة.</p>
                    </div>
                </div>
                <div class="catalog-onboarding__steps">
                    <div class="onboarding-step">
                        <span>01</span>
                        <strong>التصنيفات المعتمدة</strong>
                        <small>أكواب ورقية وبلاستيكية، علب صوص وتغليف، أكياس ورقية، ورقيات ومناديل.</small>
                    </div>
                    <div class="onboarding-step">
                        <span>02</span>
                        <strong>مواصفات دقيقة</strong>
                        <small>عرض المقاس والوحدة ورمز المنتج وصور المنتجات الفعلية.</small>
                    </div>
                    <div class="onboarding-step">
                        <span>03</span>
                        <strong>تواصل واستفسار مباشر</strong>
                        <small>استقبال طلبات عروض الأسعار ومراجعتها من فريق المؤسسة.</small>
                    </div>
                </div>
                <div class="catalog-onboarding__actions">
                    <Link href="/contact" class="button button-primary">
                        <span>أرسل استفسارك الآن</span>
                        <StoreIcon name="arrow-left" :size="16" />
                    </Link>
                    <Link href="/about" class="button button-secondary">تعرّف على المؤسسة</Link>
                </div>
            </div>
        </div>
    </section>

    <section class="section-block about-preview">
        <div class="container about-preview__grid">
            <div class="about-preview__visual">
                <StudioShowcase variant="about" />
            </div>
            <div class="about-preview__copy">
                <span class="section-kicker">عن الشمري للبلاستيك</span>
                <h2>مستلزمات أعمالك تبدأ من اختيار المنتج المناسب.</h2>
                <p>
                    مؤسسة سعود الشمري للبلاستيك تعمل في توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف. صُمم المتجر لتسهيل تصفح الفئات ومعرفة مواصفات المنتجات والتواصل المباشر مع الفريق.
                </p>
                <div class="about-points">
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> تصنيفات واضحة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> مواصفات منظمة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> توريد وتوزيع للمنشآت والأعمال</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> استفسار وطلب بدون حساب</div>
                </div>
                <div class="about-preview__cta">
                    <Link href="/about" class="text-link">
                        <span>المزيد عن المؤسسة</span>
                        <StoreIcon name="arrow-left" :size="16" />
                    </Link>
                </div>
            </div>
        </div>
    </section>

    <section class="contact-band">
        <div class="container contact-band__inner">
            <div>
                <span class="section-kicker">هل تبحث عن منتج معين؟</span>
                <h2>نساعدك في الوصول إلى تفاصيل المنتج المناسب.</h2>
                <p>أرسل استفسارك بالكمية أو المواصفة المطلوبة وسيتولى فريق المؤسسة مراجعته.</p>
            </div>
            <Link href="/contact" class="button button-light">
                <span>تواصل معنا</span>
                <StoreIcon name="arrow-left" :size="17" />
            </Link>
        </div>
    </section>
</template>
