<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import StatCard from '@/components/shared/StatCard.vue';
import { useI18n, usePermissions } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import { computed } from 'vue';

interface Summary {
    active_projects: number;
    households: number;
    individuals: number;
    eligible_households: number;
    households_assisted: number;
    food_parcels: number;
    hygiene_kits: number;
    cash: { currency: string; amount: number }[];
    delivery_rate: number | null;
    distributions_closed: number;
    displaced_households: number;
    households_in_tents: number;
}

const props = defineProps<{
    summary: Summary | null;
    monthly?: { months: string[]; series: { modality: string; label: string; data: number[] }[] };
    governorates?: { governorate: string; label: string; households: number; individuals: number; origin_households: number }[];
    projects?: { id: string; code: string; name: string; eligible: number; assisted: number; coverage: number }[];
    feedback?: {
        open: number;
        overdue: number;
        last_30_days: number;
        avg_resolution_days: number | null;
        on_time_rate: number | null;
        by_category: { category: string; label: string; total: number }[];
    } | null;
}>();

const { t, n, locale, money } = useI18n();
const { can } = usePermissions();
const palette = ['#2563eb', '#0d9488', '#d97706'];

const monthlyOptions = computed(() => ({
    chart: { type: 'bar', stacked: true, toolbar: { show: false }, fontFamily: 'inherit' },
    colors: palette,
    xaxis: {
        categories: (props.monthly?.months ?? []).map((m) =>
            new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-u-nu-latn' : 'en', { month: 'short', year: '2-digit' }).format(new Date(m + '-01')),
        ),
    },
    yaxis: { opposite: locale.value === 'ar' },
    legend: { position: 'top' },
    dataLabels: { enabled: false },
    plotOptions: { bar: { borderRadius: 3, columnWidth: '60%' } },
    grid: { borderColor: 'rgba(148,163,184,0.25)' },
}));
const monthlySeries = computed(() => (props.monthly?.series ?? []).map((s) => ({ name: s.label, data: s.data })));

const govOptions = computed(() => ({
    chart: { type: 'bar', toolbar: { show: false }, fontFamily: 'inherit' },
    colors: ['#94a3b8', '#2563eb'],
    plotOptions: { bar: { horizontal: true, borderRadius: 3, barHeight: '75%' } },
    legend: { position: 'top' },
    xaxis: { categories: (props.governorates ?? []).map((g) => g.label) },
    // Labels stay on the left with room for full governorate names (an opposite axis clips them in RTL).
    yaxis: { labels: { maxWidth: 160, minWidth: 90 } },
    dataLabels: { enabled: false },
    grid: { borderColor: 'rgba(148,163,184,0.25)' },
}));
// Origin vs current: displacement moves households out of Rafah and the north into the south and the Middle Area.
const govSeries = computed(() => [
    { name: t('household.origin'), data: (props.governorates ?? []).map((g) => g.origin_households) },
    { name: t('household.current'), data: (props.governorates ?? []).map((g) => g.households) },
]);
const displacedPct = computed(() => (props.summary?.households ? Math.round((props.summary.displaced_households * 100) / props.summary.households) : 0));
const cashText = computed(() => (props.summary?.cash ?? []).map((c) => money(c.amount, c.currency)).join(' · ') || money(0));
</script>

<template>
    <Head :title="t('nav.dashboard')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.dashboard'), href: '/dashboard' }]">
        <PageHeader :title="t('nav.dashboard')" :subtitle="t('kpi.live')" />

        <div v-if="!summary && !feedback" class="rounded-xl border p-6 text-muted-foreground">{{ t('kpi.no_access') }}</div>

        <template v-if="summary">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <StatCard :label="t('kpi.households')" :value="n(summary.households)" :hint="`${n(summary.individuals)} ${t('kpi.individuals')}`" />
                <StatCard :label="t('kpi.displaced')" :value="n(summary.displaced_households)" :hint="`${n(displacedPct)}%`" />
                <StatCard :label="t('kpi.in_tents')" :value="n(summary.households_in_tents)" />
                <StatCard :label="t('kpi.assisted')" :value="n(summary.households_assisted)" :hint="`${t('kpi.eligible')}: ${n(summary.eligible_households)}`" />
                <StatCard :label="t('kpi.delivery_rate')" :value="summary.delivery_rate === null ? '—' : `${n(summary.delivery_rate)}%`" />
                <StatCard :label="t('kpi.active_projects')" :value="n(summary.active_projects)" />
                <StatCard :label="t('kpi.food_parcels')" :value="n(summary.food_parcels)" />
                <StatCard :label="t('kpi.hygiene_kits')" :value="n(summary.hygiene_kits)" />
                <StatCard class="sm:col-span-2" :label="t('kpi.cash')" :value="cashText" />
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-3">
                <div class="rounded-xl border bg-card p-4 xl:col-span-2">
                    <h2 class="mb-2 font-medium">{{ t('kpi.monthly') }}</h2>
                    <VueApexCharts type="bar" height="300" :options="monthlyOptions" :series="monthlySeries" />
                </div>
                <div class="rounded-xl border bg-card p-4">
                    <h2 class="mb-2 font-medium">{{ t('kpi.origin_vs_current') }}</h2>
                    <VueApexCharts type="bar" height="320" :options="govOptions" :series="govSeries" />
                </div>
            </div>

            <div class="mt-4 rounded-xl border bg-card p-4">
                <h2 class="mb-3 font-medium">{{ t('kpi.project_coverage') }}</h2>
                <div class="space-y-3">
                    <div v-for="p in projects" :key="p.id">
                        <div class="mb-1 flex justify-between gap-2 text-sm">
                            <Link :href="`/projects/${p.id}`" class="truncate hover:underline">{{ p.code }} — {{ p.name }}</Link>
                            <span class="whitespace-nowrap tabular-nums text-muted-foreground">{{ n(p.assisted) }} / {{ n(p.eligible) }} ({{ n(p.coverage) }}%)</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-muted">
                            <div class="h-full rounded-full bg-primary" :style="{ width: `${Math.min(p.coverage, 100)}%` }" />
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Feedback: counts only (restricted cases included as numbers, never content) -->
        <div v-if="feedback" class="mt-4 rounded-xl border bg-card p-4">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-medium">{{ t('kpi.feedback') }}</h2>
                <Link v-if="can('feedback.view')" href="/feedback?status=open" class="text-sm text-primary hover:underline">{{ t('nav.feedback') }}</Link>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <StatCard :label="t('kpi.feedback_open')" :value="n(feedback.open)" />
                <StatCard :label="t('kpi.feedback_overdue')" :value="n(feedback.overdue)" :class="feedback.overdue ? 'border-red-300' : ''" />
                <StatCard :label="t('kpi.feedback_30')" :value="n(feedback.last_30_days)" />
                <StatCard :label="t('kpi.feedback_avg')" :value="feedback.avg_resolution_days === null ? '—' : n(feedback.avg_resolution_days)" />
                <StatCard :label="t('kpi.feedback_on_time')" :value="feedback.on_time_rate === null ? '—' : `${n(feedback.on_time_rate)}%`" />
            </div>
            <h3 class="mb-2 mt-4 text-sm text-muted-foreground">{{ t('kpi.feedback_by_category') }}</h3>
            <div class="grid gap-2 sm:grid-cols-2">
                <div v-for="c in feedback.by_category" :key="c.category" class="flex items-center gap-2 text-sm">
                    <span class="w-48 truncate">{{ c.label }}</span>
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-teal-600" :style="{ width: `${(c.total * 100) / Math.max(...feedback.by_category.map((x) => x.total))}%` }" />
                    </div>
                    <span class="w-8 text-end tabular-nums">{{ n(c.total) }}</span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
