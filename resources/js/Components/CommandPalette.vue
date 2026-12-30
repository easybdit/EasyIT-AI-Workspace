<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { BookOpen, Bot, CornerDownLeft, FileText, MessageSquare, Search, Settings2 } from 'lucide-vue-next';
import { useT } from '../composables/useT';

const t = useT();
const page = usePage();
const open = ref(false);
const q = ref('');
const results = ref({ chats: [], assistants: [], knowledge: [] });
const active = ref(0);
const input = ref(null);
let timer = null;

const pages = computed(() => {
    const list = [
        [t('New chat'), route('chat.index'), MessageSquare],
        [t('Knowledge'), route('knowledge.index'), BookOpen],
        [t('Assistants'), route('assistants.index'), Bot],
        [t('Prompts'), route('prompts.index'), FileText],
        [t('Compare'), route('compare'), FileText],
        [t('Account and API keys'), route('account.edit'), Settings2],
    ];
    if (page.props.auth?.user?.is_admin) {
        list.push([t('Providers'), route('admin.providers.index'), Settings2], [t('Users'), route('admin.users.index'), Settings2],
            [t('Settings'), route('admin.settings.edit'), Settings2], [t('Usage'), route('admin.usage.index'), Settings2], [t('Health'), route('admin.health'), Settings2]);
    }
    return list.filter(([label]) => !q.value || label.toLowerCase().includes(q.value.toLowerCase()))
        .map(([title, url, icon]) => ({ title, url, icon, group: t('Go to') }));
});

const items = computed(() => [
    ...results.value.chats.map((r) => ({ ...r, icon: MessageSquare, group: t('Chats') })),
    ...results.value.assistants.map((r) => ({ ...r, icon: Bot, group: t('Assistants') })),
    ...results.value.knowledge.map((r) => ({ ...r, icon: BookOpen, group: t('Knowledge') })),
    ...pages.value,
]);

async function load() {
    try {
        const res = await fetch(`${route('search')}?q=${encodeURIComponent(q.value)}`, { headers: { Accept: 'application/json' } });
        if (res.ok) results.value = await res.json();
    } catch { /* keep old results */ }
}
watch(q, () => {
    active.value = 0;
    clearTimeout(timer);
    timer = setTimeout(load, 180);
});

function show() {
    open.value = true;
    q.value = '';
    load();
    nextTick(() => input.value?.focus());
}
function go(item) {
    if (!item) return;
    open.value = false;
    router.visit(item.url);
}
function onKey(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        open.value ? (open.value = false) : show();
    } else if (open.value && e.key === 'Escape') {
        open.value = false;
    }
}
function onListKey(e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); active.value = Math.min(active.value + 1, items.value.length - 1); }
    if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(active.value - 1, 0); }
    if (e.key === 'Enter') { e.preventDefault(); go(items.value[active.value]); }
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
defineExpose({ show });
</script>

<template>
    <div v-if="open" class="animate-fade-in fixed inset-0 z-50 flex items-start justify-center bg-black/40 px-4 pt-[12vh] backdrop-blur-sm" @click.self="open = false">
        <div class="popover w-full max-w-xl !p-0" role="dialog" :aria-label="t('Search')">
            <div class="flex items-center gap-3 border-b border-[color:var(--border)] px-4">
                <Search class="h-5 w-5 text-[color:var(--muted)]" />
                <input ref="input" v-model="q" class="w-full bg-transparent py-4 text-base outline-none" :placeholder="t('Search chats, assistants, files and pages')" @keydown="onListKey" />
                <kbd class="rounded-md border border-[color:var(--border)] px-1.5 py-0.5 text-[0.65rem] text-[color:var(--muted)]">Esc</kbd>
            </div>
            <div class="max-h-[55vh] overflow-y-auto p-2">
                <template v-for="(item, i) in items" :key="item.group + item.url">
                    <div v-if="i === 0 || items[i - 1].group !== item.group" class="px-3 pb-1 pt-2 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ item.group }}</div>
                    <button class="menu-item" :class="i === active ? '!bg-[color:var(--brand-soft)]' : ''" @mouseenter="active = i" @click="go(item)">
                        <component :is="item.icon" /><span class="truncate">{{ item.title }}</span>
                        <CornerDownLeft v-if="i === active" class="ml-auto !h-3.5 !w-3.5" />
                    </button>
                </template>
                <p v-if="!items.length" class="px-3 py-8 text-center text-sm text-[color:var(--muted)]">{{ t('Nothing found.') }}</p>
            </div>
        </div>
    </div>
</template>
