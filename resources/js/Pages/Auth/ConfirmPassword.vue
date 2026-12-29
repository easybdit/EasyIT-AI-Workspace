<script setup>
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const t = useT();
const form = useForm({ password: '' });
</script>

<template>
    <GuestLayout :title="t('Confirm password')">
        <form class="space-y-4" @submit.prevent="form.post('/user/confirm-password')">
            <p class="text-sm">{{ t('Please confirm your password to continue.') }}</p>
            <input v-model="form.password" type="password" class="input" required autocomplete="current-password" />
            <p v-if="form.errors.password" class="text-sm text-red-600">{{ form.errors.password }}</p>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Confirm') }}</button>
        </form>
    </GuestLayout>
</template>
