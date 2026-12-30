<script setup>
import { Link } from '@inertiajs/vue3';
import { Activity, Boxes, HeartPulse, Palette, Plug, ScrollText, Server, Users, UsersRound, Wand2 } from 'lucide-vue-next';
import { useT } from '../composables/useT';
const t = useT();
const tabs = [
    ['Setup', 'admin.setup', Wand2],
    ['Providers', 'admin.providers.index', Server],
    ['Users', 'admin.users.index', Users],
    ['Groups', 'admin.groups.index', UsersRound],
    ['Settings', 'admin.settings.edit', Palette],
    ['MCP tools', 'admin.mcp.index', Plug],
    ['Usage', 'admin.usage.index', Activity],
    ['Audit log', 'admin.audit.index', ScrollText],
    ['Health', 'admin.health', HeartPulse],
];
</script>

<template>
    <div class="mb-8">
        <div class="mb-4 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[color:var(--muted)]">
            <Boxes class="h-3.5 w-3.5" />{{ t('Admin') }}
        </div>
        <nav class="-mx-1 flex gap-1 overflow-x-auto rounded-xl border border-[color:var(--border)] bg-[color:var(--surface-2)] p-1 text-sm">
            <Link v-for="[label, name, icon] in tabs" :key="name" :href="route(name)"
                class="flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 font-medium transition-all"
                :class="route().current(name) ? 'bg-[color:var(--surface)] text-[color:var(--text)] shadow-sm ring-1 ring-[color:var(--border)] dark:bg-[color:var(--surface-3)]' : 'text-[color:var(--muted)] hover:text-[color:var(--text)]'">
                <component :is="icon" class="h-4 w-4" :class="route().current(name) ? 'text-brand' : ''" />
                {{ t(label) }}
            </Link>
        </nav>
    </div>
</template>
