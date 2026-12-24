<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson, useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    feedback: { data: any };
    timeline: { id: number; type: string; status: string | null; status_label: string | null; body: string | null; user: string | null; at: string }[];
    assignees: { value: number; label: string }[];
    can: { manage: boolean; transitions: string[]; reveal: boolean };
}>();
const { t, d, dt } = useI18n();
const c = computed(() => props.feedback.data);

const post = (url: string, data: Record<string, unknown> = {}, reset?: () => void) =>
    router.post(`/feedback/${c.value.id}/${url}`, data, { preserveScroll: true, onSuccess: () => reset?.() });

const action = reactive({ assignee: '' as string | number, referral: '', note: '', resolution: '', informed: '' as '' | '1' | '0', reason: '' });
const assign = () => action.assignee && post('assign', { user_id: action.assignee }, () => (action.assignee = ''));
const refer = () => action.referral && post('refer', { referred_to: action.referral }, () => (action.referral = ''));
const note = () => action.note && post('notes', { body: action.note }, () => (action.note = ''));
const transition = (name: string) => {
    if (name === 'resolve') return post('resolve', { resolution: action.resolution }, () => (action.resolution = ''));
    if (name === 'close') return post('close', { complainant_informed: action.informed === '' ? null : action.informed === '1', note: action.reason || null });
    if (name === 'reopen') {
        const reason = prompt(t('ui.reason'));
        if (reason) post('reopen', { note: reason });
        return;
    }
    post(name);
};
const has = (name: string) => props.can.transitions.includes(name);

const contact = ref<{ name: string | null; phone: string | null } | null>(null);
const reveal = async () => (contact.value = await postJson(`/feedback/${c.value.id}/reveal`, {}));
const sensitivityTone: Record<string, string> = {
    normal: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    sensitive: 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-200',
    restricted: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
};
const textarea =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring';
</script>

<template>
    <Head :title="c.reference" />
    <AppLayout :breadcrumbs="[{ title: t('nav.feedback'), href: '/feedback' }, { title: c.reference, href: '#' }]">
        <PageHeader :title="c.category_label" :subtitle="`${c.reference} · ${c.office ?? ''}`">
            <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', sensitivityTone[c.sensitivity]]">{{ c.sensitivity_label }}</span>
            <StatusBadge :status="`f-${c.status}`" :label="c.status_label" />
            <Button v-if="has('acknowledge')" size="sm" variant="outline" @click="transition('acknowledge')">{{ t('feedback.acknowledge') }}</Button>
            <Button v-if="has('start')" size="sm" variant="outline" @click="transition('start')">{{ t('feedback.start') }}</Button>
            <Button v-if="has('reopen')" size="sm" variant="outline" @click="transition('reopen')">{{ t('feedback.reopen') }}</Button>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="grid content-start gap-4 lg:col-span-2">
                <div class="rounded-xl border bg-card p-4">
                    <h2 class="mb-2 text-sm font-semibold">{{ t('feedback.description') }}</h2>
                    <p class="whitespace-pre-line text-sm leading-7">{{ c.description }}</p>
                    <div v-if="c.resolution" class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm dark:border-emerald-900 dark:bg-emerald-950">
                        <div class="mb-1 font-semibold">{{ t('feedback.resolution') }}</div>
                        <p class="whitespace-pre-line">{{ c.resolution }}</p>
                        <p v-if="c.complainant_informed !== null" class="mt-2 text-xs text-muted-foreground">
                            {{ t('feedback.informed') }} {{ c.complainant_informed ? t('feedback.informed_yes') : t('feedback.informed_no') }}
                        </p>
                    </div>
                </div>

                <!-- Case handling -->
                <div v-if="can.manage" class="grid gap-3 rounded-xl border bg-card p-4">
                    <div v-if="['received', 'acknowledged', 'in_progress'].includes(c.status)" class="grid gap-2 sm:grid-cols-2">
                        <div class="flex gap-2">
                            <SelectInput v-model="action.assignee" :options="assignees" :placeholder="t('feedback.assignee')" />
                            <Button size="sm" variant="secondary" @click="assign">{{ t('feedback.assign') }}</Button>
                        </div>
                        <div class="flex gap-2">
                            <Input v-model="action.referral" :placeholder="t('feedback.referred_to')" />
                            <Button size="sm" variant="secondary" @click="refer">{{ t('feedback.refer') }}</Button>
                        </div>
                    </div>
                    <div v-if="has('resolve')" class="grid gap-2">
                        <textarea v-model="action.resolution" rows="3" :class="textarea" :placeholder="t('feedback.resolution')" />
                        <div><Button size="sm" @click="transition('resolve')">{{ t('feedback.resolve') }}</Button></div>
                    </div>
                    <div v-if="has('close')" class="flex flex-wrap items-end gap-2">
                        <label class="grid gap-1 text-sm">
                            <span>{{ t('feedback.informed') }}</span>
                            <SelectInput
                                v-model="action.informed"
                                :options="[
                                    { value: '1', label: t('feedback.informed_yes') },
                                    { value: '0', label: t('feedback.informed_no') },
                                ]"
                                placeholder="—"
                                class="w-40"
                            />
                        </label>
                        <Input v-if="action.informed === '0'" v-model="action.reason" :placeholder="t('ui.reason')" class="w-64" />
                        <Button size="sm" @click="transition('close')">{{ t('feedback.close') }}</Button>
                    </div>
                    <div class="flex gap-2">
                        <Input v-model="action.note" :placeholder="t('feedback.note')" />
                        <Button size="sm" variant="outline" @click="note">{{ t('feedback.add_note') }}</Button>
                    </div>
                </div>

                <div class="rounded-xl border bg-card p-4">
                    <h2 class="mb-3 text-sm font-semibold">{{ t('feedback.timeline') }}</h2>
                    <ol class="relative ms-2 border-s ps-4">
                        <li v-for="u in timeline" :key="u.id" class="mb-4">
                            <span class="absolute -start-1.5 mt-1.5 h-3 w-3 rounded-full border bg-background" />
                            <div class="text-xs text-muted-foreground">{{ dt(u.at) }} · {{ u.user ?? '—' }}</div>
                            <div class="text-sm">
                                <span class="font-medium">{{ t(`feedback.update.${u.type}`) }}</span>
                                <span v-if="u.status_label" class="text-muted-foreground"> → {{ u.status_label }}</span>
                            </div>
                            <p v-if="u.body" class="whitespace-pre-line text-sm">{{ u.body }}</p>
                        </li>
                    </ol>
                </div>
            </div>

            <dl class="grid content-start gap-3 rounded-xl border bg-card p-4 text-sm">
                <div><dt class="text-muted-foreground">{{ t('feedback.priority') }}</dt><dd :class="c.priority === 'urgent' ? 'font-semibold text-red-600' : ''">{{ c.priority_label }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('feedback.channel') }}</dt><dd>{{ c.channel_label }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('feedback.received_at') }}</dt><dd>{{ dt(c.created_at) }}<span v-if="c.created_by" class="text-muted-foreground"> · {{ c.created_by }}</span></dd></div>
                <div>
                    <dt class="text-muted-foreground">{{ t('feedback.acknowledge_due') }}</dt>
                    <dd>{{ d(c.acknowledge_due_at) }} <span v-if="c.acknowledgement_late" class="text-xs text-red-600">({{ t('feedback.ack_late') }})</span></dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('feedback.resolve_due') }}</dt>
                    <dd :class="c.overdue ? 'font-semibold text-red-600' : ''">{{ d(c.resolve_due_at) }} <span v-if="c.overdue">({{ t('feedback.overdue') }})</span></dd>
                </div>
                <div><dt class="text-muted-foreground">{{ t('feedback.assignee') }}</dt><dd>{{ c.assignee?.name ?? '—' }}</dd></div>
                <div v-if="c.referred_to"><dt class="text-muted-foreground">{{ t('feedback.referred_to') }}</dt><dd>{{ c.referred_to }}</dd></div>
                <div v-if="c.concerned"><dt class="text-muted-foreground">{{ t('feedback.concerned') }}</dt><dd>{{ c.concerned }}</dd></div>
                <div v-if="c.project"><dt class="text-muted-foreground">{{ t('feedback.project') }}</dt><dd>{{ c.project.code }}</dd></div>
                <div v-if="c.household">
                    <dt class="text-muted-foreground">{{ t('household.reference') }}</dt>
                    <dd><Link :href="`/households/${c.household.id}`" class="font-mono text-xs hover:underline">{{ c.household.reference }}</Link></dd>
                </div>
                <div class="border-t pt-3">
                    <dt class="text-muted-foreground">{{ t('feedback.complainant') }}</dt>
                    <dd v-if="c.anonymous">{{ t('feedback.anonymous') }}</dd>
                    <dd v-else>
                        <template v-if="contact">{{ contact.name ?? '—' }} · <span dir="ltr">{{ contact.phone ?? '—' }}</span></template>
                        <template v-else>
                            {{ c.complainant_name ?? '—' }} · <span dir="ltr" class="font-mono">{{ c.complainant_phone_masked ?? '—' }}</span>
                            <button v-if="can.reveal" class="ms-1 text-xs text-primary underline" :title="t('household.reveal_logged')" @click="reveal">
                                {{ t('feedback.reveal_contact') }}
                            </button>
                        </template>
                    </dd>
                    <dd class="text-xs text-muted-foreground">
                        <template v-if="c.complainant_gender">{{ t(`household.${c.complainant_gender}`) }}</template>
                        <template v-if="c.complainant_age_group"> · {{ t(`age_group.${c.complainant_age_group}`) }}</template>
                        <template v-if="c.governorate_label"> · {{ c.governorate_label }}</template>
                    </dd>
                </div>
            </dl>
        </div>
    </AppLayout>
</template>
