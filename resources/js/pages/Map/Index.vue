<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

type Point = {
    locality: string; label: string; governorate: string; lat: number; lng: number;
    households: number | null; individuals: number | null; displaced: number | null; tents: number | null;
    with_children: number | null; assisted_pct: number | null; suppressed: boolean;
};
const props = defineProps<{ points: Point[]; by: 'current' | 'origin'; centre: [number, number]; inaccessible: string[]; minCount: number }>();
const { t, n } = useI18n();

// What the circle colour shows.
const layer = ref<'households' | 'tents' | 'assisted'>('households');
const el = ref<HTMLElement>();
let map: L.Map | null = null;
let group: L.LayerGroup | null = null;

const max = computed(() => Math.max(1, ...props.points.map((p) => p.households ?? 0)));
const colour = (p: Point) => {
    if (p.suppressed) return '#9ca3af';
    if (layer.value === 'assisted') return (p.assisted_pct ?? 0) >= 60 ? '#059669' : (p.assisted_pct ?? 0) >= 30 ? '#d97706' : '#dc2626';
    if (layer.value === 'tents') {
        const share = (p.tents ?? 0) / (p.households || 1);
        return share >= 0.5 ? '#b91c1c' : share >= 0.2 ? '#ea580c' : '#2563eb';
    }
    return '#2563eb';
};
const tooltip = (p: Point) =>
    p.suppressed
        ? `<b>${p.label}</b><br>${t('map.suppressed', { min: props.minCount })}`
        : `<b>${p.label}</b> · ${p.governorate}<br>${t('map.households')}: ${n(p.households!)} (${n(p.individuals!)} ${t('map.individuals')})<br>` +
          `${t('displacement.displaced')}: ${n(p.displaced!)} · ${t('map.tents')}: ${n(p.tents!)}<br>` +
          `${t('map.with_children')}: ${n(p.with_children!)}<br>${t('map.assisted')}: ${n(p.assisted_pct!)}%`;

function draw() {
    if (!map) return;
    group?.remove();
    group = L.layerGroup(
        props.points.map((p) =>
            L.circleMarker([p.lat, p.lng], {
                radius: p.suppressed ? 5 : 6 + 22 * Math.sqrt((p.households ?? 0) / max.value),
                color: colour(p), fillColor: colour(p), fillOpacity: 0.45, weight: 1.5,
            }).bindTooltip(tooltip(p), { direction: 'top' }),
        ),
    ).addTo(map);
}

onMounted(() => {
    map = L.map(el.value!, { zoomControl: true, attributionControl: true }).setView(props.centre, 11);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 16, attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);
    draw();
});
onBeforeUnmount(() => map?.remove());
watch([layer, () => props.points], draw);

const totals = computed(() => props.points.reduce((s, p) => ({ households: s.households + (p.households ?? 0), tents: s.tents + (p.tents ?? 0) }), { households: 0, tents: 0 }));
const switchBy = (by: string) => router.get('/map', { by }, { preserveState: true, preserveScroll: true, replace: true });
const top = computed(() => [...props.points].filter((p) => !p.suppressed).sort((a, b) => (b.households ?? 0) - (a.households ?? 0)).slice(0, 8));
</script>

<template>
    <Head :title="t('nav.map')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.map'), href: '/map' }]">
        <PageHeader :title="t('nav.map')" :subtitle="t('map.subtitle')" />

        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <div class="inline-flex overflow-hidden rounded-md border">
                <button v-for="b in ['current', 'origin']" :key="b" :class="['px-3 py-1.5', by === b ? 'bg-primary text-primary-foreground' : 'hover:bg-accent']" @click="switchBy(b)">
                    {{ t(`map.by_${b}`) }}
                </button>
            </div>
            <div class="inline-flex overflow-hidden rounded-md border">
                <button v-for="l in ['households', 'tents', 'assisted'] as const" :key="l" :class="['px-3 py-1.5', layer === l ? 'bg-secondary font-medium' : 'hover:bg-accent']" @click="layer = l">
                    {{ t(`map.layer_${l}`) }}
                </button>
            </div>
            <span class="text-muted-foreground">{{ n(totals.households) }} {{ t('map.households') }} · {{ n(totals.tents) }} {{ t('map.tents') }}</span>
        </div>

        <div class="grid gap-4 lg:grid-cols-[1fr_18rem]">
            <div dir="ltr" ref="el" class="z-0 h-[32rem] rounded-xl border" />
            <div class="space-y-3 text-sm">
                <div class="rounded-xl border bg-card p-3">
                    <p class="mb-2 font-medium">{{ t('map.legend') }}</p>
                    <p v-if="layer === 'households'" class="text-muted-foreground">{{ t('map.legend_households') }}</p>
                    <ul v-else-if="layer === 'tents'" class="space-y-1">
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-red-700" />≥ 50%</li>
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-orange-600" />20–49%</li>
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-blue-600" />&lt; 20%</li>
                    </ul>
                    <ul v-else class="space-y-1">
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-emerald-600" />≥ 60%</li>
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-amber-600" />30–59%</li>
                        <li><span class="me-2 inline-block h-3 w-3 rounded-full bg-red-600" />&lt; 30%</li>
                    </ul>
                    <p class="mt-2 text-xs text-muted-foreground"><span class="me-1 inline-block h-2.5 w-2.5 rounded-full bg-gray-400" />{{ t('map.suppressed', { min: minCount }) }}</p>
                    <p v-if="by === 'current' && inaccessible.length" class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ t('map.inaccessible', { list: inaccessible.join('، ') }) }}</p>
                </div>
                <div class="rounded-xl border bg-card p-3">
                    <p class="mb-2 font-medium">{{ t('map.top') }}</p>
                    <ol class="space-y-1">
                        <li v-for="p in top" :key="p.locality" class="flex justify-between gap-2">
                            <span>{{ p.label }}</span><span class="tabular-nums text-muted-foreground">{{ n(p.households!) }}</span>
                        </li>
                    </ol>
                </div>
                <p class="text-xs text-muted-foreground">{{ t('map.privacy') }}</p>
            </div>
        </div>
    </AppLayout>
</template>
