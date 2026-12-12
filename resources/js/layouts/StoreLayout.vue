<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import StoreIcon from '../components/StoreIcon.vue';
import type { SharedPageProps, StoreInfo } from '../types/store';

const page = usePage<SharedPageProps>();
const search = ref('');
const mobileOpen = ref(false);
const categoriesMenuOpen = ref(false);
const categoriesDropdownRef = ref<HTMLElement | null>(null);
const dismissedFlash = ref<string | null>(null);

const flashSuccess = computed(() => {
    const val = page.props.flash?.success ?? null;
    return val && val !== dismissedFlash.value ? val : null;
});

const flashError = computed(() => {
    const val = page.props.flash?.error ?? null;
    return val && val !== dismissedFlash.value ? val : null;
});

watch(
    () => [page.props.flash?.success, page.props.flash?.error],
    () => {
        dismissedFlash.value = null;
    },
);

const store = computed<StoreInfo>(() => page.props.store ?? {
    name: 'الشمري للبلاستيك',
    englishName: 'AL SHAMRI PLASTIC',
    currency: 'SAR',
    mode: 'inquiry',
    salesEnabled: false,
    demoCommerce: false,
    inquiryEnabled: true,
    contact: { phone: null, email: null, address: null },
});

const ownerPreview = computed(() => page.props.ownerPreview === true);

// Category hierarchy (main categories such as البلاستيك / الورقيات / المنظفات)
// is supplied by the backend when available. Until then every nav category is
// treated as a main category, so navigation never breaks on flat data.
type NavCategory = { id: number; name: string; slug: string; parent_id?: number | null };
const navCategories = computed<NavCategory[]>(() => (page.props.navCategories ?? []) as NavCategory[]);
const mainCategories = computed(() => {
    const mains = navCategories.value.filter((c) => !c.parent_id);
    return (mains.length ? mains : navCategories.value).slice(0, 5);
});
const extraCategories = computed(() => navCategories.value.filter((c) => !mainCategories.value.includes(c)));
const policyPages = computed(() => page.props.policyPages ?? []);
const currentUrl = computed(() => page.url.split('?')[0]);

function submitSearch() {
    const q = search.value.trim();
    router.get('/products', q ? { q } : {}, { preserveState: true, replace: true });
    mobileOpen.value = false;
}

function clearSearch() {
    search.value = '';
    if (currentUrl.value === '/products') {
        router.get('/products', {}, { preserveState: true, replace: true });
    }
}

function exitOwnerPreview() {
    router.post('/owner-preview/exit');
}

function handleDocumentClick(event: MouseEvent) {
    if (!categoriesMenuOpen.value) return;
    if (categoriesDropdownRef.value && !categoriesDropdownRef.value.contains(event.target as Node)) {
        categoriesMenuOpen.value = false;
    }
}

let revealObserver: IntersectionObserver | null = null;
function observeReveals() {
    const els = document.querySelectorAll<HTMLElement>('.reveal:not(.is-visible)');
    if (!els.length) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
        els.forEach((el) => el.classList.add('is-visible'));
        return;
    }
    revealObserver ??= new IntersectionObserver((entries) => {
        entries.forEach((e) => {
            if (e.isIntersecting) { e.target.classList.add('is-visible'); revealObserver?.unobserve(e.target); }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    els.forEach((el) => revealObserver?.observe(el));
}
onMounted(() => { document.addEventListener('click', handleDocumentClick); observeReveals(); });
onBeforeUnmount(() => { document.removeEventListener('click', handleDocumentClick); revealObserver?.disconnect(); });
watch(() => page.url, () => {
    categoriesMenuOpen.value = false;
    mobileOpen.value = false;
    requestAnimationFrame(observeReveals);
});
</script>

<template>
    <Head>
        <meta name="theme-color" content="#006638">
        <meta name="description" content="مؤسسة سعود الشمري للبلاستيك — توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التعبئة والتغليف في المملكة العربية السعودية.">
    </Head>

    <div class="site-shell" dir="rtl">
        <div v-if="ownerPreview" class="owner-preview-bar" role="region" aria-label="وضع المالك الخاص">
            <div class="container owner-preview-bar__inner">
                <span class="owner-preview-bar__label">
                    <StoreIcon name="eye" :size="16" />
                    <span>وضع المالك الخاص — يعرض المنتجات قيد المراجعة مع صورها الحقيقية (غير مرئي للزوار)</span>
                </span>
                <div class="owner-preview-bar__actions">
                    <a href="/admin/products" class="owner-preview-bar__btn">إدارة المنتجات</a>
                    <button type="button" class="owner-preview-bar__btn owner-preview-bar__btn--ghost" @click="exitOwnerPreview">
                        إنهاء
                    </button>
                </div>
            </div>
        </div>


        <div class="top-strip">
            <div class="container top-strip__inner">
                <Link href="/delivery-areas" class="top-strip__offer">
                    <StoreIcon name="truck" :size="15" />
                    <span><b>توصيل مجاني</b> للطلبات فوق <b class="numeric">500</b> ر.س</span>
                    <span class="top-strip__areas">الحمدانية · الرحيلي · أبحر · الريان</span>
                </Link>
                <span class="top-strip__meta">توريد وتوزيع للمنشآت والأعمال</span>
            </div>
        </div>

        <header class="site-header">
            <div class="container header-main">
                <Link href="/" class="brand" aria-label="الشمري للبلاستيك - الرئيسية">
                    <img src="/brand/al-shamri-logo-v2.svg" alt="مؤسسة سعود الشمري للبلاستيك" width="150" height="76">
                </Link>

                <form class="header-search" role="search" @submit.prevent="submitSearch">
                    <span class="header-search__icon">
                        <StoreIcon name="search" :size="18" />
                    </span>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="ابحث عن منتج..."
                        aria-label="ابحث عن منتج"
                    >
                    <button
                        v-if="search"
                        type="button"
                        class="header-search__clear"
                        aria-label="مسح البحث"
                        @click="clearSearch"
                    >
                        <StoreIcon name="x" :size="15" />
                    </button>
                    <button type="submit" class="header-search__submit">بحث</button>
                </form>

                <div class="header-actions">
                    <Link v-if="store.inquiryEnabled !== false" href="/contact" class="header-cta header-cta--outline">
                        <StoreIcon name="message" :size="16" />
                        <span>تواصل معنا</span>
                    </Link>
                    <span class="header-actions__divider" aria-hidden="true"></span>
                    <Link href="/cart" class="header-cta header-cta--cart">
                        <StoreIcon name="cart" :size="17" />
                        <span>السلة</span>
                        <span class="header-cart-badge numeric">{{ page.props.cartCount ?? 0 }}</span>
                    </Link>
                    <Link href="/orders/track" class="header-cta header-cta--subtle">
                        <StoreIcon name="truck" :size="16" />
                        <span>تتبع طلب</span>
                    </Link>
                    <Link href="/cart" class="mobile-cart-button" aria-label="سلة التسوق">
                        <StoreIcon name="cart" :size="20" />
                        <span v-if="page.props.cartCount" class="header-cart-badge numeric">{{ page.props.cartCount }}</span>
                    </Link>
                    <button
                        class="mobile-menu-button"
                        type="button"
                        :aria-expanded="mobileOpen"
                        :aria-label="mobileOpen ? 'إغلاق القائمة' : 'فتح القائمة'"
                        @click="mobileOpen = !mobileOpen"
                    >
                        <StoreIcon :name="mobileOpen ? 'x' : 'menu'" :size="20" />
                    </button>
                </div>
            </div>

            <div class="nav-strip">
                <nav class="container main-nav" aria-label="التنقل الرئيسي">
                    <Link href="/" :class="{ active: currentUrl === '/' }">الرئيسية</Link>
                    <Link
                        href="/products"
                        :class="{ active: currentUrl.startsWith('/products') || currentUrl.startsWith('/categories') }"
                    >
                        المنتجات
                    </Link>
                    <Link
                        v-for="cat in mainCategories"
                        :key="`nav-${cat.id}`"
                        :href="`/categories/${cat.slug}`"
                        :class="{ active: currentUrl === `/categories/${cat.slug}` }"
                    >
                        {{ cat.name }}
                    </Link>
                    <div v-if="extraCategories.length" ref="categoriesDropdownRef" class="nav-dropdown">
                        <button
                            type="button"
                            :class="['nav-dropdown__trigger', { 'is-open': categoriesMenuOpen }]"
                            :aria-expanded="categoriesMenuOpen"
                            aria-haspopup="true"
                            @click.stop="categoriesMenuOpen = !categoriesMenuOpen"
                        >
                            <span>المزيد</span>
                            <svg width="13" height="13" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <div v-if="categoriesMenuOpen" class="nav-dropdown__menu" role="menu">
                            <Link
                                v-for="cat in extraCategories"
                                :key="cat.id"
                                :href="`/categories/${cat.slug}`"
                                class="nav-dropdown__item"
                                role="menuitem"
                                @click="categoriesMenuOpen = false"
                            >
                                <span>{{ cat.name }}</span>
                                <StoreIcon name="arrow-left" :size="14" />
                            </Link>
                        </div>
                    </div>
                    <Link href="/delivery-areas" :class="{ active: currentUrl === '/delivery-areas' }">مناطق التوصيل</Link>
                    <Link href="/about" :class="{ active: currentUrl === '/about' }">من نحن</Link>
                    <Link href="/contact" :class="{ active: currentUrl === '/contact' }">تواصل معنا</Link>
                </nav>
            </div>

            <nav v-if="mobileOpen" class="mobile-nav" aria-label="قائمة الجوال">
                <Link href="/" :class="{ active: currentUrl === '/' }" @click="mobileOpen = false">الرئيسية</Link>
                <Link
                    href="/products"
                    :class="{ active: currentUrl.startsWith('/products') || currentUrl.startsWith('/categories') }"
                    @click="mobileOpen = false"
                >
                    المنتجات
                </Link>
                <template v-if="mainCategories.length">
                    <span class="mobile-nav__label">التصنيفات</span>
                    <Link
                        v-for="cat in mainCategories"
                        :key="`m-${cat.id}`"
                        :href="`/categories/${cat.slug}`"
                        :class="{ active: currentUrl === `/categories/${cat.slug}` }"
                        @click="mobileOpen = false"
                    >
                        {{ cat.name }}
                    </Link>
                </template>
                <Link href="/cart" :class="{ active: currentUrl === '/cart' }" @click="mobileOpen = false">
                    سلة التسوق <span v-if="page.props.cartCount">({{ page.props.cartCount }})</span>
                </Link>
                <Link href="/orders/track" :class="{ active: currentUrl === '/orders/track' }" @click="mobileOpen = false">
                    تتبع الطلب
                </Link>
                <Link href="/delivery-areas" :class="{ active: currentUrl === '/delivery-areas' }" @click="mobileOpen = false">مناطق التوصيل</Link>
                <Link href="/about" :class="{ active: currentUrl === '/about' }" @click="mobileOpen = false">من نحن</Link>
                <Link href="/contact" :class="{ active: currentUrl === '/contact' }" @click="mobileOpen = false">تواصل معنا</Link>
            </nav>
        </header>

        <div v-if="flashSuccess" class="container flash-wrap" role="status">
            <div class="flash-message flash-message--success">
                <span class="flash-message__body">
                    <StoreIcon name="check-circle" :size="18" />
                    <span>{{ flashSuccess }}</span>
                </span>
                <button type="button" class="flash-message__close" aria-label="إغلاق التنبيه" @click="dismissedFlash = flashSuccess">
                    <StoreIcon name="x" :size="16" />
                </button>
            </div>
        </div>

        <div v-if="flashError" class="container flash-wrap" role="alert">
            <div class="flash-message flash-message--error">
                <span class="flash-message__body">
                    <StoreIcon name="alert-circle" :size="18" />
                    <span>{{ flashError }}</span>
                </span>
                <button type="button" class="flash-message__close" aria-label="إغلاق التنبيه" @click="dismissedFlash = flashError">
                    <StoreIcon name="x" :size="16" />
                </button>
            </div>
        </div>

        <main class="site-main"><slot /></main>

        <footer class="site-footer">
            <div class="container footer-grid">
                <div class="footer-brand">
                    <img src="/brand/al-shamri-logo-v2.svg" alt="مؤسسة سعود الشمري للبلاستيك" width="164" height="83">
                    <p>توريد وتوزيع المنتجات البلاستيكية والورقية ومستلزمات التغليف للمنشآت والأعمال.</p>
                    <Link href="/delivery-areas" class="footer-delivery">
                        <StoreIcon name="truck" :size="16" />
                        <span>توصيل مجاني للطلبات فوق <b class="numeric">500</b> ر.س في الحمدانية والرحيلي وأبحر والريان</span>
                    </Link>
                </div>

                <div class="footer-col">
                    <h3>روابط سريعة</h3>
                    <Link href="/">الرئيسية</Link>
                    <Link href="/products">جميع المنتجات</Link>
                    <Link href="/cart">سلة التسوق</Link>
                    <Link href="/orders/track">تتبع الطلب</Link>
                    <Link href="/delivery-areas">مناطق التوصيل</Link>
                    <Link href="/about">من نحن</Link>
                    <Link href="/contact">تواصل معنا</Link>
                    <Link v-for="policy in policyPages" :key="`p-${policy.id}`" :href="`/policies/${policy.slug}`">
                        {{ policy.title }}
                    </Link>
                </div>

                <div class="footer-col">
                    <h3>التصنيفات</h3>
                    <template v-if="navCategories.length">
                        <Link v-for="cat in navCategories" :key="`f-${cat.id}`" :href="`/categories/${cat.slug}`">
                            {{ cat.name }}
                        </Link>
                    </template>
                    <template v-else>
                        <Link href="/products">تصفح الكتالوج</Link>
                        <Link href="/contact">طلب عرض سعر</Link>
                    </template>
                </div>

                <div class="footer-col">
                    <h3>معلومات التواصل</h3>
                    <p class="footer-meta-item">
                        <StoreIcon name="map-pin" :size="15" />
                        <span>المملكة العربية السعودية</span>
                    </p>
                    <p v-if="store.contact?.phone" class="footer-meta-item">
                        <StoreIcon name="phone" :size="15" />
                        <bdi dir="ltr">{{ store.contact.phone }}</bdi>
                    </p>
                    <p v-if="store.contact?.email" class="footer-meta-item">
                        <StoreIcon name="mail" :size="15" />
                        <bdi dir="ltr">{{ store.contact.email }}</bdi>
                    </p>
                    <p v-if="store.contact?.address" class="footer-meta-item">
                        <StoreIcon name="info" :size="15" />
                        <span>{{ store.contact.address }}</span>
                    </p>
                    <p
                        v-if="!store.contact?.phone && !store.contact?.email && !store.contact?.address"
                        class="footer-muted"
                    >
                        للاستفسار وعروض الأسعار <Link href="/contact">راسلنا من صفحة التواصل</Link>.
                    </p>
                </div>
            </div>

            <div class="footer-bottom">
                <div class="container footer-bottom__inner">
                    <span>© {{ new Date().getFullYear() }} مؤسسة سعود الشمري للبلاستيك — جميع الحقوق محفوظة</span>
                    <span class="footer-bottom__en" dir="ltr">SHMRI — AL SHAMRI PLASTIC</span>
                </div>
            </div>
        </footer>
    </div>
</template>
