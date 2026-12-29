<script setup>
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ checks: Array });
const t = useT();
</script>

<template>
    <AppLayout :title="t('Health')">
        <AdminTabs />
        <div class="space-y-2">
            <div v-for="c in checks" :key="c.name" class="card flex items-center justify-between">
                <span><span :class="c.ok ? 'text-green-600' : 'text-red-600'">{{ c.ok ? '✓' : '✗' }}</span> {{ t(c.name) }}</span>
                <span class="text-sm text-slate-500">{{ c.detail }}</span>
            </div>
        </div>
        <p class="mt-6 text-sm text-slate-500">{{ t('Backups: run php artisan ewu:backup. With the scheduler running, a backup is made every day at 2 AM and the last 7 are kept.') }}</p>
    </AppLayout>
</template>
