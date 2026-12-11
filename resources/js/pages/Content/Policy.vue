<script setup lang="ts">
import StoreLayout from '../../layouts/StoreLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineOptions({ layout: StoreLayout });
defineProps<{ page: { title: string; body: string } }>();
</script>

<template>
    <Head :title="page.title" />
    <section class="page-intro"><div class="container"><div class="breadcrumbs"><Link href="/">الرئيسية</Link><span>/</span><span>{{ page.title }}</span></div><span class="section-kicker">معلومات المتجر</span><h1>{{ page.title }}</h1></div></section>
    <section class="section-block"><div class="container prose-card"><p class="policy-body">{{ page.body }}</p></div></section>
</template>
