<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

type Q = { key: string; label: string; answers: { value: string; label: string }[] };
const props = defineProps<{
    interview: { id: string; status: string; attempts: number; max_attempts: number; survey: string };
    household: { reference: string; head_name: string; phone: string | null; size: number; location: string };
    distribution: { code: string; modality: string; date: string; location: string; entitlement: string | number | null; cash: boolean };
    questions: Q[];
}>();
const { t, n, d, money } = useI18n();
const form = useForm({
    outcome: 'completed', method: 'phone', comment: '', payment_details: '',
    answers: Object.fromEntries(props.questions.map((q) => [q.key, ''])) as Record<string, string>,
});
const complete = computed(() => props.questions.every((q) => form.answers[q.key]));
const send = (outcome: string) => {
    form.outcome = outcome;
    form.post(`/monitoring/interviews/${props.interview.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('pdm.interview')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.monitoring'), href: '/monitoring' }, { title: distribution.code, href: `/monitoring/${interview.survey}` }, { title: household.reference, href: '#' }]">
        <PageHeader :title="`${t('pdm.interview')} · ${household.reference}`" :subtitle="t('pdm.attempt_of', { n: n(interview.attempts + 1), max: n(interview.max_attempts) })" />

        <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <form class="space-y-4" @submit.prevent="send('completed')">
                <div class="rounded-xl border bg-card p-4 text-sm">
                    <p class="font-medium">{{ t('pdm.intro_title') }}</p>
                    <p class="mt-1 text-muted-foreground">{{ t('pdm.intro_text', { code: distribution.code }) }}</p>
                    <div class="mt-3 flex gap-4">
                        <label v-for="m in ['phone', 'visit']" :key="m" class="flex items-center gap-1.5"><input v-model="form.method" type="radio" :value="m" />{{ t(`pdm.method.${m}`) }}</label>
                    </div>
                </div>
                <fieldset v-for="(q, i) in questions" :key="q.key" class="rounded-xl border bg-card p-4 text-sm">
                    <legend class="px-1 font-medium">{{ i + 1 }}. {{ q.label }}</legend>
                    <div class="mt-1 flex flex-wrap gap-2">
                        <label v-for="a in q.answers" :key="a.value" :class="['cursor-pointer rounded-md border px-3 py-1.5', form.answers[q.key] === a.value ? 'border-primary bg-primary/10 font-medium' : 'hover:bg-accent']">
                            <input v-model="form.answers[q.key]" type="radio" :value="a.value" class="sr-only" />{{ a.label }}
                        </label>
                    </div>
                    <span class="text-xs text-red-600">{{ form.errors[`answers.${q.key}`] }}</span>
                    <div v-if="q.key === 'asked_to_pay' && form.answers.asked_to_pay === 'yes'" class="mt-3 rounded-md bg-red-50 p-3 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-200">
                        <p>{{ t('pdm.fraud_hint') }}</p>
                        <textarea v-model="form.payment_details" rows="2" maxlength="1000" class="mt-2 w-full rounded-md border bg-background px-2 py-1.5 text-sm" :placeholder="t('pdm.payment_details')" />
                    </div>
                </fieldset>
                <div class="rounded-xl border bg-card p-4 text-sm">
                    <label class="grid gap-1">{{ t('pdm.comment') }}
                        <textarea v-model="form.comment" rows="3" maxlength="1000" class="rounded-md border bg-background px-2 py-1.5" />
                        <span class="text-xs text-muted-foreground">{{ t('pdm.comment_hint') }}</span>
                    </label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" :disabled="!complete || form.processing">{{ t('pdm.save_completed') }}</Button>
                    <Button type="button" variant="outline" :disabled="form.processing" @click="send('unreachable')">{{ t('pdm.save_unreachable') }}</Button>
                    <Button type="button" variant="ghost" :disabled="form.processing" @click="send('refused')">{{ t('pdm.save_refused') }}</Button>
                </div>
            </form>

            <aside class="h-fit space-y-2 rounded-xl border bg-card p-4 text-sm lg:sticky lg:top-4">
                <p class="text-xs text-muted-foreground">{{ t('pdm.call') }}</p>
                <p class="font-medium">{{ household.head_name }}</p>
                <p dir="ltr" class="text-start font-mono text-lg">{{ household.phone ?? '—' }}</p>
                <p class="text-xs text-muted-foreground">{{ household.location }} · {{ t('report.individuals') }}: {{ n(household.size) }}</p>
                <hr />
                <p class="text-xs text-muted-foreground">{{ t('pdm.what_they_got') }}</p>
                <p>{{ distribution.modality }} · {{ d(distribution.date) }}</p>
                <p>{{ distribution.cash ? money(Number(distribution.entitlement)) : `${n(Number(distribution.entitlement))} ×` }}</p>
                <p class="text-xs text-muted-foreground">{{ distribution.location }}</p>
            </aside>
        </div>
    </AppLayout>
</template>
