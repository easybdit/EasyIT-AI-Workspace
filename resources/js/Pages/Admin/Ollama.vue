<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import {
    Check, Cpu, Download, Gauge, HardDrive, MemoryStick, Power, RotateCcw, Search, Sparkles, Star, Trash2, X, Zap,
} from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';

const props = defineProps({
    provider: Object,
    models: { type: Array, default: () => [] },
    error: String,
    problem: { type: Object, default: null },
    version: String,
    running: { type: Array, default: () => [] },
    hardware: { type: Object, default: () => ({}) },
    library: { type: Array, default: () => [] },
    recommended: { type: Object, default: () => ({}) },
    downloads: { type: Array, default: () => [] },
    keepAliveChoices: { type: Array, default: () => ['0', '5m', '30m', '1h', '4h', '-1'] },
    contextChoices: { type: Array, default: () => [2048, 4096, 8192, 16384, 32768] },
});
const t = useT();
const showHelp = ref(false);
const showBundled = ref(false);
const retrying = ref(false);
function retry() {
    retrying.value = true;
    router.reload({ onFinish: () => (retrying.value = false) });
}
const installCmd = {
    windows: "$env:EASYIT_WITH_OLLAMA=1; irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex",
    unix: 'curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | EASYIT_WITH_OLLAMA=1 bash',
};

// Live download progress, polled while anything is downloading.
const live = ref([...props.downloads]);
const liveRunning = ref([...props.running]);
watch(() => props.downloads, (d) => (live.value = [...d]));
watch(() => props.running, (r) => (liveRunning.value = [...r]));
const active = (d) => ['queued', 'downloading', 'verifying'].includes(d.state);
const anyActive = computed(() => live.value.some(active));
let timer = null;
async function poll() {
    if (!anyActive.value) return;
    try {
        const res = await fetch(route('admin.ollama.progress', props.provider.id), { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        const finished = live.value.filter(active).some((d) => data.downloads.find((n) => n.model === d.model && !active(n)));
        live.value = data.downloads;
        liveRunning.value = data.running;
        if (finished) router.reload({ only: ['models', 'library', 'provider', 'downloads'] });
    } catch {
        // try again on the next tick
    }
}
onMounted(() => (timer = setInterval(poll, 1500)));
onBeforeUnmount(() => clearInterval(timer));
const downloadFor = (name) => live.value.find((d) => d.model === name && active(d));

function gb(bytes) {
    return bytes ? (bytes / 1073741824).toFixed(bytes > 10737418240 ? 0 : 1) : '0';
}
function eta(s) {
    if (s == null) return '';
    if (s < 60) return `${s}s`;
    if (s < 3600) return `${Math.round(s / 60)} min`;
    return `${(s / 3600).toFixed(1)} h`;
}
function mbps(bps) {
    return bps ? `${(bps / 1048576).toFixed(1)} MB/s` : '';
}

// Library
const filters = [
    ['all', 'All'], ['fits', 'Fits this computer'], ['chat', 'Chat'], ['bangla', 'Bangla'], ['code', 'Code'],
    ['vision', 'Pictures'], ['reasoning', 'Thinking'], ['embedding', 'File search'],
];
const filter = ref('fits');
const q = ref('');
const shown = computed(() => props.library.filter((m) => {
    if (q.value && !m.name.toLowerCase().includes(q.value.toLowerCase())) return false;
    if (filter.value === 'all') return true;
    if (filter.value === 'fits') return m.fit !== 'too_big';
    return m.tags.includes(filter.value);
}));
const fitLabel = {
    gpu: ['Fast on your GPU', 'text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-950/50', Zap],
    cpu: ['Runs on this computer', 'text-sky-700 bg-sky-50 dark:text-sky-300 dark:bg-sky-950/50', Check],
    tight: ['Slow here, uses most memory', 'text-amber-700 bg-amber-50 dark:text-amber-300 dark:bg-amber-950/50', Gauge],
    too_big: ['Too big for this computer', 'text-red-700 bg-red-50 dark:text-red-300 dark:bg-red-950/50', X],
};
const tagLabel = { chat: 'Chat', code: 'Code', vision: 'Pictures', reasoning: 'Thinking', bangla: 'Bangla', embedding: 'File search' };

function install(name) {
    router.post(route('admin.ollama.pull', props.provider.id), { model: name }, { preserveScroll: true, onSuccess: () => router.reload({ only: ['downloads'] }) });
}
function uninstall(name) {
    if (confirm(t('Uninstall this model? You can install it again later.'))) {
        router.delete(route('admin.ollama.destroy', props.provider.id), { data: { model: name }, preserveScroll: true });
    }
}
function cancel(name) {
    router.post(route('admin.ollama.cancel', props.provider.id), { model: name }, { preserveScroll: true });
}
function unload(name) {
    router.post(route('admin.ollama.unload', props.provider.id), { model: name }, { preserveScroll: true });
}
function installRecommended() {
    router.post(route('admin.ollama.recommended', props.provider.id), {}, { preserveScroll: true });
}
function makeDefault(name) {
    settings.default_model = name;
    saveSettings();
}

const byName = useForm({ model: '' });
const installedNames = computed(() => props.models.map((m) => m.name));
const recommendedInstalled = computed(() => [props.recommended.chat, props.recommended.embedding]
    .every((n) => n && (installedNames.value.includes(n) || installedNames.value.includes(`${n}:latest`))));

// Settings
const settings = useForm({
    keep_alive: props.provider.options?.keep_alive ?? '5m',
    num_ctx: props.provider.options?.num_ctx ?? null,
    ram_gb: props.provider.options?.ram_gb ?? null,
    default_model: props.provider.default_model,
    embedding_model: props.provider.embedding_model,
});
const isEmbed = (n) => /embed|bge/.test(n);
const chatOptions = computed(() => [...new Set([...installedNames.value.filter((n) => !isEmbed(n)), settings.default_model].filter(Boolean))]);
const embedOptions = computed(() => [...new Set([...installedNames.value.filter(isEmbed).map((n) => n.replace(':latest', '')), settings.embedding_model].filter(Boolean))]);
function saveSettings() {
    settings.put(route('admin.ollama.settings', props.provider.id), { preserveScroll: true });
}
const keepAliveLabel = { 0: 'Unload right after each answer (saves memory)', '5m': '5 minutes (Ollama default)', '30m': '30 minutes', '1h': '1 hour', '4h': '4 hours', '-1': 'Always keep loaded (fastest replies)' };
const ctxLabel = (n) => `${n.toLocaleString()} ${t('tokens')}${n === 2048 ? ` · ${t('least memory')}` : n >= 16384 ? ` · ${t('long files, more memory')}` : ''}`;
</script>

<template>
    <AppLayout :title="t('Ollama models')">
        <AdminTabs />

        <div class="mb-6 flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-semibold">{{ provider.name }}</h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    <span class="font-mono text-xs">{{ provider.url }}</span>
                    <span v-if="version" class="chip">Ollama {{ version }}</span>
                    <span v-if="!error" class="chip !text-emerald-700 dark:!text-emerald-300"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />{{ t('Connected') }}</span>
                </p>
            </div>
        </div>
        <div v-if="error" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100" role="alert">
            <div class="flex items-start gap-3">
                <Power class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ t('Ollama is not running') }}</p>
                    <p class="mt-1">{{ t(error) }}</p>
                    <p v-if="problem?.tried?.length" class="mt-1 text-xs opacity-75">{{ t('Looked at') }}: <span class="font-mono">{{ problem.tried.join(', ') }}</span></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button class="btn btn-primary !py-1.5" :disabled="retrying" @click="retry"><RotateCcw />{{ retrying ? t('Checking…') : t('Try again') }}</button>
                        <button class="btn btn-ghost !py-1.5" @click="showHelp = !showHelp">{{ t('How to start Ollama') }}</button>
                        <button v-if="problem?.in_docker" class="btn btn-ghost !py-1.5" @click="showBundled = !showBundled">{{ t('Use the Ollama that comes with the app') }}</button>
                    </div>
                    <ol v-if="showHelp" class="mt-3 list-decimal space-y-1 pl-5">
                        <li>{{ t('Install Ollama from ollama.com (Windows, Mac or Linux) if it is not installed.') }}</li>
                        <li>{{ t('Open the Ollama app. On Windows and Mac it runs in the background, near the clock.') }}</li>
                        <li v-if="problem?.in_docker">{{ t('On Linux, Docker can reach Ollama only after it is started with OLLAMA_HOST=0.0.0.0.') }}</li>
                        <li v-if="problem?.custom_url">{{ t('This page uses the address saved for this provider. If Ollama moved, change it on the Providers page.') }}</li>
                        <li>{{ t('Press Try again.') }}</li>
                    </ol>
                    <div v-if="showBundled" class="mt-3 space-y-2">
                        <p>{{ t('Run the install command again with this setting. It starts Ollama in Docker next to the app and keeps your chats.') }}</p>
                        <p class="text-xs font-semibold">Windows (PowerShell)</p>
                        <pre class="overflow-x-auto rounded-lg bg-black/80 p-2 text-xs text-white">{{ installCmd.windows }}</pre>
                        <p class="text-xs font-semibold">Mac / Linux</p>
                        <pre class="overflow-x-auto rounded-lg bg-black/80 p-2 text-xs text-white">{{ installCmd.unix }}</pre>
                    </div>
                </div>
            </div>
        </div>

        <!-- This computer + one-click install -->
        <div class="card mb-6 grid gap-5 md:grid-cols-[1fr_auto] md:items-center">
            <div class="flex flex-wrap gap-6">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-[color:var(--brand-soft)] text-brand"><MemoryStick class="h-5 w-5" /></span>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('Memory (RAM)') }}</div>
                        <div class="font-semibold">{{ hardware.ram_gb ? `${hardware.ram_gb} GB` : t('Unknown') }}<span v-if="hardware.manual" class="ml-1 text-xs font-normal text-slate-500">({{ t('set by you') }})</span></div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-[color:var(--brand-soft)] text-brand"><Cpu class="h-5 w-5" /></span>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('Graphics card') }}</div>
                        <div class="font-semibold">{{ hardware.gpu?.name || t('None found, AI runs on the CPU') }}<span v-if="hardware.gpu?.vram_gb" class="ml-1 text-xs font-normal text-slate-500">{{ hardware.gpu.vram_gb }} GB</span></div>
                    </div>
                </div>
            </div>
            <div class="rounded-xl bg-[color:var(--surface-2)] p-4">
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-500"><Sparkles class="h-3.5 w-3.5 text-brand" />{{ t('Best for this computer') }}</div>
                <div class="mt-1.5 text-sm"><b>{{ recommended.chat }}</b> {{ t('for chat') }} · <b>{{ recommended.embedding }}</b> {{ t('for file search') }}</div>
                <button v-if="!recommendedInstalled" class="btn btn-primary mt-3 w-full justify-center" :disabled="!!error" @click="installRecommended"><Download />{{ t('Install both') }}</button>
                <div v-else class="mt-3 flex items-center gap-1.5 text-sm font-medium text-emerald-700 dark:text-emerald-300"><Check class="h-4 w-4" />{{ t('Installed') }}</div>
            </div>
            <p v-if="!hardware.gpu?.name" class="text-sm text-slate-600 dark:text-slate-300 md:col-span-2">{{ t('Without a graphics card, small models (1B to 4B) answer in a few seconds. Bigger models can take minutes per answer.') }}</p>
            <p class="text-xs text-slate-500 md:col-span-2">{{ t('Checked on the computer that runs this app. If Ollama runs on another computer, enter its RAM under Memory settings below.') }}</p>
        </div>

        <!-- Downloads -->
        <div v-if="live.length" class="card mb-6 space-y-4">
            <h2 class="flex items-center gap-2 font-semibold"><Download class="h-4 w-4 text-brand" />{{ t('Downloads') }}</h2>
            <div v-for="d in live" :key="d.model">
                <div class="mb-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span class="font-semibold">{{ d.model }}</span>
                    <span v-if="d.state === 'queued'" class="text-slate-500">{{ t('Waiting to start…') }}</span>
                    <span v-else-if="d.state === 'downloading'" class="text-slate-500">{{ gb(d.completed) }} / {{ gb(d.total) }} GB · {{ mbps(d.speed) }}<span v-if="d.eta"> · {{ eta(d.eta) }} {{ t('left') }}</span></span>
                    <span v-else-if="d.state === 'verifying'" class="text-slate-500">{{ t('Checking the download…') }}</span>
                    <span v-else-if="d.state === 'done'" class="flex items-center gap-1 text-emerald-700 dark:text-emerald-300"><Check class="h-4 w-4" />{{ t('Installed') }}</span>
                    <span v-else-if="d.state === 'cancelled'" class="text-slate-500">{{ t('Stopped') }}</span>
                    <span v-else class="text-red-600">{{ d.error ? t(d.error) : t('Failed') }}</span>
                    <span class="ml-auto flex items-center gap-2">
                        <span v-if="active(d)" class="font-semibold tabular-nums">{{ Math.floor(d.percent) }}%</span>
                        <button v-if="active(d)" class="btn-icon !h-7 !w-7" :title="t('Stop download')" :aria-label="t('Stop download')" @click="cancel(d.model)"><X class="!h-4 !w-4" /></button>
                        <button v-if="d.state === 'failed' || d.state === 'cancelled'" class="btn btn-ghost !py-1 !text-xs" @click="install(d.model)"><RotateCcw />{{ t('Try again') }}</button>
                    </span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-[color:var(--surface-3)]">
                    <div class="h-full rounded-full transition-all duration-700"
                        :class="d.state === 'failed' ? 'bg-red-500' : d.state === 'done' ? 'bg-emerald-500' : 'bg-brand'"
                        :style="{ width: `${d.state === 'done' ? 100 : Math.max(d.percent, active(d) ? 2 : 0)}%` }" />
                </div>
            </div>
        </div>

        <!-- Loaded now -->
        <div v-if="liveRunning.length" class="card mb-6">
            <h2 class="mb-3 flex items-center gap-2 font-semibold"><Gauge class="h-4 w-4 text-brand" />{{ t('Loaded in memory now') }}</h2>
            <div v-for="m in liveRunning" :key="m.name" class="flex flex-wrap items-center gap-3 border-t border-[color:var(--border)] py-3 first:border-0 first:pt-0">
                <span class="font-medium">{{ m.name }}</span>
                <span class="text-sm text-slate-500">{{ m.size_gb }} GB</span>
                <span class="chip" :class="m.gpu_percent >= 95 ? '!text-emerald-700 dark:!text-emerald-300' : m.gpu_percent > 0 ? '!text-amber-700 dark:!text-amber-300' : ''">
                    <component :is="m.gpu_percent > 0 ? Zap : Cpu" />{{ m.gpu_percent >= 95 ? t('On the GPU') : m.gpu_percent > 0 ? `${m.gpu_percent}% ${t('GPU, rest CPU')}` : t('CPU only') }}
                </span>
                <button class="btn btn-ghost ml-auto !py-1 !text-xs" @click="unload(m.name)"><Power />{{ t('Unload') }}</button>
            </div>
            <p v-if="liveRunning.some((m) => m.gpu_percent < 95)" class="mt-2 text-xs text-slate-500">{{ t('Answers are slower when part of a model runs on the CPU. A smaller model can fit fully on the GPU.') }}</p>
        </div>

        <!-- Library -->
        <div class="mb-6">
            <div class="mb-3 flex flex-wrap items-center gap-3">
                <h2 class="font-semibold">{{ t('Model library') }}</h2>
                <div class="relative ml-auto w-full sm:w-56">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input v-model="q" class="input !py-1.5 !pl-9 !text-sm" :placeholder="t('Search models')" />
                </div>
            </div>
            <div class="mb-4 flex gap-1.5 overflow-x-auto pb-1">
                <button v-for="[key, label] in filters" :key="key" class="chip shrink-0 !py-1 !text-xs transition-colors"
                    :class="filter === key ? '!border-transparent !bg-[color:var(--brand-soft)] !text-[color:var(--brand)]' : 'hover:!text-[color:var(--text)]'" @click="filter = key">{{ t(label) }}</button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div v-for="m in shown" :key="m.name" class="flex flex-col rounded-2xl border border-[color:var(--border)] bg-[color:var(--surface)] p-4 shadow-sm"
                    :class="m.name === recommended.chat || m.name === recommended.embedding ? 'ring-2 ring-[color:var(--brand-ring)]' : ''">
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-semibold">{{ m.name }}</span>
                                <span v-if="m.name === recommended.chat || m.name === recommended.embedding" class="chip !border-transparent !bg-[color:var(--brand-soft)] !text-[color:var(--brand)]"><Star />{{ t('Recommended') }}</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ t(m.note) }}</p>
                        </div>
                        <span class="flex shrink-0 items-center gap-1 text-xs text-slate-500"><HardDrive class="h-3.5 w-3.5" />{{ m.size }} GB</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <span v-if="m.fit" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" :class="fitLabel[m.fit][1]"><component :is="fitLabel[m.fit][2]" class="h-3 w-3" />{{ t(fitLabel[m.fit][0]) }}</span>
                        <span v-for="tag in m.tags" :key="tag" class="chip !py-0.5">{{ t(tagLabel[tag]) }}</span>
                    </div>
                    <div class="mt-4 flex items-center gap-2 border-t border-[color:var(--border)] pt-3">
                        <template v-if="downloadFor(m.name)">
                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-[color:var(--surface-3)]"><div class="bg-brand h-full transition-all duration-700" :style="{ width: `${Math.max(downloadFor(m.name).percent, 2)}%` }" /></div>
                            <span class="text-xs font-semibold tabular-nums">{{ Math.floor(downloadFor(m.name).percent) }}%</span>
                            <button class="btn-icon !h-7 !w-7" :aria-label="t('Stop download')" @click="cancel(m.name)"><X class="!h-4 !w-4" /></button>
                        </template>
                        <template v-else-if="m.installed">
                            <span class="flex items-center gap-1 text-sm font-medium text-emerald-700 dark:text-emerald-300"><Check class="h-4 w-4" />{{ t('Installed') }}</span>
                            <span v-if="m.name === provider.default_model || m.name === provider.embedding_model" class="chip">{{ m.name === provider.default_model ? t('Default for chat') : t('Used for file search') }}</span>
                            <button v-else-if="!m.tags.includes('embedding')" class="btn btn-ghost !px-2.5 !py-1 !text-xs" @click="makeDefault(m.name)">{{ t('Make default') }}</button>
                            <button class="btn btn-ghost ml-auto !px-2.5 !py-1 !text-xs hover:!border-red-300 hover:!text-red-600" @click="uninstall(m.name)"><Trash2 />{{ t('Uninstall') }}</button>
                        </template>
                        <button v-else class="btn ml-auto !px-3 !py-1.5 !text-xs" :class="m.fit === 'too_big' ? 'btn-ghost' : 'btn-primary'" :disabled="!!error" @click="install(m.name)">
                            <Download />{{ t('Install') }}
                        </button>
                    </div>
                </div>
            </div>
            <p v-if="!shown.length" class="py-8 text-center text-sm text-slate-500">{{ t('No models match.') }}</p>
            <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="byName.post(route('admin.ollama.pull', provider.id), { preserveScroll: true, onSuccess: () => { byName.reset(); router.reload({ only: ['downloads'] }); } })">
                <label class="min-w-[14rem] flex-1 text-sm text-slate-500">{{ t('Or install any model from ollama.com/library by name') }}<input v-model="byName.model" class="input mt-1 font-mono" placeholder="mistral:7b" required /></label>
                <button class="btn btn-ghost" :disabled="byName.processing || !!error"><Download />{{ t('Install') }}</button>
                <p v-if="byName.errors.model" class="w-full text-sm text-red-600">{{ byName.errors.model }}</p>
            </form>
        </div>

        <!-- Installed models not in the library -->
        <div v-if="models.some((m) => !library.some((l) => l.installed && (l.name === m.name || `${l.name}:latest` === m.name)))" class="card mb-6 !p-0">
            <h2 class="px-5 pt-4 font-semibold">{{ t('Other installed models') }}</h2>
            <table class="mt-2 w-full text-sm">
                <tbody>
                    <tr v-for="m in models.filter((m) => !library.some((l) => l.name === m.name || `${l.name}:latest` === m.name))" :key="m.name">
                        <td class="font-medium">{{ m.name }} <span v-if="m.name === provider.default_model" class="chip ml-1">{{ t('default') }}</span></td>
                        <td class="text-slate-500">{{ m.size_gb }} GB</td>
                        <td class="text-xs text-slate-500">{{ m.family }} {{ m.parameters }} {{ m.quantization }}</td>
                        <td class="text-right"><button class="btn btn-ghost !px-2.5 !py-1 !text-xs hover:!text-red-600" @click="uninstall(m.name)"><Trash2 />{{ t('Uninstall') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Memory settings -->
        <form class="card space-y-4" @submit.prevent="saveSettings">
            <h2 class="flex items-center gap-2 font-semibold"><MemoryStick class="h-4 w-4 text-brand" />{{ t('Memory settings') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm">{{ t('Keep a model loaded after an answer') }}
                    <select v-model="settings.keep_alive" class="input mt-1">
                        <option v-for="k in keepAliveChoices" :key="k" :value="k">{{ t(keepAliveLabel[k]) }}</option>
                    </select>
                    <span class="mt-1 block text-xs text-slate-500">{{ t('Longer is faster for the next answer but keeps RAM busy.') }}</span>
                </label>
                <label class="block text-sm">{{ t('How much text the model reads at once') }}
                    <select v-model="settings.num_ctx" class="input mt-1">
                        <option :value="null">{{ t('Model default') }}</option>
                        <option v-for="n in contextChoices" :key="n" :value="n">{{ ctxLabel(n) }}</option>
                    </select>
                    <span class="mt-1 block text-xs text-slate-500">{{ t('Raise it for long files and chats. Each step up uses more memory.') }}</span>
                </label>
                <label class="block text-sm">{{ t('Default chat model') }}
                    <select v-model="settings.default_model" class="input mt-1">
                        <option v-for="n in chatOptions" :key="n" :value="n">{{ n }}</option>
                    </select>
                </label>
                <label class="block text-sm">{{ t('Model for file search') }}
                    <select v-model="settings.embedding_model" class="input mt-1">
                        <option v-for="n in embedOptions" :key="n" :value="n">{{ n }}</option>
                    </select>
                    <span class="mt-1 block text-xs text-slate-500">{{ t('Changing it only affects files uploaded after the change.') }}</span>
                </label>
                <label class="block text-sm">{{ t('RAM of the Ollama computer (only if Ollama runs on another computer)') }}
                    <input v-model="settings.ram_gb" type="number" min="1" step="1" class="input mt-1" :placeholder="hardware.ram_gb ? `${hardware.ram_gb}` : '16'" />
                </label>
            </div>
            <button class="btn btn-primary" :disabled="settings.processing">{{ t('Save') }}</button>
        </form>
    </AppLayout>
</template>
