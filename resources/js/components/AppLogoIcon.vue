<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<!-- Global Relief Initiative (fictional) mark: a shelter roof over a heart held by open hands. -->
<template>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" :class="className" v-bind="$attrs" role="img" aria-label="GRI">
        <path d="M6 17.5 20 6l14 11.5" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" />
        <path
            fill="currentColor"
            stroke="none"
            d="M20 30.5c-7.6-5.1-9.2-9-7.3-11.7 1.9-2.5 5.3-2.2 7.3.5 2-2.7 5.4-3 7.3-.5 1.9 2.7.3 6.6-7.3 11.7Z"
        />
        <path d="M6.5 25.5c3.4 6.6 8.6 9.3 13.5 9.3s10.1-2.7 13.5-9.3" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
    </svg>
</template>
