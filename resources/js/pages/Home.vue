<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../layouts/StoreLayout.vue';
import ProductCard from '../components/ProductCard.vue';
import HeroVisual from '../components/HeroVisual.vue';
import StoreIcon from '../components/StoreIcon.vue';
import type { Banner, Category, Product } from '../types/store';
import { resolveCategoryIcon } from '../utils/store';

defineOptions({ layout: StoreLayout });

defineProps<{
    categories: Category[];
    featuredProducts: Product[];
    latestProducts: Product[];
    banners: Banner[];
    heroProducts?: Product[];
}>();
</script>

<template>
    <Head title="الرئيسية">
        <meta name="description" content="الشمري للبلاستيك — أكواب ورقية وبلاستيكية، علب تغليف وصوص، أكياس ورقية، ورقيات ومناديل ومواد تعبئة وتغليف في السعودية." />
        <meta property="og:type" content="website" />
        <meta property="og:title" content="الشمري للبلاستيك" />
        <meta property="og:description" content="منتجات البلاستيك والورقيات ومواد التعبئة والتغليف." />
    </Head>

    <section class="hero-section">
        <div class="container hero-grid">
            <div class="hero-copy">
                <span class="eyebrow">
                    <i aria-hidden="true"></i>
                    <span>حلول البلاستيك والورقيات والتغليف</span>
                </span>
                <h1>كل ما تحتاجه للتغليف، <span>في مكان واحد.</span></h1>
                <p>
                    اكتشف تشكيلة منظمة من منتجات البلاستيك والورقيات ومواد التعبئة والتغليف، مع عرض واضح للمواصفات ووحدات البيع وإرسال الاستفسارات مباشرة.
                </p>
                <div class="hero-actions">
                    <Link href="/products" class="button button-primary">
                        <span>تصفح المنتجات</span>
                        <StoreIcon name="arrow-left" :size="17" />
                    </Link>
                    <Link href="/contact" class="button button-secondary">
                        <StoreIcon name="message" :size="17" />
                        <span>تواصل مع المؤسسة</span>
                    </Link>
                </div>
                <div class="hero-note">
                    <span class="check-mark"><StoreIcon name="check" :size="13" /></span>
                    <span>كتالوج منظم يساعدك في الوصول إلى المنتج المناسب والمواصفات الدقيقة.</span>
                </div>
            </div>

            <HeroVisual :products="heroProducts" />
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

    <section class="benefit-row" aria-label="مميزات المتجر">
        <div class="container benefits">
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="package" :size="21" /></span>
                <div>
                    <b>تشكيلة متخصصة</b>
                    <small>منتجات البلاستيك والورقيات ومواد التغليف</small>
                </div>
            </div>
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="search" :size="21" /></span>
                <div>
                    <b>بحث وتصفية سريعة</b>
                    <small>الوصول بالاسم أو التصنيف أو رمز المنتج</small>
                </div>
            </div>
            <div class="benefit-item">
                <span class="benefit-icon"><StoreIcon name="file-text" :size="21" /></span>
                <div>
                    <b>مواصفات واضحة</b>
                    <small>عرض الوحدة والتوفر وطلب عرض سعر مباشر</small>
                </div>
            </div>
        </div>
    </section>

    <section v-if="categories.length" class="section-block">
        <div class="container">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">تصفح حسب الفئة</span>
                    <h2>التصنيفات الرئيسية</h2>
                    <p>اختر الفئة المناسبة لاستعراض المنتجات المرتبطة بها.</p>
                </div>
                <Link href="/products" class="text-link">
                    <span>عرض جميع المنتجات</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>

            <div class="category-grid">
                <Link
                    v-for="category in categories"
                    :key="category.id"
                    :href="`/categories/${category.slug}`"
                    class="category-tile"
                >
                    <span v-if="category.image_url" class="category-tile__photo">
                        <img :src="category.image_url" :alt="category.name" loading="lazy">
                    </span>
                    <span v-else class="category-tile__icon">
                        <StoreIcon :name="resolveCategoryIcon(category.name, category.slug)" :size="24" />
                    </span>
                    <b>{{ category.name }}</b>
                    <small>{{ category.description || 'تصفح منتجات هذا القسم' }}</small>
                    <div class="category-tile__footer">
                        <span v-if="typeof category.products_count === 'number'" class="category-tile__count">
                            {{ category.products_count }} منتج
                        </span>
                        <span class="category-arrow">
                            <StoreIcon name="arrow-left" :size="16" />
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
                    <p>مختارات من كتالوج المؤسسة — السعر والكمية عند الاستفسار.</p>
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

    <section v-if="latestProducts.length" class="section-block">
        <div class="container">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">أضيفت مؤخرًا</span>
                    <h2>أحدث المنتجات</h2>
                    <p>تعرّف على أحدث ما أضيف إلى الكتالوج.</p>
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
                    <span class="empty-icon"><StoreIcon name="layers" :size="26" /></span>
                    <div>
                        <span class="section-kicker">حالة الكتالوج</span>
                        <h2>نعمل على تجهيز وإدراج المنتجات</h2>
                        <p>ستظهر الأقسام والمنتجات هنا تلقائيًا فور نشرها من لوحة إدارة المتجر.</p>
                    </div>
                </div>
                <div class="catalog-onboarding__steps">
                    <div class="onboarding-step">
                        <span>01</span>
                        <strong>تصفح الأقسام والمنتجات</strong>
                        <small>تُعرض المنتجات المنشورة مع صورها ووحدات التغليف.</small>
                    </div>
                    <div class="onboarding-step">
                        <span>02</span>
                        <strong>مراجعة المواصفات</strong>
                        <small>تفاصيل المقاسات والسعات ورمز SKU لكل منتج.</small>
                    </div>
                    <div class="onboarding-step">
                        <span>03</span>
                        <strong>إرسال طلب استفسار</strong>
                        <small>تواصل مباشر لتأكيد التوفر والكميات والأسعار.</small>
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
            <div class="about-preview__visual" aria-hidden="true">
                <svg viewBox="0 0 420 300">
                    <ellipse cx="210" cy="260" rx="150" ry="16" fill="#D9E4DC" />
                    <g transform="translate(45 75)">
                        <path d="M10 30h105l-8 125H18Z" fill="#FFFFFF" stroke="#C8D6CD" stroke-width="3" />
                        <ellipse cx="62" cy="30" rx="52" ry="13" fill="#FFFFFF" stroke="#C8D6CD" stroke-width="3" />
                        <path d="M22 80h81" stroke="#008B49" stroke-width="10" stroke-linecap="round" />
                    </g>
                    <g transform="translate(175 38)">
                        <path d="M10 30h100l-9 160H19Z" fill="#006638" />
                        <ellipse cx="60" cy="30" rx="50" ry="13" fill="#EAF4EE" stroke="#006638" stroke-width="3" />
                        <path d="M30 95h60" stroke="#9DD0B2" stroke-width="4" stroke-linecap="round" />
                    </g>
                    <g transform="translate(290 115)">
                        <path d="M0 35 55 5l67 31-62 34Z" fill="#E6CBA8" />
                        <path d="m0 35 60 35v80L0 115Z" fill="#C69D6D" />
                        <path d="m60 70 62-34v79l-62 35Z" fill="#A77D4E" />
                    </g>
                </svg>
            </div>
            <div class="about-preview__copy">
                <span class="section-kicker">عن الشمري للبلاستيك</span>
                <h2>احتياجات التغليف تبدأ من اختيار المنتج المناسب.</h2>
                <p>
                    مؤسسة سعود الشمري للبلاستيك متخصصة في منتجات البلاستيك والورقيات ومواد التعبئة والتغليف. صُمم المتجر لتسهيل تصفح الفئات ومعرفة مواصفات المنتجات والتواصل المباشر مع الفريق.
                </p>
                <div class="about-points">
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> تصنيفات واضحة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> مواصفات منظمة</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> واجهة عربية RTL</div>
                    <div class="about-point"><span><StoreIcon name="check" :size="14" /></span> متجاوب على جميع الشاشات</div>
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
