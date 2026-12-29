<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ logs: Object });
const t = useT();
</script>

<template>
    <AppLayout :title="t('Audit log')">
        <AdminTabs />
        <div class="mb-3 text-right"><a class="btn btn-ghost" :href="route('admin.audit.export')">{{ t('Download CSV') }}</a></div>
        <table class="w-full text-sm">
            <thead class="text-left text-slate-500"><tr><th class="py-2">{{ t('Time') }}</th><th>{{ t('Who') }}</th><th>{{ t('Action') }}</th><th>{{ t('Target') }}</th></tr></thead>
            <tbody>
                <tr v-for="l in logs.data" :key="l.id" class="border-t border-slate-200 dark:border-slate-800">
                    <td class="py-1 text-xs">{{ new Date(l.created_at).toLocaleString() }}</td><td>{{ l.user?.name }}</td><td>{{ l.action }}</td><td>{{ l.target }}</td>
                </tr>
            </tbody>
        </table>
        <div class="mt-4 flex gap-2"><Link v-for="link in logs.links" :key="link.label" :href="link.url || '#'" class="rounded px-2 py-1 text-sm" :class="link.active ? 'bg-brand text-white' : ''" v-html="link.label" /></div>
    </AppLayout>
</template>
