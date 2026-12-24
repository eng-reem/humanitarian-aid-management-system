<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ candidates: { data: any[]; links: any[]; total: number; from: number; to: number }; status: string; can: { review: boolean } }>();
const { t, n, d } = useI18n();
const status = ref(props.status);
const filter = () => router.get('/data-quality/duplicates', { status: status.value }, { preserveState: true, replace: true });
const decide = (id: number, decision: string) => {
    if (decision !== 'undo' && !confirm(t('ui.confirm'))) return;
    router.post(`/data-quality/duplicates/${id}`, { decision }, { preserveScroll: true });
};
const rows: [string, string][] = [
    ['head_name', 'household.head'],
    ['birth_year', 'dq.birth_year'],
    ['size', 'household.size'],
    ['phone_masked', 'household.phone'],
    ['national_id_masked', 'household.national_id'],
    ['origin', 'household.origin'],
    ['current', 'household.current'],
    ['office', 'user.office'],
    ['registered', 'dq.registered'],
    ['receipts', 'dq.receipts'],
];
</script>

<template>
    <Head :title="t('dq.duplicates_title')" />
    <AppLayout
        :breadcrumbs="[
            { title: t('nav.data_quality'), href: '/data-quality' },
            { title: t('dq.duplicates_title'), href: '/data-quality/duplicates' },
        ]"
    >
        <PageHeader :title="t('dq.duplicates_title')" :subtitle="t('dq.duplicates_hint')">
            <SelectInput
                v-model="status"
                class="w-48"
                :options="[
                    { value: 'pending', label: t('dq.status.pending') },
                    { value: 'confirmed', label: t('dq.status.confirmed') },
                    { value: 'not_duplicate', label: t('dq.status.not_duplicate') },
                    { value: 'all', label: t('ui.all') },
                ]"
                @change="filter"
            />
        </PageHeader>

        <div class="grid gap-4">
            <div v-for="c in candidates.data" :key="c.id" class="rounded-xl border bg-card">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-primary/10 px-2 py-0.5 font-semibold tabular-nums">{{ t('dq.score') }}: {{ n(c.score) }}</span>
                        <span v-for="r in c.reasons" :key="r" class="rounded bg-muted px-1.5 py-0.5 text-xs">{{ r }}</span>
                        <span v-if="c.double_assistance" class="rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-800 dark:bg-red-900/40 dark:text-red-200">
                            {{ t('dq.double_received', { count: n(c.double_assistance) }) }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2 text-xs text-muted-foreground">
                        <span>{{ c.status_label }}</span>
                        <span v-if="c.decided_by">· {{ c.decided_by }} · {{ d(c.decided_at) }}</span>
                    </div>
                </div>
                <div class="grid sm:grid-cols-2">
                    <div v-for="side in ['a', 'b']" :key="side" :class="['p-4', side === 'a' ? 'sm:border-e' : '', c.kept && c.kept !== side ? 'bg-amber-50/60 dark:bg-amber-950/30' : '']">
                        <div class="mb-2 flex items-center justify-between">
                            <Link :href="`/households/${c[side].id}`" class="font-mono text-sm font-semibold hover:underline">{{ c[side].reference }}</Link>
                            <span v-if="c.kept === side" class="text-xs font-medium text-emerald-700">{{ t('dq.kept') }}</span>
                            <span v-else-if="c.kept" class="text-xs font-medium text-amber-700">{{ t('dq.marked_duplicate') }}</span>
                        </div>
                        <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                            <template v-for="[key, label] in rows" :key="key">
                                <dt class="text-muted-foreground">{{ t(label) }}</dt>
                                <dd :dir="key.endsWith('masked') ? 'ltr' : undefined" :class="key.endsWith('masked') ? 'text-start font-mono text-xs' : ''">
                                    {{ c[side][key] ?? '—' }}
                                </dd>
                            </template>
                        </dl>
                        <Button v-if="can.review && c.status === 'pending'" size="sm" variant="outline" class="mt-3" @click="decide(c.id, `keep_${side}`)">
                            {{ t('dq.keep_this') }}
                        </Button>
                    </div>
                </div>
                <div v-if="can.review" class="flex justify-end gap-2 border-t px-4 py-2">
                    <Button v-if="c.status === 'pending'" size="sm" variant="secondary" @click="decide(c.id, 'not_duplicate')">{{ t('dq.not_duplicate') }}</Button>
                    <Button v-else size="sm" variant="ghost" @click="decide(c.id, 'undo')">{{ t('dq.undo') }}</Button>
                </div>
            </div>
            <p v-if="!candidates.data.length" class="rounded-xl border p-6 text-center text-muted-foreground">{{ t('ui.none') }}</p>
        </div>
        <Pagination :meta="candidates" />
    </AppLayout>
</template>
