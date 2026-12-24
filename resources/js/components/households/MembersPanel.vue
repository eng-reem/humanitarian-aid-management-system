<script setup lang="ts">
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Option = { value: string; label: string };
export type Member = {
    id: string;
    is_head: boolean;
    name: string;
    sex: 'f' | 'm';
    birth_year: number;
    age: number;
    relationship: string;
    relationship_label: string;
    disability: boolean;
    chronic_illness: boolean;
    pregnant_or_lactating: boolean;
    left_at: string | null;
    left_reason_label: string | null;
};
const props = defineProps<{
    householdId: string;
    members: Member[];
    recorded: boolean;
    size: number;
    canEdit: boolean;
    options: { relationships: Option[]; leave_reasons: Option[]; child_under: number; elderly_from: number };
}>();
const { t, n, d } = useI18n();

const living = computed(() => props.members.filter((m) => !m.left_at));
const left = computed(() => props.members.filter((m) => m.left_at));
const showLeft = ref(false);
const base = `/households/${props.householdId}/members`;
const opts = { preserveScroll: true };

// Add or correct one member (the same small form).
const editing = ref<string | 'new' | null>(null);
const blank = { full_name: '', sex: 'f', birth_year: '' as number | string, relationship: 'child', disability: false, chronic_illness: false, pregnant_or_lactating: false };
const form = useForm({ ...blank });
function open(m?: Member) {
    editing.value = m ? m.id : 'new';
    form.clearErrors();
    Object.assign(
        form,
        m
            ? {
                  full_name: m.name,
                  sex: m.sex,
                  birth_year: m.birth_year,
                  relationship: m.is_head ? 'head' : m.relationship,
                  disability: m.disability,
                  chronic_illness: m.chronic_illness,
                  pregnant_or_lactating: m.pregnant_or_lactating,
              }
            : blank,
    );
}
const editingHead = computed(() => props.members.find((m) => m.id === editing.value)?.is_head ?? false);
function save() {
    const done = { ...opts, onSuccess: () => (editing.value = null) };
    const data = form.transform((x) => {
        const out: Record<string, unknown> = { ...x, pregnant_or_lactating: x.sex === 'f' && x.pregnant_or_lactating };
        if (editingHead.value) delete out.relationship;
        return out;
    });
    editing.value === 'new' ? data.post(base, done) : data.put(`${base}/${editing.value}`, done);
}

// Leaving, or becoming head: one small form under the member's row.
const action = ref<{ id: string; kind: 'leave' | 'head' } | null>(null);
const today = new Date().toISOString().slice(0, 10);
const leaveForm = useForm({ reason: 'moved_out', left_at: today });
const headForm = useForm({ former_head_relationship: 'spouse' });
const leave = (id: string) => leaveForm.post(`${base}/${id}/leave`, { ...opts, onSuccess: () => (action.value = null) });
const makeHead = (id: string) => headForm.post(`${base}/${id}/make-head`, { ...opts, onSuccess: () => (action.value = null) });
const complete = () => confirm(t('members.complete_confirm', { count: living.value.length })) && router.post(`${base}/complete`, {}, opts);

const sexLabel = (s: string) => t(`household.${s}`);
const tags = (m: Member) =>
    [
        m.age < props.options.child_under ? t('members.child', { n: props.options.child_under }) : null,
        m.age >= props.options.elderly_from ? t('members.elderly', { n: props.options.elderly_from }) : null,
        m.disability ? t('members.disability') : null,
        m.chronic_illness ? t('members.chronic') : null,
        m.pregnant_or_lactating ? t('members.pregnant') : null,
    ].filter(Boolean) as string[];
</script>

<template>
    <section class="mt-6">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-medium">
                {{ t('members.title') }}
                <span class="ms-1 text-sm font-normal text-muted-foreground">{{ t('members.living', { count: n(living.length) }) }}</span>
            </h2>
            <Button v-if="canEdit && editing === null" size="sm" variant="outline" @click="open()">{{ t('members.add') }}</Button>
        </div>

        <div v-if="!recorded" class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
            <span>{{ t('members.counts_only', { size: n(size) }) }}</span>
            <Button v-if="canEdit && living.length > 1" size="sm" variant="outline" @click="complete">{{ t('members.complete') }}</Button>
        </div>
        <p v-else class="mb-2 text-xs text-muted-foreground">{{ t('members.computed') }}</p>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-xs text-muted-foreground">
                    <tr class="text-start">
                        <th class="p-2 text-start font-medium">{{ t('members.name') }}</th>
                        <th class="p-2 text-start font-medium">{{ t('members.relationship') }}</th>
                        <th class="p-2 text-start font-medium">{{ t('members.sex') }}</th>
                        <th class="p-2 text-start font-medium">{{ t('members.age') }}</th>
                        <th class="p-2 text-start font-medium">{{ t('members.flags') }}</th>
                        <th v-if="canEdit" class="p-2" />
                    </tr>
                </thead>
                <tbody>
                    <template v-for="m in living" :key="m.id">
                        <tr class="border-t">
                            <td class="p-2 font-medium">{{ m.name }}</td>
                            <td class="p-2">
                                <span :class="m.is_head ? 'rounded bg-primary/10 px-1.5 text-primary' : ''">{{ m.relationship_label }}</span>
                            </td>
                            <td class="p-2">{{ sexLabel(m.sex) }}</td>
                            <td class="p-2">{{ n(m.age) }} <span class="text-xs text-muted-foreground">({{ m.birth_year }})</span></td>
                            <td class="p-2">
                                <span v-for="tag in tags(m)" :key="tag" class="me-1 inline-block rounded bg-muted px-1.5 py-0.5 text-xs">{{ tag }}</span>
                            </td>
                            <td v-if="canEdit" class="whitespace-nowrap p-2 text-end text-xs">
                                <button class="text-primary hover:underline" @click="open(m)">{{ t('members.edit') }}</button>
                                <template v-if="!m.is_head">
                                    <button class="ms-3 text-primary hover:underline" @click="action = { id: m.id, kind: 'leave' }">{{ t('members.leave') }}</button>
                                    <button v-if="m.age >= 14" class="ms-3 text-primary hover:underline" @click="action = { id: m.id, kind: 'head' }">
                                        {{ t('members.make_head') }}
                                    </button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="action?.id === m.id" class="bg-muted/30">
                            <td :colspan="canEdit ? 6 : 5" class="p-3">
                                <form v-if="action.kind === 'leave'" class="flex flex-wrap items-end gap-2" @submit.prevent="leave(m.id)">
                                    <label class="grid gap-1 text-xs">
                                        {{ t('members.leave_reason') }}
                                        <SelectInput v-model="leaveForm.reason" class="w-64" :options="options.leave_reasons" />
                                    </label>
                                    <label class="grid gap-1 text-xs">
                                        {{ t('members.left_at') }}
                                        <Input v-model="leaveForm.left_at" type="date" :max="today" class="w-40" />
                                    </label>
                                    <Button size="sm" type="submit" :disabled="leaveForm.processing">{{ t('ui.save') }}</Button>
                                    <Button size="sm" type="button" variant="outline" @click="action = null">{{ t('ui.cancel') }}</Button>
                                    <span v-if="leaveForm.errors.left_at" class="w-full text-xs text-red-600">{{ leaveForm.errors.left_at }}</span>
                                </form>
                                <form v-else class="flex flex-wrap items-end gap-2" @submit.prevent="makeHead(m.id)">
                                    <label class="grid gap-1 text-xs">
                                        {{ t('members.former_head') }}
                                        <SelectInput v-model="headForm.former_head_relationship" class="w-64" :options="options.relationships" />
                                    </label>
                                    <Button size="sm" type="submit" :disabled="headForm.processing">{{ t('members.make_head') }}</Button>
                                    <Button size="sm" type="button" variant="outline" @click="action = null">{{ t('ui.cancel') }}</Button>
                                </form>
                            </td>
                        </tr>
                    </template>
                    <tr v-for="m in showLeft ? left : []" :key="m.id" class="border-t text-muted-foreground">
                        <td class="p-2 line-through">{{ m.name }}</td>
                        <td class="p-2">{{ m.relationship_label }}</td>
                        <td class="p-2">{{ sexLabel(m.sex) }}</td>
                        <td class="p-2">{{ n(m.age) }}</td>
                        <td class="p-2 text-xs" :colspan="canEdit ? 2 : 1">{{ t('members.left', { date: d(m.left_at!), reason: m.left_reason_label ?? '' }) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <button v-if="left.length && !showLeft" class="mt-2 text-sm text-primary hover:underline" @click="showLeft = true">
            {{ t('members.show_left', { count: n(left.length) }) }}
        </button>

        <!-- Add or correct a member -->
        <form v-if="editing !== null" class="mt-3 grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-4" @submit.prevent="save">
            <label class="grid gap-1 text-sm sm:col-span-2">
                {{ t('members.name') }}
                <Input v-model="form.full_name" required />
                <span v-if="form.errors.full_name" class="text-xs text-red-600">{{ form.errors.full_name }}</span>
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('members.sex') }}
                <SelectInput v-model="form.sex" :options="[{ value: 'f', label: t('household.f') }, { value: 'm', label: t('household.m') }]" />
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('members.birth_year') }}
                <Input v-model="form.birth_year" type="number" dir="ltr" required />
                <span v-if="form.errors.birth_year" class="text-xs text-red-600">{{ form.errors.birth_year }}</span>
            </label>
            <label v-if="!editingHead" class="grid gap-1 text-sm sm:col-span-2">
                {{ t('members.relationship') }}
                <SelectInput v-model="form.relationship" :options="options.relationships" />
            </label>
            <p v-else class="text-xs text-muted-foreground sm:col-span-2">{{ t('members.head_note') }}</p>
            <div class="flex flex-wrap items-center gap-4 text-sm sm:col-span-2">
                <label class="flex items-center gap-1.5"><input v-model="form.disability" type="checkbox" /> {{ t('members.disability') }}</label>
                <label class="flex items-center gap-1.5"><input v-model="form.chronic_illness" type="checkbox" /> {{ t('members.chronic') }}</label>
                <label v-if="form.sex === 'f'" class="flex items-center gap-1.5"><input v-model="form.pregnant_or_lactating" type="checkbox" /> {{ t('members.pregnant') }}</label>
            </div>
            <div class="flex gap-2 sm:col-span-4">
                <Button type="submit" size="sm" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button type="button" size="sm" variant="outline" @click="editing = null">{{ t('ui.cancel') }}</Button>
            </div>
        </form>
    </section>
</template>
