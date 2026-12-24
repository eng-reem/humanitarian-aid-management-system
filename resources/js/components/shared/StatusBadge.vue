<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();
const tone = computed(() => {
    const map: Record<string, string> = {
        active: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        eligible: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        received: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        in_progress: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
        approved: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
        verified: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
        planned: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
        pipeline: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        pending_verification: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        draft: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        listed: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
        closing: 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300',
        absent: 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300',
        ineligible: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        not_verified: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        cancelled: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        // Donor report deadlines
        overdue: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        due_soon: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        upcoming: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
        submitted: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        // Feedback cases (prefixed: "received" means new here, not delivered)
        'f-received': 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        'f-acknowledged': 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
        'f-in_progress': 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
        'f-resolved': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        'f-closed': 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    };
    return map[props.status] ?? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
});
</script>

<template>
    <span :class="['inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium', tone]">{{ label }}</span>
</template>
