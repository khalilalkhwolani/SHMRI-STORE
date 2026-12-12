<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';

defineOptions({ layout: StoreLayout });

defineProps<{ page: { title: string; body: string; meta_title?: string | null; meta_description?: string | null } }>();
</script>

<template>
    <Head :title="page.meta_title || page.title">
        <meta v-if="page.meta_description" name="description" :content="page.meta_description" />
    </Head>

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>{{ page.title }}</span>
            </div>
            <span class="section-kicker">معلومات وسياسات المتجر</span>
            <h1>{{ page.title }}</h1>
        </div>
    </section>

    <section class="section-block">
        <div class="container">
            <article class="prose-card policy-card">
                <p class="policy-body">{{ page.body }}</p>
                <div class="policy-card__footer">
                    <Link href="/products" class="button button-secondary">العودة إلى المنتجات</Link>
                    <Link href="/contact" class="button button-primary">
                        <span>تواصل معنا</span>
                        <StoreIcon name="arrow-left" :size="16" />
                    </Link>
                </div>
            </article>
        </div>
    </section>
</template>

<style scoped>
.policy-card{max-width:820px;margin-inline:auto}
.policy-body{color:#33413A;line-height:2;white-space:pre-line}
.policy-card__footer .button{min-height:48px}
</style>
