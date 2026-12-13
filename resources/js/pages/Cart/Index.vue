<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import ProductPlaceholder from '../../components/ProductPlaceholder.vue';
import type { CartData } from '../../types/store';
import { formatMoney } from '../../utils/store';

defineOptions({ layout: StoreLayout });
defineProps<{ cart: CartData; salesEnabled?: boolean }>();

const busy = ref(false);

function run(request: (done: () => void) => void) {
    if (busy.value) return;
    busy.value = true;
    request(() => { busy.value = false; });
}

function setQuantity(productId: number, quantity: number, saleUnitId?: number | null) {
    run((done) => router.patch(`/cart/${productId}`, { quantity, sale_unit_id: saleUnitId ?? null }, { preserveScroll: true, onFinish: done }));
}

function changeUnit(line: { product_id: number; sale_unit_id?: number | null }, toUnitId: number) {
    if (toUnitId === line.sale_unit_id) return;
    run((done) => router.post('/cart/change-unit', {
        product_id: line.product_id,
        from_sale_unit_id: line.sale_unit_id ?? null,
        to_sale_unit_id: toUnitId,
    }, { preserveScroll: true, onFinish: done }));
}

function minimumValid(line: { min_order_quantity?: number | null; order_multiple?: number | null }) {
    const min = line.min_order_quantity ?? 1;
    const multiple = line.order_multiple ?? null;
    return multiple ? Math.ceil(min / multiple) * multiple : min;
}

function stepQuantity(
    line: { product_id: number; sale_unit_id?: number | null; quantity: number; min_order_quantity?: number | null; order_multiple?: number | null },
    direction: number,
) {
    const step = line.order_multiple ?? 1;
    const next = line.quantity + direction * step;
    // Stepping below the minimum valid quantity is not a removal; the
    // customer removes the line explicitly with the delete button.
    if (next < minimumValid(line)) return;
    setQuantity(line.product_id, next, line.sale_unit_id);
}

function commitQuantity(
    line: { product_id: number; sale_unit_id?: number | null; quantity: number; min_order_quantity?: number | null; order_multiple?: number | null },
    raw: string,
    input: HTMLInputElement,
) {
    const parsed = Number(raw);
    if (!Number.isFinite(parsed) || parsed < 1) {
        input.value = String(line.quantity);
        return;
    }
    const multiple = line.order_multiple ?? 1;
    const snapped = Math.max(minimumValid(line), Math.ceil(parsed / multiple) * multiple);
    if (snapped === line.quantity) {
        input.value = String(snapped);
        return;
    }
    setQuantity(line.product_id, snapped, line.sale_unit_id);
}

function remove(productId: number, saleUnitId?: number | null) {
    run((done) => router.delete(`/cart/${productId}`, {
        data: { sale_unit_id: saleUnitId ?? null },
        preserveScroll: true, onFinish: done,
    }));
}

function clear() {
    run((done) => router.post('/cart/clear', {}, { preserveScroll: true, onFinish: done }));
}
</script>

<template>
    <Head title="سلة التسوق" />

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <Link href="/products">المنتجات</Link>
                <span>/</span>
                <span>سلة التسوق</span>
            </div>
            <span class="section-kicker">مراجعة المشتريات</span>
            <h1>سلة التسوق</h1>
        </div>
    </section>

    <section class="section-block">
        <div class="container">
            <div v-if="salesEnabled === false" class="commerce-alert" role="alert" style="margin-bottom: 20px;">
                <StoreIcon name="alert-circle" :size="18" />
                <span>
                    <strong>الشراء المباشر غير مفعّل حاليًا.</strong>
                    تصفح المنتجات وأرسل استفسارك، أو تتبع طلبًا قائمًا من
                    <Link href="/orders/track">صفحة تتبع الطلب</Link>.
                </span>
            </div>

            <div v-if="!cart.lines.length" class="empty-catalog">
                <div class="empty-icon"><StoreIcon name="cart" :size="26" /></div>
                <h2>سلة التسوق فارغة</h2>
                <p>أضف منتجاتك من الكتالوج لتبدأ طلبك.</p>
                <Link href="/products" class="button button-primary">
                    <span>تصفح المنتجات</span>
                    <StoreIcon name="arrow-left" :size="16" />
                </Link>
            </div>

            <template v-else>
                <div v-if="cart.has_price_changes" class="commerce-alert" role="alert">
                    <StoreIcon name="alert-circle" :size="18" />
                    <span>تغيّر سعر بعض المنتجات؛ المعروض الآن هو السعر الحالي.</span>
                </div>

                <div class="commerce-grid">
                    <div class="commerce-card">
                        <div class="commerce-table-wrap">
                            <table class="commerce-table">
                                <thead>
                                    <tr>
                                        <th>المنتج</th>
                                        <th>سعر الوحدة</th>
                                        <th>الكمية</th>
                                        <th>الإجمالي</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="line in cart.lines" :key="line.key">
                                        <td>
                                            <div class="commerce-line-product">
                                                <div class="commerce-line-thumb">
                                                    <img v-if="line.image_url" :src="line.image_url" :alt="line.name" loading="lazy">
                                                    <ProductPlaceholder v-else />
                                                </div>
                                                <div>
                                                    <Link v-if="line.slug" :href="`/products/${line.slug}`" class="commerce-line-title">
                                                        {{ line.name }}
                                                    </Link>
                                                    <strong v-else class="commerce-line-title">{{ line.name }}</strong>
                                                    <small class="commerce-muted">
                                                        <template v-if="line.sku && !/^(DRAFT-|DEMO-|PRES-)/.test(line.sku)">رمز المنتج: <bdi dir="ltr">{{ line.sku }}</bdi> · </template>{{ line.unit_label }}<template v-if="line.contains_label"> ({{ line.contains_label }})</template>
                                                    </small>
                                                    <label v-if="line.sale_units && line.sale_units.length > 1" class="cart-line__unit">
                                                        <span>وحدة البيع</span>
                                                        <select
                                                            class="cart-line__unit-select"
                                                            :value="line.sale_unit_id ?? ''"
                                                            :disabled="busy"
                                                            @change="changeUnit(line, Number(($event.target as HTMLSelectElement).value))"
                                                        >
                                                            <option v-for="unit in line.sale_units" :key="unit.id" :value="unit.id">
                                                                {{ unit.name }}<template v-if="unit.contains_label"> ({{ unit.contains_label }})</template> — {{ formatMoney(unit.price ?? 0) }} ر.س
                                                            </option>
                                                        </select>
                                                    </label>
                                                    <p v-if="line.issue" class="commerce-error">{{ line.issue }}</p>
                                                    <p v-if="line.price_changed" class="commerce-error">
                                                        تغيّر السعر من {{ formatMoney(line.price_at_add ?? 0) }} إلى {{ formatMoney(line.unit_price ?? 0) }} ر.س
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="numeric" data-label="سعر الوحدة">{{ line.unit_price ? `${formatMoney(line.unit_price ?? 0)} ر.س` : '—' }}</td>
                                        <td data-label="الكمية">
                                            <div class="qty-control">
                                                <button type="button" aria-label="إنقاص" :disabled="busy || line.quantity <= minimumValid(line)" @click="stepQuantity(line, -1)">
                                                    <StoreIcon name="minus" :size="14" />
                                                </button>
                                                <input
                                                    type="number"
                                                    min="1" inputmode="numeric"
                                                    :step="line.order_multiple ?? 1"
                                                    :value="line.quantity"
                                                    aria-label="الكمية"
                                                    @change="commitQuantity(line, ($event.target as HTMLInputElement).value, $event.target as HTMLInputElement)"
                                                >
                                                <button type="button" aria-label="زيادة" :disabled="busy" @click="stepQuantity(line, 1)">
                                                    <StoreIcon name="plus" :size="14" />
                                                </button>
                                            </div>
                                            <small class="commerce-muted">المتاح: {{ line.available_quantity }}<template v-if="line.min_order_quantity"> · الحد الأدنى: {{ line.min_order_quantity }}</template><template v-if="line.order_multiple"> · بمضاعفات {{ line.order_multiple }}</template></small>
                                        </td>
                                        <td class="numeric" data-label="الإجمالي"><strong>{{ formatMoney(line.line_total) }} ر.س</strong></td>
                                        <td class="cart-line-remove">
                                            <button type="button" class="commerce-link-danger" aria-label="حذف" :disabled="busy" @click="remove(line.product_id, line.sale_unit_id)">
                                                <StoreIcon name="trash" :size="16" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <aside class="commerce-summary">
                        <h2>ملخص السلة</h2>
                        <dl class="commerce-totals">
                            <div>
                                <dt>المجموع الفرعي</dt>
                                <dd class="numeric">{{ formatMoney(cart.subtotal) }} ر.س</dd>
                            </div>
                        </dl>
                        <p class="cart-free-delivery">
                            <StoreIcon name="truck" :size="16" />
                            <span>التوصيل <strong>مجاني</strong> للطلبات فوق <bdi class="numeric">500</bdi> ر.س في المناطق المشمولة.
                            <Link href="/delivery-areas">مناطق التوصيل</Link></span>
                        </p>
                        <p class="commerce-muted">رسوم التوصيل والضريبة (إن وُجدت) تظهر قبل تأكيد الطلب.</p>
                        <div class="commerce-summary__actions">
                            <Link v-if="!cart.has_issues && salesEnabled !== false" href="/checkout" class="button button-primary">
                                <span>إتمام الشراء كضيف</span>
                                <StoreIcon name="arrow-left" :size="16" />
                            </Link>
                            <Link href="/products" class="button button-secondary">متابعة التسوق</Link>
                            <button type="button" class="commerce-clear-btn" :disabled="busy" @click="clear">تفريغ السلة</button>
                        </div>
                    </aside>
                </div>
            </template>
        </div>
    </section>
</template>

<style scoped>
.cart-free-delivery{display:flex;gap:8px;align-items:flex-start;background:var(--brand-soft);color:var(--brand-deep);border:1px solid #CBE3D4;border-radius:10px;padding:10px 12px;font-size:13px;line-height:1.7;margin:12px 0 8px}
.cart-free-delivery a{color:var(--brand-dark);font-weight:700;text-decoration:underline;text-underline-offset:3px}
.qty-control{gap:6px}
.qty-control button{width:44px;height:44px;border-radius:10px;transition:background .15s ease,border-color .15s ease}
.qty-control button:not(:disabled):hover{background:var(--brand-soft);border-color:var(--brand-primary)}
.qty-control button:disabled{opacity:.45;cursor:not-allowed}
.qty-control input{width:3.8rem;height:44px;font-size:16px;border-radius:10px}
.commerce-link-danger{width:44px;height:44px}
.commerce-muted{color:#4E5D54}
.commerce-summary .commerce-grand,.commerce-totals dd{font-size:15px}
@media (max-width:767px){
  .commerce-card{padding:14px}
  .commerce-table thead{display:none}
  .commerce-table,.commerce-table tbody,.commerce-table tr,.commerce-table td{display:block;width:100%}
  .commerce-table tr{position:relative;border:1px solid var(--border);border-radius:14px;padding:12px 12px 6px;margin-bottom:12px;background:var(--surface-soft)}
  .commerce-table td{border-bottom:0;padding:6px 0}
  .commerce-table td[data-label]{display:flex;align-items:center;justify-content:space-between;gap:12px}
  .commerce-table td[data-label]::before{content:attr(data-label);color:#4E5D54;font-size:12px;font-weight:600}
  .commerce-line-product{min-width:0;padding-inline-end:44px}
  .cart-line-remove{position:absolute;top:6px;inset-inline-end:6px;width:auto}
  .commerce-summary{padding:16px}
  .commerce-summary__actions .button{min-height:48px}
}
@media (prefers-reduced-motion:reduce){.qty-control button{transition:none}}
</style>
