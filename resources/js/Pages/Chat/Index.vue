<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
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
});

const t = useT();
const { streaming, send, stop } = useChatStream();

const messages = ref([]);
const approvals = ref([]);
const notices = ref([]);
const draft = ref('');
const query = ref(props.search || '');
const scroller = ref(null);
const sidebarOpen = ref(typeof window === 'undefined' || window.innerWidth >= 768);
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
    assistantId.value = props.conversation?.assistant?.id || null;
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

function copy(text) {
    navigator.clipboard?.writeText(text);
}
</script>

<template>
    <AppLayout :title="conversation?.title || t('Chat')" wide>
        <div class="flex h-full">
            <aside v-show="sidebarOpen" class="flex w-72 shrink-0 flex-col border-r border-slate-200 dark:border-slate-800">
                <div class="space-y-2 p-3">
                    <Link :href="route('chat.index')" class="btn btn-primary w-full justify-center">+ {{ t('New chat') }}</Link>
                    <form @submit.prevent="doSearch"><input v-model="query" class="input" :placeholder="t('Search chats')" /></form>
                    <button class="w-full text-left text-xs text-slate-500 hover:underline" @click="importInput.click()">⇪ {{ t('Import chats from ChatGPT or Open WebUI') }}</button>
                    <input ref="importInput" type="file" accept=".json,application/json" class="hidden" @change="importChats" />
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-2 pb-3 text-sm">
                    <div v-for="(items, group) in grouped" :key="group" class="mb-3">
                        <div class="px-2 py-1 text-xs font-semibold uppercase text-slate-500">{{ group }}</div>
                        <div v-for="c in items" :key="c.id" class="group flex items-center rounded-lg"
                            :class="conversation?.id === c.id ? 'bg-slate-200 dark:bg-slate-800' : 'hover:bg-slate-100 dark:hover:bg-slate-900'">
                            <Link :href="route('chat.show', c.id)" class="min-w-0 flex-1 truncate px-2 py-1.5">{{ c.title }}</Link>
                            <button class="px-2 opacity-0 group-hover:opacity-100" :title="c.pinned ? t('Unpin') : t('Pin')" @click="togglePin(c)">{{ c.pinned ? '★' : '☆' }}</button>
                        </div>
                    </div>
                    <p v-if="!conversations.length" class="px-2 text-slate-500">{{ t('No chats yet.') }}</p>
                </div>
            </aside>

            <section class="flex min-w-0 flex-1 flex-col">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
                    <button class="btn btn-ghost !px-2 !py-1" @click="sidebarOpen = !sidebarOpen" :aria-label="t('Toggle sidebar')">☰</button>
                    <select v-model="providerId" class="input !w-auto !py-1" :aria-label="t('Provider')">
                        <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <select v-model="model" class="input !w-auto !py-1" :aria-label="t('Model')">
                        <option v-for="m in currentProvider?.models || []" :key="m" :value="m">{{ m }}</option>
                    </select>
                    <select v-if="!conversation" v-model="assistantId" class="input !w-auto !py-1" :aria-label="t('Assistant')">
                        <option :value="null">{{ t('No assistant') }}</option>
                        <option v-for="a in assistants" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                    <span v-else-if="conversation.assistant" class="rounded-full bg-slate-200 px-2 py-0.5 dark:bg-slate-800">{{ conversation.assistant.name }}</span>
                    <details v-if="knowledgeBases.length" class="relative">
                        <summary class="btn btn-ghost !py-1 cursor-pointer list-none">📎 {{ t('Files') }} ({{ kbIds.length }})</summary>
                        <div class="absolute z-10 mt-1 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow dark:border-slate-700 dark:bg-slate-900">
                            <label v-for="kb in knowledgeBases" :key="kb.id" class="flex items-center gap-2 px-2 py-1">
                                <input type="checkbox" :value="kb.id" v-model="kbIds" @change="setKbs" /> {{ kb.name }}
                            </label>
                        </div>
                    </details>
                    <div v-if="conversation" class="ml-auto flex items-center gap-1">
                        <button class="btn btn-ghost !py-1" @click="rename">{{ t('Rename') }}</button>
                        <button class="btn btn-ghost !py-1" @click="toggleShare">{{ shareUrl ? t('Stop sharing') : t('Share') }}</button>
                        <a class="btn btn-ghost !py-1" :href="route('chat.export', conversation.id)">{{ t('Export') }}</a>
                        <button class="btn btn-ghost !py-1 text-red-600" @click="remove">{{ t('Delete') }}</button>
                    </div>
                </div>
                <p v-if="shareUrl" class="bg-amber-50 px-4 py-1 text-xs text-amber-900 dark:bg-amber-900/30 dark:text-amber-100">{{ t('Anyone with this link can read the chat:') }} {{ shareUrl }}</p>

                <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto">
                    <div class="mx-auto max-w-3xl space-y-6 px-4 py-6">
                        <div v-if="!messages.length" class="py-20 text-center">
                            <h2 class="text-2xl font-semibold">{{ t('How can I help today?') }}</h2>
                            <p v-if="!providers.length" class="mt-3 text-sm text-slate-500">
                                {{ t('No AI provider is set up yet. An admin can add one under Admin > Providers.') }}
                            </p>
                        </div>
                        <div v-for="m in messages" :key="m.id" :class="m.role === 'user' ? 'flex justify-end' : ''">
                            <div v-if="m.role === 'user'" class="max-w-[85%] whitespace-pre-wrap rounded-2xl bg-slate-200 px-4 py-2 dark:bg-slate-800">
                                <div v-if="m.images?.length" class="mb-2 flex flex-wrap gap-2"><img v-for="src in m.images" :key="src" :src="src" alt="" class="h-24 rounded-lg object-cover" /></div>{{ m.content }}
                            </div>
                            <div v-else class="group">
                                <details v-if="m.thinking" class="mb-2 text-sm text-slate-500"><summary>{{ t('Thinking') }}</summary><p class="whitespace-pre-wrap">{{ m.thinking }}</p></details>
                                <div v-for="tool in m.tools || []" :key="tool" class="mb-1 text-xs text-slate-500">🔧 {{ t('Used tool') }}: {{ tool }}</div>
                                <Markdown :text="m.content" />
                                <span v-if="m.status === 'streaming' && !m.content" class="inline-block h-4 w-2 animate-pulse bg-slate-400" />
                                <p v-if="m.status === 'error'" class="mt-1 text-sm text-red-600">{{ t('This reply did not finish.') }}</p>
                                <div v-if="m.citations?.length" class="mt-3 space-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
                                    <div class="font-semibold">{{ t('Sources') }}</div>
                                    <div v-for="c in m.citations" :key="c.n" :title="c.excerpt">[{{ c.n }}] {{ c.document }}<span v-if="c.page"> · {{ t('page') }} {{ c.page }}</span></div>
                                </div>
                                <div class="mt-1 flex gap-3 text-xs text-slate-500 opacity-0 group-hover:opacity-100">
                                    <button @click="copy(m.content)">{{ t('Copy') }}</button>
                                    <button v-if="typeof m.id === 'number'" :class="m.feedback === 1 ? 'text-green-600 opacity-100' : ''" :aria-label="t('Good answer')" @click="feedback(m, 1)">👍</button>
                                    <button v-if="typeof m.id === 'number'" :class="m.feedback === -1 ? 'text-red-600 opacity-100' : ''" :aria-label="t('Bad answer')" @click="feedback(m, -1)">👎</button>
                                    <button v-if="m === messages[messages.length - 1] && !streaming" @click="submit({ regenerate: true })">{{ t('Regenerate') }}</button>
                                    <span v-if="m.model">{{ m.model }}</span>
                                </div>
                            </div>
                        </div>
                        <div v-for="a in approvals" :key="a.id" class="card border-amber-400 bg-amber-50 text-sm dark:bg-amber-900/20">
                            <div class="font-semibold">{{ t('The AI wants to run a tool that can change things:') }} {{ a.tool }}</div>
                            <pre class="mt-2 overflow-x-auto text-xs">{{ JSON.stringify(a.arguments, null, 2) }}</pre>
                            <div class="mt-2 flex gap-2">
                                <button class="btn btn-primary" @click="decide(a, 'approve')">{{ t('Approve and run') }}</button>
                                <button class="btn btn-ghost" @click="decide(a, 'reject')">{{ t('Reject') }}</button>
                            </div>
                        </div>
                        <div v-for="(n, i) in notices" :key="i" class="text-sm" :class="n.type === 'error' ? 'text-red-600' : 'text-slate-500'">{{ n.text }}</div>
                    </div>
                </div>

                <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                    <div v-if="promptMatches.length" class="mx-auto mb-2 max-w-3xl rounded-xl border border-slate-200 bg-white p-1 text-sm shadow dark:border-slate-700 dark:bg-slate-900">
                        <button v-for="p in promptMatches" :key="p.id" class="block w-full rounded-lg px-3 py-1.5 text-left hover:bg-slate-100 dark:hover:bg-slate-800" @click="usePrompt(p)"><code>/{{ p.command }}</code> {{ p.title }}</button>
                    </div>
                    <div v-if="images.length" class="mx-auto mb-2 flex max-w-3xl gap-2 text-xs"><span v-for="f in images" :key="f.name" class="rounded bg-slate-200 px-2 py-1 dark:bg-slate-800">🖼 {{ f.name }}</span><button class="text-red-600" @click="images = []">✕</button></div>
                    <form class="mx-auto flex max-w-3xl items-end gap-2" @submit.prevent="submit()">
                        <button type="button" class="btn btn-ghost" :title="t('Attach a picture (for models that can see)')" @click="fileInput.click()">🖼</button>
                        <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple class="hidden" @change="pickImages" />
                        <textarea v-model="draft" rows="2" class="input max-h-60 min-h-[3rem] resize-y" :placeholder="t('Write a message. Enter sends, Shift+Enter adds a line, / opens saved prompts.')" @keydown="onKey" />
                        <button v-if="streaming" type="button" class="btn btn-ghost" @click="stop">{{ t('Stop') }}</button>
                        <button v-else class="btn btn-primary" :disabled="!draft.trim() && !images.length">{{ t('Send') }}</button>
                    </form>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
