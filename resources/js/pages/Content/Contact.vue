<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import StoreLayout from '../../layouts/StoreLayout.vue';
import InquiryForm from '../../components/InquiryForm.vue';
import StoreIcon from '../../components/StoreIcon.vue';
import type { SharedPageProps } from '../../types/store';

defineOptions({ layout: StoreLayout });

const page = usePage<SharedPageProps>();
const contact = computed(() => page.props.store?.contact);
const hasOfficialContact = computed(() => Boolean(contact.value?.phone || contact.value?.email || contact.value?.address));
const inquiryEnabled = computed(() => page.props.store?.inquiryEnabled !== false);
</script>

<template>
    <Head title="تواصل معنا">
        <meta name="description" content="تواصل مع مؤسسة الشمري للبلاستيك للاستفسار عن المنتجات وعروض الأسعار." />
    </Head>

    <section class="page-intro">
        <div class="container">
            <div class="breadcrumbs">
                <Link href="/">الرئيسية</Link>
                <span>/</span>
                <span>تواصل معنا</span>
            </div>
            <span class="section-kicker">نحن هنا للمساعدة</span>
            <h1>تواصل مع المؤسسة</h1>
            <p>أرسل استفسارك وسيتولى فريق المؤسسة مراجعته والرد عليك بوضوح.</p>
        </div>
    </section>

    <section class="section-block">
        <div class="container contact-layout">
            <div class="contact-copy">
                <span class="section-kicker">استفسار أو عرض سعر</span>
                <h2>هل تبحث عن منتج أو كمية محددة؟</h2>
                <p>اكتب بيانات التواصل والكمية أو المواصفات المطلوبة، وسيصل استفسارك إلى فريق المؤسسة مباشرة.</p>

                <div class="contact-guide-card">
                    <h3>لتسريع الرد على استفسارك:</h3>
                    <ul>
                        <li><StoreIcon name="check" :size="15" /><span>اذكر اسم المنتج أو رمز المنتج إن كان متوفرًا.</span></li>
                        <li><StoreIcon name="check" :size="15" /><span>حدّد الكمية التقريبية أو وحدة التعبئة المطلوبة.</span></li>
                        <li><StoreIcon name="check" :size="15" /><span>تحقق من صحة رقم الجوال للتواصل معك.</span></li>
                    </ul>
                </div>

                <div v-if="hasOfficialContact" class="contact-channels">
                    <div v-if="contact?.phone" class="contact-channel-item">
                        <StoreIcon name="phone" :size="17" />
                        <bdi dir="ltr">{{ contact.phone }}</bdi>
                    </div>
                    <div v-if="contact?.email" class="contact-channel-item">
                        <StoreIcon name="mail" :size="17" />
                        <bdi dir="ltr">{{ contact.email }}</bdi>
                    </div>
                    <div v-if="contact?.address" class="contact-channel-item">
                        <StoreIcon name="map-pin" :size="17" />
                        <span>{{ contact.address }}</span>
                    </div>
                </div>

                <div v-else class="contact-note">
                    <StoreIcon name="info" :size="16" />
                    <span>أرسل استفسارك من النموذج وسيتواصل معك فريق المؤسسة على رقم الجوال الذي تكتبه.</span>
                </div>
            </div>

            <div v-if="inquiryEnabled" class="contact-form-card">
                <InquiryForm :message-rows="4" />
            </div>
            <div v-else class="contact-form-card">
                <p>تصفح الكتالوج حاليًا، وسيتوفر إرسال الاستفسارات قريبًا.</p>
            </div>
        </div>
    </section>
</template>

<style scoped>
.contact-copy p{color:#43534A}
.contact-channel-item{min-height:44px}
</style>
