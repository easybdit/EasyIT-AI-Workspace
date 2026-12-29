<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ ollama: Object, starterModels: Array, hasProviders: Boolean });
const t = useT();
const choice = ref(props.ollama ? 'ollama' : 'cloud');
const local = useForm({
    url: props.ollama?.url || 'http://127.0.0.1:11434',
    model: props.ollama?.models?.[0] || 'llama3.2:3b',
    installed: props.ollama?.models || [],
    pull: props.ollama?.models?.length ? (props.ollama.models.includes('nomic-embed-text') ? [] : ['nomic-embed-text']) : ['llama3.2:3b', 'nomic-embed-text'],
});
const cloud = useForm({ driver: 'openai', api_key: '', model: '' });
</script>

<template>
    <AppLayout :title="t('Setup')">
        <AdminTabs />
        <h1 class="mb-1 text-2xl font-semibold">{{ t('Connect your first AI model') }}</h1>
        <p class="mb-6 text-sm text-slate-500">{{ hasProviders ? t('You can add more providers at any time.') : t('Pick one. You can add more later under Providers.') }}</p>
        <div class="mb-4 flex gap-2">
            <button class="btn" :class="choice === 'ollama' ? 'btn-primary' : 'btn-ghost'" @click="choice = 'ollama'">{{ t('Free, on this computer (Ollama)') }}</button>
            <button class="btn" :class="choice === 'cloud' ? 'btn-primary' : 'btn-ghost'" @click="choice = 'cloud'">{{ t('Cloud AI with my API key') }}</button>
        </div>

        <form v-if="choice === 'ollama'" class="card space-y-3" @submit.prevent="local.post(route('admin.setup.ollama'))">
            <p v-if="ollama" class="text-sm text-green-700">✓ {{ t('Ollama found at') }} {{ ollama.url }} {{ t('with') }} {{ ollama.models.length }} {{ t('models') }}.</p>
            <div v-else class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-900/30 dark:text-amber-100">
                {{ t('Ollama was not found. Install it from ollama.com on Windows, Mac or Linux, start it, then reload this page. Or enter its address below if it runs on another machine.') }}
            </div>
            <label class="block text-sm">{{ t('Ollama address') }}<input v-model="local.url" class="input mt-1" /></label>
            <label class="block text-sm">{{ t('Default model') }}
                <select v-if="ollama?.models?.length" v-model="local.model" class="input mt-1"><option v-for="m in ollama.models" :key="m" :value="m">{{ m }}</option></select>
                <input v-else v-model="local.model" class="input mt-1" />
            </label>
            <fieldset>
                <legend class="mb-1 text-sm font-semibold">{{ t('Download these models in the background') }}</legend>
                <label v-for="m in starterModels" :key="m.name" class="flex items-center gap-2 text-sm">
                    <input type="checkbox" :value="m.name" v-model="local.pull" /> <b>{{ m.name }}</b> · {{ m.size }} · {{ t(m.note) }}
                </label>
            </fieldset>
            <button class="btn btn-primary" :disabled="local.processing">{{ t('Save and start chatting') }}</button>
        </form>

        <form v-else class="card space-y-3" @submit.prevent="cloud.post(route('admin.setup.cloud'))">
            <label class="block text-sm">{{ t('Provider') }}
                <select v-model="cloud.driver" class="input mt-1">
                    <option value="openai">OpenAI</option><option value="anthropic">Anthropic</option><option value="gemini">Google Gemini</option>
                    <option value="deepseek">DeepSeek</option><option value="groq">Groq</option><option value="together">Together AI</option>
                </select>
            </label>
            <label class="block text-sm">{{ t('API key') }}<input v-model="cloud.api_key" type="password" class="input mt-1" autocomplete="off" required /></label>
            <label class="block text-sm">{{ t('Model (leave empty for the recommended one)') }}<input v-model="cloud.model" class="input mt-1" /></label>
            <p class="text-xs text-slate-500">{{ t('The key is tested with one tiny request, then stored encrypted. Usage is billed by the provider to the key owner.') }}</p>
            <button class="btn btn-primary" :disabled="cloud.processing">{{ cloud.processing ? t('Testing…') : t('Test and save') }}</button>
        </form>
    </AppLayout>
</template>
