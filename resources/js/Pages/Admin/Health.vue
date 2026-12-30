<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Archive, CheckCircle2, Download, RotateCcw, XCircle } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ checks: Array, backups: { type: Array, default: null } });
const restore = useForm({ file: null, confirm: '' });
const showRestore = ref(false);
const t = useT();
</script>

<template>
    <AppLayout :title="t('Health')">
        <AdminTabs />
        <div class="card divide-y divide-[color:var(--border)] !p-0">
            <div v-for="c in checks" :key="c.name" class="flex items-center gap-3 px-5 py-4">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full" :class="c.ok ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400' : 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400'">
                    <component :is="c.ok ? CheckCircle2 : XCircle" class="h-4 w-4" />
                </span>
                <span class="font-medium">{{ t(c.name) }}</span>
                <span class="ml-auto truncate text-sm text-slate-500">{{ c.detail }}</span>
            </div>
        </div>
        <section v-if="backups" class="card mt-6 space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="flex items-center gap-2 font-semibold"><Archive class="h-4 w-4 text-brand" />{{ t('Backups') }}</h2>
                <button class="btn btn-primary ml-auto" @click="router.post(route('admin.backups.store'), {}, { preserveScroll: true })"><Archive />{{ t('Make a backup now') }}</button>
                <button class="btn btn-ghost" @click="showRestore = !showRestore"><RotateCcw />{{ t('Restore') }}</button>
            </div>
            <p class="text-sm text-slate-500">{{ t('A backup holds all chats, files, settings and users in one zip. One is made every day at 2 AM and the last 7 are kept. Keep APP_KEY from your .env with your backups.') }}</p>
            <div v-for="b in backups" :key="b.name" class="flex items-center gap-3 rounded-xl border border-[color:var(--border)] px-3 py-2 text-sm">
                <span class="font-mono text-xs">{{ b.name }}</span><span class="text-slate-500">{{ b.size_mb }} MB · {{ b.date }}</span>
                <a :href="route('admin.backups.download', b.name)" class="btn btn-ghost ml-auto !py-1 !text-xs"><Download />{{ t('Download') }}</a>
            </div>
            <p v-if="!backups.length" class="text-sm text-slate-500">{{ t('No backups yet.') }}</p>
            <form v-if="showRestore" class="space-y-3 rounded-xl border border-red-300 bg-red-50 p-4 dark:border-red-900/60 dark:bg-red-950/30" @submit.prevent="restore.post(route('admin.backups.restore'), { forceFormData: true })">
                <p class="text-sm font-medium text-red-800 dark:text-red-200">{{ t('Restoring replaces ALL current chats, files, settings and users with the backup. A safety backup of the current data is made first.') }}</p>
                <input type="file" accept=".zip" class="block text-sm" required @change="restore.file = $event.target.files[0]" />
                <label class="block text-sm">{{ t('Type RESTORE to confirm') }}<input v-model="restore.confirm" class="input mt-1 !w-48 font-mono" autocomplete="off" /></label>
                <p v-for="(e, k) in restore.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
                <button class="btn btn-primary !bg-none !bg-red-600" :disabled="restore.processing || restore.confirm !== 'RESTORE'">{{ restore.processing ? t('Restoring…') : t('Restore this backup') }}</button>
            </form>
        </section>
        <p v-else class="mt-6 text-sm text-slate-500">{{ t('Backups: run php artisan easyit:backup. With the scheduler running, a backup is made every day at 2 AM and the last 7 are kept.') }}</p>
    </AppLayout>
</template>
