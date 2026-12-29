<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ firstUser: Boolean, mode: String });
const t = useT();
const form = useForm({ name: '', email: '', password: '', password_confirmation: '', team_name: '' });
</script>

<template>
    <GuestLayout :title="t('Create account')">
        <p v-if="firstUser" class="mb-4 rounded-lg bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-900/30 dark:text-blue-100">
            {{ t('You are the first user, so you will own this workspace and can add AI providers next.') }}
        </p>
        <form class="space-y-4" @submit.prevent="form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') })">
            <div>
                <label class="mb-1 block text-sm font-medium" for="name">{{ t('Name') }}</label>
                <input id="name" v-model="form.name" class="input" required autofocus />
                <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
            </div>
            <div v-if="firstUser || mode === 'saas'">
                <label class="mb-1 block text-sm font-medium" for="team">{{ t('Organisation name') }}</label>
                <input id="team" v-model="form.team_name" class="input" />
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="email">{{ t('Email') }}</label>
                <input id="email" v-model="form.email" type="email" class="input" required />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="password">{{ t('Password') }}</label>
                <input id="password" v-model="form.password" type="password" class="input" required autocomplete="new-password" />
                <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</p>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="password2">{{ t('Confirm password') }}</label>
                <input id="password2" v-model="form.password_confirmation" type="password" class="input" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Create account') }}</button>
            <p class="text-center text-sm"><Link href="/login" class="text-brand">{{ t('I already have an account') }}</Link></p>
        </form>
    </GuestLayout>
</template>
