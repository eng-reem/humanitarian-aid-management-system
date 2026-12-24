<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';

defineProps<{
    notifications: { data: { id: string; type: string; params: Record<string, string | number>; read: boolean; at: string }[]; links: any[]; total: number; from: number; to: number };
}>();
const { t, dt } = useI18n();
</script>

<template>
    <Head :title="t('nav.notifications')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.notifications'), href: '/notifications' }]">
        <PageHeader :title="t('nav.notifications')">
            <Button variant="outline" @click="router.post('/notifications/read-all')">{{ t('notify.read_all') }}</Button>
        </PageHeader>
        <div class="divide-y rounded-xl border bg-card">
            <a
                v-for="a in notifications.data"
                :key="a.id"
                :href="`/notifications/${a.id}/open`"
                :class="['flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-accent', a.read ? 'text-muted-foreground' : 'font-medium']"
            >
                <span><span v-if="!a.read" class="me-2 inline-block h-2 w-2 rounded-full bg-primary" />{{ t(`notify.${a.type}`, a.params) }}</span>
                <span class="whitespace-nowrap text-xs text-muted-foreground">{{ dt(a.at) }}</span>
            </a>
            <p v-if="!notifications.data.length" class="p-6 text-center text-muted-foreground">{{ t('notify.none') }}</p>
        </div>
        <Pagination :meta="notifications" />
    </AppLayout>
</template>
