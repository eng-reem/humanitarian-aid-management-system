<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useI18n, usePermissions } from '@/composables/useI18n';
import { Link } from '@inertiajs/vue3';
import { ClipboardCheck, FolderKanban, Landmark, Handshake, Search, PhoneCall, Warehouse, Map as MapIcon, MessageSquareText, Home, Languages, LayoutGrid, MessageSquareWarning, PackageOpen, ScrollText, ShieldCheck, Users } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const { t, dir, locale } = useI18n();
const { can } = usePermissions();

// Menu items are hidden when the user lacks the permission; the server enforces it anyway.
const items = computed(() =>
    [
        { title: t('nav.dashboard'), url: '/dashboard', icon: LayoutGrid, perm: null },
        { title: t('nav.projects'), url: '/projects', icon: FolderKanban, perm: 'projects.view' },
        { title: t('nav.grants'), url: '/grants', icon: Landmark, perm: 'projects.view' },
        { title: t('nav.households'), url: '/households', icon: Home, perm: 'beneficiaries.view' },
        { title: t('nav.lookup'), url: '/lookup', icon: Search, perm: 'beneficiaries.lookup' },
        { title: t('nav.enrolments'), url: '/enrolments', icon: ClipboardCheck, perm: 'beneficiaries.view' },
        { title: t('nav.distributions'), url: '/distributions', icon: PackageOpen, perm: 'distributions.view' },
        { title: t('nav.coordination'), url: '/coordination', icon: Handshake, perm: 'coordination.manage' },
        { title: t('nav.monitoring'), url: '/monitoring', icon: PhoneCall, perm: ['monitoring.view', 'monitoring.collect'] },
        { title: t('nav.inventory'), url: '/inventory', icon: Warehouse, perm: 'inventory.view' },
        { title: t('nav.map'), url: '/map', icon: MapIcon, perm: 'reports.view' },
        { title: t('nav.messages'), url: '/messages', icon: MessageSquareText, perm: 'distributions.manage' },
        { title: t('nav.feedback'), url: '/feedback', icon: MessageSquareWarning, perm: 'feedback.create' },
        { title: t('nav.data_quality'), url: '/data-quality', icon: ShieldCheck, perm: 'data_quality.view' },
        { title: t('nav.users'), url: '/users', icon: Users, perm: 'core.users.manage' },
        { title: t('nav.audit'), url: '/audit', icon: ScrollText, perm: 'core.audit.view' },
    ].filter((i) => !i.perm || (Array.isArray(i.perm) ? i.perm.some((p) => can(p)) : can(i.perm))),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset" :side="dir === 'rtl' ? 'right' : 'left'">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/dashboard">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="items" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton as-child>
                        <a :href="`/locale/${locale === 'ar' ? 'en' : 'ar'}`">
                            <Languages />
                            <span>{{ t('ui.language') }}</span>
                        </a>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
