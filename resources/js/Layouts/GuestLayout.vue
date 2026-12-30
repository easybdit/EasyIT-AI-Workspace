<script setup>
import { computed, watchEffect } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { FileSearch, Lock, MessagesSquare, Sparkles } from 'lucide-vue-next';
import { useT } from '../composables/useT';
import BrandMark from '../Components/BrandMark.vue';
defineProps({ title: { type: String, default: '' }, subtitle: { type: String, default: '' } });
const page = usePage();
const t = useT();
const brand = computed(() => page.props.brand);
watchEffect(() => {
    if (typeof document !== 'undefined') document.documentElement.style.setProperty('--brand', brand.value?.primary_color || '#4f46e5');
});
const features = [
    [MessagesSquare, 'Chat with any AI model', 'OpenAI, Claude, Gemini, Ollama and more, in one place.'],
    [FileSearch, 'Answers from your own files', 'Upload PDFs and documents and get answers with sources.'],
    [Lock, 'Your data stays yours', 'Runs on your own server or computer, under your control.'],
];
</script>

<template>
    <Head :title="title ? `${title} · ${brand.name}` : brand.name" />
    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <!-- Brand panel -->
        <aside class="bg-brand relative hidden overflow-hidden p-12 text-white lg:flex lg:flex-col">
            <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/10 blur-3xl" />
            <div class="absolute -bottom-32 -left-16 h-[28rem] w-[28rem] rounded-full bg-black/20 blur-3xl" />
            <div class="absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(circle at 1px 1px, #fff 1px, transparent 0); background-size: 22px 22px" />
            <div class="relative flex items-center gap-3">
                <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="h-10 w-auto rounded-lg bg-white/90 p-1" />
                <span v-else class="grid h-10 w-10 place-items-center rounded-xl bg-white/15 ring-1 ring-white/25 backdrop-blur"><Sparkles class="h-5 w-5" /></span>
                <span class="text-lg font-semibold tracking-tight">{{ brand.name }}</span>
            </div>
            <div class="relative my-auto max-w-md">
                <h2 class="text-4xl font-semibold leading-tight tracking-tight">{{ brand.login_text || t('Your private AI workspace') }}</h2>
                <ul class="mt-10 space-y-6">
                    <li v-for="[icon, head, body] in features" :key="head" class="flex gap-4">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white/15 ring-1 ring-white/20 backdrop-blur"><component :is="icon" class="h-5 w-5" /></span>
                        <span>
                            <span class="block font-semibold">{{ t(head) }}</span>
                            <span class="mt-0.5 block text-sm text-white/75">{{ t(body) }}</span>
                        </span>
                    </li>
                </ul>
            </div>
            <p v-if="brand.footer_text" class="relative text-xs text-white/60">{{ brand.footer_text }}</p>
        </aside>

        <!-- Form -->
        <main class="relative flex items-center justify-center overflow-hidden px-5 py-12">
            <div class="glow -top-40 right-0 h-80 w-80 lg:hidden" />
            <div class="animate-fade-up relative w-full max-w-[400px]">
                <div class="mb-8 lg:hidden">
                    <BrandMark :brand="brand" size="h-11 w-11" />
                </div>
                <h1 class="text-[1.75rem] font-semibold tracking-tight">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1.5 text-sm text-[color:var(--muted)]">{{ subtitle }}</p>
                <div class="mt-8"><slot /></div>
            </div>
        </main>
    </div>
</template>
