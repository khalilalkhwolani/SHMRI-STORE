<script setup lang="ts">
withDefaults(defineProps<{ large?: boolean }>(), {
    large: false,
});
</script>

<template>
    <div :class="['product-placeholder', { 'product-placeholder--large': large }]" aria-hidden="true">
        <span class="product-placeholder__mark">SHMRI</span>
        <span class="product-placeholder__rule"></span>
        <span class="product-placeholder__caption">مؤسسة سعود الشمري للبلاستيك</span>
    </div>
</template>
