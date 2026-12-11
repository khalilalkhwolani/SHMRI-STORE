<script setup lang="ts">
import StoreLayout from '../../layouts/StoreLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineOptions({ layout: StoreLayout });
</script>

<template>
    <Head title="من نحن" />
    <section class="page-intro"><div class="container"><div class="breadcrumbs"><Link href="/">الرئيسية</Link><span>/</span><span>من نحن</span></div><span class="section-kicker">عن المؤسسة</span><h1>الشمري للبلاستيك</h1><p>مؤسسة سعود الشمري للبلاستيك — AL SHAMRI PLASTIC.</p></div></section>
    <section class="section-block"><div class="container prose-card"><h2>منتجات البلاستيك والورقيات والتغليف</h2><p>هذا المتجر مخصص لعرض منتجات البلاستيك والورقيات ومواد التعبئة والتغليف ومواصفاتها، ومساعدة العملاء على الوصول إلى المنتجات المناسبة.</p><p>سيتم إضافة نبذة المؤسسة وتفاصيل نشاطها المعتمدة بعد استلامها من صاحب المؤسسة.</p><Link href="/products" class="button button-primary">تصفح المنتجات</Link></div></section>
</template>
