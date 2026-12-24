<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson, useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

type Recipient = { id: string; ref: string; name: string; size: number; received: boolean; code_hash: string | null };
type Item = { ref: string; recipient: string; at: string; proxy: string | null; state: 'pending' | 'ok' | 'failed'; message?: string };

const props = defineProps<{
    pack: {
        id: string; code: string; title: string; location: string; date: string; status: string; cash: boolean;
        entitlement: number; expires: string | null; salt: string; generated_at: string; recipients: Recipient[];
    };
}>();
const { t, n, d, dt, money } = useI18n();
const key = `aid.offline.${props.pack.id}`;

// Receipts recorded on this device, kept in the browser until they are synced and cleared.
const queue = ref<Item[]>(JSON.parse(localStorage.getItem(key) ?? '[]'));
const save = () => localStorage.setItem(key, JSON.stringify(queue.value));
const online = ref(navigator.onLine);
const syncing = ref(false);
const notice = ref('');
const search = ref('');
const code = ref('');
const proxy = reactive<Record<string, string>>({});
const ready = ref(false); // page and assets stored for offline use

const local = computed(() => new Map(queue.value.filter((i) => i.state !== 'failed').map((i) => [i.recipient, i])));
const stateOf = (r: Recipient) => (r.received ? 'server' : local.value.has(r.id) ? (local.value.get(r.id)!.state === 'ok' ? 'synced' : 'pending') : 'todo');
const pending = computed(() => queue.value.filter((i) => i.state === 'pending'));
const done = computed(() => props.pack.recipients.filter((r) => stateOf(r) !== 'todo').length);
const stale = computed(() => Date.now() - new Date(props.pack.generated_at).getTime() > 24 * 3600 * 1000);
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.pack.recipients.filter((r) => !q || r.ref.toLowerCase().includes(q) || r.name.toLowerCase().includes(q)).slice(0, 60);
});

function record(r: Recipient) {
    if (stateOf(r) !== 'todo') return;
    queue.value.push({ ref: crypto.randomUUID(), recipient: r.id, at: new Date().toISOString(), proxy: proxy[r.id]?.trim() || null, state: 'pending' });
    save();
    notice.value = t('offline.recorded', { ref: r.ref });
    if (online.value) sync();
}

async function sha256(text: string) {
    const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
}
async function redeem() {
    const normalised = code.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (!normalised) return;
    const hash = await sha256(props.pack.salt + normalised);
    const r = props.pack.recipients.find((x) => x.code_hash === hash);
    if (!r) {
        notice.value = t('errors.invalid_code');
    } else if (stateOf(r) !== 'todo') {
        notice.value = t('errors.receipt_already_recorded');
    } else if (confirm(t('offline.confirm_cash', { ref: r.ref, name: r.name, amount: money(props.pack.entitlement, 'ILS') }))) {
        record(r);
    }
    code.value = '';
}

async function sync() {
    if (!pending.value.length || syncing.value) return;
    syncing.value = true;
    try {
        const res = await postJson<{ results: { ref: string; result: string; message?: string }[] }>(`/distributions/${props.pack.id}/offline/sync`, {
            items: pending.value.map(({ ref, recipient, at, proxy }) => ({ ref, recipient, at, proxy })),
        });
        for (const r of res.results) {
            const item = queue.value.find((i) => i.ref === r.ref);
            if (item) Object.assign(item, r.result === 'ok' ? { state: 'ok' } : { state: 'failed', message: r.message ?? r.result });
        }
        save();
        const failed = res.results.filter((r) => r.result !== 'ok').length;
        notice.value = failed ? t('offline.synced_with_errors', { failed: n(failed) }) : t('offline.synced');
    } catch (e) {
        notice.value = String(e).match(/HTTP (401|419)/) ? t('offline.sign_in_again') : t('offline.sync_failed');
    } finally {
        syncing.value = false;
    }
}
function clearDevice() {
    if (pending.value.length || !confirm(t('offline.clear_confirm'))) return;
    localStorage.removeItem(key);
    queue.value = [];
}

// Keep this page and the files it uses in the browser so it opens without a connection.
async function storeForOffline() {
    if (!('serviceWorker' in navigator) || !('caches' in window)) return;
    try {
        await navigator.serviceWorker.register('/sw.js');
        const cache = await caches.open('aid-offline-v1');
        const assets = performance.getEntriesByType('resource').map((e) => e.name).filter((u) => new URL(u).pathname.startsWith('/build/'));
        await cache.addAll([...new Set(assets)]);
        const page = await fetch(location.pathname, { credentials: 'same-origin' });
        if (page.ok) await cache.put(location.pathname, page);
        ready.value = true;
    } catch {
        ready.value = false;
    }
}
const up = () => {
    online.value = true;
    sync();
};
const down = () => (online.value = false);
onMounted(() => {
    window.addEventListener('online', up);
    window.addEventListener('offline', down);
    if (online.value) {
        storeForOffline();
        sync();
    }
});
onBeforeUnmount(() => {
    window.removeEventListener('online', up);
    window.removeEventListener('offline', down);
});
</script>

<template>
    <Head :title="`${t('offline.title')} · ${pack.code}`" />
    <AppLayout :breadcrumbs="[{ title: t('nav.distributions'), href: '/distributions' }, { title: pack.code, href: `/distributions/${pack.id}` }, { title: t('offline.title'), href: '#' }]">
        <PageHeader :title="t('offline.title')" :subtitle="`${pack.code} · ${pack.title} · ${pack.location} · ${d(pack.date)}`">
            <span :class="['rounded-full px-3 py-1 text-xs font-medium', online ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200']">
                {{ online ? t('offline.online') : t('offline.offline') }}
            </span>
        </PageHeader>

        <div class="mb-4 grid gap-2 text-sm">
            <p class="text-muted-foreground">{{ t('offline.explain') }}</p>
            <p v-if="ready" class="text-emerald-700 dark:text-emerald-300">{{ t('offline.ready') }}</p>
            <p v-if="stale" class="rounded-md bg-amber-50 px-3 py-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{{ t('offline.stale', { at: dt(pack.generated_at) }) }}</p>
            <p v-if="pack.status !== 'in_progress'" class="rounded-md bg-amber-50 px-3 py-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{{ t('offline.not_started') }}</p>
        </div>

        <div class="mb-4 grid grid-cols-3 gap-3 text-center text-sm">
            <div class="rounded-xl border bg-card p-3"><div class="text-2xl font-semibold tabular-nums"><span dir="ltr">{{ n(done) }} / {{ n(pack.recipients.length) }}</span></div>{{ t('offline.served') }}</div>
            <div class="rounded-xl border bg-card p-3"><div class="text-2xl font-semibold tabular-nums">{{ n(pending.length) }}</div>{{ t('offline.waiting_sync') }}</div>
            <div class="rounded-xl border bg-card p-3">
                <div class="text-2xl font-semibold">{{ pack.cash ? money(pack.entitlement, 'ILS') : n(pack.entitlement) }}</div>{{ t('offline.each') }}
            </div>
        </div>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <Button :disabled="!online || !pending.length || syncing" @click="sync">{{ syncing ? t('offline.syncing') : t('offline.sync_now') }}</Button>
            <Button variant="outline" :disabled="!!pending.length || !queue.length" @click="clearDevice">{{ t('offline.clear') }}</Button>
            <Link :href="`/distributions/${pack.id}`" class="text-sm text-primary hover:underline">{{ t('offline.back') }}</Link>
        </div>
        <p v-if="notice" class="mb-4 rounded-md bg-muted px-3 py-2 text-sm" role="status">{{ notice }}</p>

        <form v-if="pack.cash" class="mb-4 flex max-w-md gap-2" autocomplete="off" @submit.prevent="redeem">
            <Input v-model="code" dir="ltr" class="font-mono uppercase" :placeholder="t('offline.code')" />
            <Button type="submit">{{ t('offline.check_code') }}</Button>
        </form>

        <Input v-model="search" class="mb-3 max-w-md" :placeholder="t('offline.search')" />
        <ul class="divide-y rounded-xl border bg-card text-sm">
            <li v-for="r in shown" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 p-3">
                <div>
                    <span class="font-mono text-xs text-muted-foreground">{{ r.ref }}</span>
                    <span class="ms-2 font-medium">{{ r.name }}</span>
                    <span class="ms-2 text-xs text-muted-foreground">{{ t('report.individuals') }}: {{ n(r.size) }}</span>
                </div>
                <span v-if="stateOf(r) === 'server'" class="text-xs text-muted-foreground">{{ t('offline.state.server') }}</span>
                <span v-else-if="stateOf(r) === 'synced'" class="text-xs text-emerald-700 dark:text-emerald-300">{{ t('offline.state.synced') }}</span>
                <span v-else-if="stateOf(r) === 'pending'" class="text-xs text-amber-700 dark:text-amber-300">{{ t('offline.state.pending') }}</span>
                <div v-else-if="!pack.cash" class="flex items-center gap-2">
                    <Input v-model="proxy[r.id]" class="h-8 w-40" :placeholder="t('offline.proxy')" />
                    <Button size="sm" @click="record(r)">{{ t('offline.handed_over') }}</Button>
                </div>
            </li>
        </ul>
        <p v-if="pack.recipients.length > shown.length" class="mt-2 text-xs text-muted-foreground">{{ t('offline.refine') }}</p>

        <section v-if="queue.some((i) => i.state === 'failed')" class="mt-6 rounded-xl border border-red-200 p-4 text-sm dark:border-red-900">
            <h2 class="mb-2 font-medium text-red-700 dark:text-red-300">{{ t('offline.rejected') }}</h2>
            <ul class="space-y-1">
                <li v-for="i in queue.filter((x) => x.state === 'failed')" :key="i.ref">
                    {{ pack.recipients.find((r) => r.id === i.recipient)?.ref }} · {{ dt(i.at) }}: {{ i.message }}
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
