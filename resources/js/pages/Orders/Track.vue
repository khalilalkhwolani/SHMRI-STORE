<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';

defineOptions({ layout: StoreLayout });

const form = useForm({ reference: '', token: '', phone: '' });
const recovery = useForm({ reference: '', phone: '' });

function submitRecovery() {
    recovery.post('/orders/recover', { preserveScroll: true });
}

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
            <p>أدخل مرجع الطلب ورمز التتبع الذي ظهر لك عند تأكيده.</p>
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
                <label>رقم الجوال (اختياري)
                    <input v-model="form.phone" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx">
                </label>
                <button type="submit" class="button button-primary" :disabled="form.processing">
                    <StoreIcon name="search" :size="16" />
                    <span>{{ form.processing ? 'جارٍ البحث...' : 'عرض الطلب' }}</span>
                </button>
            </form>

            <form class="commerce-card commerce-form" @submit.prevent="submitRecovery">
                <h2>فقدت رمز التتبع؟</h2>
                <p>أدخل مرجع الطلب ورقم الجوال المستخدم فيه، وسيتواصل معك فريق المؤسسة بعد التحقق لإصدار رمز جديد.</p>
                <label>مرجع الطلب
                    <input v-model="recovery.reference" required dir="ltr" autocomplete="off" placeholder="SHMRI-...">
                    <span v-if="recovery.errors.reference" class="commerce-error">{{ recovery.errors.reference }}</span>
                </label>
                <label>رقم الجوال
                    <input v-model="recovery.phone" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx">
                    <span v-if="recovery.errors.phone" class="commerce-error">{{ recovery.errors.phone }}</span>
                </label>
                <button type="submit" class="button button-secondary" :disabled="recovery.processing">
                    <span>{{ recovery.processing ? 'جارٍ الإرسال...' : 'طلب استعادة الوصول' }}</span>
                </button>
            </form>
        </div>
    </section>
</template>

<style scoped>
.commerce-card{margin-bottom:18px}
.commerce-form input{min-height:48px;font-size:16px;border-radius:10px}
.commerce-form .button{min-height:50px;justify-content:center}
.commerce-form p{color:#4E5D54;font-size:13px;line-height:1.8;margin:0}
</style>
