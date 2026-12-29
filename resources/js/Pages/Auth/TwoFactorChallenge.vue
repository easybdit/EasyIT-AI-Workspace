<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const t = useT();
const recovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
</script>

<template>
    <GuestLayout :title="t('Two-factor check')">
        <form class="space-y-4" @submit.prevent="form.post('/two-factor-challenge')">
            <p class="text-sm">{{ recovery ? t('Enter one of your recovery codes.') : t('Enter the 6-digit code from your authenticator app.') }}</p>
            <input v-if="!recovery" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" class="input" autofocus />
            <input v-else v-model="form.recovery_code" class="input" autocomplete="one-time-code" />
            <p v-if="form.errors.code || form.errors.recovery_code" class="text-sm text-red-600">{{ form.errors.code || form.errors.recovery_code }}</p>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Continue') }}</button>
            <button type="button" class="text-brand text-sm" @click="recovery = !recovery">{{ recovery ? t('Use an app code') : t('Use a recovery code') }}</button>
        </form>
    </GuestLayout>
</template>
