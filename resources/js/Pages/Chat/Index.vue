<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUp, Brain, Check, Copy, Download, FileText, Image as ImageIcon, Lightbulb, Link2, Paperclip, Pencil, PenLine, Pin,
    PinOff, RefreshCw, Search, Share2, ShieldAlert, Sparkles, Square, ThumbsDown, ThumbsUp, Trash2, Upload, Wrench, X, Code2,
    Mic, Volume2, VolumeX, FileDown, Printer, MessageCircle, Loader2, AlertTriangle, CircleCheck, Circle, FilePlus2, Shuffle,
    Rocket,
} from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import ModelPicker from '../../Components/ModelPicker.vue';
import { useSpeech } from '../../composables/useSpeech';
import Markdown from '../../Components/Markdown.vue';
import { useT } from '../../composables/useT';
import { useChatStream } from '../../composables/useChatStream';

const props = defineProps({
    conversations: Array,
    conversation: Object,
    providers: Array,
    assistants: Array,
    knowledgeBases: Array,
    prompts: { type: Array, default: () => [] },
    search: String,
    fileExtensions: { type: Array, default: () => ['pdf', 'docx', 'xlsx', 'pptx', 'txt', 'md', 'csv', 'json', 'html'] },
    preselectAssistant: { type: Number, default: null },
    onboarding: { type: Object, default: null },
});

const t = useT();
const { streaming, send, stop } = useChatStream();

const messages = ref([]);
const approvals = ref([]);
const notices = ref([]);
const draft = ref('');
const query = ref(props.search || '');
const scroller = ref(null);
const page = usePage();
const images = ref([]);
const fileInput = ref(null);
const importInput = ref(null);

// Prompt library: typing "/" at the start opens matching saved prompts.
const promptMatches = computed(() => {
    const m = draft.value.match(/^\/([\p{L}\p{N}_-]*)$/u);
    if (!m) return [];
    return props.prompts.filter((p) => p.command.toLowerCase().startsWith(m[1].toLowerCase())).slice(0, 8);
});

function usePrompt(p) {
    let text = p.content;
    const vars = [...new Set([...text.matchAll(/\{\{\s*([^}]+?)\s*\}\}/g)].map((x) => x[1]))];
    for (const v of vars) {
        const value = window.prompt(v, '');
        if (value === null) return;
        text = text.replaceAll(new RegExp(`\\{\\{\\s*${v.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*\\}\\}`, 'g'), value);
    }
    draft.value = text;
}

function pickImages(e) {
    images.value = Array.from(e.target.files).slice(0, 4);
}

function importChats(e) {
    const file = e.target.files[0];
    if (file) router.post(route('chats.import'), { file }, { forceFormData: true });
}

async function feedback(m, value) {
    m.feedback = m.feedback === value ? null : value;
    await axiosLike('POST', route('messages.feedback', m.id), { feedback: m.feedback });
}

const providerId = ref(null);
const model = ref('');
const assistantId = ref(null);
const kbIds = ref([]);
const shareUrl = ref(null);

function syncFromProps() {
    messages.value = (props.conversation?.messages || []).map((m) => ({ ...m }));
    approvals.value = props.conversation?.pending_approvals || [];
    shareUrl.value = props.conversation?.share_url || null;
    kbIds.value = props.conversation?.knowledge_base_ids || [];
    assistantId.value = props.conversation?.assistant?.id || props.preselectAssistant || null;
    chatFiles.value = props.conversation?.files || [];
    pollFiles();
    const p = props.providers.find((x) => x.id === props.conversation?.provider_id) || props.providers[0];
    providerId.value = p?.id ?? null;
    model.value = props.conversation?.model || p?.default_model || p?.models?.[0] || '';
    notices.value = [];
    scrollDown();
}
watch(() => props.conversation, syncFromProps);
onMounted(syncFromProps);

const currentProvider = computed(() => props.providers.find((p) => p.id === providerId.value));
watch(providerId, () => {
    if (currentProvider.value && !currentProvider.value.models.includes(model.value)) {
        model.value = currentProvider.value.default_model || currentProvider.value.models[0] || '';
    }
});

const grouped = computed(() => {
    const groups = {};
    for (const c of props.conversations) {
        const key = c.pinned ? t('Pinned') : c.folder || t('Recent');
        (groups[key] ||= []).push(c);
    }
    return groups;
});

function scrollDown() {
    nextTick(() => {
        if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
    });
}

async function ensureConversation() {
    if (props.conversation) {
        const changed = props.conversation.provider_id !== providerId.value || props.conversation.model !== model.value;
        if (changed) await axiosLike('PATCH', route('chat.update', props.conversation.id), { provider_id: providerId.value, model: model.value });
        return props.conversation.id;
    }
    const res = await axiosLike('POST', route('chat.store'), { provider_id: providerId.value, model: model.value, assistant_id: assistantId.value });
    if (kbIds.value.length) await axiosLike('PATCH', route('chat.update', res.id), { knowledge_base_ids: kbIds.value });
    return res.id;
}

async function axiosLike(method, url, body) {
    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || `Error ${res.status}`);
    return res.json();
}

async function submit(extra = {}) {
    const text = draft.value.trim();
    if (!extra.continue && !extra.regenerate && !text && !images.value.length) return;
    if (streaming.value) return;
    if (!providerId.value) {
        notices.value.push({ type: 'error', text: t('No AI provider is set up yet. An admin can add one under Admin > Providers.') });
        return;
    }
    let id;
    try {
        id = await ensureConversation();
    } catch (e) {
        notices.value.push({ type: 'error', text: e.message });
        return;
    }
    let payload = { content: text, ...extra };
    if (!extra.continue && !extra.regenerate) {
        speech.listening.value && toggleMic();
        messages.value.push({ id: `u${Date.now()}`, role: 'user', content: text, images: images.value.map((f) => URL.createObjectURL(f)) });
        draft.value = '';
        if (images.value.length) {
            payload = new FormData();
            payload.append('content', text);
            images.value.forEach((f) => payload.append('images[]', f));
            images.value = [];
            if (fileInput.value) fileInput.value.value = '';
        }
    }
    if (extra.regenerate) {
        const last = messages.value.findLastIndex((m) => m.role === 'assistant');
        if (last !== -1) messages.value.splice(last, 1);
    }
    const reply = { id: `a${Date.now()}`, role: 'assistant', content: '', status: 'streaming', citations: null, tools: [], thinking: '' };
    messages.value.push(reply);
    const live = messages.value[messages.value.length - 1];
    scrollDown();

    await send(route('chat.send', id), payload, (ev) => {
        if (ev.type === 'token') {
            live.content += ev.text;
            scrollDown();
        } else if (ev.type === 'thinking') {
            live.thinking += ev.text;
        } else if (ev.type === 'citations') {
            live.citations = ev.citations;
        } else if (ev.type === 'tool') {
            live.tools.push(ev.name);
        } else if (ev.type === 'approval') {
            approvals.value.push({ id: ev.approval_id, tool: ev.tool, arguments: ev.arguments });
        } else if (ev.type === 'notice') {
            notices.value.push({ type: 'info', text: ev.message });
        } else if (ev.type === 'error') {
            live.status = 'error';
            live.content = live.content || ev.message;
            live.action = ev.action || null;
        } else if (ev.type === 'done') {
            live.status = 'done';
            live.id = ev.message_id;
        }
    });
    if (live.status === 'streaming') live.status = 'done';
    if (!props.conversation || props.conversation.id !== id) {
        router.visit(route('chat.show', id), { preserveScroll: true, replace: true });
    } else {
        router.reload({ only: ['conversations'] });
    }
}

function onKey(e) {
    if (e.key === 'Enter' && promptMatches.value.length) {
        e.preventDefault();
        usePrompt(promptMatches.value[0]);
        return;
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        submit();
    }
}

async function decide(approval, decision) {
    await axiosLike('POST', route('approvals.decide', approval.id), { decision });
    approvals.value = approvals.value.filter((a) => a.id !== approval.id);
    if (decision === 'approve') submit({ continue: true });
}

async function toggleShare() {
    const res = await axiosLike('POST', route('chat.share', props.conversation.id));
    shareUrl.value = res.share_url;
    if (res.share_url) navigator.clipboard?.writeText(res.share_url);
}

function rename() {
    const title = prompt(t('New name for this chat'), props.conversation.title);
    if (title) router.patch(route('chat.update', props.conversation.id), { title }, { preserveScroll: true });
}

function togglePin(c) {
    router.patch(route('chat.update', c.id), { pinned: !c.pinned }, { preserveScroll: true });
}

function remove() {
    if (confirm(t('Delete this chat? This cannot be undone.'))) router.delete(route('chat.destroy', props.conversation.id));
}

function setKbs() {
    if (props.conversation) router.patch(route('chat.update', props.conversation.id), { knowledge_base_ids: kbIds.value }, { preserveScroll: true, preserveState: true });
}

function doSearch() {
    router.get(route('chat.index'), query.value ? { q: query.value } : {}, { preserveState: true });
}

// Files dropped into this chat: uploaded, indexed in the background, then used for answers.
const chatFiles = ref([]);
const docInput = ref(null);
const dragging = ref(false);
const uploading = ref(false);
let filesTimer = null;
const docAccept = computed(() => props.fileExtensions.map((e) => `.${e}`).join(','));
const imageTypes = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

async function uploadDocs(files) {
    const docs = files.filter((f) => !imageTypes.includes(f.type));
    const pics = files.filter((f) => imageTypes.includes(f.type));
    if (pics.length) images.value = [...images.value, ...pics].slice(0, 4);
    if (!docs.length) return;
    if (!providerId.value) {
        notices.value.push({ type: 'error', text: t('No AI provider is set up yet. An admin can add one under Admin > Providers.') });
        return;
    }
    uploading.value = true;
    try {
        const id = await ensureConversation();
        const body = new FormData();
        docs.slice(0, 10).forEach((f) => body.append('files[]', f));
        const res = await fetch(route('chat.files.store', id), { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || `Error ${res.status}`);
        chatFiles.value = data.files;
        if (!props.conversation || props.conversation.id !== id) {
            router.visit(route('chat.show', id), { preserveScroll: true, replace: true });
            return;
        }
        pollFiles();
    } catch (e) {
        notices.value.push({ type: 'error', text: e.message });
    } finally {
        uploading.value = false;
        if (docInput.value) docInput.value.value = '';
    }
}

function pollFiles() {
    clearTimeout(filesTimer);
    if (!props.conversation || !chatFiles.value.some((f) => ['pending', 'processing'].includes(f.status))) return;
    filesTimer = setTimeout(async () => {
        try {
            const res = await fetch(route('chat.files', props.conversation.id), { headers: { Accept: 'application/json' } });
            if (res.ok) chatFiles.value = (await res.json()).files;
        } catch { /* next time */ }
        pollFiles();
    }, 2000);
}

async function removeFile(f) {
    const res = await axiosLike('DELETE', route('chat.files.destroy', [props.conversation.id, f.id]));
    chatFiles.value = res.files;
}

function onDrop(e) {
    dragging.value = false;
    uploadDocs(Array.from(e.dataTransfer?.files || []));
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]').content;
}

// Voice
const speech = useSpeech(computed(() => page.props.locale));
let draftBeforeVoice = '';
function toggleMic() {
    if (!speech.listening.value) draftBeforeVoice = draft.value ? `${draft.value} ` : '';
    speech.listen((text) => {
        draft.value = draftBeforeVoice + text;
    });
}

// Edit a question you sent: everything after it is asked again.
const editingId = ref(null);
const editText = ref('');
function startEdit(m) {
    editingId.value = m.id;
    editText.value = m.content;
}
async function saveEdit(m) {
    const text = editText.value.trim();
    if (!text || streaming.value) return;
    const i = messages.value.indexOf(m);
    messages.value.splice(i);
    editingId.value = null;
    draft.value = text;
    await submit({ edit_message_id: m.id });
}

// Ask the last question again with another model.
const retryOpen = ref(false);
async function retryWith({ providerId: pid, model: m }) {
    retryOpen.value = false;
    providerId.value = pid;
    model.value = m;
    await nextTick();
    submit({ regenerate: true });
}

function pickModel({ providerId: pid, model: m }) {
    providerId.value = pid;
    model.value = m;
}

const currentAssistant = computed(() => props.assistants.find((a) => a.id === assistantId.value));
const onboardingLabels = {
    ai: ['Connect an AI model', 'Ollama on this computer, or a cloud key'],
    files: ['Upload your files', 'Answers can then cite your own documents'],
    assistant: ['Create an assistant', 'Or pick a ready-made one from the gallery'],
    team: ['Invite your team', 'Share an invite link with your colleagues'],
};
function dismissOnboarding() {
    router.post(route('onboarding.dismiss'), {}, { preserveScroll: true });
}

function shareWhatsApp(m) {
    const text = m.content.length > 3000 ? `${m.content.slice(0, 3000)}…` : m.content;
    if (navigator.share) {
        navigator.share({ text }).catch(() => {});
        return;
    }
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
}

const copiedId = ref(null);
function copy(m) {
    navigator.clipboard?.writeText(m.content);
    copiedId.value = m.id;
    setTimeout(() => (copiedId.value = null), 1400);
}

const composer = ref(null);
function autosize() {
    const el = composer.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 240)}px`;
}
watch(draft, () => nextTick(autosize));

const kbOpen = ref(false);

const suggestions = computed(() => [
    { icon: PenLine, title: t('Write a polite letter'), text: t('Write a polite letter to parents about the school trip next week.') },
    { icon: Lightbulb, title: t('Explain simply'), text: t('Explain how solar panels work, simply, for a 12-year-old.') },
    { icon: FileText, title: t('Summarise a document'), text: t('Summarise the key points of the attached document in 5 bullets.') },
    { icon: Code2, title: t('Help with code'), text: t('Write a Laravel query that lists the 10 newest orders with their customers.') },
]);

function useSuggestion(s) {
    draft.value = s.text;
    nextTick(() => composer.value?.focus());
}

const greeting = computed(() => {
    const h = new Date().getHours();
    if (h < 12) return t('Good morning');
    if (h < 18) return t('Good afternoon');
    return t('Good evening');
});
const firstName = computed(() => (page.props.auth?.user?.name || '').split(' ')[0]);
</script>

<template>
    <AppLayout :title="conversation?.title || t('Chat')" wide>
        <template #sidebar>
            <div class="space-y-2 px-3">
                <form class="relative" @submit.prevent="doSearch">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[color:var(--muted)]" />
                    <input v-model="query" class="input !rounded-lg !py-1.5 !pl-9 !text-sm !shadow-none" :placeholder="t('Search chats')" />
                </form>
            </div>
            <div class="mt-3 min-h-0 flex-1 overflow-y-auto px-3 pb-3 text-sm">
                <div v-for="(items, group) in grouped" :key="group" class="mb-4">
                    <div class="px-2 pb-1 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ group }}</div>
                    <div v-for="c in items" :key="c.id" class="group relative flex items-center rounded-lg transition-colors"
                        :class="conversation?.id === c.id ? 'bg-[color:var(--surface)] shadow-sm ring-1 ring-[color:var(--border)] dark:bg-[color:var(--surface-3)]' : 'hover:bg-[color:var(--surface-3)]/60'">
                        <Link :href="route('chat.show', c.id)" class="min-w-0 flex-1 truncate px-2.5 py-2" :class="conversation?.id === c.id ? 'font-medium' : 'text-[color:var(--text)]/80'">{{ c.title }}</Link>
                        <button class="btn-icon !h-7 !w-7 mr-1 opacity-0 group-hover:opacity-100 focus:opacity-100" :title="c.pinned ? t('Unpin') : t('Pin')" @click="togglePin(c)">
                            <component :is="c.pinned ? PinOff : Pin" class="!h-3.5 !w-3.5" />
                        </button>
                    </div>
                </div>
                <p v-if="!conversations.length" class="px-2 py-6 text-center text-xs text-[color:var(--muted)]">{{ t('No chats yet.') }}</p>
                <button class="menu-item mt-2 !text-xs !text-[color:var(--muted)]" @click="importInput.click()"><Upload class="!h-3.5 !w-3.5" />{{ t('Import chats from ChatGPT or Open WebUI') }}</button>
                <input ref="importInput" type="file" accept=".json,application/json" class="hidden" @change="importChats" />
            </div>
        </template>

        <section class="relative flex h-full min-w-0 flex-col" @dragover.prevent="dragging = true" @dragleave.self="dragging = false" @drop.prevent="onDrop">
            <div v-if="dragging" class="animate-fade-in pointer-events-none absolute inset-3 z-40 grid place-items-center rounded-3xl border-2 border-dashed border-[color:var(--brand)] bg-[color:var(--brand-soft)] backdrop-blur-sm">
                <div class="text-center"><FilePlus2 class="mx-auto mb-2 h-10 w-10 text-brand" /><div class="font-semibold">{{ t('Drop files to ask about them') }}</div><div class="text-sm text-[color:var(--muted)]">PDF, Word, Excel, PowerPoint, {{ t('pictures') }}</div></div>
            </div>
            <!-- Toolbar -->
            <div class="glass z-10 flex flex-wrap items-center gap-2 border-b border-[color:var(--border)] px-4 py-2.5 text-sm">
                <ModelPicker :providers="providers" :provider-id="providerId" :model="model" @pick="pickModel" />
                <select v-if="!conversation && assistants.length" v-model="assistantId" class="input !w-auto !rounded-xl !py-1.5" :aria-label="t('Assistant')">
                    <option :value="null">{{ t('No assistant') }}</option>
                    <option v-for="a in assistants" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
                <span v-else-if="conversation?.assistant" class="chip"><Sparkles />{{ conversation.assistant.name }}</span>
                <div v-if="conversation" class="ml-auto flex items-center gap-0.5">
                    <button class="btn-icon" :title="t('Rename')" :aria-label="t('Rename')" @click="rename"><Pencil /></button>
                    <button class="btn-icon" :class="shareUrl ? 'is-active' : ''" :title="shareUrl ? t('Stop sharing') : t('Share')" :aria-label="shareUrl ? t('Stop sharing') : t('Share')" @click="toggleShare"><Share2 /></button>
                    <a class="btn-icon" :href="route('chat.export', conversation.id)" :title="t('Export')" :aria-label="t('Export')"><Download /></a>
                    <button class="btn-icon hover:!bg-red-50 hover:!text-red-600 dark:hover:!bg-red-950/40" :title="t('Delete')" :aria-label="t('Delete')" @click="remove"><Trash2 /></button>
                </div>
            </div>
            <div v-if="shareUrl" class="animate-fade-in flex items-center gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100">
                <Link2 class="h-3.5 w-3.5 shrink-0" /><span class="truncate">{{ t('Anyone with this link can read the chat:') }} {{ shareUrl }}</span>
            </div>

            <!-- Messages -->
            <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto">
                <div class="mx-auto max-w-3xl px-4 pb-10 pt-8 md:px-6">
                    <div v-if="!messages.length" class="relative flex min-h-[55vh] flex-col items-center justify-center text-center">
                        <div class="glow -top-10 h-56 w-56" />
                        <div class="bg-brand animate-fade-up relative mb-6 grid h-14 w-14 place-items-center rounded-2xl text-white shadow-xl shadow-[color:var(--brand-ring)]"><Sparkles class="h-7 w-7" /></div>
                        <h2 class="animate-fade-up relative text-3xl font-semibold tracking-tight md:text-4xl">
                            {{ greeting }}<span v-if="firstName">, <span class="gradient-text">{{ firstName }}</span></span>
                        </h2>
                        <p class="animate-fade-up relative mt-3 text-[color:var(--muted)]">{{ t('How can I help today?') }}</p>
                        <p v-if="!providers.length" class="relative mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100">
                            {{ t('No AI provider is set up yet. An admin can add one under Admin > Providers.') }}
                        </p>
                        <div v-if="onboarding" class="animate-fade-up relative mt-8 w-full rounded-2xl border border-[color:var(--border)] bg-[color:var(--surface)] p-5 text-left shadow-sm">
                            <div class="mb-3 flex items-center gap-2">
                                <Rocket class="h-4 w-4 text-brand" /><span class="font-semibold">{{ t('Getting started') }}</span>
                                <span class="text-xs text-[color:var(--muted)]">{{ onboarding.steps.filter((x) => x.done).length }}/{{ onboarding.steps.length }}</span>
                                <button class="btn-icon ml-auto !h-7 !w-7" :title="t('Hide')" :aria-label="t('Hide')" @click="dismissOnboarding"><X class="!h-4 !w-4" /></button>
                            </div>
                            <div class="mb-4 h-1.5 overflow-hidden rounded-full bg-[color:var(--surface-3)]"><div class="bg-brand h-full" :style="{ width: `${(onboarding.steps.filter((x) => x.done).length / onboarding.steps.length) * 100}%` }" /></div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <Link v-for="st in onboarding.steps" :key="st.key" :href="st.url" class="flex items-start gap-3 rounded-xl p-2.5 transition-colors hover:bg-[color:var(--surface-2)]" :class="st.done ? 'opacity-60' : ''">
                                    <component :is="st.done ? CircleCheck : Circle" class="mt-0.5 h-5 w-5 shrink-0" :class="st.done ? 'text-emerald-600' : 'text-[color:var(--muted)]'" />
                                    <span><span class="block text-sm font-medium" :class="st.done ? 'line-through' : ''">{{ t(onboardingLabels[st.key][0]) }}</span><span class="block text-xs text-[color:var(--muted)]">{{ t(onboardingLabels[st.key][1]) }}</span></span>
                                </Link>
                            </div>
                        </div>
                        <div v-if="providers.length && currentAssistant?.starters?.length" class="relative mt-8 w-full">
                            <div class="mb-3 text-sm font-medium text-[color:var(--muted)]">{{ currentAssistant.name }}</div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <button v-for="q in currentAssistant.starters" :key="q" class="animate-fade-up rounded-2xl border border-[color:var(--border)] bg-[color:var(--surface)] px-4 py-3 text-left text-sm shadow-sm transition-all hover:-translate-y-0.5 hover:border-[color:var(--brand-ring)]" @click="draft = q; nextTick(() => composer?.focus())">{{ q }}</button>
                            </div>
                        </div>
                        <div v-else-if="providers.length" class="relative mt-10 grid w-full gap-3 sm:grid-cols-2">
                            <button v-for="(s, i) in suggestions" :key="s.title" class="animate-fade-up group flex items-start gap-3 rounded-2xl border border-[color:var(--border)] bg-[color:var(--surface)] p-4 text-left shadow-sm transition-all hover:-translate-y-0.5 hover:border-[color:var(--brand-ring)] hover:shadow-md"
                                :style="{ animationDelay: `${80 + i * 50}ms` }" @click="useSuggestion(s)">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[color:var(--brand-soft)] text-brand transition-colors"><component :is="s.icon" class="h-[1.1rem] w-[1.1rem]" /></span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold">{{ s.title }}</span>
                                    <span class="mt-0.5 line-clamp-2 block text-xs text-[color:var(--muted)]">{{ s.text }}</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <div class="space-y-8">
                        <div v-for="m in messages" :key="m.id" class="animate-fade-up" :class="m.role === 'user' ? 'flex justify-end' : ''">
                            <div v-if="m.role === 'user' && editingId === m.id" class="w-full max-w-[85%] rounded-3xl border border-[color:var(--brand-ring)] bg-[color:var(--surface)] p-3 shadow-sm">
                                <textarea v-model="editText" rows="3" class="block w-full resize-y bg-transparent px-2 py-1 text-[0.95rem] outline-none" @keydown.enter.exact.prevent="saveEdit(m)" @keydown.esc="editingId = null" />
                                <div class="mt-2 flex justify-end gap-2">
                                    <button class="btn btn-ghost !py-1 !text-xs" @click="editingId = null">{{ t('Cancel') }}</button>
                                    <button class="btn btn-primary !py-1 !text-xs" :disabled="!editText.trim() || streaming" @click="saveEdit(m)">{{ t('Save and ask again') }}</button>
                                </div>
                            </div>
                            <div v-else-if="m.role === 'user'" class="group/u flex max-w-[85%] items-start gap-1">
                                <button v-if="typeof m.id === 'number' && !streaming" class="btn-icon mt-1.5 !h-7 !w-7 opacity-0 transition-opacity group-hover/u:opacity-100 focus:opacity-100" :title="t('Edit question')" :aria-label="t('Edit question')" @click="startEdit(m)"><Pencil class="!h-3.5 !w-3.5" /></button>
                                <div class="whitespace-pre-wrap rounded-3xl rounded-br-lg bg-[color:var(--surface-3)] px-5 py-3 text-[0.95rem] leading-relaxed dark:bg-[color:var(--surface-2)]">
                                    <div v-if="m.images?.length" class="mb-2 flex flex-wrap gap-2"><img v-for="src in m.images" :key="src" :src="src" alt="" class="h-28 rounded-xl object-cover ring-1 ring-black/5" /></div>{{ m.content }}
                                </div>
                            </div>
                            <div v-else class="group flex gap-4">
                                <span class="bg-brand mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full text-white shadow-md shadow-[color:var(--brand-ring)]"><Sparkles class="h-4 w-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <details v-if="m.thinking" class="mb-3 rounded-xl border border-[color:var(--border)] bg-[color:var(--surface-2)] px-3 py-2 text-sm text-[color:var(--muted)]">
                                        <summary class="flex cursor-pointer list-none items-center gap-2 font-medium"><Brain class="h-4 w-4" />{{ t('Thinking') }}</summary>
                                        <p class="mt-2 whitespace-pre-wrap">{{ m.thinking }}</p>
                                    </details>
                                    <div v-if="m.tools?.length" class="mb-3 flex flex-wrap gap-1.5">
                                        <span v-for="tool in m.tools" :key="tool" class="chip"><Wrench />{{ t('Used tool') }}: {{ tool }}</span>
                                    </div>
                                    <Markdown :text="m.content" />
                                    <span v-if="m.status === 'streaming' && !m.content" class="typing"><span /><span /><span /></span>
                                    <div v-if="m.status === 'error'" class="mt-2 flex flex-wrap items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">
                                        <AlertTriangle class="h-4 w-4 shrink-0" />{{ t('This reply did not finish.') }}
                                        <a v-if="m.action" :href="m.action.url" class="btn btn-ghost !py-1 !text-xs">{{ t(m.action.label) }}</a>
                                        <button v-if="m === messages[messages.length - 1] && !streaming" class="btn btn-ghost !py-1 !text-xs" @click="submit({ regenerate: true })"><RefreshCw />{{ t('Try again') }}</button>
                                    </div>
                                    <div v-if="m.citations?.length" class="mt-4">
                                        <div class="mb-2 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ t('Sources') }}</div>
                                        <div class="flex flex-wrap gap-2">
                                            <span v-for="c in m.citations" :key="c.n" :title="c.excerpt" class="inline-flex max-w-full items-center gap-2 rounded-xl border border-[color:var(--border)] bg-[color:var(--surface)] py-1.5 pl-1.5 pr-3 text-xs shadow-sm">
                                                <span class="grid h-5 w-5 shrink-0 place-items-center rounded-md bg-[color:var(--brand-soft)] text-[0.65rem] font-bold text-brand">{{ c.n }}</span>
                                                <FileText class="h-3.5 w-3.5 shrink-0 text-[color:var(--muted)]" />
                                                <span class="truncate font-medium">{{ c.document }}</span><span v-if="c.page" class="shrink-0 text-[color:var(--muted)]">· {{ t('page') }} {{ c.page }}</span>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="mt-2 flex items-center gap-0.5 text-[color:var(--muted)] opacity-0 transition-opacity group-hover:opacity-100" :class="m === messages[messages.length - 1] && !streaming ? '!opacity-100' : ''">
                                        <button class="btn-icon !h-8 !w-8" :title="t('Copy')" :aria-label="t('Copy')" @click="copy(m)"><component :is="copiedId === m.id ? Check : Copy" class="!h-4 !w-4" /></button>
                                        <button v-if="typeof m.id === 'number'" class="btn-icon !h-8 !w-8" :class="m.feedback === 1 ? 'is-active' : ''" :title="t('Good answer')" :aria-label="t('Good answer')" @click="feedback(m, 1)"><ThumbsUp class="!h-4 !w-4" /></button>
                                        <button v-if="typeof m.id === 'number'" class="btn-icon !h-8 !w-8" :class="m.feedback === -1 ? '!bg-red-50 !text-red-600 dark:!bg-red-950/40' : ''" :title="t('Bad answer')" :aria-label="t('Bad answer')" @click="feedback(m, -1)"><ThumbsDown class="!h-4 !w-4" /></button>
                                        <button v-if="m === messages[messages.length - 1] && !streaming" class="btn-icon !h-8 !w-8" :title="t('Regenerate')" :aria-label="t('Regenerate')" @click="submit({ regenerate: true })"><RefreshCw class="!h-4 !w-4" /></button>
                                        <div v-if="m === messages[messages.length - 1] && !streaming && providers.length" class="relative">
                                            <button class="btn-icon !h-8 !w-8" :title="t('Try with another model')" :aria-label="t('Try with another model')" @click="retryOpen = !retryOpen"><Shuffle class="!h-4 !w-4" /></button>
                                            <div v-if="retryOpen" class="popover absolute bottom-full left-0 z-30 mb-2 max-h-72 w-64 overflow-y-auto">
                                                <div class="px-3 pb-1 pt-1.5 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ t('Ask again with') }}</div>
                                                <template v-for="p in providers" :key="p.id">
                                                    <button v-for="pm in p.models" :key="`${p.id}:${pm}`" class="menu-item" @click="retryWith({ providerId: p.id, model: pm })">{{ p.meta?.[pm]?.label || pm }} <span class="ml-auto text-xs text-[color:var(--muted)]">{{ p.name }}</span></button>
                                                </template>
                                            </div>
                                        </div>
                                        <button v-if="speech.canSpeak && m.content" class="btn-icon !h-8 !w-8" :class="speech.speakingId.value === m.id ? 'is-active' : ''" :title="t('Read aloud')" :aria-label="t('Read aloud')" @click="speech.speak(m.id, m.content)"><component :is="speech.speakingId.value === m.id ? VolumeX : Volume2" class="!h-4 !w-4" /></button>
                                        <a v-if="typeof m.id === 'number'" class="btn-icon !h-8 !w-8" :href="route('messages.download', [m.id, 'doc'])" :title="t('Download as Word')" :aria-label="t('Download as Word')"><FileDown class="!h-4 !w-4" /></a>
                                        <a v-if="typeof m.id === 'number'" class="btn-icon !h-8 !w-8" :href="route('messages.download', [m.id, 'print'])" target="_blank" rel="noopener" :title="t('Save as PDF')" :aria-label="t('Save as PDF')"><Printer class="!h-4 !w-4" /></a>
                                        <button v-if="m.content" class="btn-icon !h-8 !w-8" :title="t('Share to WhatsApp')" :aria-label="t('Share to WhatsApp')" @click="shareWhatsApp(m)"><MessageCircle class="!h-4 !w-4" /></button>
                                        <span v-if="m.model" class="ml-2 text-xs">{{ m.model }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-for="a in approvals" :key="a.id" class="animate-fade-up rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm shadow-sm dark:border-amber-800/70 dark:bg-amber-950/30">
                            <div class="flex items-start gap-3">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300"><ShieldAlert class="h-5 w-5" /></span>
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold">{{ t('The AI wants to run a tool that can change things:') }} {{ a.tool }}</div>
                                    <pre class="mt-3 overflow-x-auto rounded-xl bg-white/70 p-3 font-mono text-xs dark:bg-black/30">{{ JSON.stringify(a.arguments, null, 2) }}</pre>
                                    <div class="mt-4 flex gap-2">
                                        <button class="btn btn-primary" @click="decide(a, 'approve')"><Check />{{ t('Approve and run') }}</button>
                                        <button class="btn btn-ghost" @click="decide(a, 'reject')"><X />{{ t('Reject') }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-for="(n, i) in notices" :key="i" class="animate-fade-in rounded-xl px-4 py-2.5 text-sm" :class="n.type === 'error' ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300' : 'bg-[color:var(--surface-2)] text-[color:var(--muted)]'">{{ n.text }}</div>
                    </div>
                </div>
            </div>

            <!-- Composer -->
            <div class="px-4 pb-4 md:px-6">
                <div class="relative mx-auto max-w-3xl">
                    <div v-if="promptMatches.length" class="popover absolute bottom-full left-0 right-0 mb-2">
                        <button v-for="p in promptMatches" :key="p.id" class="menu-item" @click="usePrompt(p)"><code class="rounded bg-[color:var(--brand-soft)] px-1.5 py-0.5 font-mono text-xs text-brand">/{{ p.command }}</code> {{ p.title }}</button>
                    </div>
                    <form class="composer rounded-[1.6rem] border border-[color:var(--border)] bg-[color:var(--surface)] p-2 shadow-[0_8px_30px_-12px_rgb(0_0_0/0.18)] transition-all focus-within:border-[color:var(--brand-ring)] focus-within:shadow-[0_0_0_4px_var(--brand-ring),0_8px_30px_-12px_rgb(0_0_0/0.18)]" @submit.prevent="submit()">
                        <div v-if="chatFiles.length" class="flex flex-wrap gap-2 px-2 pt-1">
                            <span v-for="f in chatFiles" :key="f.id" class="chip !max-w-[16rem]" :title="f.error || ''" :class="f.status === 'failed' ? '!border-red-300 !text-red-600' : ''">
                                <Loader2 v-if="['pending', 'processing'].includes(f.status)" class="animate-spin" /><FileText v-else-if="f.status === 'ready'" class="!text-emerald-600" /><AlertTriangle v-else />
                                <span class="truncate">{{ f.name }}</span>
                                <span v-if="['pending', 'processing'].includes(f.status)" class="shrink-0">{{ t('reading…') }}</span>
                                <button type="button" class="shrink-0 hover:text-red-600" :aria-label="t('Remove')" @click="removeFile(f)"><X /></button>
                            </span>
                        </div>
                        <div v-if="images.length" class="flex flex-wrap gap-2 px-2 pt-1">
                            <span v-for="f in images" :key="f.name" class="chip"><ImageIcon />{{ f.name }}</span>
                            <button type="button" class="chip hover:!text-red-600" @click="images = []"><X />{{ t('Remove') }}</button>
                        </div>
                        <textarea ref="composer" v-model="draft" rows="1" class="block max-h-60 w-full resize-none bg-transparent px-3 pb-1 pt-2.5 text-[0.95rem] leading-relaxed outline-none placeholder:text-[color:var(--muted)]"
                            :placeholder="t('Write a message. Enter sends, Shift+Enter adds a line, / opens saved prompts.')" @keydown="onKey" />
                        <div class="flex items-center gap-1 px-1 pt-1">
                            <button type="button" class="btn-icon" :title="t('Attach a picture (for models that can see)')" :aria-label="t('Attach a picture (for models that can see)')" @click="fileInput.click()"><ImageIcon /></button>
                            <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple class="hidden" @change="pickImages" />
                            <button type="button" class="btn-icon" :title="t('Attach a file to ask about')" :aria-label="t('Attach a file to ask about')" :disabled="uploading" @click="docInput.click()"><Loader2 v-if="uploading" class="animate-spin" /><FilePlus2 v-else /></button>
                            <input ref="docInput" type="file" :accept="docAccept" multiple class="hidden" @change="uploadDocs(Array.from($event.target.files))" />
                            <button v-if="speech.canListen" type="button" class="btn-icon" :class="speech.listening.value ? '!bg-red-50 !text-red-600 dark:!bg-red-950/40' : ''" :title="speech.listening.value ? t('Stop listening') : t('Speak your message')" :aria-label="speech.listening.value ? t('Stop listening') : t('Speak your message')" @click="toggleMic"><Mic :class="speech.listening.value ? 'animate-pulse' : ''" /></button>
                            <div v-if="knowledgeBases.length" class="relative">
                                <button type="button" class="btn-icon !w-auto gap-1.5 px-2.5 text-xs font-medium" :class="kbIds.length ? 'is-active' : ''" @click="kbOpen = !kbOpen">
                                    <Paperclip />{{ t('Files') }}<span v-if="kbIds.length">({{ kbIds.length }})</span>
                                </button>
                                <div v-if="kbOpen" class="popover absolute bottom-full left-0 z-20 mb-2 w-64">
                                    <div class="px-3 pb-1 pt-1.5 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ t('Knowledge') }}</div>
                                    <label v-for="kb in knowledgeBases" :key="kb.id" class="menu-item cursor-pointer">
                                        <input type="checkbox" :value="kb.id" v-model="kbIds" class="h-4 w-4" @change="setKbs" /> {{ kb.name }}
                                    </label>
                                </div>
                            </div>
                            <div class="ml-auto">
                                <button v-if="streaming" type="button" class="grid h-9 w-9 place-items-center rounded-full bg-[color:var(--text)] text-[color:var(--surface)] transition-transform hover:scale-105" :title="t('Stop')" :aria-label="t('Stop')" @click="stop"><Square class="h-3.5 w-3.5 fill-current" /></button>
                                <button v-else class="bg-brand grid h-9 w-9 place-items-center rounded-full text-white shadow-md shadow-[color:var(--brand-ring)] transition-all hover:scale-105 disabled:scale-100 disabled:opacity-35 disabled:shadow-none" :disabled="!draft.trim() && !images.length" :title="t('Send')" :aria-label="t('Send')"><ArrowUp class="h-[1.1rem] w-[1.1rem]" :stroke-width="2.5" /></button>
                            </div>
                        </div>
                    </form>
                    <p class="mt-2 text-center text-[0.7rem] text-[color:var(--muted)]">{{ t('AI can make mistakes. Check important facts.') }}</p>
                </div>
            </div>
        </section>
    </AppLayout>
</template>
