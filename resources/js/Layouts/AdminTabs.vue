<script setup>
import { Link } from '@inertiajs/vue3';
import { useT } from '../composables/useT';
const t = useT();
const tabs = [
    ['Providers', 'admin.providers.index'],
    ['Users', 'admin.users.index'],
    ['Settings', 'admin.settings.edit'],
    ['MCP tools', 'admin.mcp.index'],
    ['Usage', 'admin.usage.index'],
    ['Audit log', 'admin.audit.index'],
];
</script>

<template>
    <nav class="mb-6 flex flex-wrap gap-1 border-b border-slate-200 pb-2 text-sm dark:border-slate-800">
        <Link v-for="[label, name] in tabs" :key="name" :href="route(name)"
            class="rounded-lg px-3 py-1.5" :class="route().current(name) ? 'bg-brand text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-900'">
            {{ t(label) }}
        </Link>
    </nav>
</template>
