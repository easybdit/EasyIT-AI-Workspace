<script setup>
import { Head } from '@inertiajs/vue3';
import { Sparkles } from 'lucide-vue-next';
import Markdown from '../../Components/Markdown.vue';
defineProps({ shareBrand: Object, title: String, messages: Array });
</script>

<template>
    <Head :title="`${title} · ${shareBrand.name}`" />
    <div class="min-h-screen" :style="{ '--brand': shareBrand.primary_color }">
        <header class="glass sticky top-0 z-10 border-b border-[color:var(--border)]">
            <div class="mx-auto flex max-w-3xl items-center gap-2.5 px-5 py-3">
                <span class="bg-brand grid h-7 w-7 place-items-center rounded-lg text-white"><Sparkles class="h-3.5 w-3.5" /></span>
                <span class="text-sm font-semibold">{{ shareBrand.name }}</span>
            </div>
        </header>
        <div class="mx-auto max-w-3xl px-5 py-10">
            <h1 class="mb-10 text-3xl font-semibold tracking-tight">{{ title }}</h1>
            <div class="space-y-8">
                <div v-for="(m, i) in messages" :key="i" :class="m.role === 'user' ? 'flex justify-end' : 'flex gap-4'">
                    <div v-if="m.role === 'user'" class="max-w-[85%] whitespace-pre-wrap rounded-3xl rounded-br-lg bg-[color:var(--surface-3)] px-5 py-3 dark:bg-[color:var(--surface-2)]">{{ m.content }}</div>
                    <template v-else>
                        <span class="bg-brand mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full text-white"><Sparkles class="h-4 w-4" /></span>
                        <div class="min-w-0 flex-1"><Markdown :text="m.content" /></div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
