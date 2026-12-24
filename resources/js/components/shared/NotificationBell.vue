<script setup lang="ts">
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useI18n } from '@/composables/useI18n';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { computed } from 'vue';

type Alert = { id: string; type: string; params: Record<string, string | number>; read: boolean; at: string };
const page = usePage();
const { t, n, dt, dir } = useI18n();
const alerts = computed(() => (page.props.alerts as { unread: number; latest: Alert[] } | null) ?? { unread: 0, latest: [] });
const readAll = () => router.post('/notifications/read-all', {}, { preserveScroll: true, preserveState: true });
</script>

<template>
    <DropdownMenu :dir="dir === 'rtl' ? 'rtl' : 'ltr'">
        <DropdownMenuTrigger class="relative rounded-md p-2 hover:bg-accent" :aria-label="t('nav.notifications')">
            <Bell class="h-5 w-5" />
            <span
                v-if="alerts.unread"
                class="absolute -end-0.5 -top-0.5 min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-4 text-white"
                >{{ n(Math.min(alerts.unread, 99)) }}</span
            >
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-80 p-0" :dir="dir">
            <div class="flex items-center justify-between border-b px-3 py-2 text-sm">
                <span class="font-medium">{{ t('nav.notifications') }}</span>
                <button v-if="alerts.unread" class="text-xs text-primary hover:underline" @click="readAll">{{ t('notify.read_all') }}</button>
            </div>
            <a
                v-for="a in alerts.latest"
                :key="a.id"
                :href="`/notifications/${a.id}/open`"
                :class="['block border-b px-3 py-2 text-sm hover:bg-accent', a.read ? 'text-muted-foreground' : 'bg-primary/5']"
            >
                <div>{{ t(`notify.${a.type}`, a.params) }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">{{ dt(a.at) }}</div>
            </a>
            <p v-if="!alerts.latest.length" class="px-3 py-4 text-center text-sm text-muted-foreground">{{ t('notify.none') }}</p>
            <Link href="/notifications" class="block px-3 py-2 text-center text-xs text-primary hover:underline">{{ t('notify.see_all') }}</Link>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
