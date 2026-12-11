<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

type SharedPageProps = {
    flash?: { success?: string; error?: string };
    store?: {
        name?: string;
        englishName?: string;
        currency?: string;
        mode?: string;
        salesEnabled?: boolean;
        contact?: { phone?: string | null; email?: string | null; address?: string | null };
    };
};
type StoreInfo = NonNullable<SharedPageProps['store']>;
const page = usePage<SharedPageProps>();
const search = ref('');
const mobileOpen = ref(false);
const flash = computed(() => page.props.flash?.success as string | undefined);
const store = computed<StoreInfo>(() => page.props.store ?? {
    name: 'الشمري للبلاستيك',
    englishName: 'AL SHAMRI PLASTIC',
    currency: 'SAR',
    mode: 'inquiry',
    salesEnabled: false,
    contact: { phone: null, email: null, address: null },
});
const currentUrl = computed(() => page.url);

function submitSearch() {
    router.get('/products', { q: search.value }, { preserveState: true, replace: true });
    mobileOpen.value = false;
}
</script>

<template>
    <Head>
        <meta name="theme-color" content="#006638">
        <meta name="description" content="متجر الشمري للبلاستيك والورقيات ومواد التعبئة والتغليف في المملكة العربية السعودية.">
    </Head>
    <div class="site-shell" dir="rtl">
        <div class="top-strip">
            <div class="container top-strip__inner">
                <span>منتجات البلاستيك والورقيات ومواد التعبئة والتغليف</span>
                <span class="top-strip__english">AL SHAMRI PLASTIC</span>
            </div>
        </div>
        <header class="site-header">
            <div class="container header-main">
                <Link href="/" class="brand" aria-label="الشمري للبلاستيك - الرئيسية">
                    <img src="/brand/al-shamri-logo-v2.svg" alt="مؤسسة سعود الشمري للبلاستيك">
                </Link>
                <form class="header-search" role="search" @submit.prevent="submitSearch">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4.5 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <input v-model="search" type="search" placeholder="ابحث عن منتج أو تصنيف..." aria-label="ابحث عن منتج">
                    <button type="submit">بحث</button>
                </form>
                <button class="mobile-menu-button" type="button" :aria-expanded="mobileOpen" aria-label="فتح القائمة" @click="mobileOpen = !mobileOpen">
                    <span></span><span></span><span></span>
                </button>
            </div>
            <div class="nav-border">
                <nav class="container main-nav" aria-label="التنقل الرئيسي">
                    <Link href="/" :class="{ active: currentUrl === '/' }">الرئيسية</Link>
                    <Link href="/products" :class="{ active: currentUrl.startsWith('/products') }">المنتجات</Link>
                    <Link href="/about">من نحن</Link>
                    <Link href="/contact">تواصل معنا</Link>
                </nav>
            </div>
            <nav v-if="mobileOpen" class="mobile-nav" aria-label="قائمة الجوال">
                <Link href="/" @click="mobileOpen = false">الرئيسية</Link>
                <Link href="/products" @click="mobileOpen = false">المنتجات</Link>
                <Link href="/about" @click="mobileOpen = false">من نحن</Link>
                <Link href="/contact" @click="mobileOpen = false">تواصل معنا</Link>
                <form class="mobile-search" @submit.prevent="submitSearch"><input v-model="search" placeholder="ابحث عن منتج"><button type="submit">بحث</button></form>
            </nav>
        </header>

        <div v-if="flash" class="container flash-message" role="status">{{ flash }}</div>
        <main><slot /></main>

        <footer class="site-footer">
            <div class="container footer-grid">
                <div class="footer-brand">
                    <img src="/brand/al-shamri-logo-v2.svg" alt="الشمري للبلاستيك">
                    <p>منتجات البلاستيك والورقيات ومواد التعبئة والتغليف.</p>
                </div>
                <div>
                    <h3>روابط سريعة</h3>
                    <Link href="/products">المنتجات</Link>
                    <Link href="/about">من نحن</Link>
                    <Link href="/contact">تواصل معنا</Link>
                </div>
                <div>
                    <h3>معلومات المتجر</h3>
                    <p>السوق المستهدف: المملكة العربية السعودية</p>
                    <p>العملة: {{ store.currency || 'SAR' }}</p>
                    <p v-if="store.contact?.phone">الهاتف: {{ store.contact.phone }}</p>
                    <p v-if="store.contact?.email">البريد: {{ store.contact.email }}</p>
                    <p v-if="store.contact?.address">العنوان: {{ store.contact.address }}</p>
                    <p v-if="!store.contact?.phone && !store.contact?.email && !store.contact?.address" class="footer-muted">سيتم إضافة بيانات التواصل الرسمية بعد اعتمادها.</p>
                </div>
            </div>
            <div class="footer-bottom"><div class="container"><span>© {{ new Date().getFullYear() }} الشمري للبلاستيك</span><span>SHMRI — AL SHAMRI PLASTIC</span></div></div>
        </footer>
    </div>
</template>
