<script setup>
import { ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useT } from '../../composables/useT';
defineProps({ tokens: Array, apiBase: String });
const t = useT();
const page = usePage();
const tokenForm = useForm({ name: '' });
const pw = useForm({ current_password: '', password: '', password_confirmation: '' });
const qr = ref(null);
const codes = ref([]);
const confirmCode = ref('');

async function json(method, url, body) {
    const res = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: body ? JSON.stringify(body) : undefined });
    if (res.status === 423) {
        window.location = '/user/confirm-password';
        return null;
    }
    return res.headers.get('content-type')?.includes('json') ? res.json() : res;
}

async function enable2fa() {
    await json('POST', '/user/two-factor-authentication');
    qr.value = (await json('GET', '/user/two-factor-qr-code'))?.svg;
}

async function confirm2fa() {
    const res = await json('POST', '/user/confirmed-two-factor-authentication', { code: confirmCode.value });
    if (res) {
        codes.value = await json('GET', '/user/two-factor-recovery-codes');
        qr.value = null;
        router.reload();
    }
}
</script>

<template>
    <AppLayout :title="t('Account')">
        <h1 class="mb-6 text-2xl font-semibold">{{ t('Account') }}</h1>

        <section v-if="page.props.usage" class="card mb-6">
            <h2 class="mb-3 font-semibold">{{ t('Your AI use this month') }}</h2>
            <div class="flex items-baseline gap-2"><span class="text-3xl font-semibold tabular-nums">${{ page.props.usage.spent }}</span>
                <span v-if="page.props.usage.limit" class="text-sm text-slate-500">{{ t('of your') }} ${{ page.props.usage.limit }} {{ t('monthly limit') }}</span>
                <span v-else class="text-sm text-slate-500">{{ t('No monthly limit is set for you.') }}</span>
            </div>
            <div v-if="page.props.usage.limit" class="mt-3 h-2 overflow-hidden rounded-full bg-[color:var(--surface-3)]">
                <div class="h-full rounded-full" :class="page.props.usage.percent >= 90 ? 'bg-red-500' : page.props.usage.percent >= 70 ? 'bg-amber-500' : 'bg-brand'" :style="{ width: `${page.props.usage.percent}%` }" />
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ t('Free local models (Ollama) cost nothing and are not counted.') }}</p>
        </section>

        <section class="card mb-6">
            <h2 class="mb-2 font-semibold">{{ t('Two-factor sign-in') }}</h2>
            <p v-if="page.props.auth.user.two_factor" class="text-sm text-green-700">{{ t('Two-factor sign-in is on.') }}</p>
            <div v-else>
                <button v-if="!qr" class="btn btn-primary" @click="enable2fa">{{ t('Turn on two-factor sign-in') }}</button>
                <div v-else class="space-y-2">
                    <p class="text-sm">{{ t('Scan this code with your authenticator app, then enter the 6-digit code.') }}</p>
                    <div class="inline-block bg-white p-2" v-html="qr" />
                    <div class="flex gap-2"><input v-model="confirmCode" class="input !w-40" inputmode="numeric" /><button class="btn btn-primary" @click="confirm2fa">{{ t('Confirm') }}</button></div>
                </div>
            </div>
            <div v-if="codes.length" class="mt-3 text-sm">
                <p class="font-semibold">{{ t('Recovery codes. Keep them somewhere safe:') }}</p>
                <pre class="mt-1 rounded bg-slate-100 p-2 dark:bg-slate-900">{{ codes.join('\n') }}</pre>
            </div>
        </section>

        <section class="card mb-6">
            <h2 class="mb-2 font-semibold">{{ t('Change password') }}</h2>
            <form class="grid gap-2 md:grid-cols-3" @submit.prevent="pw.put('/user/password', { errorBag: 'updatePassword', onSuccess: () => pw.reset() })">
                <input v-model="pw.current_password" type="password" class="input" :placeholder="t('Current password')" autocomplete="current-password" />
                <input v-model="pw.password" type="password" class="input" :placeholder="t('New password')" autocomplete="new-password" />
                <input v-model="pw.password_confirmation" type="password" class="input" :placeholder="t('Confirm password')" autocomplete="new-password" />
                <button class="btn btn-primary md:col-span-3 md:w-max">{{ t('Save') }}</button>
            </form>
        </section>

        <section class="card mb-6">
            <h2 class="mb-1 font-semibold">{{ t('API keys') }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ t('Use these keys with any OpenAI-compatible app. Base URL:') }} <code>{{ apiBase }}</code></p>
            <p v-if="page.props.flash.token" class="mb-3 rounded bg-amber-50 p-2 text-sm dark:bg-amber-900/30">{{ t('Copy this key now. It will not be shown again:') }} <code class="break-all">{{ page.props.flash.token }}</code></p>
            <form class="mb-3 flex gap-2" @submit.prevent="tokenForm.post(route('account.tokens.store'), { onSuccess: () => tokenForm.reset() })">
                <input v-model="tokenForm.name" class="input" :placeholder="t('Key name, for example VS Code')" required />
                <button class="btn btn-primary">{{ t('Create key') }}</button>
            </form>
            <div v-for="tk in tokens" :key="tk.id" class="flex items-center justify-between border-t border-slate-200 py-2 text-sm dark:border-slate-800">
                <span>{{ tk.name }} · …{{ tk.last_four }} <span class="text-slate-500">{{ tk.last_used_at ? t('last used') + ' ' + tk.last_used_at : t('never used') }}</span></span>
                <button class="text-red-600" @click="router.delete(route('account.tokens.destroy', tk.id))">{{ t('Delete') }}</button>
            </div>
        </section>

        <section class="card">
            <h2 class="mb-2 font-semibold">{{ t('Your data') }}</h2>
            <div class="flex gap-2">
                <a class="btn btn-ghost" :href="route('account.export')">{{ t('Download my chats') }}</a>
                <button class="btn btn-ghost text-red-600" @click="confirm(t('Delete all your chats? This cannot be undone.')) && router.delete(route('account.chats.destroy'))">{{ t('Delete all my chats') }}</button>
            </div>
        </section>
    </AppLayout>
</template>
