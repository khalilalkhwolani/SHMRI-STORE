<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';

defineOptions({ layout: StoreLayout });

const form = useForm({ reference: '', token: '', phone: '' });

function submit() {
    form.post('/orders/track');
}
</script>

<template>
    <Head title="تتبع الطلب" />

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>تتبع الطلب</span>
            </div>
            <span class="section-kicker">متابعة حالة الطلب</span>
            <h1>تتبع طلبك</h1>
            <p>أدخل المرجع العام للطلب ورمز التتبع الذي ظهر لك عند تأكيد الطلب. لا يلزم حساب عميل.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container commerce-narrow">
            <form class="commerce-card commerce-form" @submit.prevent="submit">
                <label>مرجع الطلب
                    <input v-model="form.reference" required dir="ltr" autocomplete="off" placeholder="SHMRI-...">
                    <span v-if="form.errors.reference" class="commerce-error">{{ form.errors.reference }}</span>
                </label>
                <label>رمز التتبع
                    <input v-model="form.token" required dir="ltr" autocomplete="off">
                    <span v-if="form.errors.token" class="commerce-error">{{ form.errors.token }}</span>
                </label>
                <label>رقم الجوال (عامل إضافي اختياري)
                    <input v-model="form.phone" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx">
                </label>
                <button type="submit" class="button button-primary" :disabled="form.processing">
                    <StoreIcon name="search" :size="16" />
                    <span>{{ form.processing ? 'جارٍ البحث...' : 'عرض الطلب' }}</span>
                </button>
            </form>
        </div>
    </section>
</template>
