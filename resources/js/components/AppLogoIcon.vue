<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    >
        <rect
            x="3"
            y="3"
            width="34"
            height="34"
            rx="9"
            fill="none"
            stroke="currentColor"
            stroke-width="2.5"
        />
        <path
            d="M10 15h19m-5-5 5 5-5 5M30 25H11m5-5-5 5 5 5"
            fill="none"
            stroke="currentColor"
            stroke-width="2.8"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
