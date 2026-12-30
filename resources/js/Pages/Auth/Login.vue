<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
defineProps({ canRegister: Boolean });
const t = useT();
const page = usePage();
const form = useForm({ email: '', password: '', remember: false });
</script>

<template>
    <GuestLayout :title="t('Welcome back')" :subtitle="`${t('Sign in to continue to')} ${page.props.brand.name}`">
        <p v-if="page.props.flash?.error" class="mb-5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">{{ t(page.props.flash.error) }}</p>
        <p v-else-if="page.props.flash?.success" class="mb-5 rounded-xl border border-[color:var(--brand-ring)] bg-[color:var(--brand-soft)] p-3.5 text-sm">{{ page.props.flash.success }}</p>
        <form class="space-y-5" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
            <div>
                <label class="mb-1.5 block text-sm font-medium" for="email">{{ t('Email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" autocomplete="username" placeholder="you@example.com" required autofocus />
                <p v-if="form.errors.email" class="mt-1.5 text-sm text-red-600">{{ form.errors.email }}</p>
            </div>
            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label class="block text-sm font-medium" for="password">{{ t('Password') }}</label>
                    <Link href="/forgot-password" class="text-brand text-xs font-medium hover:underline">{{ t('Forgot password?') }}</Link>
                </div>
                <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
            </div>
            <label class="flex items-center gap-2 text-sm text-[color:var(--muted)]"><input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded" /> {{ t('Remember me') }}</label>
            <button class="btn btn-primary w-full justify-center !py-2.5" :disabled="form.processing">{{ t('Sign in') }}<ArrowRight /></button>
            <p v-if="canRegister" class="pt-2 text-center text-sm text-[color:var(--muted)]">
                {{ t('New here?') }} <Link href="/register" class="text-brand font-medium hover:underline">{{ t('Create account') }}</Link>
            </p>
        </form>
    </GuestLayout>
</template>
