<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import { useT } from '../composables/useT';
defineProps({ prompts: Array });
const t = useT();
const helpText = 'Type / in a chat to use one. Write {{name}} where the user should fill something in.';
const examplePlaceholder = 'Write a polite letter to {{recipient}} about {{topic}}.';
const editing = ref(null);
const form = useForm({ command: '', title: '', content: '', visibility: 'team' });
function edit(p) {
    editing.value = p?.id ?? 'new';
    form.defaults(p ? { command: p.command, title: p.title, content: p.content, visibility: p.visibility } : { command: '', title: '', content: '', visibility: 'team' });
    form.reset();
}
function save() {
    const o = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? form.post(route('prompts.store'), o) : form.put(route('prompts.update', editing.value), o);
}
</script>

<template>
    <AppLayout :title="t('Prompts')">
        <div class="mb-4 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">{{ t('Prompt library') }}</h1>
                <p class="text-sm text-slate-500">{{ t(helpText) }}</p>
            </div>
            <button class="btn btn-primary" @click="edit(null)">+ {{ t('New prompt') }}</button>
        </div>
        <form v-if="editing" class="card mb-6 space-y-3" @submit.prevent="save">
            <div class="grid gap-3 md:grid-cols-3">
                <input v-model="form.command" class="input" :placeholder="t('Command, for example letter')" required />
                <input v-model="form.title" class="input md:col-span-2" :placeholder="t('Title')" required />
            </div>
            <textarea v-model="form.content" rows="6" class="input" :placeholder="t(examplePlaceholder)" required />
            <select v-model="form.visibility" class="input !w-auto"><option value="team">{{ t('Whole team') }}</option><option value="private">{{ t('Only me') }}</option></select>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
            <div class="flex gap-2"><button class="btn btn-primary">{{ t('Save') }}</button><button type="button" class="btn btn-ghost" @click="editing = null">{{ t('Cancel') }}</button></div>
        </form>
        <div v-for="p in prompts" :key="p.id" class="card mb-2">
            <div class="flex items-center justify-between">
                <div><code>/{{ p.command }}</code> <b>{{ p.title }}</b></div>
                <div class="flex gap-2 text-sm"><button class="btn btn-ghost !py-1" @click="edit(p)">{{ t('Edit') }}</button><button class="btn btn-ghost !py-1 text-red-600" @click="router.delete(route('prompts.destroy', p.id))">{{ t('Delete') }}</button></div>
            </div>
            <p class="mt-1 line-clamp-2 text-sm text-slate-500">{{ p.content }}</p>
        </div>
    </AppLayout>
</template>
