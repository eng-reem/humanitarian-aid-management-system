<script setup lang="ts">
import MembersPanel from '@/components/households/MembersPanel.vue';
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson, useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    household: { data: any };
    enrolments: { data: any[] };
    receipts: any[];
    history: { at: string; type: string; tone: string; params: Record<string, string | number>; url: string | null; by: string | null }[];
    activeProjects: { ulid: string; code: string; name: string }[];
    can: { update: boolean; reveal: boolean; enrol: boolean; erase: boolean };
    memberOptions: any;
}>();
const { t, n, d, dt } = useI18n();
// Computed, so counts, members and the head's name refresh after each save.
const h = computed(() => props.household.data);
const revealed = reactive<Record<string, string>>({});
const project = ref('');
const erasing = ref(false);
const eraseForm = useForm({ confirm_reference: '', channel: 'in_person' });
const erase = () => eraseForm.post(`/households/${h.value.id}/anonymise`, { preserveScroll: true, onSuccess: () => router.reload() });
const showAll = ref(false);
const timeline = computed(() => (showAll.value ? props.history : props.history.slice(0, 12)));
const dot: Record<string, string> = { good: 'bg-emerald-500', bad: 'bg-red-500', info: 'bg-primary', muted: 'bg-muted-foreground/40' };

// Sensitive values are fetched one at a time; the server logs every reveal.
const reveal = async (field: 'phone' | 'national_id') => {
    const data = await postJson(`/households/${h.value.id}/reveal`, { field });
    revealed[field] = data.value ?? '—';
};
const enrol = () => project.value && router.post(`/households/${h.value.id}/enrol`, { project_id: project.value }, { preserveScroll: true, onSuccess: () => (project.value = '') });
</script>

<template>
    <Head :title="h.reference" />
    <AppLayout :breadcrumbs="[{ title: t('nav.households'), href: '/households' }, { title: h.reference, href: `/households/${h.id}` }]">
        <PageHeader :title="h.head_name" :subtitle="`${h.reference} · ${h.office?.name}`">
            <Button v-if="can.update" size="sm" variant="outline" as-child><Link :href="`/households/${h.id}/edit`">{{ t('ui.edit') }}</Link></Button>
        </PageHeader>
        <div v-if="h.status === 'anonymised'" class="mb-4 rounded-xl border bg-muted p-3 text-sm">
            {{ t(`erase.banner_${h.anonymised_reason}`, { date: d(h.anonymised_at) }) }}
        </div>
        <div v-if="h.status === 'duplicate'" class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
            {{ t('dq.duplicate_banner') }}
            <Link v-if="h.duplicate_of" :href="`/households/${h.duplicate_of}`" class="ms-1 font-medium underline">{{ t('dq.see_kept') }}</Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <dl class="grid grid-cols-2 gap-3 rounded-xl border bg-card p-4 text-sm sm:grid-cols-3 lg:col-span-2">
                <div><dt class="text-muted-foreground">{{ t('household.gender') }}</dt><dd>{{ t(`household.${h.head_gender}`) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.age') }}</dt><dd>{{ n(h.head_age) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.score') }}</dt><dd class="font-semibold">{{ n(h.vulnerability_score) }} / 100</dd></div>
                <div v-for="field in ['phone', 'national_id'] as const" :key="field">
                    <dt class="text-muted-foreground">{{ t(`household.${field}`) }}</dt>
                    <dd class="flex items-center gap-2">
                        <span dir="ltr" class="font-mono">{{ revealed[field] ?? h[`${field}_masked`] ?? '—' }}</span>
                        <button v-if="can.reveal && h[`${field}_masked`] && !revealed[field]" class="text-xs text-primary underline" :title="t('household.reveal_logged')" @click="reveal(field)">
                            {{ t('household.reveal') }}
                        </button>
                    </dd>
                </div>
                <div><dt class="text-muted-foreground">{{ t('household.origin') }}</dt><dd>{{ h.district_label }}, {{ h.governorate_label }}</dd></div>
                <div>
                    <dt class="text-muted-foreground">{{ t('household.displacement_status') }}</dt>
                    <dd>
                        <span :class="h.displacement_status === 'displaced' ? 'rounded bg-amber-100 px-1.5 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200' : ''">{{ h.displacement_label }}</span>
                        <span v-if="h.displaced_since" class="ms-1 text-xs text-muted-foreground">{{ t('household.displaced_since') }}: {{ d(h.displaced_since) }}</span>
                    </dd>
                </div>
                <div><dt class="text-muted-foreground">{{ t('household.current') }}</dt><dd class="font-medium">{{ h.current_locality_label }}, {{ h.current_governorate_label }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.shelter_type') }}</dt><dd>{{ h.shelter_label ?? '—' }}</dd></div>
                <div v-if="h.shelter_name"><dt class="text-muted-foreground">{{ t('household.shelter_name') }}</dt><dd>{{ h.shelter_name }}</dd></div>
                <div class="col-span-2 sm:col-span-3"><dt class="text-muted-foreground">{{ t('household.address') }}</dt><dd>{{ h.address ?? '—' }}</dd></div>
            </dl>
            <dl class="grid grid-cols-2 gap-2 rounded-xl border bg-card p-4 text-sm">
                <div><dt class="text-muted-foreground">{{ t('household.size') }}</dt><dd class="text-lg font-semibold">{{ n(h.size) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.females') }} / {{ t('household.males') }}</dt><dd>{{ n(h.females) }} / {{ n(h.males) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.children_under_5') }}</dt><dd>{{ n(h.children_under_5) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.elderly') }}</dt><dd>{{ n(h.elderly) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('household.disabled') }}</dt><dd>{{ n(h.disabled_members) }}</dd></div>
            </dl>
        </div>
        <p v-if="can.reveal" class="mt-1 text-xs text-muted-foreground">{{ t('household.reveal_logged') }}</p>

        <MembersPanel
            :household-id="h.id"
            :members="h.members ?? []"
            :recorded="h.members_recorded"
            :size="h.size"
            :can-edit="can.update"
            :options="memberOptions"
        />

        <div class="mb-2 mt-6 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-medium">{{ t('household.enrolments') }}</h2>
            <form v-if="can.enrol && activeProjects.length" class="flex gap-2" @submit.prevent="enrol">
                <SelectInput v-model="project" class="w-72" :options="activeProjects.map((p) => ({ value: p.ulid, label: `${p.code} — ${p.name}` }))" :placeholder="t('household.enrol')" />
                <Button size="sm" type="submit" :disabled="!project">{{ t('household.enrol') }}</Button>
            </form>
        </div>
        <DataTable>
            <template #head>
                <tr><th>{{ t('nav.projects') }}</th><th>{{ t('ui.status') }}</th><th>{{ t('enrolment.verified_by') }}</th><th>{{ t('enrolment.note') }}</th></tr>
            </template>
            <tr v-for="e in enrolments.data" :key="e.id">
                <td><Link :href="`/projects/${e.project.id}`" class="hover:underline">{{ e.project.code }}</Link> <span class="text-muted-foreground">{{ e.project.name }}</span></td>
                <td><StatusBadge :status="e.status" :label="e.status_label" /></td>
                <td>{{ e.verified_by ?? '—' }} <span v-if="e.decided_by" class="text-muted-foreground">→ {{ e.decided_by }}</span></td>
                <td>{{ e.decision_note ?? '' }}</td>
            </tr>
            <tr v-if="!enrolments.data.length"><td colspan="4" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>

        <h2 class="mb-2 mt-6 font-medium">{{ t('household.receipts') }}</h2>
        <DataTable>
            <template #head>
                <tr><th>{{ t('nav.distributions') }}</th><th>{{ t('distribution.modality') }}</th><th>{{ t('ui.status') }}</th><th>{{ t('audit.time') }}</th></tr>
            </template>
            <tr v-for="r in receipts" :key="r.id">
                <td><Link :href="`/distributions/${r.distribution_id}`" class="hover:underline">{{ r.distribution }}</Link> <span class="text-xs text-muted-foreground">{{ r.project }}</span></td>
                <td>{{ r.modality_label }}</td>
                <td><StatusBadge :status="r.status" :label="r.status_label" /></td>
                <td>{{ dt(r.received_at) }}</td>
            </tr>
            <tr v-if="!receipts.length"><td colspan="4" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>

        <section class="mt-6">
            <h2 class="mb-3 font-semibold">{{ t('history.title') }}</h2>
            <ol class="relative space-y-3 border-s ps-5">
                <li v-for="(e, k) in timeline" :key="k" class="relative text-sm">
                    <span :class="['absolute -start-[1.65rem] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-background', dot[e.tone]]" />
                    <component :is="e.url ? Link : 'span'" :href="e.url ?? undefined" :class="e.url ? 'hover:underline' : ''">{{ t(`history.${e.type}`, e.params) }}</component>
                    <span v-if="e.params.proxy" class="ms-1 text-xs text-muted-foreground">({{ t('history.proxy') }})</span>
                    <span class="block text-xs text-muted-foreground">{{ dt(e.at) }}<template v-if="e.by"> · {{ e.by }}</template></span>
                </li>
            </ol>
            <p v-if="!history.length" class="text-sm text-muted-foreground">{{ t('history.empty') }}</p>
            <button v-if="history.length > 12 && !showAll" class="mt-3 text-sm text-primary hover:underline" @click="showAll = true">{{ t('history.show_all', { count: n(history.length) }) }}</button>
        </section>

        <section v-if="can.erase" class="mt-8 rounded-xl border border-red-200 p-4 text-sm dark:border-red-900">
            <h2 class="font-semibold text-red-700 dark:text-red-300">{{ t('erase.title') }}</h2>
            <p class="mt-1 text-muted-foreground">{{ t('erase.explain') }}</p>
            <Button v-if="!erasing" size="sm" variant="destructive" class="mt-3" @click="erasing = true">{{ t('erase.start') }}</Button>
            <form v-else class="mt-3 grid max-w-xl gap-3" @submit.prevent="erase">
                <label class="grid gap-1">
                    <span>{{ t('erase.channel') }}</span>
                    <select v-model="eraseForm.channel" class="h-9 rounded-md border bg-background px-3">
                        <option v-for="c in ['in_person', 'phone', 'written', 'other']" :key="c" :value="c">{{ t(`erase.channel_${c}`) }}</option>
                    </select>
                </label>
                <label class="grid gap-1">
                    <span>{{ t('erase.type_reference', { reference: h.reference }) }}</span>
                    <Input v-model="eraseForm.confirm_reference" dir="ltr" autocomplete="off" />
                    <span v-if="eraseForm.errors.confirm_reference" class="text-xs text-red-600">{{ eraseForm.errors.confirm_reference }}</span>
                </label>
                <div class="flex gap-2">
                    <Button type="submit" size="sm" variant="destructive" :disabled="eraseForm.processing || eraseForm.confirm_reference !== h.reference">{{ t('erase.confirm') }}</Button>
                    <Button type="button" size="sm" variant="outline" @click="erasing = false">{{ t('ui.cancel') }}</Button>
                </div>
            </form>
        </section>
    </AppLayout>
</template>
