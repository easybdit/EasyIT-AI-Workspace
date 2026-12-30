<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ firstUser: Boolean, mode: String, invite: { type: Object, default: null }, needsApproval: Boolean, setupCodeRequired: Boolean, setupCode: { type: String, default: '' } });
const t = useT();
const form = useForm({ name: '', email: '', password: '', password_confirmation: '', team_name: '', invite: props.invite?.token || '', setup_code: props.setupCode || '' });
</script>

<template>
    <GuestLayout :title="t('Create your account')" :subtitle="t('It takes less than a minute.')">
        <p v-if="invite && invite.usable" class="mb-6 rounded-xl border border-[color:var(--brand-ring)] bg-[color:var(--brand-soft)] p-3.5 text-sm">{{ t('You were invited to join') }} <b>{{ invite.team }}</b>.</p>
        <p v-else-if="invite" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">{{ t('This invite link has expired or was used up. Ask for a new one.') }}</p>
        <p v-else-if="needsApproval" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100">{{ t('An admin will approve your account before you can start.') }}</p>
        <p v-if="firstUser" class="mb-6 rounded-xl border border-[color:var(--brand-ring)] bg-[color:var(--brand-soft)] p-3.5 text-sm">
            {{ t('You are the first user, so you will own this workspace and can add AI providers next.') }}
        </p>
        <form class="space-y-4" @submit.prevent="form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') })">
            <div v-if="setupCodeRequired">
                <label class="mb-1.5 block text-sm font-medium" for="setup_code">{{ t('Setup code') }}</label>
                <input id="setup_code" v-model="form.setup_code" class="input font-mono uppercase" required autocomplete="off" placeholder="ABCD-1234" />
                <p class="mt-1 text-xs text-slate-500">{{ t('The installer showed this code. To see it again, run: php artisan easyit:setup-code') }}</p>
                <p v-if="form.errors.setup_code" class="mt-1 text-sm text-red-600">{{ form.errors.setup_code }}</p>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium" for="name">{{ t('Name') }}</label>
                <input id="name" v-model="form.name" class="input" required autofocus />
                <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
            </div>
            <div v-if="firstUser || mode === 'saas'">
                <label class="mb-1.5 block text-sm font-medium" for="team">{{ t('Organisation name') }}</label>
                <input id="team" v-model="form.team_name" class="input" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium" for="email">{{ t('Email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" required />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium" for="password">{{ t('Password') }}</label>
                <input id="password" v-model="form.password" type="password" class="input" required autocomplete="new-password" />
                <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</p>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium" for="password2">{{ t('Confirm password') }}</label>
                <input id="password2" v-model="form.password_confirmation" type="password" class="input" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary w-full justify-center !py-2.5" :disabled="form.processing">{{ t('Create account') }}</button>
            <p class="text-center text-sm"><Link href="/login" class="text-brand">{{ t('I already have an account') }}</Link></p>
        </form>
    </GuestLayout>
</template>
