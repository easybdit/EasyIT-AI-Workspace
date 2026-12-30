<script setup>
import { router } from '@inertiajs/vue3';
import { Clock, LogOut, RefreshCw } from 'lucide-vue-next';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
defineProps({ team: String });
const t = useT();
</script>

<template>
    <GuestLayout :title="t('Waiting for approval')" :subtitle="team ? `${t('An admin of')} ${team} ${t('will let you in soon.')}` : t('An admin will let you in soon.')">
        <div class="rounded-2xl border border-[color:var(--border)] bg-[color:var(--surface)] p-5 text-sm shadow-sm">
            <div class="mb-3 grid h-11 w-11 place-items-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-950/50"><Clock class="h-5 w-5" /></div>
            <p>{{ t('Your account is made. You can start chatting as soon as an admin approves it. You can close this page and come back later.') }}</p>
        </div>
        <div class="mt-6 flex gap-2">
            <button class="btn btn-primary" @click="router.reload()"><RefreshCw />{{ t('Check again') }}</button>
            <button class="btn btn-ghost" @click="router.post('/logout')"><LogOut />{{ t('Sign out') }}</button>
        </div>
    </GuestLayout>
</template>
