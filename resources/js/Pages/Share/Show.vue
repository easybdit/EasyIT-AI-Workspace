<script setup>
import { Head } from '@inertiajs/vue3';
import Markdown from '../../Components/Markdown.vue';
defineProps({ shareBrand: Object, title: String, messages: Array });
</script>

<template>
    <Head :title="`${title} · ${shareBrand.name}`" />
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8" :style="{ '--brand': shareBrand.primary_color }">
        <div class="text-sm text-slate-500">{{ shareBrand.name }}</div>
        <h1 class="text-2xl font-semibold">{{ title }}</h1>
        <div v-for="(m, i) in messages" :key="i" :class="m.role === 'user' ? 'flex justify-end' : ''">
            <div v-if="m.role === 'user'" class="max-w-[85%] whitespace-pre-wrap rounded-2xl bg-slate-200 px-4 py-2 dark:bg-slate-800">{{ m.content }}</div>
            <Markdown v-else :text="m.content" />
        </div>
    </div>
</template>
