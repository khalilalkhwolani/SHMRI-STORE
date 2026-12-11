<script setup lang="ts">
import { Head, useForm, Link } from '@inertiajs/vue3';
import StoreLayout from '../../layouts/StoreLayout.vue';
import ProductCard from '../../components/ProductCard.vue';
import type { Product } from '../../types/store';

defineOptions({ layout: StoreLayout });
const props = defineProps<{ product: Product; relatedProducts: Product[] }>();
const form = useForm({ product_id: props.product.id, name: '', phone: '', email: '', quantity: '', message: '', website: '' });
function submitInquiry() { form.post('/inquiries', { preserveScroll: true, onSuccess: () => form.reset('name', 'phone', 'email', 'quantity', 'message') }); }
</script>

<template>
    <Head :title="product.name" />
    <section class="section-block"><div class="container">
        <div class="breadcrumbs"><Link href="/">الرئيسية</Link><span>/</span><Link href="/products">المنتجات</Link><span>/</span><span>{{ product.name }}</span></div>
        <div class="product-detail">
            <div class="product-detail__visual"><img v-if="product.image_url" :src="product.image_url" :alt="product.name"><div v-else class="product-placeholder product-placeholder--large"><svg viewBox="0 0 64 64" fill="none"><path d="M14 22h36l-3 30H17l-3-30Z" stroke="currentColor" stroke-width="2"/><path d="M10 22h44M23 22v-5a9 9 0 0 1 18 0v5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div></div>
            <div class="product-detail__content"><span class="section-kicker">{{ product.category?.name || 'منتجات الشمري' }}</span><h1>{{ product.name }}</h1><p class="product-sku">رمز المنتج: {{ product.sku }}</p><p class="product-description">{{ product.description || product.short_description || 'تواصل معنا للحصول على تفاصيل ومواصفات المنتج.' }}</p>
                <div class="detail-meta"><div><small>وحدة العرض</small><b>{{ product.unit_label }}</b></div><div><small>التوفر</small><b>{{ product.stock_quantity > 0 ? 'متوفر حسب الرصيد المسجل' : 'يرجى الاستفسار عن التوفر' }}</b></div></div>
                <div class="detail-price"><strong v-if="product.price_type === 'fixed' && product.price !== null">{{ Number(product.price).toFixed(2) }} ر.س</strong><strong v-else>السعر عند الاستفسار</strong><span>السعر النهائي والتوفر يؤكدان من المؤسسة.</span></div>
                <a href="#inquiry" class="button button-primary">اطلب تفاصيل أو عرض سعر <span aria-hidden="true">←</span></a>
                <div v-if="product.specifications && Object.keys(product.specifications).length" class="specifications"><h2>المواصفات</h2><dl><div v-for="(value, key) in product.specifications" :key="key"><dt>{{ key }}</dt><dd>{{ value }}</dd></div></dl></div>
            </div>
        </div>
        <section id="inquiry" class="inquiry-panel"><div><span class="section-kicker">استفسار عن المنتج</span><h2>هل تحتاج إلى تفاصيل أكثر؟</h2><p>أرسل بيانات التواصل والكمية المطلوبة إن كانت معروفة.</p></div>
            <form class="inquiry-form" @submit.prevent="submitInquiry">
                <label>الاسم الكامل<input v-model="form.name" required maxlength="120" autocomplete="name"><small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small></label>
                <label>رقم التواصل<input v-model="form.phone" required maxlength="30" autocomplete="tel"><small v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</small></label>
                <label>البريد الإلكتروني (اختياري)<input v-model="form.email" type="email" maxlength="190" autocomplete="email"><small v-if="form.errors.email" class="field-error">{{ form.errors.email }}</small></label>
                <label>الكمية المطلوبة<input v-model="form.quantity" type="number" min="1" max="1000000"><small v-if="form.errors.quantity" class="field-error">{{ form.errors.quantity }}</small></label>
                <label class="full-field">تفاصيل إضافية<textarea v-model="form.message" rows="3" maxlength="3000"></textarea></label>
                <input v-model="form.website" class="honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
                <button class="button button-primary" type="submit" :disabled="form.processing">{{ form.processing ? 'جارٍ الإرسال...' : 'إرسال الاستفسار' }}</button>
            </form>
        </section>
        <section v-if="relatedProducts.length" class="section-block related-products"><div class="section-heading"><div><span class="section-kicker">قد يهمك أيضًا</span><h2>منتجات ذات صلة</h2></div></div><div class="product-grid"><ProductCard v-for="item in relatedProducts" :key="item.id" :product="item" /></div></section>
    </div></section>
</template>
