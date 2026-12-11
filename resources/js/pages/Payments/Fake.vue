<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });
const props = defineProps<{
    attempt: { reference: string; amount: string; currency: string; status: string; orderReference: string };
    guestTokenOnce?: string | null;
}>();

function pay(result: 'success' | 'failure') {
    router.post(`/payments/fake/${props.attempt.reference}/callback`, { result });
}
</script>

<template>
    <Head title="دفع تجريبي" />
    <section class="section-block">
        <div class="container commerce-narrow">
            <h1>دفع تجريبي — بيئة تطوير فقط</h1>
            <div class="commerce-alert" role="alert">
                هذه صفحة محاكاة للاختبار ولا تمثل أي مزود دفع حقيقي، وهي محجوبة في الإنتاج.
            </div>
            <p>الطلب: <bdi dir="ltr">{{ attempt.orderReference }}</bdi></p>
            <p>المبلغ: <strong class="numeric">{{ formatMoney(attempt.amount) }} ر.س</strong></p>
            <div v-if="guestTokenOnce" class="commerce-token">
                <p><strong>رمز تتبع طلبك (يُعرض مرة واحدة، احفظه الآن):</strong></p>
                <code dir="ltr">{{ guestTokenOnce }}</code>
            </div>
            <div class="commerce-actions">
                <button type="button" class="button button-primary" @click="pay('success')">محاكاة دفع ناجح</button>
                <button type="button" class="button button-secondary" @click="pay('failure')">محاكاة فشل الدفع</button>
            </div>
        </div>
    </section>
</template>
