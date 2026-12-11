<script setup lang="ts">
import StoreIcon from './StoreIcon.vue';
</script>

<template>
    <div class="hero-visual" role="img" aria-label="تشكيلة منتجات البلاستيك والورقيات ومواد التغليف">
        <div class="hero-visual__ring hero-visual__ring--outer" aria-hidden="true"></div>
        <div class="hero-visual__ring hero-visual__ring--inner" aria-hidden="true"></div>

        <div class="float-card float-card--top">
            <span class="float-card__icon">
                <StoreIcon name="package" :size="17" />
            </span>
            <div>
                <strong>تشكيلة متكاملة</strong>
                <small>ورقيات وبلاستيك وتغليف</small>
            </div>
        </div>

        <div class="float-card float-card--bottom">
            <span class="float-card__icon">
                <StoreIcon name="file-text" :size="17" />
            </span>
            <div>
                <strong>مواصفات واضحة</strong>
                <small>المقاس والوحدة والتوفر</small>
            </div>
        </div>

        <svg viewBox="0 0 600 390" class="hero-visual__art" aria-hidden="true">
            <defs>
                <linearGradient id="shmriCupWhite" x1="0" y1="0" x2="1" y2="1">
                    <stop stop-color="#FFFFFF" />
                    <stop offset="1" stop-color="#DCE7E0" />
                </linearGradient>
                <linearGradient id="shmriCupGreen" x1="0" y1="0" x2="1" y2="1">
                    <stop stop-color="#14965C" />
                    <stop offset="1" stop-color="#006638" />
                </linearGradient>
                <linearGradient id="shmriKraft" x1="0" y1="0" x2="1" y2="1">
                    <stop stop-color="#E4C9A2" />
                    <stop offset="1" stop-color="#B99060" />
                </linearGradient>
                <filter id="shmriShadow" x="-30%" y="-30%" width="160%" height="170%">
                    <feGaussianBlur stdDeviation="9" />
                </filter>
            </defs>

            <ellipse cx="300" cy="332" rx="215" ry="22" fill="#B6CDC0" opacity=".48" filter="url(#shmriShadow)" />

            <!-- White & green banded paper cup -->
            <g transform="translate(104 92)">
                <ellipse cx="83" cy="28" rx="67" ry="18" fill="#D3DDD6" />
                <path d="M16 28 34 238q49 26 98 0l18-210Z" fill="url(#shmriCupWhite)" stroke="#CBD8D0" stroke-width="2" />
                <ellipse cx="83" cy="28" rx="67" ry="18" fill="#FFFFFF" stroke="#C9D5CE" stroke-width="3" />
                <path d="M34 105q49 18 98 0l-4 42q-47 16-91 0Z" fill="#008B49" opacity=".92" />
                <path d="M53 175h60" stroke="#B6C5BC" stroke-width="4" stroke-linecap="round" />
                <path d="M60 188h47" stroke="#D1DBD5" stroke-width="3" stroke-linecap="round" />
            </g>

            <!-- Emerald paper cup -->
            <g transform="translate(278 68)">
                <ellipse cx="75" cy="28" rx="61" ry="17" fill="#004D2B" />
                <path d="M14 28 30 226q45 24 90 0l16-198Z" fill="url(#shmriCupGreen)" />
                <ellipse cx="75" cy="28" rx="61" ry="17" fill="#EAF3ED" stroke="#006638" stroke-width="3" />
                <path d="M45 92h60" stroke="#B8E1C8" stroke-width="3" opacity=".78" stroke-linecap="round" />
                <path d="M49 106h52" stroke="#B8E1C8" stroke-width="2" opacity=".56" stroke-linecap="round" />
            </g>

            <!-- Kraft pizza/packaging carton -->
            <g transform="translate(360 178)">
                <path d="M10 62 117 12l99 43-108 53Z" fill="#E9D1AF" />
                <path d="m10 62 108 46v104L10 166Z" fill="url(#shmriKraft)" />
                <path d="m118 108 98-53v111l-98 46Z" fill="#A77D4E" />
                <path d="m10 62 108 46 98-53" fill="none" stroke="#A77D4E" stroke-width="3" opacity=".55" />
                <path d="m75 91 43 18 42-23" fill="none" stroke="#8C6A45" stroke-width="2" opacity=".55" />
                <path d="M73 142h87" stroke="#F4E5D0" stroke-width="4" opacity=".55" stroke-linecap="round" />
            </g>

            <!-- Translucent sauce container -->
            <g transform="translate(210 245)">
                <path d="M0 16h88l-8 74q-36 17-72 0Z" fill="#F8FBF9" stroke="#C7D5CC" stroke-width="2" />
                <ellipse cx="44" cy="16" rx="44" ry="12" fill="#FFFFFF" stroke="#BFCFC5" stroke-width="2" />
                <ellipse cx="44" cy="15" rx="35" ry="7" fill="#DDE8E1" />
                <path d="M13 47h62" stroke="#D7E2DB" stroke-width="3" stroke-linecap="round" />
            </g>
        </svg>
    </div>
</template>
