<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';

defineProps<{
    checks: { key: string; severity: 'high' | 'medium' | 'low'; count: number; link: string | null; label: string; hint: string }[];
    can: { review: boolean };
    retention: { months: number; due_now: number; due_90: number; cases_due: number; erased: Record<string, number> };
}>();
const { t, n } = useI18n();
const tone = {
    high: 'border-s-red-500',
    medium: 'border-s-amber-500',
    low: 'border-s-slate-400',
};
const scan = () => router.post('/data-quality/duplicates/scan', {}, { preserveScroll: true });
</script>

<template>
    <Head :title="t('dq.title')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.data_quality'), href: '/data-quality' }]">
        <PageHeader :title="t('dq.title')">
            <Button v-if="can.review" variant="outline" @click="scan">{{ t('dq.scan') }}</Button>
            <Button as-child><Link href="/data-quality/duplicates">{{ t('dq.duplicates_title') }}</Link></Button>
        </PageHeader>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <div v-for="c in checks" :key="c.key" :class="['rounded-xl border border-s-4 bg-card p-4', c.count ? tone[c.severity] : 'border-s-emerald-500']">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-sm font-medium">{{ c.label }}</div>
                        <div class="mt-1 text-xs text-muted-foreground">{{ c.hint }}</div>
                    </div>
                    <div class="text-end">
                        <div :class="['text-2xl font-semibold tabular-nums', c.count ? '' : 'text-emerald-600']">{{ n(c.count) }}</div>
                        <div class="text-xs text-muted-foreground">{{ c.count ? t(`dq.severity.${c.severity}`) : t('dq.all_good') }}</div>
                    </div>
                </div>
                <Link v-if="c.link && c.count" :href="c.link" class="mt-2 inline-block text-xs text-primary hover:underline">{{ t('dq.view') }} ←</Link>
            </div>
        </div>

        <section class="mt-6 rounded-xl border bg-card p-4 text-sm">
            <h2 class="font-medium">{{ t('retention.title') }}</h2>
            <p class="mt-1 text-xs text-muted-foreground">{{ t('retention.rule', { months: n(retention.months) }) }}</p>
            <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div><dt class="text-muted-foreground">{{ t('retention.due_now') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ n(retention.due_now) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('retention.due_90') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ n(retention.due_90) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('retention.cases_due') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ n(retention.cases_due) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('retention.erased_consent') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ n(retention.erased.consent_withdrawn ?? 0) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('retention.erased_retention') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ n(retention.erased.retention ?? 0) }}</dd></div>
            </dl>
        </section>
    </AppLayout>
</template>
