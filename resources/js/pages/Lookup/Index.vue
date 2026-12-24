<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson, useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const { t, n, d, dt } = useI18n();
const q = ref('');
const busy = ref(false);
const error = ref('');
const data = ref<{ results: any[]; elsewhere: string[] } | null>(null);
const tone: Record<string, string> = { eligible: 'text-emerald-700 dark:text-emerald-300', ineligible: 'text-red-700 dark:text-red-300', not_verified: 'text-red-700 dark:text-red-300' };

async function search() {
    busy.value = true;
    error.value = '';
    try {
        data.value = await postJson('/lookup', { q: q.value });
    } catch (e) {
        error.value = String(e).includes('422') ? t('errors.phone_format') : t('errors.generic');
        data.value = null;
    } finally {
        busy.value = false;
    }
}
const resend = (u: any) =>
    confirm(t('ui.confirm')) && router.post(`/distributions/${u.distribution_id}/recipients/${u.recipient_id}/sms`, {}, { preserveState: true, preserveScroll: true });
</script>

<template>
    <Head :title="t('nav.lookup')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.lookup'), href: '/lookup' }]">
        <PageHeader :title="t('nav.lookup')" :subtitle="t('lookup.subtitle')" />
        <form class="mb-2 flex max-w-xl gap-2" autocomplete="off" @submit.prevent="search">
            <Input v-model="q" dir="ltr" :placeholder="t('lookup.placeholder')" autofocus />
            <Button type="submit" :disabled="busy || q.trim().length < 4">{{ t('lookup.search') }}</Button>
        </form>
        <p class="mb-4 text-xs text-muted-foreground">{{ t('lookup.privacy') }}</p>
        <p v-if="error" class="mb-4 text-sm text-red-600">{{ error }}</p>

        <template v-if="data">
            <p v-if="data.elsewhere.length" class="mb-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                {{ t('lookup.elsewhere', { offices: data.elsewhere.join('، ') }) }}
            </p>
            <p v-if="!data.results.length && !data.elsewhere.length" class="rounded-md bg-muted px-3 py-2 text-sm">{{ t('lookup.none') }}</p>

            <article v-for="h in data.results" :key="h.id" class="mb-4 rounded-xl border bg-card p-4 text-sm">
                <header class="flex flex-wrap items-start justify-between gap-2 border-b pb-3">
                    <div>
                        <p class="text-base font-semibold">{{ h.head_name }} <span class="font-mono text-xs font-normal text-muted-foreground">{{ h.reference }}</span></p>
                        <p class="text-muted-foreground">
                            {{ h.location }} · {{ t('report.individuals') }}: {{ n(h.size) }} · {{ h.office }}
                            <span v-if="h.displaced" class="ms-1 rounded bg-amber-100 px-1 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{{ t('displacement.displaced') }}</span>
                        </p>
                        <p class="mt-1 flex flex-wrap gap-2 text-xs">
                            <span v-if="h.open_cases" class="rounded bg-red-100 px-1.5 text-red-800 dark:bg-red-900/40 dark:text-red-200">{{ t('lookup.open_cases', { count: n(h.open_cases) }) }}</span>
                            <span v-if="!h.has_phone" class="rounded bg-muted px-1.5">{{ t('lookup.no_phone') }}</span>
                            <span v-else-if="h.sms_opt_out" class="rounded bg-muted px-1.5">{{ t('lookup.opt_out') }}</span>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button v-if="h.can.view" size="sm" variant="outline" as-child><Link :href="`/households/${h.id}`">{{ t('lookup.open') }}</Link></Button>
                        <Button v-if="h.can.complaint" size="sm" variant="outline" as-child><Link :href="`/feedback/create?household=${h.reference}`">{{ t('lookup.complaint') }}</Link></Button>
                    </div>
                </header>
                <div class="mt-3 grid gap-4 md:grid-cols-3">
                    <div>
                        <p class="mb-1 font-medium">{{ t('lookup.upcoming') }}</p>
                        <ul v-if="h.upcoming.length" class="space-y-2">
                            <li v-for="u in h.upcoming" :key="u.code">
                                <span class="font-medium">{{ u.item }}</span> · {{ d(u.date) }}
                                <span v-if="u.running" class="ms-1 text-xs text-emerald-700 dark:text-emerald-300">({{ t('lookup.running') }})</span>
                                <span class="block text-xs text-muted-foreground">{{ u.location }} · <span class="font-mono">{{ u.code }}</span></span>
                                <span v-if="u.cash && u.expires" class="block text-xs text-muted-foreground">{{ t('lookup.expires', { date: d(u.expires) }) }}</span>
                                <button v-if="u.cash && h.can.resend" class="text-xs text-primary hover:underline" @click="resend(u)">{{ t('sms.resend_code') }}</button>
                            </li>
                        </ul>
                        <p v-else class="text-muted-foreground">{{ t('lookup.no_upcoming') }}</p>
                    </div>
                    <div>
                        <p class="mb-1 font-medium">{{ t('lookup.projects') }}</p>
                        <ul class="space-y-1">
                            <li v-for="(e, i) in h.enrolments" :key="i">{{ e.project }}: <span :class="tone[e.status]">{{ e.status_label }}</span></li>
                        </ul>
                        <p v-if="!h.enrolments.length" class="text-muted-foreground">—</p>
                    </div>
                    <div>
                        <p class="mb-1 font-medium">{{ t('lookup.last_received') }}</p>
                        <ul class="space-y-1">
                            <li v-for="(r, i) in h.last_received" :key="i">{{ r.item }} <span class="text-xs text-muted-foreground">· {{ dt(r.at) }}</span></li>
                        </ul>
                        <p v-if="!h.last_received.length" class="text-muted-foreground">{{ t('lookup.never') }}</p>
                    </div>
                </div>
            </article>
        </template>
    </AppLayout>
</template>
