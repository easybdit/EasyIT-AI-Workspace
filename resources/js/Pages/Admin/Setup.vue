<script setup>
import { CheckCircle2, Cloud, Cpu, MemoryStick } from 'lucide-vue-next';
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ checks: { type: Array, default: () => [] }, ollama: Object, ollamaUrl: String, inDocker: Boolean, starterModels: Array, hasProviders: Boolean, hardware: { type: Object, default: () => ({}) } });
const t = useT();
const choice = ref(props.ollama ? 'ollama' : 'cloud');
const local = useForm({
    url: props.ollama?.url || props.ollamaUrl || 'http://127.0.0.1:11434',
    model: props.ollama?.models?.find((m) => !/embed|bge/.test(m)) || props.starterModels.find((m) => m.recommended && !m.embedding)?.name || 'llama3.2:3b',
    installed: props.ollama?.models || [],
    // Install the recommended models that are not on the computer yet.
    pull: props.starterModels.filter((m) => m.recommended && !(props.ollama?.models || []).some((x) => x === m.name || x === `${m.name}:latest`)).map((m) => m.name),
});
const cloud = useForm({ driver: 'openai', api_key: '', model: '' });
</script>

<template>
    <AppLayout :title="t('Setup')">
        <AdminTabs />
        <h1 class="mb-1 text-2xl font-semibold">{{ t('Connect your first AI model') }}</h1>
        <p class="mb-6 text-sm text-slate-500">{{ hasProviders ? t('You can add more providers at any time.') : t('Pick one. You can add more later under Providers.') }}</p>
        <div class="mb-5 grid gap-3 sm:grid-cols-2">
            <button v-for="[key, icon, label, note] in [['ollama', Cpu, 'Free, on this computer (Ollama)', 'Private and free. Needs a good computer.'], ['cloud', Cloud, 'Cloud AI with my API key', 'Fastest answers. The provider bills your key.']]" :key="key"
                class="flex items-start gap-3 rounded-2xl border p-4 text-left transition-all"
                :class="choice === key ? 'border-[color:var(--brand)] bg-[color:var(--brand-soft)] shadow-[0_0_0_3px_var(--brand-ring)]' : 'border-[color:var(--border)] bg-[color:var(--surface)] hover:border-[color:var(--border-strong)]'"
                @click="choice = key">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" :class="choice === key ? 'bg-brand text-white' : 'bg-[color:var(--surface-2)] text-slate-500'"><component :is="icon" class="h-5 w-5" /></span>
                <span><span class="block font-semibold">{{ t(label) }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ t(note) }}</span></span>
            </button>
        </div>

        <div v-if="checks.length" class="card mb-6">
            <h2 class="mb-3 font-semibold">{{ t('What this computer has') }}</h2>
            <ul class="space-y-2 text-sm">
                <li v-for="c in checks" :key="c.label" class="flex items-start gap-2">
                    <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full text-xs font-bold text-white"
                        :class="{ 'bg-emerald-500': c.state === 'ok', 'bg-amber-500': c.state === 'warn', 'bg-red-500': c.state === 'missing', 'bg-slate-400': c.state === 'info' }">{{ c.state === 'ok' ? '✓' : c.state === 'missing' ? '✕' : '!' }}</span>
                    <span><b>{{ t(c.label) }}</b>: {{ t(c.detail) }}</span>
                </li>
            </ul>
        </div>

        <form v-if="choice === 'ollama'" class="card space-y-3" @submit.prevent="local.post(route('admin.setup.ollama'))">
            <p v-if="ollama" class="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-400"><CheckCircle2 class="h-4 w-4" />{{ t('Ollama found at') }} {{ ollama.url }} {{ t('with') }} {{ ollama.models.length }} {{ t('models') }}.</p>
            <div v-else class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-900/30 dark:text-amber-100">
                <template v-if="inDocker">{{ t('Ollama was not found. Run the install command again: it can start Ollama for you. Or install the Ollama app from ollama.com, start it, and reload this page.') }}</template>
                <template v-else>{{ t('Ollama was not found. Install it from ollama.com on Windows, Mac or Linux, start it, then reload this page. Or enter its address below if it runs on another machine.') }}</template>
            </div>
            <label class="block text-sm">{{ t('Ollama address') }}<input v-model="local.url" class="input mt-1" /></label>
            <label class="block text-sm">{{ t('Default model') }}
                <select v-if="ollama?.models?.length" v-model="local.model" class="input mt-1"><option v-for="m in ollama.models" :key="m" :value="m">{{ m }}</option></select>
                <input v-else v-model="local.model" class="input mt-1" />
            </label>
            <p v-if="hardware.ram_gb" class="flex items-center gap-2 text-sm text-slate-500"><MemoryStick class="h-4 w-4" />{{ t('This computer') }}: {{ hardware.ram_gb }} GB RAM · {{ hardware.gpu?.name || t('no GPU found') }}</p>
            <fieldset class="space-y-2">
                <legend class="mb-2 text-sm font-semibold">{{ t('Install these models in the background') }}</legend>
                <label v-for="m in starterModels" :key="m.name" class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm transition-colors"
                    :class="local.pull.includes(m.name) ? 'border-[color:var(--brand-ring)] bg-[color:var(--brand-soft)]' : 'border-[color:var(--border)] hover:bg-[color:var(--surface-2)]'">
                    <input type="checkbox" :value="m.name" v-model="local.pull" class="mt-0.5 h-4 w-4" />
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2"><b class="font-mono">{{ m.name }}</b><span class="text-slate-500">{{ m.size }}</span>
                            <span v-if="m.recommended" class="chip !border-transparent !bg-[color:var(--brand-soft)] !text-[color:var(--brand)]">{{ t('Recommended for this computer') }}</span>
                            <span v-if="m.fit === 'too_big'" class="chip !text-red-600">{{ t('Too big for this computer') }}</span>
                        </span>
                        <span class="mt-0.5 block text-slate-500">{{ t(m.note) }}</span>
                    </span>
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
