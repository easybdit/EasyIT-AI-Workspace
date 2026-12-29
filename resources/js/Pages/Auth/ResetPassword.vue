<script setup>
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ token: String, email: String });
const t = useT();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <GuestLayout :title="t('Reset password')">
        <form class="space-y-4" @submit.prevent="form.post('/reset-password')">
            <input v-model="form.email" type="email" class="input" required />
            <input v-model="form.password" type="password" class="input" :placeholder="t('New password')" required autocomplete="new-password" />
            <input v-model="form.password_confirmation" type="password" class="input" :placeholder="t('Confirm password')" required autocomplete="new-password" />
            <p v-if="form.errors.email || form.errors.password" class="text-sm text-red-600">{{ form.errors.email || form.errors.password }}</p>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Save new password') }}</button>
        </form>
    </GuestLayout>
</template>
