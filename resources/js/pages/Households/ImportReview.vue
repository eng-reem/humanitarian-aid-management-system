<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Issue = { row: number; field: string; message: string; kind: 'error' | 'duplicate' };
const props = defineProps<{
    import: { id: string; filename: string; office: string; status: string; status_label: string; total: number; valid: number; errors: number; duplicates: number; imported: number; open: boolean; issues: Issue[] };
}>();
const { t, n } = useI18n();
const x = computed(() => props.import);
const show = ref<'all' | 'error' | 'duplicate'>('all');
const byRow = computed(() => {
    const rows = new Map<number, Issue[]>();
    for (const i of x.value.issues.filter((i) => show.value === 'all' || i.kind === show.value)) rows.set(i.row, [...(rows.get(i.row) ?? []), i]);
    return [...rows.entries()].sort((a, b) => a[0] - b[0]);
});
const busy = ref(false);
const confirmImport = () => confirm(t('import.confirm', { count: n(x.value.valid) })) && router.post(`/households/import/${x.value.id}/confirm`, {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const discard = () => router.post(`/households/import/${x.value.id}/discard`);
const column = (field: string) => (['duplicate', 'duplicate_in_file'].includes(field) ? t('import.duplicate') : t(`import.col.${field}`));
</script>

<template>
    <Head :title="t('import.review')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.households'), href: '/households' }, { title: t('import.title'), href: '/households/import' }, { title: x.filename, href: '#' }]">
        <PageHeader :title="x.filename" :subtitle="`${x.office} · ${x.status_label}`">
            <template v-if="x.open">
                <Button :disabled="!x.valid || busy" @click="confirmImport">{{ t('import.do', { count: n(x.valid) }) }}</Button>
                <Button variant="outline" @click="discard">{{ t('import.discard') }}</Button>
            </template>
            <Button v-else variant="outline" as-child><Link href="/households/import">{{ t('import.new') }}</Link></Button>
        </PageHeader>

        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('import.rows') }}</p><p class="text-2xl font-semibold tabular-nums">{{ n(x.total) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('import.valid') }}</p><p class="text-2xl font-semibold tabular-nums text-emerald-600">{{ n(x.valid) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('import.with_errors') }}</p><p class="text-2xl font-semibold tabular-nums text-red-600">{{ n(x.errors) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('import.duplicates') }}</p><p class="text-2xl font-semibold tabular-nums text-amber-600">{{ n(x.duplicates) }}</p></div>
            <div class="rounded-xl border bg-card p-3"><p class="text-xs text-muted-foreground">{{ t('import.imported') }}</p><p class="text-2xl font-semibold tabular-nums">{{ n(x.imported) }}</p></div>
        </div>

        <p v-if="x.open && (x.errors || x.duplicates)" class="mb-3 text-sm text-muted-foreground">{{ t('import.review_hint') }}</p>
        <p v-if="x.status === 'expired'" class="mb-3 text-sm text-amber-700 dark:text-amber-300">{{ t('import.expired_hint') }}</p>

        <div v-if="x.issues.length" class="mb-2 inline-flex overflow-hidden rounded-md border text-sm">
            <button v-for="k in ['all', 'error', 'duplicate'] as const" :key="k" :class="['px-3 py-1.5', show === k ? 'bg-secondary font-medium' : 'hover:bg-accent']" @click="show = k">{{ t(`import.show_${k}`) }}</button>
        </div>
        <div class="divide-y rounded-xl border bg-card text-sm">
            <div v-for="[row, issues] in byRow" :key="row" class="flex gap-4 px-4 py-2">
                <span class="w-16 shrink-0 font-mono text-xs text-muted-foreground">{{ t('import.row') }} {{ row }}</span>
                <ul class="space-y-0.5">
                    <li v-for="(i, k) in issues" :key="k" :class="i.kind === 'error' ? 'text-red-700 dark:text-red-300' : 'text-amber-700 dark:text-amber-300'">
                        <span class="font-medium">{{ column(i.field) }}:</span> {{ i.message }}
                    </li>
                </ul>
            </div>
            <p v-if="!byRow.length" class="p-6 text-center text-muted-foreground">{{ t('import.no_issues') }}</p>
        </div>
    </AppLayout>
</template>
