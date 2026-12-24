<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';

defineProps<{
    enabled: boolean;
    window: number;
    imports: { id: string; partner: string; rows: number; matched: number; rejected: number; by: string | null; at: string }[];
    overlaps: { partner: string; type: string; households: number }[];
    coverage: { with_hash: number; active: number };
}>();
const { t, n, dt } = useI18n();
const today = new Date().toISOString().slice(0, 10);
const range = reactive({ from: new Date(Date.now() - 30 * 864e5).toISOString().slice(0, 10), to: today });
const upload = useForm({ partner: '', file: null as File | null });
const send = () => upload.post('/coordination/imports', { forceFormData: true, preserveScroll: true, onSuccess: () => upload.reset() });
const remove = (id: string) => confirm(t('ui.confirm')) && router.delete(`/coordination/imports/${id}`, { preserveScroll: true });
</script>

<template>
    <Head :title="t('nav.coordination')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.coordination'), href: '/coordination' }]">
        <PageHeader :title="t('nav.coordination')" :subtitle="t('coord.subtitle')" />
        <p v-if="!enabled" class="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{{ t('coord.disabled') }}</p>
        <template v-else>
            <p class="mb-4 text-sm text-muted-foreground">{{ t('coord.coverage', { with: n(coverage.with_hash), total: n(coverage.active) }) }}</p>
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-xl border bg-card p-4 text-sm">
                    <h2 class="font-medium">{{ t('coord.export') }}</h2>
                    <p class="mb-3 mt-1 text-xs text-muted-foreground">{{ t('coord.export_hint') }}</p>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="grid gap-1"><span>{{ t('coord.from') }}</span><Input v-model="range.from" type="date" /></label>
                        <label class="grid gap-1"><span>{{ t('coord.to') }}</span><Input v-model="range.to" type="date" :max="today" /></label>
                        <Button as="a" :href="`/coordination/export?from=${range.from}&to=${range.to}`">{{ t('coord.download') }}</Button>
                    </div>
                </section>
                <form class="rounded-xl border bg-card p-4 text-sm" @submit.prevent="send">
                    <h2 class="font-medium">{{ t('coord.import') }}</h2>
                    <p class="mb-3 mt-1 text-xs text-muted-foreground">
                        {{ t('coord.import_hint') }}
                        <code dir="ltr" class="mt-1 block rounded bg-muted px-2 py-1 text-start">id_hash, assistance_type (food | hygiene | cash | other), assisted_on (YYYY-MM-DD)</code>
                    </p>
                    <div class="grid min-w-0 gap-2 sm:grid-cols-2">
                        <label class="grid gap-1">
                            <span>{{ t('coord.partner') }}</span><Input v-model="upload.partner" required maxlength="150" />
                            <span v-if="upload.errors.partner" class="text-xs text-red-600">{{ upload.errors.partner }}</span>
                        </label>
                        <label class="grid gap-1">
                            <span>{{ t('coord.file') }}</span>
                            <input type="file" accept=".csv,text/csv" required class="w-full min-w-0 max-w-full text-sm" @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null" />
                            <span v-if="upload.errors.file" class="text-xs text-red-600">{{ upload.errors.file }}</span>
                        </label>
                    </div>
                    <Button type="submit" class="mt-3" :disabled="upload.processing">{{ t('coord.upload') }}</Button>
                </form>
            </div>

            <section class="mt-6 rounded-xl border bg-card p-4 text-sm">
                <h2 class="font-medium">{{ t('coord.overlaps') }}</h2>
                <p class="mb-3 mt-1 text-xs text-muted-foreground">{{ t('coord.overlaps_hint', { days: n(window) }) }}</p>
                <ul v-if="overlaps.length" class="space-y-1">
                    <li v-for="(o, i) in overlaps" :key="i" class="flex justify-between border-b py-1 last:border-0">
                        <span>{{ o.partner }} · {{ t(`coord.type.${o.type}`) }}</span>
                        <span class="tabular-nums">{{ n(o.households) }} {{ t('coord.households') }}</span>
                    </li>
                </ul>
                <p v-else class="text-muted-foreground">{{ t('coord.no_overlaps') }}</p>
            </section>

            <section class="mt-6">
                <h2 class="mb-2 font-medium">{{ t('coord.imports') }}</h2>
                <div v-if="imports.length" class="overflow-x-auto rounded-xl border">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th class="p-2 text-start">{{ t('coord.partner') }}</th>
                                <th class="p-2 text-end">{{ t('coord.rows') }}</th>
                                <th class="p-2 text-end">{{ t('coord.matched') }}</th>
                                <th class="p-2 text-end">{{ t('coord.rejected') }}</th>
                                <th class="p-2 text-start" />
                                <th class="p-2" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="i in imports" :key="i.id" class="border-t">
                                <td class="p-2 font-medium">{{ i.partner }}</td>
                                <td class="p-2 text-end tabular-nums">{{ n(i.rows) }}</td>
                                <td class="p-2 text-end tabular-nums">{{ n(i.matched) }}</td>
                                <td class="p-2 text-end tabular-nums">{{ n(i.rejected) }}</td>
                                <td class="p-2 text-xs text-muted-foreground">{{ dt(i.at) }}<template v-if="i.by"> · {{ i.by }}</template></td>
                                <td class="p-2 text-end"><button class="text-xs text-red-600 hover:underline" @click="remove(i.id)">{{ t('coord.remove') }}</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-muted-foreground">{{ t('coord.none') }}</p>
            </section>
        </template>
    </AppLayout>
</template>
