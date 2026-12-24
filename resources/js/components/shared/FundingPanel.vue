<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';
import { Link } from '@inertiajs/vue3';

type Row = { grant_id: string; donor: string; reference: string; title: string; amount: number; currency: string; shekels: number; period: [string, string]; grant_status: string };
defineProps<{
    funding: { rows: Row[]; funded: number; budget: number; gap: number; share: number | null; outside_grant_period: boolean };
    linkGrants?: boolean;
}>();
const { t, d, money } = useI18n();
</script>

<template>
    <div class="text-sm">
        <div class="mb-3 grid gap-2 sm:grid-cols-3">
            <div class="rounded-lg bg-muted/50 p-2"><div class="text-xs text-muted-foreground">{{ t('project.budget') }}</div><div class="font-medium tabular-nums">{{ money(funding.budget) }}</div></div>
            <div class="rounded-lg bg-muted/50 p-2"><div class="text-xs text-muted-foreground">{{ t('grant.funded') }}</div><div class="font-medium tabular-nums">{{ money(funding.funded) }}<span v-if="funding.share !== null" class="text-muted-foreground"> ({{ funding.share }}%)</span></div></div>
            <div class="rounded-lg p-2" :class="funding.gap > 0 ? 'bg-amber-50 dark:bg-amber-900/20' : 'bg-muted/50'">
                <div class="text-xs text-muted-foreground">{{ funding.gap >= 0 ? t('grant.gap') : t('grant.over_funded') }}</div>
                <div class="font-medium tabular-nums">{{ money(Math.abs(funding.gap)) }}</div>
            </div>
        </div>
        <div v-if="funding.share !== null" class="mb-3 h-2 overflow-hidden rounded bg-muted"><div class="h-full bg-emerald-500" :style="{ width: `${Math.min(funding.share, 100)}%` }" /></div>
        <p v-if="funding.outside_grant_period" class="mb-3 rounded-md bg-amber-50 p-2 text-amber-900 dark:bg-amber-900/20 dark:text-amber-200">{{ t('grant.outside_period_warning') }}</p>
        <table v-if="funding.rows.length" class="w-full">
            <thead class="text-xs text-muted-foreground"><tr><th class="py-1 text-start font-normal">{{ t('grant.donor') }}</th><th class="text-start font-normal">{{ t('grant.reference') }}</th><th class="text-start font-normal">{{ t('grant.period') }}</th><th class="text-end font-normal">{{ t('grant.amount') }}</th></tr></thead>
            <tbody>
                <tr v-for="r in funding.rows" :key="r.grant_id" class="border-t">
                    <td class="py-1.5">{{ r.donor }}</td>
                    <td class="font-mono text-xs"><Link v-if="linkGrants" :href="`/grants/${r.grant_id}`" class="hover:underline">{{ r.reference }}</Link><span v-else>{{ r.reference }}</span></td>
                    <td class="whitespace-nowrap text-xs">{{ d(r.period[0]) }} – {{ d(r.period[1]) }}</td>
                    <td class="text-end tabular-nums">{{ money(r.amount, r.currency) }}<div v-if="r.currency !== 'ILS'" class="text-xs text-muted-foreground">≈ {{ money(r.shekels) }}</div></td>
                </tr>
            </tbody>
        </table>
        <p v-else class="text-muted-foreground">{{ t('grant.no_funding') }}</p>
    </div>
</template>
