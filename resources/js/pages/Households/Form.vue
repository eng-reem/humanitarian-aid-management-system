<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

type Option = { value: string; label: string };
type Geo = Option & { accessible: boolean; localities: Option[] };
type MemberRow = {
    full_name: string;
    sex: string;
    birth_year: number | string;
    relationship: string;
    disability: boolean;
    chronic_illness: boolean;
    pregnant_or_lactating: boolean;
};
const props = defineProps<{
    household: any | null;
    offices: { value: number; label: string }[];
    geography: Geo[];
    shelters: Option[];
    memberOptions: { relationships: Option[]; child_under: number; elderly_from: number };
}>();
const { t } = useI18n();
const page = usePage();
const h = props.household;

const form = useForm({
    office_id: h?.office_id ?? props.offices[0]?.value ?? '',
    head_name: h?.head_name_full ?? '',
    head_gender: h?.head_gender ?? 'f',
    head_birth_year: h?.head_birth_year ?? '',
    phone: '',
    national_id: '',
    governorate: h?.governorate ?? '',
    district: h?.district ?? '',
    address: h?.address ?? '',
    displacement_status: h?.displacement_status ?? 'displaced',
    current_governorate: h?.displacement_status === 'displaced' ? h.current_governorate : '',
    current_locality: h?.displacement_status === 'displaced' ? h.current_locality : '',
    shelter_type: h?.shelter_type ?? '',
    shelter_name: h?.shelter_name ?? '',
    displaced_since: h?.displaced_since ?? '',
    size: h?.size ?? 1,
    females: h?.females ?? 0,
    males: h?.males ?? 0,
    children_under_5: h?.children_under_5 ?? 0,
    elderly: h?.elderly ?? 0,
    disabled_members: h?.disabled_members ?? 0,
    // New households: everyone living with the head, one row each (the head comes from the fields above).
    members: [] as MemberRow[],
    sms_opt_out: h?.sms_opt_out ?? false,
    consent: false,
    confirm_not_duplicate: false,
});
// Locality list depends on the chosen governorate.
const localities = computed(() => props.geography.find((g) => g.value === form.governorate)?.localities ?? []);
watch(
    () => form.governorate,
    () => {
        if (!localities.value.some((l) => l.value === form.district)) form.district = '';
    },
);

// Current location: only governorates people can live in now (Rafah is excluded).
const currentGovernorates = computed(() => props.geography.filter((g) => g.accessible));
const currentLocalities = computed(() => props.geography.find((g) => g.value === form.current_governorate)?.localities ?? []);
watch(
    () => form.current_governorate,
    () => {
        if (!currentLocalities.value.some((l) => l.value === form.current_locality)) form.current_locality = '';
    },
);
// Coming from an inaccessible governorate means the household is displaced.
watch(
    () => form.governorate,
    (g) => {
        if (g && !props.geography.find((x) => x.value === g)?.accessible) form.displacement_status = 'displaced';
    },
);
const displaced = computed(() => form.displacement_status === 'displaced');

// With a member list (new households, or an edited household whose list is complete) counts are computed.
const withMembers = computed(() => !h || h.members_recorded);
const addMember = () =>
    form.members.push({ full_name: '', sex: 'f', birth_year: '', relationship: 'child', disability: false, chronic_illness: false, pregnant_or_lactating: false });
const year = new Date().getFullYear();
const computedCounts = computed(() => {
    const people = [{ sex: form.head_gender, birth_year: Number(form.head_birth_year) || year - 30, disability: false }, ...form.members].map((m) => ({
        ...m,
        age: year - (Number(m.birth_year) || year),
    }));
    return {
        size: people.length,
        females: people.filter((m) => m.sex === 'f').length,
        males: people.filter((m) => m.sex === 'm').length,
        children_under_5: people.filter((m) => m.age < props.memberOptions.child_under).length,
        elderly: people.filter((m) => m.age >= props.memberOptions.elderly_from).length,
        disabled_members: people.filter((m) => m.disability).length,
    };
});
// On edit the counts come from the saved list (changed on the household page); when creating, from the rows above.
const computedCountsShown = computed(() =>
    h
        ? { size: h.size, females: h.females, males: h.males, children_under_5: h.children_under_5, elderly: h.elderly, disabled_members: h.disabled_members }
        : computedCounts.value,
);
const countLabel: Record<string, string> = {
    size: 'household.size',
    females: 'household.females',
    males: 'household.males',
    children_under_5: 'household.children_under_5',
    elderly: 'household.elderly',
    disabled_members: 'household.disabled',
};
const memberError = (i: number, f: string) => (form.errors as Record<string, string>)[`members.${i}.${f}`];

// The server answers with a "possible duplicate" error; the user may confirm and resubmit.
const duplicateWarning = computed(() => String((page.props.flash as any)?.error ?? '').length > 0);

const submit = () => {
    const data = form.transform((d) => {
        const out: Record<string, unknown> = { ...d };
        const counts = ['size', 'females', 'males', 'children_under_5', 'elderly', 'disabled_members'];
        if (!h) {
            // The server computes the counts from the members.
            for (const k of counts) delete out[k];
            out.members = d.members.map((m) => ({ ...m, pregnant_or_lactating: m.sex === 'f' && m.pregnant_or_lactating }));
        } else {
            delete out.members;
            if (h.members_recorded) for (const k of counts) delete out[k];
        }
        if (d.displacement_status === 'resident') {
            // Living at the origin: the server copies the origin into the current location.
            for (const k of ['current_governorate', 'current_locality', 'shelter_name', 'displaced_since']) out[k] = null;
            if (!d.shelter_type) out.shelter_type = null;
        }
        if (h) {
            // On edit, empty phone/ID fields mean "keep the current value".
            if (!d.phone) delete out.phone;
            if (!d.national_id) delete out.national_id;
        }
        return out;
    });
    h ? data.put(`/households/${h.id}`) : data.post('/households');
};
const title = h ? t('household.edit') : t('household.new');
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title: t('nav.households'), href: '/households' }, { title, href: '#' }]">
        <PageHeader :title="title" :subtitle="h?.reference" />
        <form class="grid max-w-3xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="submit">
            <Field :label="t('project.office')" :error="form.errors.office_id"><SelectInput v-model="form.office_id" :options="offices" /></Field>
            <Field :label="t('household.head')" :error="form.errors.head_name"><Input v-model="form.head_name" required /></Field>
            <Field :label="t('household.gender')" :error="form.errors.head_gender">
                <SelectInput v-model="form.head_gender" :options="[{ value: 'f', label: t('household.f') }, { value: 'm', label: t('household.m') }]" />
            </Field>
            <Field :label="t('household.birth_year')" :error="form.errors.head_birth_year"><Input v-model="form.head_birth_year" type="number" required /></Field>
            <Field :label="t('household.phone')" :error="form.errors.phone" :hint="h ? `${h.phone_masked ?? ''} — ${t('household.phone_hint')}` : t('household.phone_hint')">
                <Input v-model="form.phone" dir="ltr" inputmode="tel" placeholder="059X XXX XXX" />
            </Field>
            <Field :label="t('household.national_id')" :error="form.errors.national_id" :hint="h ? `${h.national_id_masked ?? ''} — ${t('household.id_hint')}` : t('household.id_hint')">
                <Input v-model="form.national_id" dir="ltr" inputmode="numeric" maxlength="9" placeholder="XXXXXXXXX" />
            </Field>
            <h3 class="mt-2 border-b pb-1 text-sm font-semibold sm:col-span-2">{{ t('household.origin') }}</h3>
            <Field :label="t('household.origin_governorate')" :error="form.errors.governorate">
                <SelectInput v-model="form.governorate" :options="geography" placeholder="—" />
            </Field>
            <Field :label="t('household.origin_locality')" :error="form.errors.district">
                <SelectInput v-model="form.district" :options="localities" placeholder="—" />
            </Field>

            <h3 class="mt-2 border-b pb-1 text-sm font-semibold sm:col-span-2">{{ t('household.current') }}</h3>
            <Field class="sm:col-span-2" :label="t('household.displacement_status')" :error="form.errors.displacement_status">
                <div class="flex gap-2">
                    <label
                        v-for="s in ['displaced', 'resident']"
                        :key="s"
                        class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm"
                        :class="form.displacement_status === s ? 'border-primary bg-primary/5 font-medium' : ''"
                    >
                        <input v-model="form.displacement_status" type="radio" :value="s" />
                        {{ t(`displacement.${s}`) }}
                    </label>
                </div>
            </Field>
            <template v-if="displaced">
                <Field :label="t('household.current_governorate')" :error="form.errors.current_governorate" :hint="t('household.displaced_hint')">
                    <SelectInput v-model="form.current_governorate" :options="currentGovernorates" placeholder="—" />
                </Field>
                <Field :label="t('household.current_locality')" :error="form.errors.current_locality">
                    <SelectInput v-model="form.current_locality" :options="currentLocalities" placeholder="—" />
                </Field>
                <Field :label="t('household.shelter_type')" :error="form.errors.shelter_type">
                    <SelectInput v-model="form.shelter_type" :options="shelters" placeholder="—" />
                </Field>
                <Field :label="t('household.shelter_name')" :error="form.errors.shelter_name"><Input v-model="form.shelter_name" /></Field>
                <Field :label="t('household.displaced_since')" :error="form.errors.displaced_since"><Input v-model="form.displaced_since" type="date" /></Field>
            </template>
            <Field v-else :label="t('household.shelter_type')" :error="form.errors.shelter_type">
                <SelectInput v-model="form.shelter_type" :options="shelters.filter((s) => ['own_home', 'damaged_home'].includes(s.value))" placeholder="—" />
            </Field>
            <Field class="sm:col-span-2" :label="t('household.address')" :error="form.errors.address"><Input v-model="form.address" /></Field>
            <!-- Members (new household) -->
            <template v-if="!h">
                <h3 class="mt-2 border-b pb-1 text-sm font-semibold sm:col-span-2">{{ t('members.title') }}</h3>
                <p class="-mt-2 text-xs text-muted-foreground sm:col-span-2">{{ t('members.form_hint') }}</p>
                <div v-for="(m, i) in form.members" :key="i" class="grid gap-2 rounded-lg border p-3 sm:col-span-2 sm:grid-cols-12">
                    <label class="grid gap-1 text-xs sm:col-span-4">
                        {{ t('members.name') }}
                        <Input v-model="m.full_name" required />
                        <span v-if="memberError(i, 'full_name')" class="text-red-600">{{ memberError(i, 'full_name') }}</span>
                    </label>
                    <label class="grid gap-1 text-xs sm:col-span-3">
                        {{ t('members.relationship') }}
                        <SelectInput v-model="m.relationship" :options="memberOptions.relationships" />
                    </label>
                    <label class="grid gap-1 text-xs sm:col-span-2">
                        {{ t('members.sex') }}
                        <SelectInput v-model="m.sex" :options="[{ value: 'f', label: t('household.f') }, { value: 'm', label: t('household.m') }]" />
                    </label>
                    <label class="grid gap-1 text-xs sm:col-span-2">
                        {{ t('members.birth_year') }}
                        <Input v-model="m.birth_year" type="number" dir="ltr" required />
                        <span v-if="memberError(i, 'birth_year')" class="text-red-600">{{ memberError(i, 'birth_year') }}</span>
                    </label>
                    <div class="flex items-end justify-end sm:col-span-1">
                        <button type="button" class="text-xs text-red-600 hover:underline" @click="form.members.splice(i, 1)">{{ t('members.remove_row') }}</button>
                    </div>
                    <div class="flex flex-wrap gap-4 text-xs sm:col-span-12">
                        <label class="flex items-center gap-1.5"><input v-model="m.disability" type="checkbox" /> {{ t('members.disability') }}</label>
                        <label class="flex items-center gap-1.5"><input v-model="m.chronic_illness" type="checkbox" /> {{ t('members.chronic') }}</label>
                        <label v-if="m.sex === 'f'" class="flex items-center gap-1.5"><input v-model="m.pregnant_or_lactating" type="checkbox" /> {{ t('members.pregnant') }}</label>
                    </div>
                </div>
                <p v-if="!form.members.length" class="text-sm text-muted-foreground sm:col-span-2">{{ t('members.none_yet') }}</p>
                <div class="sm:col-span-2"><Button type="button" size="sm" variant="outline" @click="addMember">{{ t('members.add') }}</Button></div>
            </template>
            <div v-if="withMembers" class="grid grid-cols-3 gap-2 rounded-lg bg-muted/50 p-3 text-sm sm:col-span-2 sm:grid-cols-6">
                <div v-for="(v, k) in computedCountsShown" :key="k">
                    <div class="text-xs text-muted-foreground">{{ t(countLabel[k]) }}</div>
                    <div class="font-semibold">{{ v }}</div>
                </div>
                <p class="col-span-full text-xs text-muted-foreground">{{ t('members.computed') }}</p>
            </div>
            <div v-else class="grid grid-cols-2 gap-3 sm:col-span-2 sm:grid-cols-6">
                <Field :label="t('household.size')" :error="form.errors.size"><Input v-model="form.size" type="number" min="1" /></Field>
                <Field :label="t('household.females')" :error="form.errors.females"><Input v-model="form.females" type="number" min="0" /></Field>
                <Field :label="t('household.males')" :error="form.errors.males"><Input v-model="form.males" type="number" min="0" /></Field>
                <Field :label="t('household.children_under_5')" :error="form.errors.children_under_5"><Input v-model="form.children_under_5" type="number" min="0" /></Field>
                <Field :label="t('household.elderly')" :error="form.errors.elderly"><Input v-model="form.elderly" type="number" min="0" /></Field>
                <Field :label="t('household.disabled')" :error="form.errors.disabled_members"><Input v-model="form.disabled_members" type="number" min="0" /></Field>
            </div>
            <label class="flex items-start gap-2 text-sm sm:col-span-2">
                <input v-model="form.sms_opt_out" type="checkbox" class="mt-1" />
                <span>{{ t('household.sms_opt_out') }}</span>
            </label>
            <label v-if="!h" class="flex items-start gap-2 text-sm sm:col-span-2">
                <input v-model="form.consent" type="checkbox" class="mt-1" required />
                <span>{{ t('household.consent') }}</span>
            </label>
            <label v-if="!h && duplicateWarning" class="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200 sm:col-span-2">
                <input v-model="form.confirm_not_duplicate" type="checkbox" class="mt-1" />
                <span>{{ t('household.confirm_not_duplicate') }}</span>
            </label>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link :href="h ? `/households/${h.id}` : '/households'">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
    </AppLayout>
</template>
