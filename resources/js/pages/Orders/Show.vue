<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    order: {
        reference: string; statusLabel: string; paymentLabel: string;
        fulfillmentLabel: string; returnStatus: string;
        fulfillmentMethod: string; shippingZone: string | null;
        guestName: string; subtotal: string; shippingFee: string;
        taxAmount: string; taxRatePercent: string | null;
        pricesIncludeTax: boolean; total: string; currency: string;
        canCancel: boolean; canRequestReturn: boolean;
        items: Array<{
            sku: string; name: string; unitLabel: string;
            unitPrice: string; quantity: number; lineTotal: string;
        }>;
    };
    guestTokenOnce?: string | null;
}>();

const returnForm = useForm({ reason: '' });
const showReturn = ref(false);

function cancelOrder() {
    if (confirm('تأكيد إلغاء الطلب؟')) {
        router.post(`/orders/${props.order.reference}/cancel`);
    }
}
function submitReturn() {
    returnForm.post(`/orders/${props.order.reference}/return`, {
        onSuccess: () => { showReturn.value = false; },
    });
}
</script>

<template>
    <Head :title="`طلب ${order.reference}`" />
    <section class="section-block">
        <div class="container commerce-narrow">
            <h1>طلب <bdi dir="ltr">{{ order.reference }}</bdi></h1>

            <div v-if="guestTokenOnce" class="commerce-token" role="alert">
                <p><strong>رمز تتبع طلبك (يُعرض مرة واحدة فقط — احفظه الآن):</strong></p>
                <code dir="ltr">{{ guestTokenOnce }}</code>
                <p class="commerce-muted">
                    ستحتاجه مع مرجع الطلب لمتابعة الحالة لاحقًا من صفحة
                    <Link href="/orders/track">تتبع الطلب</Link> دون حساب.
                </p>
            </div>

            <dl class="commerce-totals">
                <div><dt>حالة الطلب</dt><dd>{{ order.statusLabel }}</dd></div>
                <div><dt>حالة الدفع</dt><dd>{{ order.paymentLabel }}</dd></div>
                <div><dt>حالة التنفيذ</dt><dd>{{ order.fulfillmentLabel }}</dd></div>
                <div>
                    <dt>الاستلام</dt>
                    <dd>{{ order.fulfillmentMethod === 'delivery' ? `توصيل${order.shippingZone ? ' — ' + order.shippingZone : ''}` : 'استلام من المتجر' }}</dd>
                </div>
            </dl>

            <div class="commerce-table-wrap">
                <table class="commerce-table">
                    <thead><tr><th>المنتج</th><th>سعر الوحدة</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
                    <tbody>
                        <tr v-for="item in order.items" :key="item.sku">
                            <td>{{ item.name }} <small class="commerce-muted">{{ item.sku }} · {{ item.unitLabel }}</small></td>
                            <td class="numeric">{{ formatMoney(item.unitPrice) }} ر.س</td>
                            <td>{{ item.quantity }}</td>
                            <td class="numeric">{{ formatMoney(item.lineTotal) }} ر.س</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <dl class="commerce-totals">
                <div><dt>المجموع الفرعي</dt><dd class="numeric">{{ formatMoney(order.subtotal) }} ر.س</dd></div>
                <div><dt>رسوم التوصيل</dt><dd class="numeric">{{ formatMoney(order.shippingFee) }} ر.س</dd></div>
                <div>
                    <dt>الضريبة{{ order.taxRatePercent ? ` (${order.taxRatePercent}%)` : '' }}{{ order.pricesIncludeTax ? ' — مشمولة' : '' }}</dt>
                    <dd class="numeric">{{ formatMoney(order.taxAmount) }} ر.س</dd>
                </div>
                <div class="commerce-grand"><dt>الإجمالي</dt><dd class="numeric">{{ formatMoney(order.total) }} ر.س</dd></div>
            </dl>

            <div class="commerce-actions">
                <a :href="`/orders/${order.reference}/invoice`" class="button button-secondary" target="_blank" rel="noopener">
                    مستند الطلب
                </a>
                <button v-if="order.canCancel" type="button" class="button button-secondary" @click="cancelOrder">
                    إلغاء الطلب
                </button>
                <button v-if="order.canRequestReturn" type="button" class="button button-secondary" @click="showReturn = !showReturn">
                    طلب استرجاع
                </button>
                <Link href="/products" class="button button-primary">متابعة التسوق</Link>
            </div>

            <form v-if="showReturn" class="commerce-form" @submit.prevent="submitReturn">
                <label>سبب الاسترجاع
                    <textarea v-model="returnForm.reason" required rows="3" />
                    <span v-if="returnForm.errors.reason" class="commerce-error">{{ returnForm.errors.reason }}</span>
                </label>
                <button type="submit" class="button button-primary" :disabled="returnForm.processing">إرسال طلب الاسترجاع</button>
            </form>
        </div>
    </section>
</template>
