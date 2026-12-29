<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ assistants: Array, providers: Array, knowledgeBases: Array, tools: Array, groups: Array, isAdmin: Boolean });
const widgetFor = ref(null);
const embedHint = 'Add this line just before the closing body tag of your site:';
const widget = useForm({ enabled: true, origins: [], greeting: '', originsText: '' });
function openWidget(a) {
    widgetFor.value = a;
    widget.defaults({ enabled: true, origins: a.widget_origins || [], greeting: a.widget_greeting || '', originsText: (a.widget_origins || []).join('\n') });
    widget.reset();
}
function saveWidget(enabled) {
    widget.transform((d) => ({ enabled, greeting: d.greeting, origins: d.originsText.split('\n').map((s) => s.trim()).filter(Boolean) }))
        .post(route('admin.widget.settings', widgetFor.value.id), { preserveScroll: true, onSuccess: () => (widgetFor.value = null) });
}
const t = useT();
const editing = ref(null);
const blank = { name: '', description: '', instructions: '', provider_id: null, model: '', knowledge_base_ids: [], tools: [], visibility: 'team', group_ids: [] };
const form = useForm({ ...blank });

function edit(a) {
    editing.value = a?.id ?? 'new';
    form.defaults(a ? { ...blank, ...a, knowledge_base_ids: a.knowledge_base_ids || [], tools: a.tools || [], group_ids: a.group_ids || [] } : { ...blank });
    form.reset();
}

function save() {
    const opts = { onSuccess: () => (editing.value = null), preserveScroll: true };
    editing.value === 'new' ? form.post(route('assistants.store'), opts) : form.put(route('assistants.update', editing.value), opts);
}

function startChat(a) {
    router.post(route('chat.store'), { assistant_id: a.id });
}
</script>

<template>
    <AppLayout :title="t('Assistants')">
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">{{ t('Assistants') }}</h1>
                <p class="text-sm text-slate-500">{{ t('An assistant has its own instructions, model, files and tools, shared with your team.') }}</p>
            </div>
            <button class="btn btn-primary" @click="edit(null)">+ {{ t('New assistant') }}</button>
        </div>

        <form v-if="editing" class="card mb-6 space-y-3" @submit.prevent="save">
            <div class="grid gap-3 md:grid-cols-2">
                <input v-model="form.name" class="input" :placeholder="t('Name')" required />
                <input v-model="form.description" class="input" :placeholder="t('Short description')" />
            </div>
            <textarea v-model="form.instructions" rows="6" class="input" :placeholder="t('Instructions: who it is, how it answers, what it must never do')" />
            <div class="grid gap-3 md:grid-cols-3">
                <select v-model="form.provider_id" class="input">
                    <option :value="null">{{ t('Default provider') }}</option>
                    <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <select v-model="form.model" class="input">
                    <option value="">{{ t('Default model') }}</option>
                    <option v-for="m in providers.find((p) => p.id === form.provider_id)?.models || []" :key="m" :value="m">{{ m }}</option>
                </select>
                <select v-model="form.visibility" class="input">
                    <option value="team">{{ t('Whole team') }}</option>
                    <option value="private">{{ t('Only me') }}</option>
                </select>
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                <fieldset>
                    <legend class="mb-1 text-sm font-semibold">{{ t('Knowledge') }}</legend>
                    <label v-for="kb in knowledgeBases" :key="kb.id" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="kb.id" v-model="form.knowledge_base_ids" /> {{ kb.name }}</label>
                </fieldset>
                <fieldset>
                    <legend class="mb-1 text-sm font-semibold">{{ t('Tools') }}</legend>
                    <label v-for="tool in tools" :key="tool.id" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="tool.id" v-model="form.tools" /> {{ t(tool.name) }}</label>
                </fieldset>
            </div>
            <fieldset v-if="groups.length && form.visibility === 'team'">
                <legend class="mb-1 text-sm font-semibold">{{ t('Only for these groups (empty = everyone in the team)') }}</legend>
                <label v-for="g in groups" :key="g.id" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="g.id" v-model="form.group_ids" /> {{ g.name }}</label>
            </fieldset>
            <div class="flex gap-2">
                <button class="btn btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
                <button type="button" class="btn btn-ghost" @click="editing = null">{{ t('Cancel') }}</button>
            </div>
        </form>

        <div v-if="widgetFor" class="card mb-6 space-y-3">
            <div class="font-semibold">{{ t('Website widget for') }} {{ widgetFor.name }}</div>
            <p class="text-sm text-slate-500">{{ t('Visitors chat with this assistant on your website. Only the sites listed here can show it. Usage counts toward the team limit.') }}</p>
            <textarea v-model="widget.originsText" rows="3" class="input" placeholder="https://www.example.com" />
            <input v-model="widget.greeting" class="input" :placeholder="t('Greeting, for example: Hello! Ask me about admissions.')" />
            <div v-if="widgetFor.widget_script" class="text-sm">{{ t(embedHint) }}<pre class="mt-1 overflow-x-auto rounded bg-slate-100 p-2 text-xs dark:bg-slate-900">&lt;script src="{{ widgetFor.widget_script }}" async&gt;&lt;/script&gt;</pre></div>
            <p v-for="(e, k) in widget.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
            <div class="flex gap-2">
                <button class="btn btn-primary" @click="saveWidget(true)">{{ widgetFor.widget_token ? t('Save') : t('Turn on') }}</button>
                <button v-if="widgetFor.widget_token" class="btn btn-ghost text-red-600" @click="saveWidget(false)">{{ t('Turn off') }}</button>
                <button class="btn btn-ghost" @click="widgetFor = null">{{ t('Cancel') }}</button>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-2">
            <div v-for="a in assistants" :key="a.id" class="card">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-semibold">{{ a.name }}</div>
                        <div class="text-sm text-slate-500">{{ a.description }}</div>
                        <div class="mt-1 text-xs text-slate-500">{{ a.provider?.name }} {{ a.model }} · {{ (a.tools || []).length }} {{ t('tools') }}</div>
                    </div>
                    <span class="rounded-full bg-slate-200 px-2 text-xs dark:bg-slate-800">{{ a.visibility === 'team' ? t('Team') : t('Private') }}</span>
                </div>
                <div class="mt-3 flex gap-2 text-sm">
                    <button class="btn btn-primary !py-1" @click="startChat(a)">{{ t('Chat') }}</button>
                    <button class="btn btn-ghost !py-1" @click="edit(a)">{{ t('Edit') }}</button>
                    <button v-if="isAdmin" class="btn btn-ghost !py-1" @click="openWidget(a)">{{ a.widget_token ? t('Website widget: on') : t('Website widget') }}</button>
                    <button class="btn btn-ghost !py-1 text-red-600" @click="confirm(t('Delete this assistant?')) && router.delete(route('assistants.destroy', a.id))">{{ t('Delete') }}</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
