<script setup lang="ts">
import FundingPanel from '@/components/shared/FundingPanel.vue';
import TargetsPanel from '@/components/shared/TargetsPanel.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps<{ project: any; report: any; funding: any; organisation: string }>();
const { t, n, d, dt, money } = useI18n();
const p = computed(() => props.project.data ?? props.project);
const r = computed(() => props.report);
const period = reactive({ from: props.report.period.from, to: props.report.period.to });
const print = () => window.print();
const apply = () => router.get(`/projects/${p.value.id}/report`, period, { preserveScroll: true });
const pct = (part: number, whole: number) => (whole ? Math.round((part * 100) / whole) : 0);
const maxMonth = computed(() => Math.max(1, ...r.value.by_month.map((m: any) => m.households)));

const reachRows = computed(() => {
    const x = r.value.reach;
    return [
        ['report.households', x.households, null],
        ['report.individuals', x.individuals, null],
        ['report.females', x.females, pct(x.females, x.individuals)],
        ['report.males', x.males, pct(x.males, x.individuals)],
        ['report.female_headed', x.female_headed, pct(x.female_headed, x.households)],
        ['report.children_under_5', x.children_under_5, pct(x.children_under_5, x.individuals)],
        ['report.elderly', x.elderly, pct(x.elderly, x.individuals)],
        ['report.disabled', x.disabled, pct(x.disabled, x.individuals)],
        ['report.displaced', x.displaced, pct(x.displaced, x.households)],
        ['report.in_tents', x.in_tents_or_centres, pct(x.in_tents_or_centres, x.households)],
    ] as [string, number, number | null][];
});
</script>

<template>
    <Head :title="`${t('report.title')} · ${p.code}`" />
    <AppLayout :breadcrumbs="[{ title: t('nav.projects'), href: '/projects' }, { title: p.code, href: `/projects/${p.id}` }, { title: t('report.title'), href: '#' }]">
        <form class="no-print mb-4 flex flex-wrap items-end gap-2 text-sm" @submit.prevent="apply">
            <label class="grid gap-1">{{ t('report.from') }}<input v-model="period.from" type="date" class="rounded-md border bg-background px-2 py-1.5" /></label>
            <label class="grid gap-1">{{ t('report.to') }}<input v-model="period.to" type="date" class="rounded-md border bg-background px-2 py-1.5" /></label>
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
            <Button type="button" @click="print">{{ t('report.print') }}</Button>
            <Link :href="`/projects/${p.id}`" class="ms-auto text-primary hover:underline">{{ t('ui.back') }}</Link>
        </form>

        <article class="report mx-auto max-w-4xl space-y-6 rounded-xl border bg-card p-6 text-sm print:border-0 print:p-0">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b pb-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-muted-foreground">{{ organisation }} · {{ t('report.title') }}</p>
                    <h1 class="mt-1 text-xl font-semibold">{{ p.name }}</h1>
                    <p class="text-muted-foreground">{{ p.code }} · {{ p.office?.name }} · {{ t('project.donor') }}: {{ p.donor_name ?? '—' }}</p>
                </div>
                <div class="text-end">
                    <p class="font-medium">{{ d(r.period.from) }} – {{ d(r.period.to) }}</p>
                    <p class="text-xs text-muted-foreground">{{ t('report.generated') }} {{ dt(r.generated_at) }}</p>
                </div>
            </header>

            <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('report.households') }}</p><p class="text-2xl font-semibold tabular-nums">{{ n(r.reach.households) }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('report.individuals') }}</p><p class="text-2xl font-semibold tabular-nums">{{ n(r.reach.individuals) }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('report.cash_delivered') }}</p><p class="text-2xl font-semibold tabular-nums">{{ money(r.budget.cash_delivered) }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-muted-foreground">{{ t('report.feedback_on_time') }}</p><p class="text-2xl font-semibold tabular-nums">{{ r.feedback.on_time_rate === null ? '—' : `${n(r.feedback.on_time_rate)}%` }}</p></div>
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">{{ t('grant.funding') }}</h2>
                <FundingPanel :funding="funding" />
            </section>

            <section v-if="r.targets.length">
                <h2 class="mb-1 text-base font-semibold">{{ t('target.title') }}</h2>
                <p class="mb-3 text-xs text-muted-foreground">{{ t('target.report_note') }}</p>
                <TargetsPanel :items="r.targets" :elapsed="r.elapsed" />
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">1. {{ t('report.reach') }}</h2>
                <table class="w-full">
                    <tbody>
                        <tr v-for="[key, value, share] in reachRows" :key="key" class="border-b last:border-0">
                            <td class="py-1.5">{{ t(key) }}</td>
                            <td class="py-1.5 text-end tabular-nums">{{ n(value) }}</td>
                            <td class="w-40 py-1.5 ps-3">
                                <div v-if="share !== null" class="flex items-center gap-2">
                                    <div class="h-2 flex-1 rounded bg-muted"><div class="h-2 rounded bg-primary" :style="{ width: `${share}%` }" /></div>
                                    <span class="w-9 text-end text-xs tabular-nums text-muted-foreground">{{ n(share) }}%</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-1 text-xs text-muted-foreground">{{ t('report.reach_note') }}</p>
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">2. {{ t('report.delivered') }}</h2>
                <table class="w-full">
                    <thead class="text-xs text-muted-foreground"><tr class="border-b"><th class="py-1 text-start">{{ t('distribution.modality') }}</th><th class="text-end">{{ t('report.households') }}</th><th class="text-end">{{ t('report.deliveries') }}</th><th class="text-end">{{ t('report.quantity') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="m in r.by_modality" :key="m.modality" class="border-b last:border-0">
                            <td class="py-1.5">{{ m.label }}</td><td class="text-end tabular-nums">{{ n(m.households) }}</td><td class="text-end tabular-nums">{{ n(m.deliveries) }}</td>
                            <td class="text-end tabular-nums">{{ m.modality === 'cash' ? money(m.cash) : n(m.items) }}</td>
                        </tr>
                        <tr v-if="!r.by_modality.length"><td colspan="4" class="py-3 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
                    </tbody>
                </table>
                <p v-if="r.budget.cash_share !== null && r.budget.cash_delivered" class="mt-1 text-xs text-muted-foreground">{{ t('report.budget_share', { share: n(r.budget.cash_share), budget: money(r.budget.budget) }) }}</p>
            </section>

            <section class="grid gap-6 sm:grid-cols-2">
                <div>
                    <h2 class="mb-2 text-base font-semibold">3. {{ t('report.where') }}</h2>
                    <table class="w-full">
                        <tbody>
                            <tr v-for="g in r.by_governorate" :key="g.label" class="border-b last:border-0"><td class="py-1.5">{{ g.label }}</td><td class="text-end tabular-nums">{{ n(g.households) }}</td><td class="text-end text-xs tabular-nums text-muted-foreground">{{ n(pct(g.households, r.reach.households)) }}%</td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h2 class="mb-2 text-base font-semibold">4. {{ t('report.by_month') }}</h2>
                    <div v-for="m in r.by_month" :key="m.month" class="mb-1 flex items-center gap-2">
                        <span class="w-16 font-mono text-xs">{{ m.month }}</span>
                        <div class="h-3 flex-1 rounded bg-muted"><div class="h-3 rounded bg-primary/70" :style="{ width: `${(m.households * 100) / maxMonth}%` }" /></div>
                        <span class="w-12 text-end text-xs tabular-nums">{{ n(m.households) }}</span>
                    </div>
                    <p v-if="!r.by_month.length" class="text-muted-foreground">{{ t('ui.none') }}</p>
                </div>
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">5. {{ t('report.rounds') }}</h2>
                <table class="w-full">
                    <thead class="text-xs text-muted-foreground"><tr class="border-b"><th class="py-1 text-start">{{ t('report.round') }}</th><th class="text-start">{{ t('distribution.modality') }}</th><th class="text-start">{{ t('report.date') }}</th><th class="text-start">{{ t('ui.status') }}</th><th class="text-end">{{ t('report.listed') }}</th><th class="text-end">{{ t('report.received') }}</th><th class="text-end">%</th></tr></thead>
                    <tbody>
                        <tr v-for="x in r.distributions" :key="x.code" class="border-b last:border-0">
                            <td class="py-1.5 font-mono text-xs">{{ x.code }}</td><td>{{ x.modality }}</td><td class="whitespace-nowrap">{{ d(x.date) }}</td><td>{{ x.status_label }}</td>
                            <td class="text-end tabular-nums">{{ n(x.listed) }}</td><td class="text-end tabular-nums">{{ n(x.received) }}</td><td class="text-end tabular-nums">{{ x.rate === null ? '—' : n(x.rate) }}</td>
                        </tr>
                        <tr v-if="!r.distributions.length"><td colspan="7" class="py-3 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
                    </tbody>
                </table>
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">6. {{ t('report.accountability') }}</h2>
                <p>{{ t('report.feedback_summary', { received: n(r.feedback.received), resolved: n(r.feedback.resolved), rate: r.feedback.on_time_rate === null ? '—' : n(r.feedback.on_time_rate) }) }}</p>
                <ul class="mt-2 grid gap-1 sm:grid-cols-2">
                    <li v-for="c in r.feedback.by_category" :key="c.label" class="flex justify-between border-b py-1"><span>{{ c.label }}</span><span class="tabular-nums">{{ n(c.total) }}</span></li>
                </ul>
                <p v-if="r.feedback.restricted" class="mt-2 text-xs text-muted-foreground">{{ t('report.restricted_note', { count: n(r.feedback.restricted) }) }}</p>
            </section>

            <section>
                <h2 class="mb-2 text-base font-semibold">7. {{ t('report.pdm') }}</h2>
                <template v-if="r.pdm.completed">
                    <p>{{ t('report.pdm_summary', { completed: n(r.pdm.completed), full: n(r.pdm.received_full), safe: n(r.pdm.safe_travel), satisfaction: n(r.pdm.satisfaction) }) }}</p>
                    <p v-if="r.pdm.asked_to_pay" class="mt-1">{{ t('report.pdm_fraud', { count: n(r.pdm.asked_to_pay) }) }}</p>
                </template>
                <p v-else class="text-muted-foreground">{{ t('report.pdm_none') }}</p>
            </section>

            <footer class="border-t pt-3 text-xs text-muted-foreground">{{ t('report.footer') }}</footer>
        </article>
    </AppLayout>
</template>

<style>
@media print {
    @page { size: A4; margin: 14mm; }
    aside, header[class*='border-sidebar'], .no-print, [data-sidebar], nav { display: none !important; }
    body { background: white; }
    .report { max-width: none; }
    .report * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
