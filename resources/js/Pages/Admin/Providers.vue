<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ providers: Array, drivers: Array });
const t = useT();
const editing = ref(null);
const tests = ref({});
const blank = { name: '', driver: 'ollama', url: '', api_key: '', default_model: '', models: [], embedding_model: '', enabled: true };
const form = useForm({ ...blank, modelsText: '' });
const hints = {
    ollama: 'Local models. URL usually http://127.0.0.1:11434. No key needed.',
    openai: 'Needs an OpenAI API key.',
    anthropic: 'Needs an Anthropic API key.',
    gemini: 'Needs a Google AI Studio key.',
    deepseek: 'Needs a DeepSeek API key.',
    groq: 'Needs a Groq API key.',
    together: 'Needs a Together AI key.',
    custom: 'Any OpenAI-compatible server: OpenRouter, LM Studio, vLLM, LocalAI. Enter its URL ending in /v1.',
};

function edit(p) {
    editing.value = p?.id ?? 'new';
    form.defaults({ ...blank, ...(p || {}), api_key: '', modelsText: (p?.models || []).join('\n') });
    form.reset();
}

function save() {
    form.transform((d) => ({ ...d, models: d.modelsText.split('\n').map((s) => s.trim()).filter(Boolean) }));
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? form.post(route('admin.providers.store'), opts) : form.put(route('admin.providers.update', editing.value), opts);
}

async function test(p) {
    tests.value[p.id] = { running: true };
    const res = await fetch(route('admin.providers.test', p.id), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
    tests.value[p.id] = await res.json();
}
</script>

<template>
    <AppLayout :title="t('Providers')">
        <AdminTabs />
        <div class="mb-4 flex items-center justify-between">
            <p class="text-sm text-slate-500">{{ t('Each provider uses your own key. Keys are stored encrypted and never sent to browsers.') }}</p>
            <button class="btn btn-primary" @click="edit(null)">+ {{ t('Add provider') }}</button>
        </div>
        <form v-if="editing" class="card mb-6 grid gap-3 md:grid-cols-2" @submit.prevent="save">
            <input v-model="form.name" class="input" :placeholder="t('Name, for example Office Ollama')" required />
            <select v-model="form.driver" class="input"><option v-for="d in drivers" :key="d" :value="d">{{ d }}</option></select>
            <p class="text-xs text-slate-500 md:col-span-2">{{ t(hints[form.driver]) }}</p>
            <input v-model="form.url" class="input" :placeholder="t('URL (optional except for custom)')" />
            <input v-model="form.api_key" type="password" class="input" :placeholder="editing === 'new' ? t('API key') : t('Leave empty to keep the saved key')" autocomplete="off" />
            <input v-model="form.default_model" class="input" :placeholder="t('Default model')" required />
            <input v-model="form.embedding_model" class="input" :placeholder="t('Embedding model (for files)')" />
            <textarea v-model="form.modelsText" rows="3" class="input md:col-span-2" :placeholder="t('Other models users can pick, one per line')" />
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="form.enabled" /> {{ t('Enabled') }}</label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600 md:col-span-2">{{ e }}</p>
            <div class="flex gap-2 md:col-span-2">
                <button class="btn btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
                <button type="button" class="btn btn-ghost" @click="editing = null">{{ t('Cancel') }}</button>
            </div>
        </form>
        <div class="space-y-3">
            <div v-for="p in providers" :key="p.id" class="card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-semibold">{{ p.name }}</span>
                        <span class="ml-2 rounded-full bg-slate-200 px-2 text-xs dark:bg-slate-800">{{ p.driver }}</span>
                        <span v-if="!p.enabled" class="ml-2 text-xs text-amber-600">{{ t('off') }}</span>
                        <div class="text-xs text-slate-500">{{ p.default_model }} <span v-if="p.models.length">+ {{ p.models.length }}</span> · {{ p.key || t('no key') }}</div>
                    </div>
                    <div class="flex gap-2 text-sm">
                        <Link v-if="p.driver === 'ollama'" :href="route('admin.ollama.show', p.id)" class="btn btn-primary !py-1">{{ t('Manage models') }}</Link>
                        <button class="btn btn-ghost !py-1" @click="test(p)">{{ tests[p.id]?.running ? t('Testing…') : t('Test') }}</button>
                        <button class="btn btn-ghost !py-1" @click="edit(p)">{{ t('Edit') }}</button>
                        <button class="btn btn-ghost !py-1 text-red-600" @click="confirm(t('Delete this provider?')) && router.delete(route('admin.providers.destroy', p.id))">{{ t('Delete') }}</button>
                    </div>
                </div>
                <div v-if="tests[p.id] && !tests[p.id].running" class="mt-2 text-sm" :class="tests[p.id].ok ? 'text-green-700' : 'text-red-600'">
                    {{ tests[p.id].ok ? t('Works. Reply:') + ' ' + tests[p.id].reply : tests[p.id].error }}
                    <div v-if="tests[p.id].models?.length" class="mt-1 text-xs text-slate-500">{{ t('Models found:') }} {{ tests[p.id].models.join(', ') }}</div>
                </div>
            </div>
            <p v-if="!providers.length" class="text-sm text-slate-500">{{ t('No providers yet. Add Ollama for free local models, or a cloud provider with your key.') }}</p>
        </div>
    </AppLayout>
</template>
