<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';
import { Link } from '@inertiajs/vue3';

defineProps<{ meta: { from: number | null; to: number | null; total: number; links: { url: string | null; label: string; active: boolean }[] } }>();
const { t, n } = useI18n();
const clean = (label: string) => label.replace('&laquo; ', '').replace(' &raquo;', '').replace('Previous', t('ui.previous')).replace('Next', t('ui.next'));
</script>

<template>
    <div v-if="meta.total" class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm">
        <span class="text-muted-foreground">{{ t('ui.showing', { from: n(meta.from), to: n(meta.to), total: n(meta.total) }) }}</span>
        <div class="flex flex-wrap gap-1">
            <template v-for="(link, i) in meta.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :class="['rounded-md border px-2.5 py-1', link.active ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent']"
                    >{{ clean(link.label) }}</Link
                >
                <span v-else class="rounded-md border px-2.5 py-1 text-muted-foreground opacity-50">{{ clean(link.label) }}</span>
            </template>
        </div>
    </div>
</template>
