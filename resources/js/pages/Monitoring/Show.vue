<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    survey: { id: string; status: string; sample_size: number; due_date: string; project: string; distribution: { id: string; code: string; title: string; modality: string } };
    results: any;
    interviews: { data: any[]; links: any[]; total: number; from: number; to: number };
    comments: { text: string; satisfaction: string | null }[];
    can: { close: boolean };
}>();
const { t, n, d, dt } = useI18n();
const pct = (v: number | null) => (v === null ? '—' : `${n(v)}%`);
const r = computed(() => props.results);
const bars = (q: string) => {
    const spread = r.value.spread[q] as Record<string, number>;
    const total = Object.values(spread).reduce((a, b) => a + b, 0) || 1;
    return Object.entries(spread).map(([k, v]) => ({ label: t(`pdm.a.${q}.${k}`), value: v, share: Math.round((v * 100) / total) }));
};
const tone: Record<string, string> = { pending: 'bg-muted', completed: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300', unreachable: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200', refused: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200' };
</script>

<template>
    <Head :title="`${t('pdm.title')} · ${survey.distribution.code}`" />
    <AppLayout :breadcrumbs="[{ title: t('nav.monitoring'), href: '/monitoring' }, { title: survey.distribution.code, href: '#' }]">
        <PageHeader :title="`${t('pdm.title')} · ${survey.distribution.code}`" :subtitle="`${survey.project} · ${survey.distribution.title} · ${t(`pdm.survey_status.${survey.status}`)} · ${t('pdm.due')} ${d(survey.due_date)}`">
            <Button size="sm" variant="outline" as-child><Link :href="`/distributions/${survey.distribution.id}`">{{ t('nav.distributions') }}</Link></Button>
            <Button v-if="can.close" size="sm" variant="outline" @click="confirm(t('pdm.close_confirm')) && router.post(`/monitoring/${survey.id}/close`)">{{ t('pdm.close') }}</Button>
        </PageHeader>

        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.response_rate') }}</p><p class="text-2xl font-semibold tabular-nums">{{ pct(r.response_rate) }}</p><p class="text-xs text-muted-foreground"><span dir="ltr">{{ n(r.completed) }} / {{ n(r.sampled) }}</span></p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.received_full') }}</p><p class="text-2xl font-semibold tabular-nums">{{ pct(r.received_full) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.satisfaction') }}</p><p class="text-2xl font-semibold tabular-nums"><span dir="ltr">{{ r.satisfaction === null ? '—' : `${n(r.satisfaction)} / 5` }}</span></p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.safe_travel') }}</p><p class="text-2xl font-semibold tabular-nums">{{ pct(r.safe_travel) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.knows_complain') }}</p><p class="text-2xl font-semibold tabular-nums">{{ pct(r.knows_how_to_complain) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('pdm.asked_to_pay') }}</p><p :class="['text-2xl font-semibold tabular-nums', r.asked_to_pay ? 'text-red-600' : '']">{{ n(r.asked_to_pay) }}</p></div>
        </div>
        <p v-if="r.asked_to_pay" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">{{ t('pdm.fraud_note') }}</p>

        <div v-if="r.completed" class="mb-6 grid gap-4 md:grid-cols-2">
            <div v-for="q in ['received_full', 'satisfaction', 'waiting_time', 'informed_by']" :key="q" class="rounded-xl border bg-card p-4 text-sm">
                <p class="mb-2 font-medium">{{ t(`pdm.q.${q}`) }}</p>
                <div v-for="b in bars(q)" :key="b.label" class="mb-1 flex items-center gap-2">
                    <span class="w-36 shrink-0 truncate text-xs">{{ b.label }}</span>
                    <div class="h-2.5 flex-1 rounded bg-muted"><div class="h-2.5 rounded bg-primary/70" :style="{ width: `${b.share}%` }" /></div>
                    <span class="w-14 text-end text-xs tabular-nums text-muted-foreground">{{ n(b.value) }} · {{ n(b.share) }}%</span>
                </div>
            </div>
        </div>

        <div v-if="comments.length" class="mb-6 rounded-xl border bg-card p-4 text-sm">
            <p class="mb-2 font-medium">{{ t('pdm.comments') }}</p>
            <ul class="space-y-1.5">
                <li v-for="(c, i) in comments" :key="i" class="border-b pb-1.5 last:border-0">“{{ c.text }}” <span v-if="c.satisfaction" class="text-xs text-muted-foreground">· {{ c.satisfaction }}/5</span></li>
            </ul>
        </div>

        <h2 class="mb-2 font-semibold">{{ t('pdm.sample') }}</h2>
        <DataTable>
            <template #head>
                <tr><th>{{ t('household.reference') }}</th><th>{{ t('ui.status') }}</th><th>{{ t('pdm.interviewer') }}</th><th>{{ t('ui.actions') }}</th></tr>
            </template>
            <tr v-for="i in interviews.data" :key="i.id">
                <td><Link :href="`/households/${i.household.id}`" class="font-mono text-xs hover:underline">{{ i.household.reference }}</Link><span class="block text-xs text-muted-foreground">{{ i.household.office }}</span></td>
                <td><span :class="['rounded-full px-2 py-0.5 text-xs', tone[i.status]]">{{ i.status_label }}</span><span v-if="i.attempts" class="ms-1 text-xs text-muted-foreground">({{ t('pdm.attempts', { count: n(i.attempts) }) }})</span></td>
                <td class="text-xs">{{ i.interviewer ?? '—' }}<span v-if="i.completed_at" class="block text-muted-foreground">{{ dt(i.completed_at) }}</span></td>
                <td><Button v-if="i.can_interview" size="sm" as-child><Link :href="`/monitoring/interviews/${i.id}`">{{ t('pdm.start') }}</Link></Button></td>
            </tr>
        </DataTable>
        <Pagination :meta="interviews" />
    </AppLayout>
</template>
