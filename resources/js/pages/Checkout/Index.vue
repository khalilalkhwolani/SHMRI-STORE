<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import type { CartData } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });

const props = defineProps<{
    cart: CartData;
    quote: {
        subtotal: string; shipping_fee: string; tax_amount: string;
        tax_rate_percent: string | null; prices_include_tax: boolean;
        tax_enabled: boolean; total: string;
    };
    fulfillment: {
        pickupEnabled: boolean; deliveryEnabled: boolean;
        deliveryFee: string | null;
        zones: Array<{ name: string; fee: string }>;
        deliveryTimeText: string | null;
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

const shippingFee = computed(() => {
    if (form.fulfillment_method !== 'delivery') return 0;
    const zone = props.fulfillment.zones.find((z) => z.name === form.shipping_zone);
    if (zone) return Number(zone.fee);
    return Number(props.fulfillment.deliveryFee ?? 0);
});
// Display estimate only — the server recomputes and is authoritative.
const estimatedTotal = computed(() => {
    const base = Number(props.quote.subtotal) + shippingFee.value;
    return props.quote.prices_include_tax ? base : base + Number(props.quote.tax_amount);
});

function submit() {
    form.post('/checkout');
}
</script>

<template>
    <Head title="إتمام الشراء" />
    <section class="section-block">
        <div class="container">
            <h1>إتمام الشراء كضيف</h1>
            <p class="commerce-muted">لا يلزم إنشاء حساب. تُحسب الأسعار والمجاميع من الخادم فقط.</p>

            <div v-if="cart.has_price_changes" class="commerce-alert" role="alert">
                <strong>تغيّر سعر بعض المنتجات منذ إضافتها للسلة.</strong>
                راجع الأسعار الحالية أدناه؛ لن يُؤكَّد الطلب بسعر مختلف دون موافقتك الصريحة.
                <label class="commerce-check">
                    <input v-model="form.price_change_acknowledged" type="checkbox">
                    أوافق على الأسعار المحدثة المعروضة
                </label>
                <span v-if="(form.errors as Record<string,string>).price_change" class="commerce-error">{{ (form.errors as Record<string,string>).price_change }}</span>
            </div>

            <div class="commerce-grid">
                <form class="commerce-form" @submit.prevent="submit">
                    <h2>بيانات الضيف</h2>
                    <label>الاسم الكامل *
                        <input v-model="form.guest_name" required autocomplete="name">
                        <span v-if="form.errors.guest_name" class="commerce-error">{{ form.errors.guest_name }}</span>
                    </label>
                    <label>رقم الجوال السعودي *
                        <input v-model="form.guest_phone" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" autocomplete="tel">
                        <span v-if="form.errors.guest_phone" class="commerce-error">{{ form.errors.guest_phone }}</span>
                    </label>
                    <label>البريد الإلكتروني (اختياري)
                        <input v-model="form.guest_email" type="email" dir="ltr" autocomplete="email">
                        <span v-if="form.errors.guest_email" class="commerce-error">{{ form.errors.guest_email }}</span>
                    </label>

                    <h2>الاستلام / التوصيل</h2>
                    <label v-if="fulfillment.pickupEnabled" class="commerce-check">
                        <input v-model="form.fulfillment_method" type="radio" value="pickup"> استلام من المتجر
                    </label>
                    <label v-if="fulfillment.deliveryEnabled" class="commerce-check">
                        <input v-model="form.fulfillment_method" type="radio" value="delivery"> توصيل
                    </label>
                    <p v-if="!fulfillment.pickupEnabled && !fulfillment.deliveryEnabled" class="commerce-error">
                        لم تُهيأ طرق الاستلام/التوصيل بعد من إدارة المتجر.
                    </p>
                    <span v-if="form.errors.fulfillment_method" class="commerce-error">{{ form.errors.fulfillment_method }}</span>
                    <template v-if="form.fulfillment_method === 'delivery'">
                        <label v-if="fulfillment.zones.length">منطقة التوصيل *
                            <select v-model="form.shipping_zone" required>
                                <option value="" disabled>اختر المنطقة</option>
                                <option v-for="zone in fulfillment.zones" :key="zone.name" :value="zone.name">
                                    {{ zone.name }} — {{ formatMoney(zone.fee) }} ر.س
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
                        <p v-if="fulfillment.deliveryTimeText" class="commerce-muted">
                            مدة التوصيل المعلنة: {{ fulfillment.deliveryTimeText }}
                        </p>
                    </template>
                    <label>ملاحظات (اختياري)
                        <textarea v-model="form.guest_notes" rows="2" />
                    </label>

                    <h2>طريقة الدفع</h2>
                    <p v-if="!paymentMethods.length" class="commerce-error">
                        لا توجد طريقة دفع مفعلة حاليًا من إدارة المتجر.
                    </p>
                    <label v-for="method in paymentMethods" :key="method.key" class="commerce-check">
                        <input v-model="form.payment_method" type="radio" :value="method.key">
                        {{ method.label }}
                        <span v-if="method.instructions" class="commerce-muted">{{ method.instructions }}</span>
                    </label>
                    <span v-if="form.errors.payment_method" class="commerce-error">{{ form.errors.payment_method }}</span>

                    <label class="commerce-check">
                        <input v-model="form.policy_accepted" type="checkbox" required>
                        {{ policyText || 'أوافق على سياسات المتجر المنشورة.' }}
                    </label>
                    <span v-if="form.errors.policy_accepted" class="commerce-error">{{ form.errors.policy_accepted }}</span>
                    <p class="commerce-muted">
                        تُستخدم بياناتك لتنفيذ الطلب والتواصل بشأنه فقط وفق سياسة الخصوصية المنشورة.
                    </p>

                    <button
                        type="submit" class="button button-primary"
                        :disabled="form.processing || !paymentMethods.length || cart.has_issues"
                    >
                        تأكيد الطلب
                    </button>
                    <span v-if="(form.errors as Record<string,string>).cart" class="commerce-error">{{ (form.errors as Record<string,string>).cart }}</span>
                    <span v-if="(form.errors as Record<string,string>).stock" class="commerce-error">{{ (form.errors as Record<string,string>).stock }}</span>
                </form>

                <aside class="commerce-summary">
                    <h2>مراجعة الطلب</h2>
                    <ul class="commerce-lines">
                        <li v-for="line in cart.lines" :key="line.product_id">
                            <span>{{ line.name }} × {{ line.quantity }} {{ line.unit_label }}</span>
                            <strong class="numeric">{{ formatMoney(line.line_total) }} ر.س</strong>
                            <small v-if="line.price_changed" class="commerce-error">
                                كان {{ formatMoney(line.price_at_add ?? 0) }} وأصبح {{ formatMoney(line.unit_price ?? 0) }} ر.س
                            </small>
                            <small v-if="line.issue" class="commerce-error">{{ line.issue }}</small>
                        </li>
                    </ul>
                    <dl class="commerce-totals">
                        <div><dt>المجموع الفرعي</dt><dd class="numeric">{{ formatMoney(quote.subtotal) }} ر.س</dd></div>
                        <div>
                            <dt>رسوم التوصيل</dt>
                            <dd class="numeric">{{ formatMoney(shippingFee) }} ر.س</dd>
                        </div>
                        <div v-if="quote.tax_enabled">
                            <dt>الضريبة ({{ quote.tax_rate_percent }}%){{ quote.prices_include_tax ? ' — مشمولة في الأسعار' : '' }}</dt>
                            <dd class="numeric">{{ formatMoney(quote.tax_amount) }} ر.س</dd>
                        </div>
                        <div v-else>
                            <dt>الضريبة</dt>
                            <dd class="commerce-muted">غير مهيأة/غير مفعلة حاليًا</dd>
                        </div>
                        <div class="commerce-grand">
                            <dt>الإجمالي قبل التأكيد</dt>
                            <dd class="numeric">{{ formatMoney(estimatedTotal) }} ر.س</dd>
                        </div>
                    </dl>
                    <Link href="/cart">العودة إلى السلة</Link>
                </aside>
            </div>
        </div>
    </section>
</template>
