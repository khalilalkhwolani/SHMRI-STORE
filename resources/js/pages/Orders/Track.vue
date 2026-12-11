<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';

defineOptions({ layout: StoreLayout });

const form = useForm({ reference: '', token: '', phone: '' });
function submit() {
    form.post('/orders/track');
}
</script>

<template>
    <Head title="تتبع الطلب" />
    <section class="section-block">
        <div class="container commerce-narrow">
            <h1>تتبع طلبك</h1>
            <p>أدخل المرجع العام للطلب ورمز التتبع الذي ظهر لك عند تأكيد الطلب. لا يلزم حساب عميل.</p>
            <form class="commerce-form" @submit.prevent="submit">
                <label>مرجع الطلب
                    <input v-model="form.reference" required dir="ltr" autocomplete="off">
                    <span v-if="form.errors.reference" class="commerce-error">{{ form.errors.reference }}</span>
                </label>
                <label>رمز التتبع
                    <input v-model="form.token" required dir="ltr" autocomplete="off">
                    <span v-if="form.errors.token" class="commerce-error">{{ form.errors.token }}</span>
                </label>
                <label>رقم الجوال (عامل إضافي اختياري)
                    <input v-model="form.phone" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx">
                </label>
                <button type="submit" class="button button-primary" :disabled="form.processing">عرض الطلب</button>
            </form>
        </div>
    </section>
</template>
