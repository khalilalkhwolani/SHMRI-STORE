<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import StoreIcon from './StoreIcon.vue';

const props = withDefaults(defineProps<{
    productId?: number;
    submitLabel?: string;
    messageRows?: number;
}>(), {
    productId: undefined,
    submitLabel: 'إرسال الاستفسار',
    messageRows: 4,
});

const sent = ref(false);
const form = useForm({
    product_id: props.productId ?? '',
    name: '',
    phone: '',
    email: '',
    quantity: '',
    message: '',
    website: '',
});

function submit() {
    sent.value = false;
    form.post('/inquiries', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('name', 'phone', 'email', 'quantity', 'message');
            sent.value = true;
        },
    });
}
</script>

<template>
    <form class="inquiry-form" @submit.prevent="submit">
        <div v-if="sent" class="inquiry-form__success full-field" role="status">
            <StoreIcon name="check-circle" :size="18" />
            <span>تم استلام استفسارك بنجاح، وستراجعه إدارة المؤسسة قريبًا.</span>
        </div>

        <label class="form-field">
            <span>الاسم الكامل <em aria-hidden="true">*</em></span>
            <input v-model="form.name" required maxlength="120" autocomplete="name" placeholder="مثال: عبدالله السبيعي">
            <small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small>
        </label>

        <label class="form-field">
            <span>رقم التواصل <em aria-hidden="true">*</em></span>
            <input v-model="form.phone" required maxlength="30" autocomplete="tel" dir="ltr" placeholder="05XXXXXXXX">
            <small v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</small>
        </label>

        <label class="form-field">
            <span>البريد الإلكتروني <small class="field-optional">(اختياري)</small></span>
            <input v-model="form.email" type="email" maxlength="190" autocomplete="email" dir="ltr" placeholder="name@example.com">
            <small v-if="form.errors.email" class="field-error">{{ form.errors.email }}</small>
        </label>

        <label class="form-field">
            <span>الكمية المطلوبة <small class="field-optional">(اختياري)</small></span>
            <input v-model="form.quantity" type="number" min="1" max="1000000" placeholder="مثال: 10">
            <small v-if="form.errors.quantity" class="field-error">{{ form.errors.quantity }}</small>
        </label>

        <label class="form-field full-field">
            <span>تفاصيل إضافية <small class="field-optional">(اختياري)</small></span>
            <textarea
                v-model="form.message"
                :rows="messageRows"
                maxlength="3000"
                placeholder="اذكر المقاس أو اللون أو أي ملاحظات تساعد في تجهيز الرد..."
            ></textarea>
            <small v-if="form.errors.message" class="field-error">{{ form.errors.message }}</small>
        </label>

        <input v-model="form.website" class="honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">

        <div class="inquiry-form__actions full-field">
            <button class="button button-primary" type="submit" :disabled="form.processing">
                <span>{{ form.processing ? 'جارٍ الإرسال...' : submitLabel }}</span>
                <StoreIcon v-if="!form.processing" name="arrow-left" :size="16" />
            </button>
            <span class="inquiry-form__hint">الاستفسار لا ينشئ طلب شراء ولا يلتزم بالدفع.</span>
        </div>
    </form>
</template>
