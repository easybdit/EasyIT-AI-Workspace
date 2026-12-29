<script setup>
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ servers: Array });
const t = useT();
const form = useForm({ name: '', url: '', auth_header: '' });

function toggleAuto(s, tool) {
    const list = new Set(s.auto_approve || []);
    list.has(tool) ? list.delete(tool) : list.add(tool);
    router.patch(route('admin.mcp.update', s.id), { auto_approve: [...list], enabled: s.enabled }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="t('MCP tools')">
        <AdminTabs />
        <p class="mb-4 text-sm text-slate-500">{{ t('Connect MCP servers (streamable HTTP). Their tools can then be given to assistants. A tool asks the user before it runs unless you tick it as safe to run without asking.') }}</p>
        <form class="card mb-6 grid gap-2 md:grid-cols-4" @submit.prevent="form.post(route('admin.mcp.store'), { onSuccess: () => form.reset() })">
            <input v-model="form.name" class="input" :placeholder="t('Name')" required />
            <input v-model="form.url" class="input md:col-span-2" placeholder="https://example.com/mcp" required />
            <input v-model="form.auth_header" type="password" class="input" :placeholder="t('Authorization header (optional)')" autocomplete="off" />
            <button class="btn btn-primary md:w-max" :disabled="form.processing">{{ t('Connect') }}</button>
        </form>
        <div v-for="s in servers" :key="s.id" class="card mb-3">
            <div class="flex items-center justify-between">
                <div><span class="font-semibold">{{ s.name }}</span> <span class="text-xs text-slate-500">{{ s.url }}</span></div>
                <div class="flex gap-2 text-sm">
                    <button class="btn btn-ghost !py-1" @click="router.post(route('admin.mcp.refresh', s.id))">{{ t('Refresh tools') }}</button>
                    <button class="btn btn-ghost !py-1 text-red-600" @click="router.delete(route('admin.mcp.destroy', s.id))">{{ t('Remove') }}</button>
                </div>
            </div>
            <div class="mt-2 space-y-1 text-sm">
                <label v-for="tool in s.tools || []" :key="tool.name" class="flex items-start gap-2">
                    <input type="checkbox" :checked="(s.auto_approve || []).includes(tool.name)" @change="toggleAuto(s, tool.name)" />
                    <span><b>{{ tool.name }}</b> <span class="text-slate-500">{{ tool.description }}</span></span>
                </label>
                <p v-if="!(s.tools || []).length" class="text-slate-500">{{ t('No tools found yet.') }}</p>
            </div>
        </div>
    </AppLayout>
</template>
