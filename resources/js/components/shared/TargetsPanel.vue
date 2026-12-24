<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';

// Progress against project targets. The time marker shows how much of the project has passed.
defineProps<{
    items: { indicator: string; label: string; type: string; unit: string | null; target: number; actual: number | null; progress: number | null; status: string }[];
    elapsed: number;
    compact?: boolean;
}>();
const { t, n, money } = useI18n();
const tone: Record<string, string> = {
    achieved: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
    met: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
    on_track: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
    behind: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
    below: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
    no_data: 'bg-muted text-muted-foreground',
};
const bar: Record<string, string> = { achieved: 'bg-emerald-500', met: 'bg-emerald-500', on_track: 'bg-sky-500', behind: 'bg-amber-500', below: 'bg-red-500', no_data: 'bg-muted' };
const fmt = (v: number | null, i: { type: string; unit: string | null }) =>
    v === null ? '—' : i.type === 'percent' ? `${n(v)}%` : i.unit ? money(v, i.unit) : n(v);
</script>

<template>
    <ul class="space-y-3 text-sm">
        <li v-for="i in items" :key="i.indicator">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                <span class="font-medium">{{ i.label }}</span>
                <span class="tabular-nums text-muted-foreground">
                    <span dir="ltr">{{ fmt(i.actual, i) }} / {{ fmt(i.target, i) }}</span>
                    <span :class="['ms-2 rounded px-1.5 py-0.5 text-xs', tone[i.status]]">{{ t(`target.status.${i.status}`) }}</span>
                </span>
            </div>
            <div class="relative mt-1 h-2 rounded bg-muted">
                <div :class="['h-2 rounded', bar[i.status]]" :style="{ width: `${Math.min(100, i.progress ?? 0)}%` }" />
                <span v-if="i.type === 'count' && !compact" class="absolute -top-1 h-4 w-0.5 bg-foreground/50" :style="{ insetInlineStart: `${elapsed}%` }" />
            </div>
        </li>
    </ul>
    <p v-if="!compact && items.some((i) => i.type === 'count')" class="mt-3 text-xs text-muted-foreground">{{ t('target.time_marker', { elapsed: n(elapsed) }) }}</p>
</template>
