<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import type { CartData } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });
defineProps<{ cart: CartData }>();

function setQuantity(productId: number, quantity: number) {
    router.patch(`/cart/${productId}`, { quantity }, { preserveScroll: true });
}
function remove(productId: number) {
    router.delete(`/cart/${productId}`, { preserveScroll: true });
}
function clear() {
    router.post('/cart/clear', {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="سلة التسوق" />
    <section class="section-block">
        <div class="container">
            <h1>سلة التسوق</h1>
            <div v-if="!cart.lines.length" class="commerce-empty">
                <p>سلتك فارغة.</p>
                <Link href="/products" class="button button-primary">تصفح المنتجات</Link>
            </div>
            <template v-else>
                <div v-if="cart.has_price_changes" class="commerce-alert" role="alert">
                    تغيّر سعر بعض المنتجات منذ إضافتها إلى السلة؛ الأسعار المعروضة الآن هي الأسعار الحالية من المتجر.
                </div>
                <div class="commerce-table-wrap">
                    <table class="commerce-table">
                        <thead>
                            <tr><th>المنتج</th><th>سعر الوحدة</th><th>الكمية</th><th>الإجمالي</th><th></th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in cart.lines" :key="line.product_id">
                                <td>
                                    <Link v-if="line.slug" :href="`/products/${line.slug}`">{{ line.name }}</Link>
                                    <span v-else>{{ line.name }}</span>
                                    <small class="commerce-muted">{{ line.sku }} · {{ line.unit_label }}</small>
                                    <p v-if="line.issue" class="commerce-error">{{ line.issue }}</p>
                                    <p v-if="line.price_changed" class="commerce-error">
                                        تغيّر السعر من {{ formatMoney(line.price_at_add ?? 0) }} إلى {{ formatMoney(line.unit_price ?? 0) }} ر.س
                                    </p>
                                </td>
                                <td class="numeric">{{ line.unit_price ? `${formatMoney(line.unit_price ?? 0)} ر.س` : '—' }}</td>
                                <td>
                                    <div class="qty-control">
                                        <button type="button" aria-label="إنقاص" @click="setQuantity(line.product_id, line.quantity - 1)">−</button>
                                        <input
                                            type="number" min="0" :value="line.quantity" aria-label="الكمية"
                                            @change="setQuantity(line.product_id, Number(($event.target as HTMLInputElement).value))"
                                        >
                                        <button type="button" aria-label="زيادة" @click="setQuantity(line.product_id, line.quantity + 1)">+</button>
                                    </div>
                                    <small class="commerce-muted">المتاح: {{ line.available_quantity }}</small>
                                </td>
                                <td class="numeric">{{ formatMoney(line.line_total) }} ر.س</td>
                                <td><button type="button" class="commerce-link-danger" @click="remove(line.product_id)">حذف</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="commerce-summary">
                    <p>المجموع الفرعي: <strong class="numeric">{{ formatMoney(cart.subtotal) }} ر.س</strong></p>
                    <p class="commerce-muted">تُحسب رسوم التوصيل والضريبة (إن كانت مهيأة ومفعلة) وتُعرض قبل تأكيد الطلب.</p>
                    <div class="commerce-actions">
                        <Link v-if="!cart.has_issues" href="/checkout" class="button button-primary">إتمام الشراء كضيف</Link>
                        <button type="button" class="button button-secondary" @click="clear">تفريغ السلة</button>
                        <Link href="/products" class="button button-secondary">متابعة التسوق</Link>
                    </div>
                </div>
            </template>
        </div>
    </section>
</template>
