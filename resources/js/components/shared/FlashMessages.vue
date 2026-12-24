<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const flash = computed(() => page.props.flash as { success?: string; error?: string });
</script>

<template>
    <div class="space-y-2 px-4 pt-4 empty:hidden">
        <div v-if="flash.success" class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
            {{ flash.success }}
        </div>
        <div v-if="flash.error" class="rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-300">
            {{ flash.error }}
        </div>
    </div>
</template>
