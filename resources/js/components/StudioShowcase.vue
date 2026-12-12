<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        variant?: 'hero' | 'catalog' | 'about';
    }>(),
    {
        variant: 'hero',
    },
);

const bannerSrc = computed(() => {
    if (props.variant === 'catalog') {
        return '/brand/catalog-banner-studio.jpg';
    }

    if (props.variant === 'about') {
        return '/brand/about-banner-studio.jpg';
    }

    return '/brand/hero-banner-studio.jpg';
});
</script>

<template>
    <div :class="['studio-banner-media', `studio-banner-media--${variant}`]" aria-hidden="true">
        <img :src="bannerSrc" alt="" class="studio-banner-media__img" loading="eager">
    </div>
</template>
