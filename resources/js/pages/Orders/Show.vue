<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';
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
        freeDeliveryApplied: boolean; deliveryTimeText: string | null;
        collectedAmount: string; refundedAmount: string; remainingAmount: string;
        canCancel: boolean; canRequestReturn: boolean;
        items: Array<{
            sku: string; name: string; unitLabel: string;
            unitPrice: string; quantity: number; lineTotal: string;
        }>;
    };
    guestTokenOnce?: string | null;
}>();

const returnForm = useForm({ reason: '' });
const tokenCopied = ref(false);

async function copyToken() {
    if (!props.guestTokenOnce) return;
    try {
        await navigator.clipboard.writeText(props.guestTokenOnce);
        tokenCopied.value = true;
    } catch {
        tokenCopied.value = false;
    }
}
const showReturn = ref(false);

function cancelOrder() {
    if (confirm('تأكيد إلغاء الطلب؟')) {
        router.post(`/orders/${props.order.reference}/cancel`);
    }
}

function submitReturn() {
    returnForm.post(`/orders/${props.order.reference}/return`, {
        onSuccess: () => {
            showReturn.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`طلب ${order.reference}`" />

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <Link href="/orders/track">تتبع الطلب</Link>
                <span>/</span>
                <bdi dir="ltr">{{ order.reference }}</bdi>
            </div>
            <span class="section-kicker">تفاصيل الطلب</span>
            <h1>طلب <bdi dir="ltr">{{ order.reference }}</bdi></h1>
        </div>
    </section>

    <section class="section-block">
        <div class="container commerce-narrow">
            <div v-if="guestTokenOnce" class="commerce-token" role="alert">
                <p><strong>رمز تتبع طلبك (يُعرض مرة واحدة فقط — احفظه الآن):</strong></p>
                <div class="token-row">
                    <code dir="ltr">{{ guestTokenOnce }}</code>
                    <button type="button" class="button button-secondary token-copy" @click="copyToken">
                        {{ tokenCopied ? 'تم النسخ' : 'نسخ الرمز' }}
                    </button>
                </div>
                <p class="commerce-muted">
                    ستحتاجه مع مرجع الطلب لمتابعة الحالة من صفحة
                    <Link href="/orders/track">تتبع الطلب</Link> دون حساب.
                </p>
            </div>

            <div class="commerce-status-grid">
                <div class="commerce-status-card">
                    <small>حالة الطلب</small>
                    <strong>{{ order.statusLabel }}</strong>
                </div>
                <div class="commerce-status-card">
                    <small>حالة الدفع</small>
                    <strong>{{ order.paymentLabel }}</strong>
                </div>
                <div class="commerce-status-card">
                    <small>حالة التنفيذ</small>
                    <strong>{{ order.fulfillmentLabel }}</strong>
                </div>
                <div class="commerce-status-card">
                    <small>طريقة الاستلام</small>
                    <strong>{{ order.fulfillmentMethod === 'delivery' ? `توصيل${order.shippingZone ? ' — ' + order.shippingZone : ''}` : 'استلام من المتجر' }}</strong>
                </div>
            </div>

            <div class="commerce-card">
                <div class="commerce-table-wrap">
                    <table class="commerce-table">
                        <thead>
                            <tr>
                                <th>المنتج</th>
                                <th>سعر الوحدة</th>
                                <th>الكمية</th>
                                <th>الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in order.items" :key="item.sku">
                                <td>
                                    <strong>{{ item.name }}</strong>
                                    <small v-if="!/^(DRAFT-|DEMO-|PRES-|E2E-)/.test(item.sku)" class="commerce-muted"><bdi dir="ltr">{{ item.sku }}</bdi> · {{ item.unitLabel }}</small>
                                    <small v-else class="commerce-muted">{{ item.unitLabel }}</small>
                                </td>
                                <td class="numeric" data-label="سعر الوحدة">{{ formatMoney(item.unitPrice) }} ر.س</td>
                                <td class="numeric" data-label="الكمية">{{ item.quantity }}</td>
                                <td class="numeric" data-label="الإجمالي"><strong>{{ formatMoney(item.lineTotal) }} ر.س</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <dl class="commerce-totals">
                    <div>
                        <dt>المجموع الفرعي</dt>
                        <dd class="numeric">{{ formatMoney(order.subtotal) }} ر.س</dd>
                    </div>
                    <div>
                        <dt>رسوم التوصيل</dt>
                        <dd v-if="order.freeDeliveryApplied" class="numeric"><strong>مجاني</strong></dd>
                        <dd v-else class="numeric">{{ formatMoney(order.shippingFee) }} ر.س</dd>
                    </div>
                    <div v-if="order.deliveryTimeText">
                        <dt>مدة التوصيل المعلنة</dt>
                        <dd>{{ order.deliveryTimeText }}</dd>
                    </div>
                    <div>
                        <dt>الضريبة{{ order.taxRatePercent ? ` (${order.taxRatePercent}%)` : '' }}{{ order.pricesIncludeTax ? ' — مشمولة' : '' }}</dt>
                        <dd class="numeric">{{ formatMoney(order.taxAmount) }} ر.س</dd>
                    </div>
                    <div class="commerce-grand">
                        <dt>الإجمالي</dt>
                        <dd class="numeric">{{ formatMoney(order.total) }} ر.س</dd>
                    </div>
                    <div>
                        <dt>المحصّل</dt>
                        <dd class="numeric">{{ formatMoney(order.collectedAmount) }} ر.س</dd>
                    </div>
                    <div v-if="Number(order.refundedAmount) > 0">
                        <dt>المسترد</dt>
                        <dd class="numeric">{{ formatMoney(order.refundedAmount) }} ر.س</dd>
                    </div>
                    <div>
                        <dt>الرصيد المتبقي</dt>
                        <dd class="numeric"><strong>{{ formatMoney(order.remainingAmount) }} ر.س</strong></dd>
                    </div>
                </dl>
            </div>

            <div class="commerce-actions">
                <a :href="`/orders/${order.reference}/invoice`" class="button button-secondary" target="_blank" rel="noopener">
                    <StoreIcon name="printer" :size="16" />
                    <span>مستند الطلب</span>
                </a>
                <button v-if="order.canCancel" type="button" class="button button-secondary" @click="cancelOrder">
                    إلغاء الطلب
                </button>
                <button v-if="order.canRequestReturn" type="button" class="button button-secondary" @click="showReturn = !showReturn">
                    طلب استرجاع
                </button>
                <Link href="/products" class="button button-primary">
                    <span>متابعة التسوق</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>

            <form v-if="showReturn" class="commerce-card commerce-form" style="margin-top: 16px;" @submit.prevent="submitReturn">
                <label>سبب الاسترجاع
                    <textarea v-model="returnForm.reason" required rows="3" />
                    <span v-if="returnForm.errors.reason" class="commerce-error">{{ returnForm.errors.reason }}</span>
                </label>
                <button type="submit" class="button button-primary" :disabled="returnForm.processing">إرسال طلب الاسترجاع</button>
            </form>
        </div>
    </section>
</template>

<style scoped>
.commerce-muted{color:#4E5D54}
.commerce-status-card:first-child{border-color:#CBE3D4;background:var(--brand-soft)}
.commerce-status-card:first-child strong{color:var(--brand-dark)}
.commerce-status-card small{color:#4E5D54;font-size:12px}
.token-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.token-copy{min-height:44px}
.commerce-actions .button{min-height:48px}
.commerce-grand dd{font-size:19px}
@media (max-width:767px){
  .commerce-card{padding:14px}
  .commerce-table thead{display:none}
  .commerce-table,.commerce-table tbody,.commerce-table tr,.commerce-table td{display:block;width:100%}
  .commerce-table tr{border:1px solid var(--border);border-radius:14px;padding:12px;margin-bottom:12px;background:var(--surface-soft)}
  .commerce-table td{border-bottom:0;padding:5px 0}
  .commerce-table td[data-label]{display:flex;align-items:center;justify-content:space-between;gap:12px}
  .commerce-table td[data-label]::before{content:attr(data-label);color:#4E5D54;font-size:12px;font-weight:600}
  .commerce-actions .button{flex:1 1 100%;justify-content:center}
}
</style>
