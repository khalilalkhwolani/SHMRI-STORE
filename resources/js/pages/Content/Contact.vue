<script setup lang="ts">
import StoreLayout from '../../layouts/StoreLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';

defineOptions({ layout: StoreLayout });
const form = useForm({ name: '', phone: '', email: '', quantity: '', message: '', website: '' });
function submit() { form.post('/inquiries', { preserveScroll: true, onSuccess: () => form.reset() }); }
</script>

<template>
    <Head title="تواصل معنا" />
    <section class="page-intro"><div class="container"><div class="breadcrumbs"><Link href="/">الرئيسية</Link><span>/</span><span>تواصل معنا</span></div><span class="section-kicker">نحن هنا للمساعدة</span><h1>تواصل مع المؤسسة</h1><p>أرسل استفسارك وسنحتفظ به لمراجعته من قبل فريق المؤسسة.</p></div></section>
    <section class="section-block"><div class="container contact-layout"><div class="contact-copy"><h2>هل تبحث عن منتج أو تحتاج إلى عرض سعر؟</h2><p>اكتب تفاصيل طلبك ووسيلة التواصل المناسبة. ستظهر بيانات الهاتف والعنوان الرسمية هنا بعد اعتمادها وإضافتها من إدارة المتجر.</p><div class="contact-note">لا يتم عرض أي رقم هاتف أو عنوان غير معتمد.</div></div>
        <form class="inquiry-form contact-form" @submit.prevent="submit">
            <label>الاسم الكامل<input v-model="form.name" required maxlength="120" autocomplete="name"><small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small></label>
            <label>رقم التواصل<input v-model="form.phone" required maxlength="30" autocomplete="tel"><small v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</small></label>
            <label>البريد الإلكتروني (اختياري)<input v-model="form.email" type="email" maxlength="190" autocomplete="email"></label>
            <label>الكمية المطلوبة (اختياري)<input v-model="form.quantity" type="number" min="1" max="1000000"></label>
            <label class="full-field">الرسالة<textarea v-model="form.message" rows="4" maxlength="3000"></textarea></label>
            <input v-model="form.website" class="honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
            <button class="button button-primary" type="submit" :disabled="form.processing">{{ form.processing ? 'جارٍ الإرسال...' : 'إرسال الاستفسار' }}</button>
        </form>
    </div></section>
</template>
