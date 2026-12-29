<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
const page = usePage();
const flash = computed(() => page.props.flash || {});
</script>

<template>
    <div v-if="flash.success" class="mb-4 rounded-lg bg-green-100 px-4 py-2 text-sm text-green-900 dark:bg-green-900/40 dark:text-green-100">{{ flash.success }}</div>
    <div v-if="flash.error" class="mb-4 rounded-lg bg-red-100 px-4 py-2 text-sm text-red-900 dark:bg-red-900/40 dark:text-red-100">{{ flash.error }}</div>
</template>
