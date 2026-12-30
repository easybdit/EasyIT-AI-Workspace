<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import { useT } from '../../composables/useT';
const t = useT();
const page = usePage();
const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout :title="t('Reset password')" :subtitle="t('We will help you get back in.')">
        <p v-if="page.props.flash?.success || page.props.status" class="mb-3 text-sm text-green-700">{{ page.props.status }}</p>
        <form class="space-y-4" @submit.prevent="form.post('/forgot-password')">
            <input v-model="form.email" type="email" class="input" :placeholder="t('Email')" required />
            <p v-if="form.errors.email" class="text-sm text-red-600">{{ form.errors.email }}</p>
            <button class="btn btn-primary w-full justify-center" :disabled="form.processing">{{ t('Email me a reset link') }}</button>
        </form>
    </GuestLayout>
</template>
