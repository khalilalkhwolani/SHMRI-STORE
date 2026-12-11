<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../layouts/StoreLayout.vue';
import ProductCard from '../components/ProductCard.vue';
import type { Category, Product } from '../types/store';

defineOptions({ layout: StoreLayout });
defineProps<{ categories: Category[]; featuredProducts: Product[]; latestProducts: Product[]; banners: Array<{ id: number; title: string; subtitle?: string | null; image_url?: string | null; link_url?: string | null }> }>();
</script>

<template>
    <Head title="الرئيسية" />
    <section class="hero-section">
        <div class="container hero-grid">
            <div class="hero-copy">
                <span class="eyebrow"><i></i> حلول البلاستيك والورقيات والتغليف</span>
                <h1>كل ما تحتاجه للتغليف، <span>في مكان واحد.</span></h1>
                <p>اكتشف منتجات البلاستيك والورقيات ومواد التعبئة والتغليف، وتعرّف على التفاصيل والمواصفات بسهولة.</p>
                <div class="hero-actions">
                    <Link href="/products" class="button button-primary">تصفح المنتجات <span aria-hidden="true">←</span></Link>
                    <Link href="/contact" class="button button-secondary">تواصل مع المؤسسة</Link>
                </div>
                <div class="hero-note"><span class="check-mark">✓</span> كتالوج منظم يساعدك في الوصول إلى المنتج المناسب.</div>
            </div>
            <div class="hero-art" aria-label="رسم توضيحي لمنتجات التغليف" role="img">
                <div class="art-glow"></div>
                <div class="art-card art-card-one"><span class="art-cup"></span><b>ورقيات</b><small>منتجات متنوعة</small></div>
                <div class="art-card art-card-two"><span class="art-box"></span><b>تغليف</b><small>حلول التعبئة</small></div>
                <div class="art-card art-card-three"><span class="art-tub"></span><b>عبوات</b><small>مقاسات مختلفة</small></div>
                <div class="art-center"><span>SHMRI</span><small>PACKAGING SUPPLIES</small></div>
            </div>
        </div>
    </section>

    <section v-if="banners.length" class="banner-strip"><div class="container banner-strip__grid"><a v-for="banner in banners" :key="banner.id" :href="banner.link_url || '/products'" class="promo-banner"><img v-if="banner.image_url" :src="banner.image_url" :alt="banner.title" loading="lazy"><span><b>{{ banner.title }}</b><small>{{ banner.subtitle }}</small></span></a></div></section>

    <section class="benefit-row">
        <div class="container benefits">
            <div><span class="benefit-icon">▦</span><span><b>تشكيلة متنوعة</b><small>فئات متعددة لاحتياجات التغليف</small></span></div>
            <div><span class="benefit-icon">⌕</span><span><b>بحث سهل</b><small>اعثر على المنتج بسرعة</small></span></div>
            <div><span class="benefit-icon">✓</span><span><b>معلومات واضحة</b><small>تفاصيل ومواصفات المنتجات</small></span></div>
        </div>
    </section>

    <section v-if="categories.length" class="section-block">
        <div class="container">
            <div class="section-heading"><div><span class="section-kicker">تصفح حسب الفئة</span><h2>التصنيفات الرئيسية</h2><p>اختر الفئة للوصول إلى المنتجات المرتبطة بها.</p></div><Link href="/products" class="text-link">عرض جميع المنتجات ←</Link></div>
            <div class="category-grid">
                <Link v-for="category in categories" :key="category.id" :href="`/categories/${category.slug}`" class="category-tile">
                    <span class="category-tile__icon">▤</span><b>{{ category.name }}</b><small>{{ category.description || 'تصفح المنتجات' }}</small><span class="category-arrow">←</span>
                </Link>
            </div>
        </div>
    </section>

    <section v-if="featuredProducts.length" class="section-block section-tinted">
        <div class="container">
            <div class="section-heading"><div><span class="section-kicker">اختيارات من الكتالوج</span><h2>منتجات مختارة</h2><p>منتجات تم تمييزها من إدارة المتجر.</p></div><Link href="/products" class="text-link">كل المنتجات ←</Link></div>
            <div class="product-grid"><ProductCard v-for="product in featuredProducts" :key="product.id" :product="product" /></div>
        </div>
    </section>

    <section v-if="latestProducts.length" class="section-block">
        <div class="container">
            <div class="section-heading"><div><span class="section-kicker">أضيفت مؤخرًا</span><h2>أحدث المنتجات</h2><p>تعرّف على أحدث ما أضيف إلى الكتالوج.</p></div></div>
            <div class="product-grid"><ProductCard v-for="product in latestProducts" :key="product.id" :product="product" /></div>
        </div>
    </section>

    <section v-if="!categories.length && !latestProducts.length" class="section-block">
        <div class="container empty-catalog"><div class="empty-icon">▤</div><h2>نعمل على تجهيز الكتالوج</h2><p>ستظهر المنتجات هنا بعد إضافتها واعتماد نشرها من إدارة المتجر.</p><Link href="/contact" class="button button-primary">إرسال استفسار</Link></div>
    </section>

    <section class="contact-band"><div class="container contact-band__inner"><div><span class="section-kicker">هل تبحث عن منتج معين؟</span><h2>نساعدك في الوصول إلى تفاصيل المنتج المناسب.</h2><p>أرسل استفسارك وسيتولى فريق المؤسسة مراجعته.</p></div><Link href="/contact" class="button button-light">تواصل معنا <span aria-hidden="true">←</span></Link></div></section>
</template>
