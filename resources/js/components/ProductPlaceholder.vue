<script setup lang="ts">
withDefaults(defineProps<{ large?: boolean }>(), {
    large: false,
});
</script>

<template>
    <div :class="['product-placeholder', { 'product-placeholder--large': large }]" aria-hidden="true">
        <svg viewBox="0 0 240 180" fill="none">
            <ellipse cx="120" cy="148" rx="74" ry="9" fill="#DCE5DF" />
            <g transform="translate(52 34)">
                <path d="M12 22h64l-8 94q-24 12-48 0Z" fill="#FFFFFF" stroke="#C4D2C9" stroke-width="2.4" />
                <ellipse cx="44" cy="22" rx="32" ry="9" fill="#F6FAF7" stroke="#C4D2C9" stroke-width="2.4" />
                <path d="M15 64q29 10 58 0" stroke="#008B49" stroke-width="8" stroke-linecap="round" opacity=".88" />
            </g>
            <g transform="translate(116 74)">
                <path d="M6 22 44 6l40 18-38 19Z" fill="#E8CFA9" stroke="#B58D5E" stroke-width="2" />
                <path d="m6 22 40 19v42L6 64Z" fill="#CCA473" stroke="#B58D5E" stroke-width="2" />
                <path d="m46 41 38-17v42l-38 17Z" fill="#AE8250" stroke="#B58D5E" stroke-width="2" />
            </g>
        </svg>
        <span class="product-placeholder__caption">صورة المنتج غير مضافة بعد</span>
    </div>
</template>
