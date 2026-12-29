<script setup>
import { computed, watchEffect } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
defineProps({ title: { type: String, default: '' } });
const page = usePage();
const brand = computed(() => page.props.brand);
watchEffect(() => {
    if (typeof document !== 'undefined') document.documentElement.style.setProperty('--brand', brand.value?.primary_color || '#2563eb');
});
</script>

<template>
    <Head :title="title ? `${title} · ${brand.name}` : brand.name" />
    <div class="grid min-h-screen place-items-center px-4">
        <div class="w-full max-w-sm">
            <div class="mb-6 text-center">
                <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="mx-auto mb-3 h-12 w-auto" />
                <div v-else class="bg-brand mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl text-xl font-bold text-white">{{ brand.name.charAt(0) }}</div>
                <h1 class="text-xl font-semibold">{{ brand.name }}</h1>
                <p v-if="brand.login_text" class="mt-1 text-sm text-slate-500">{{ brand.login_text }}</p>
            </div>
            <div class="card bg-white dark:bg-slate-900"><slot /></div>
        </div>
    </div>
</template>
