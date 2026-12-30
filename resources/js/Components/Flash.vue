<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next';
const page = usePage();
const flash = computed(() => page.props.flash || {});
</script>

<template>
    <div v-if="flash.success" class="animate-fade-up mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100">
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />{{ flash.success }}
    </div>
    <div v-if="flash.error" class="animate-fade-up mb-5 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100">
        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-red-600 dark:text-red-400" />{{ flash.error }}
    </div>
</template>
