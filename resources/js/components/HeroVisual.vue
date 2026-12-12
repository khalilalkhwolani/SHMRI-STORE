<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import StoreIcon from './StoreIcon.vue';
import type { Product } from '../types/store';

const props = withDefaults(defineProps<{ products?: Product[] }>(), {
    products: () => [],
});

const photos = computed(() => props.products.filter((p) => p.image_url).slice(0, 4));
</script>

<template>
    <div v-if="photos.length" class="hero-collage" aria-label="صور من منتجات المؤسسة">
        <Link
            v-for="(product, index) in photos"
            :key="product.id"
            :href="`/products/${product.slug}`"
            :class="['hero-collage__item', `hero-collage__item--${index + 1}`]"
            :aria-label="product.name"
        >
            <img :src="product.image_url!" :alt="product.name" :loading="index === 0 ? 'eager' : 'lazy'">
            <span class="hero-collage__label">{{ product.category?.name || product.name }}</span>
        </Link>
        <div class="hero-collage__badge">
            <StoreIcon name="package" :size="17" />
            <span>أكواب · علب · أكياس · ورقيات</span>
        </div>
    </div>

    <div v-else class="hero-brand-panel" role="img" aria-label="مؤسسة سعود الشمري للبلاستيك">
        <img src="/brand/al-shamri-logo-v2.svg" alt="" width="280" height="142">
        <p>منتجات البلاستيك والورقيات ومواد التعبئة والتغليف</p>
    </div>
</template>
