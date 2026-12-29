<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
defineProps({ canRegister: Boolean });
const t = useT();
const form = useForm({ email: '', password: '', remember: false });
</script>

<template>
    <GuestLayout :title="t('Sign in')">
        <form class="space-y-4" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
            <div>
                <label class="mb-1 block text-sm font-medium" for="email">{{ t('Email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" autocomplete="username" required autofocus />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="password">{{ t('Password') }}</label>
                <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
            </div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" /> {{ t('Remember me') }}</label>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Sign in') }}</button>
            <div class="flex justify-between text-sm">
                <Link href="/forgot-password" class="text-brand">{{ t('Forgot password?') }}</Link>
                <Link v-if="canRegister" href="/register" class="text-brand">{{ t('Create account') }}</Link>
            </div>
        </form>
    </GuestLayout>
</template>
