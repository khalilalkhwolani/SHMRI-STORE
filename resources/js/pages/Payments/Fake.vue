<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';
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

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>محاكاة الدفع (بيئة تطوير)</span>
            </div>
            <span class="section-kicker">اختبار محلي فقط</span>
            <h1>دفع تجريبي — بيئة تطوير فقط</h1>
        </div>
    </section>

    <section class="section-block">
        <div class="container commerce-narrow">
            <div class="commerce-alert" role="alert">
                <StoreIcon name="alert-circle" :size="18" />
                <span>هذه صفحة محاكاة للاختبار ولا تمثل أي مزود دفع حقيقي، وهي محجوبة في الإنتاج.</span>
            </div>

            <div class="commerce-card">
                <dl class="commerce-totals">
                    <div>
                        <dt>الطلب</dt>
                        <dd><bdi dir="ltr">{{ attempt.orderReference }}</bdi></dd>
                    </div>
                    <div class="commerce-grand">
                        <dt>المبلغ</dt>
                        <dd class="numeric">{{ formatMoney(attempt.amount) }} ر.س</dd>
                    </div>
                </dl>

                <div v-if="guestTokenOnce" class="commerce-token">
                    <p><strong>رمز تتبع طلبك (يُعرض مرة واحدة، احفظه الآن):</strong></p>
                    <code dir="ltr">{{ guestTokenOnce }}</code>
                </div>

                <div class="commerce-actions">
                    <button type="button" class="button button-primary" @click="pay('success')">
                        <StoreIcon name="check-circle" :size="16" />
                        <span>محاكاة دفع ناجح</span>
                    </button>
                    <button type="button" class="button button-secondary" @click="pay('failure')">
                        محاكاة فشل الدفع
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>
