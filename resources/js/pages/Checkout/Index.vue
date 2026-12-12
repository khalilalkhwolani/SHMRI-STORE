<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { CartData } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    cart: CartData;
    quote: {
        subtotal: string; shipping_fee: string | null; shipping_available: boolean;
        free_delivery: boolean; delivery_time_text: string | null;
        tax_amount: string; tax_rate_percent: string | null;
        prices_include_tax: boolean; tax_enabled: boolean; total: string;
    };
    fulfillment: {
        pickupEnabled: boolean; deliveryEnabled: boolean;
        deliveryFee: string | null;
        zones: Array<{
            name: string; fee: string; delivery_time_text: string | null;
            free_delivery_included: boolean;
        }>;
        deliveryTimeText: string | null;
        freeDeliveryEnabled: boolean;
        freeDeliveryThreshold: string | null;
    };
    paymentMethods: Array<{ key: string; label: string; instructions: string | null }>;
    policyText: string | null;
    idempotencyKey: string;
}>();

const form = useForm({
    guest_name: '',
    guest_phone: '',
    guest_email: '',
    guest_city: '',
    guest_address: '',
    guest_notes: '',
    fulfillment_method: props.fulfillment.pickupEnabled ? 'pickup' : 'delivery',
    shipping_zone: '',
    payment_method: props.paymentMethods[0]?.key ?? '',
    policy_accepted: false,
    price_change_acknowledged: false,
    idempotency_key: props.idempotencyKey,
});

// Totals are server numbers only: the quote is re-fetched from the server
// whenever the fulfillment method or delivery zone changes, and displayed
// verbatim. The client never computes money.
const quote = ref(props.quote);
const cart = ref(props.cart);
const quoteLoading = ref(false);
const quoteError = ref<string | null>(null);
let quoteRequest = 0;

async function refreshQuote() {
    const requestId = ++quoteRequest;
    quoteLoading.value = true;
    quoteError.value = null;
    try {
        const params = new URLSearchParams({ fulfillment_method: form.fulfillment_method });
        if (form.fulfillment_method === 'delivery' && form.shipping_zone) {
            params.set('shipping_zone', form.shipping_zone);
        }
        const response = await fetch(`/checkout/quote?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('quote failed');
        const data = await response.json();
        if (requestId !== quoteRequest) return;
        quote.value = data.quote;
        cart.value = data.cart;
    } catch {
        if (requestId === quoteRequest) {
            quoteError.value = 'تعذر تحديث المجاميع من المتجر. تحقق من الاتصال ثم حاول مرة أخرى قبل تأكيد الطلب.';
        }
    } finally {
        if (requestId === quoteRequest) quoteLoading.value = false;
    }
}

watch(
    () => [form.fulfillment_method, form.shipping_zone],
    () => { void refreshQuote(); },
);

const needsZone = computed(() => form.fulfillment_method === 'delivery'
    && props.fulfillment.zones.length > 0 && !form.shipping_zone);
const shippingUnavailable = computed(() => form.fulfillment_method === 'delivery'
    && !quote.value.shipping_available);

function submit() {
    if (quoteLoading.value || quoteError.value || needsZone.value || shippingUnavailable.value) return;
    form.post('/checkout');
}
</script>

<template>
    <Head title="إتمام الشراء" />

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <Link href="/cart">السلة</Link>
                <span>/</span>
                <span>إتمام الشراء</span>
            </div>
            <span class="section-kicker">طلب سريع بدون حساب</span>
            <h1>إتمام الشراء كضيف</h1>
            <p>لا يلزم إنشاء حساب. راجع بياناتك والمجاميع المعروضة ثم أكّد الطلب.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container">
            <div v-if="cart.has_price_changes" class="commerce-alert" role="alert">
                <StoreIcon name="alert-circle" :size="18" />
                <div>
                    <strong>تغيّر سعر بعض المنتجات منذ إضافتها للسلة.</strong>
                    <span> راجع الأسعار الحالية أدناه؛ لن يُؤكَّد الطلب بسعر مختلف دون موافقتك الصريحة.</span>
                    <label class="commerce-check" style="margin-top: 8px;">
                        <input v-model="form.price_change_acknowledged" type="checkbox">
                        أوافق على الأسعار المحدثة المعروضة
                    </label>
                    <span v-if="(form.errors as Record<string,string>).price_change" class="commerce-error">
                        {{ (form.errors as Record<string,string>).price_change }}
                    </span>
                </div>
            </div>

            <div class="commerce-grid">
                <form class="commerce-card commerce-form" @submit.prevent="submit">
                    <div class="commerce-section-title">
                        <StoreIcon name="info" :size="18" />
                        <h2>بيانات الضيف</h2>
                    </div>

                    <div class="commerce-form__row">
                        <label>الاسم الكامل *
                            <input v-model="form.guest_name" required autocomplete="name">
                            <span v-if="form.errors.guest_name" class="commerce-error">{{ form.errors.guest_name }}</span>
                        </label>
                        <label>رقم الجوال السعودي *
                            <input v-model="form.guest_phone" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" autocomplete="tel">
                            <span v-if="form.errors.guest_phone" class="commerce-error">{{ form.errors.guest_phone }}</span>
                        </label>
                    </div>

                    <label>البريد الإلكتروني (اختياري)
                        <input v-model="form.guest_email" type="email" dir="ltr" autocomplete="email">
                        <span v-if="form.errors.guest_email" class="commerce-error">{{ form.errors.guest_email }}</span>
                    </label>

                    <div class="commerce-section-title">
                        <StoreIcon name="truck" :size="18" />
                        <h2>الاستلام والتوصيل</h2>
                    </div>

                    <div class="commerce-radio-group">
                        <label v-if="fulfillment.pickupEnabled" class="commerce-radio-card">
                            <input v-model="form.fulfillment_method" type="radio" value="pickup">
                            <span>استلام من المتجر</span>
                        </label>
                        <label v-if="fulfillment.deliveryEnabled" class="commerce-radio-card">
                            <input v-model="form.fulfillment_method" type="radio" value="delivery">
                            <span>توصيل</span>
                        </label>
                    </div>

                    <p v-if="!fulfillment.pickupEnabled && !fulfillment.deliveryEnabled" class="commerce-error">
                        طرق الاستلام والتوصيل غير متاحة حاليًا؛ تواصل مع المؤسسة لإتمام طلبك.
                    </p>
                    <span v-if="form.errors.fulfillment_method" class="commerce-error">{{ form.errors.fulfillment_method }}</span>

                    <template v-if="form.fulfillment_method === 'delivery'">
                        <label v-if="fulfillment.zones.length">منطقة التوصيل *
                            <select v-model="form.shipping_zone" required>
                                <option value="" disabled>اختر المنطقة</option>
                                <option v-for="zone in fulfillment.zones" :key="zone.name" :value="zone.name">
                                    {{ zone.name }} — {{ formatMoney(zone.fee) }} ر.س<template v-if="zone.delivery_time_text"> · {{ zone.delivery_time_text }}</template>
                                </option>
                            </select>
                            <span v-if="form.errors.shipping_zone" class="commerce-error">{{ form.errors.shipping_zone }}</span>
                        </label>
                        <label>المدينة
                            <input v-model="form.guest_city" autocomplete="address-level2">
                        </label>
                        <label>العنوان *
                            <textarea v-model="form.guest_address" rows="2" autocomplete="street-address" />
                            <span v-if="form.errors.guest_address" class="commerce-error">{{ form.errors.guest_address }}</span>
                        </label>
                        <p v-if="quote.delivery_time_text || fulfillment.deliveryTimeText" class="commerce-muted">
                            مدة التوصيل المعلنة: {{ quote.delivery_time_text || fulfillment.deliveryTimeText }}
                        </p>
                        <p v-if="fulfillment.freeDeliveryEnabled && fulfillment.freeDeliveryThreshold" class="commerce-muted">
                            التوصيل مجاني للطلبات التي يزيد مجموع منتجاتها على {{ formatMoney(fulfillment.freeDeliveryThreshold) }} ر.س في المناطق المشمولة.
                        </p>
                        <p v-if="form.shipping_zone && !quote.shipping_available" class="commerce-error">
                            هذه المنطقة غير متاحة للتوصيل حاليًا؛ اختر منطقة أخرى أو الاستلام من المتجر.
                        </p>
                    </template>

                    <label>ملاحظات (اختياري)
                        <textarea v-model="form.guest_notes" rows="2" />
                    </label>

                    <div class="commerce-section-title">
                        <StoreIcon name="credit-card" :size="18" />
                        <h2>طريقة الدفع</h2>
                    </div>

                    <p v-if="!paymentMethods.length" class="commerce-error">
                        لا توجد طريقة دفع متاحة حاليًا؛ تواصل مع المؤسسة لإتمام طلبك.
                    </p>

                    <div class="commerce-radio-group">
                        <label v-for="method in paymentMethods" :key="method.key" class="commerce-radio-card">
                            <input v-model="form.payment_method" type="radio" :value="method.key">
                            <div>
                                <strong>{{ method.label }}</strong>
                                <small v-if="method.instructions" class="commerce-muted">{{ method.instructions }}</small>
                            </div>
                        </label>
                    </div>
                    <span v-if="form.errors.payment_method" class="commerce-error">{{ form.errors.payment_method }}</span>

                    <label class="commerce-check">
                        <input v-model="form.policy_accepted" type="checkbox" required>
                        <span>{{ policyText || 'أوافق على سياسات المتجر المنشورة.' }}</span>
                    </label>
                    <span v-if="form.errors.policy_accepted" class="commerce-error">{{ form.errors.policy_accepted }}</span>
                    <p class="commerce-muted">
                        تُستخدم بياناتك لتنفيذ الطلب والتواصل بشأنه فقط وفق سياسة الخصوصية المنشورة.
                    </p>

                    <button
                        type="submit"
                        class="button button-primary"
                        :disabled="form.processing || quoteLoading || Boolean(quoteError) || needsZone || shippingUnavailable || !paymentMethods.length || cart.has_issues"
                    >
                        <span>{{ form.processing ? 'جارٍ تنفيذ الطلب...' : 'تأكيد الطلب' }}</span>
                        <StoreIcon v-if="!form.processing" name="arrow-left" :size="16" />
                    </button>
                    <span v-if="(form.errors as Record<string,string>).cart" class="commerce-error">{{ (form.errors as Record<string,string>).cart }}</span>
                    <span v-if="(form.errors as Record<string,string>).stock" class="commerce-error">{{ (form.errors as Record<string,string>).stock }}</span>
                </form>

                <aside class="commerce-summary">
                    <h2>مراجعة الطلب</h2>
                    <ul class="commerce-lines">
                        <li v-for="line in cart.lines" :key="line.product_id">
                            <div>
                                <span>{{ line.name }} × {{ line.quantity }} {{ line.unit_label }}</span>
                                <small v-if="line.price_changed" class="commerce-error">
                                    كان {{ formatMoney(line.price_at_add ?? 0) }} وأصبح {{ formatMoney(line.unit_price ?? 0) }} ر.س
                                </small>
                                <small v-if="line.issue" class="commerce-error">{{ line.issue }}</small>
                            </div>
                            <strong class="numeric">{{ formatMoney(line.line_total) }} ر.س</strong>
                        </li>
                    </ul>
                    <dl class="commerce-totals">
                        <div>
                            <dt>المجموع الفرعي</dt>
                            <dd class="numeric">{{ formatMoney(quote.subtotal) }} ر.س</dd>
                        </div>
                        <div>
                            <dt>رسوم التوصيل</dt>
                            <dd v-if="needsZone || !quote.shipping_available" class="commerce-muted">تظهر بعد اختيار منطقة التوصيل</dd>
                            <dd v-else-if="quote.free_delivery" class="numeric"><strong>مجاني</strong></dd>
                            <dd v-else class="numeric">{{ formatMoney(quote.shipping_fee ?? 0) }} ر.س</dd>
                        </div>
                        <div v-if="quote.tax_enabled">
                            <dt>الضريبة ({{ quote.tax_rate_percent }}%){{ quote.prices_include_tax ? ' — مشمولة في الأسعار' : '' }}</dt>
                            <dd class="numeric">{{ formatMoney(quote.tax_amount) }} ر.س</dd>
                        </div>
                        <div class="commerce-grand">
                            <dt>الإجمالي قبل التأكيد</dt>
                            <dd v-if="needsZone || !quote.shipping_available" class="commerce-muted">بعد اختيار المنطقة</dd>
                            <dd v-else class="numeric">{{ formatMoney(quote.total) }} ر.س</dd>
                        </div>
                    </dl>
                    <p v-if="quoteLoading" class="commerce-muted" role="status">جارٍ تحديث المجاميع...</p>
                    <div v-if="quoteError" class="commerce-alert" role="alert">
                        <StoreIcon name="alert-circle" :size="18" />
                        <span>{{ quoteError }}</span>
                        <button type="button" class="button button-secondary" @click="refreshQuote">إعادة المحاولة</button>
                    </div>
                    <div class="commerce-summary__actions">
                        <Link href="/cart" class="button button-secondary">العودة إلى السلة</Link>
                    </div>
                </aside>
            </div>
        </div>
    </section>
</template>
