<script setup lang="ts">
import type { IconName } from '../utils/store';

withDefaults(defineProps<{ name: IconName; size?: number }>(), {
    size: 20,
});
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.75"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <template v-if="name === 'search'">
            <circle cx="10.8" cy="10.8" r="6.8" />
            <path d="m16 16 4.5 4.5" />
        </template>
        <template v-else-if="name === 'arrow-left'">
            <path d="M19 12H5" />
            <path d="m12 19-7-7 7-7" />
        </template>
        <template v-else-if="name === 'package'">
            <path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5z" />
            <path d="m4.5 7.5 7.5 4 7.5-4" />
            <path d="M12 12v9" />
        </template>
        <template v-else-if="name === 'layers'">
            <path d="m12 3 9 4.5-9 4.5-9-4.5Z" />
            <path d="m3 12 9 4.5 9-4.5" />
            <path d="m3 16.5 9 4.5 9-4.5" />
        </template>
        <template v-else-if="name === 'cup'">
            <path d="M6 5h12l-1.4 15H7.4Z" />
            <path d="M4.5 5h15" />
            <path d="M8 10h8" />
        </template>
        <template v-else-if="name === 'box'">
            <path d="m3 7 9-4 9 4v10l-9 4-9-4Z" />
            <path d="m3 7 9 4 9-4" />
            <path d="M12 11v10" />
            <path d="m7.5 4.75 9 4.5" />
        </template>
        <template v-else-if="name === 'paper'">
            <path d="M6 3h9l4 4v14H6z" />
            <path d="M15 3v5h4" />
            <path d="M9 12h7" />
            <path d="M9 16h5" />
        </template>
        <template v-else-if="name === 'plate'">
            <ellipse cx="12" cy="11" rx="9" ry="4.5" />
            <ellipse cx="12" cy="11" rx="5.2" ry="2.2" />
            <path d="M3 11v1.5c0 2.5 4 4.5 9 4.5s9-2 9-4.5V11" />
        </template>
        <template v-else-if="name === 'bag'">
            <path d="M7 8h10l1 13H6Z" />
            <path d="M9 8a3 3 0 0 1 6 0" />
            <path d="M9.5 12.5h5" />
        </template>
        <template v-else-if="name === 'check'">
            <path d="m5 12 4.5 4.5L19 7" />
        </template>
        <template v-else-if="name === 'check-circle'">
            <circle cx="12" cy="12" r="9" />
            <path d="m8.5 12.2 2.4 2.4 4.6-4.8" />
        </template>
        <template v-else-if="name === 'message'">
            <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8Z" />
        </template>
        <template v-else-if="name === 'sliders'">
            <path d="M4 6h16" />
            <path d="M4 12h16" />
            <path d="M4 18h16" />
            <circle cx="9" cy="6" r="2" fill="currentColor" stroke="none" />
            <circle cx="15" cy="12" r="2" fill="currentColor" stroke="none" />
            <circle cx="10" cy="18" r="2" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'x'">
            <path d="M18 6 6 18" />
            <path d="m6 6 12 12" />
        </template>
        <template v-else-if="name === 'menu'">
            <path d="M4 7h16" />
            <path d="M4 12h16" />
            <path d="M4 17h16" />
        </template>
        <template v-else-if="name === 'copy'">
            <rect x="9" y="9" width="11" height="11" rx="2" />
            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
        </template>
        <template v-else-if="name === 'zoom-in'">
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
            <path d="M11 8v6" />
            <path d="M8 11h6" />
        </template>
        <template v-else-if="name === 'info'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 16v-4" />
            <path d="M12 8h.01" />
        </template>
        <template v-else-if="name === 'tag'">
            <path d="M12 2H4a2 2 0 0 0-2 2v8l9.3 9.3a2 2 0 0 0 2.8 0l7.2-7.2a2 2 0 0 0 0-2.8Z" />
            <circle cx="7" cy="7" r="1.2" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'sparkles'">
            <path d="m12 3 1.7 4.6L18.3 9l-4.6 1.7L12 15.3l-1.7-4.6L5.7 9l4.6-1.4Z" />
            <path d="M19 15v4" />
            <path d="M17 17h4" />
        </template>
        <template v-else-if="name === 'file-text'">
            <path d="M6 2h8l5 5v15a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1Z" />
            <path d="M14 2v5h5" />
            <path d="M9 13h6" />
            <path d="M9 17h4" />
        </template>
        <template v-else-if="name === 'alert-circle'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8v5" />
            <path d="M12 16h.01" />
        </template>
        <template v-else-if="name === 'phone'">
            <path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.8a2 2 0 0 1-.4 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z" />
        </template>
        <template v-else-if="name === 'mail'">
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="m3 7 9 6 9-6" />
        </template>
        <template v-else-if="name === 'map-pin'">
            <path d="M12 21s-6-5.7-6-10.5a6 6 0 1 1 12 0C18 15.3 12 21 12 21Z" />
            <circle cx="12" cy="10.5" r="2.2" />
        </template>
        <template v-else-if="name === 'shield'">
            <path d="M12 3 4.5 6.5v5.5c0 4.8 3.2 8.9 7.5 10 4.3-1.1 7.5-5.2 7.5-10V6.5Z" />
            <path d="m9 12 2 2 4-4" />
        </template>
        <template v-else-if="name === 'cart'">
            <circle cx="9" cy="20" r="1.3" />
            <circle cx="18" cy="20" r="1.3" />
            <path d="M2.5 3.5h3l2.2 11.2a1.5 1.5 0 0 0 1.5 1.2h8.6a1.5 1.5 0 0 0 1.4-1.1L21 7.5H6.3" />
        </template>
        <template v-else-if="name === 'truck'">
            <path d="M14 17V6H2.5v11H14Z" />
            <path d="M14 9h4.2l3.3 3.5V17H14" />
            <circle cx="7" cy="18" r="2" />
            <circle cx="17.5" cy="18" r="2" />
        </template>
        <template v-else-if="name === 'eye'">
            <path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12Z" />
            <circle cx="12" cy="12" r="2.8" />
        </template>
        <template v-else-if="name === 'credit-card'">
            <rect x="2.5" y="5" width="19" height="14" rx="2" />
            <path d="M2.5 10h19" />
            <path d="M6.5 15h4" />
        </template>
        <template v-else-if="name === 'printer'">
            <path d="M7 9V3.5h10V9" />
            <path d="M6 17H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2" />
            <rect x="7" y="14" width="10" height="6.5" />
        </template>
        <template v-else-if="name === 'trash'">
            <path d="M3 6h18" />
            <path d="M8 6V4h8v2" />
            <path d="m6.5 6 1 14h9l1-14" />
        </template>
        <template v-else-if="name === 'plus'">
            <path d="M12 5v14" />
            <path d="M5 12h14" />
        </template>
        <template v-else-if="name === 'minus'">
            <path d="M5 12h14" />
        </template>
    </svg>
</template>
