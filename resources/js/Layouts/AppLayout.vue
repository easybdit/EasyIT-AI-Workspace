<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BookOpen, Bot, ChevronsUpDown, Columns2, Contrast, KeyRound, Languages, LogOut, Menu, MessageSquare, Moon, Plus,
    Repeat, Search, Settings2, Sun, TextQuote, Type, X,
} from 'lucide-vue-next';
import CommandPalette from '../Components/CommandPalette.vue';
import { FONT_SIZES, useAppearance } from '../composables/useAppearance';
import { useT } from '../composables/useT';
import Flash from '../Components/Flash.vue';
import Avatar from '../Components/Avatar.vue';
import BrandMark from '../Components/BrandMark.vue';

defineProps({ title: { type: String, default: '' }, wide: { type: Boolean, default: false } });

const page = usePage();
const t = useT();
const brand = computed(() => page.props.brand);
const user = computed(() => page.props.auth?.user);
const dark = ref(false);
const menuOpen = ref(false);
const drawerOpen = ref(false);
const menuRoot = ref(null);

watchEffect(() => {
    if (typeof document !== 'undefined') {
        document.documentElement.style.setProperty('--brand', brand.value?.primary_color || '#4f46e5');
    }
});

function closeMenu(e) {
    if (menuRoot.value && !menuRoot.value.contains(e.target)) menuOpen.value = false;
}

onMounted(() => {
    dark.value = document.documentElement.classList.contains('dark');
    document.addEventListener('click', closeMenu);
});
onBeforeUnmount(() => document.removeEventListener('click', closeMenu));

function toggleDark() {
    dark.value = !dark.value;
    localStorage.setItem('easyit-dark', dark.value ? '1' : '0');
    document.documentElement.classList.toggle('dark', dark.value);
}

function setLocale(locale) {
    router.post(route('account.locale'), { locale }, { preserveScroll: true });
}

const nav = computed(() => {
    const items = [
        { label: t('Chat'), href: route('chat.index'), icon: MessageSquare, active: route().current('chat.*') },
        { label: t('Knowledge'), href: route('knowledge.index'), icon: BookOpen, active: route().current('knowledge.*') },
        { label: t('Assistants'), href: route('assistants.index'), icon: Bot, active: route().current('assistants.*') },
        { label: t('Prompts'), href: route('prompts.index'), icon: TextQuote, active: route().current('prompts.*') },
        { label: t('Compare'), href: route('compare'), icon: Columns2, active: route().current('compare') },
    ];
    if (user.value?.is_admin) {
        items.push({ label: t('Admin'), href: route('admin.providers.index'), icon: Settings2, active: route().current('admin.*') });
    }
    return items;
});

const palette = ref(null);
const appearance = useAppearance();
const usage = computed(() => page.props.usage);
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || '');

const otherTeams = computed(() => (page.props.auth?.teams || []).filter((x) => x.id !== page.props.auth?.team?.id));
</script>

<template>
    <Head :title="title ? `${title} · ${brand.name}` : brand.name" />
    <CommandPalette ref="palette" />
    <div class="flex h-screen overflow-hidden">
        <!-- Mobile backdrop -->
        <div v-if="drawerOpen" class="animate-fade-in fixed inset-0 z-30 bg-black/40 backdrop-blur-sm md:hidden" @click="drawerOpen = false" />

        <aside
            class="fixed inset-y-0 left-0 z-40 flex w-[17rem] shrink-0 flex-col border-r border-[color:var(--border)] bg-[color:var(--surface-2)]/70 backdrop-blur-xl transition-transform duration-300 md:static md:translate-x-0 dark:bg-[color:var(--surface)]/60"
            :class="drawerOpen ? 'translate-x-0 shadow-2xl' : '-translate-x-full'"
        >
            <div class="flex items-center gap-2.5 px-4 pb-3 pt-4">
                <Link :href="route('chat.index')" class="flex min-w-0 items-center gap-2.5">
                    <BrandMark :brand="brand" size="h-8 w-8" />
                    <span class="truncate text-[0.95rem] font-semibold tracking-tight">{{ brand.name }}</span>
                </Link>
                <button class="btn-icon ml-auto md:hidden" :aria-label="t('Close menu')" @click="drawerOpen = false"><X /></button>
            </div>

            <div class="px-3">
                <Link :href="route('chat.index')" class="btn btn-primary w-full justify-center" @click="drawerOpen = false">
                    <Plus :stroke-width="2.4" />{{ t('New chat') }}
                </Link>
            </div>

            <div class="mt-3 px-3">
                <button class="flex w-full items-center gap-2 rounded-lg border border-[color:var(--border)] bg-[color:var(--surface)] px-3 py-1.5 text-sm text-[color:var(--muted)] transition-colors hover:border-[color:var(--border-strong)]" @click="palette?.show()">
                    <Search class="h-4 w-4" />{{ t('Search') }}
                    <kbd class="ml-auto rounded border border-[color:var(--border)] px-1.5 text-[0.65rem]">{{ isMac ? '⌘' : 'Ctrl' }} K</kbd>
                </button>
            </div>

            <nav class="mt-3 space-y-0.5 px-3 text-sm">
                <Link v-for="item in nav" :key="item.href" :href="item.href"
                    class="group flex items-center gap-3 rounded-lg px-3 py-2 font-medium transition-colors"
                    :class="item.active ? 'bg-[color:var(--surface)] text-[color:var(--text)] shadow-sm ring-1 ring-[color:var(--border)] dark:bg-[color:var(--surface-3)]' : 'text-[color:var(--muted)] hover:bg-[color:var(--surface-3)]/60 hover:text-[color:var(--text)]'">
                    <component :is="item.icon" class="h-[1.05rem] w-[1.05rem]" :class="item.active ? 'text-brand' : ''" />
                    {{ item.label }}
                </Link>
            </nav>

            <!-- Pages can add their own list here (the chat page puts its conversations here). -->
            <div class="mt-4 flex min-h-0 flex-1 flex-col">
                <slot name="sidebar" />
            </div>

            <div v-if="usage && usage.limit" class="px-5 pb-2 text-xs text-[color:var(--muted)]" :title="t('Your AI spend this month')">
                <div class="mb-1 flex justify-between"><span>{{ t('This month') }}</span><span class="tabular-nums">${{ usage.spent }} / ${{ usage.limit }}</span></div>
                <div class="h-1.5 overflow-hidden rounded-full bg-[color:var(--surface-3)]">
                    <div class="h-full rounded-full" :class="usage.percent >= 90 ? 'bg-red-500' : usage.percent >= 70 ? 'bg-amber-500' : 'bg-brand'" :style="{ width: `${usage.percent}%` }" />
                </div>
            </div>
            <div ref="menuRoot" class="relative border-t border-[color:var(--border)] p-3">
                <div v-if="menuOpen" class="popover absolute bottom-full left-3 right-3 z-20 mb-2">
                    <div class="px-3 pb-2 pt-1.5">
                        <div class="truncate text-sm font-semibold">{{ user?.name }}</div>
                        <div class="truncate text-xs text-[color:var(--muted)]">{{ page.props.auth.team?.name }} · {{ t(user?.role ?? '') }}</div>
                    </div>
                    <div class="my-1 h-px bg-[color:var(--border)]" />
                    <form v-for="tm in otherTeams" :key="tm.id" @submit.prevent="router.post(route('account.team'), { team_id: tm.id })">
                        <button class="menu-item"><Repeat />{{ t('Switch to') }} {{ tm.name }}</button>
                    </form>
                    <Link :href="route('account.edit')" class="menu-item"><KeyRound />{{ t('Account and API keys') }}</Link>
                    <button class="menu-item" @click="toggleDark"><component :is="dark ? Sun : Moon" />{{ dark ? t('Light mode') : t('Dark mode') }}</button>
                    <div class="menu-item">
                        <Type />{{ t('Text size') }}
                        <span class="ml-auto flex gap-0.5">
                            <button v-for="(f, i) in FONT_SIZES" :key="f" class="grid h-6 w-6 place-items-center rounded-md font-semibold transition-colors"
                                :class="appearance.font.value === f ? 'bg-[color:var(--brand-soft)] text-[color:var(--brand)]' : 'hover:bg-[color:var(--surface-3)]'"
                                :style="{ fontSize: `${0.62 + i * 0.12}rem` }" :aria-label="`${t('Text size')} ${i + 1}`" @click.stop="appearance.setFont(f)">A</button>
                        </span>
                    </div>
                    <button class="menu-item" @click.stop="appearance.toggleContrast()"><Contrast />{{ t('High contrast') }}<span class="ml-auto text-xs text-[color:var(--muted)]">{{ appearance.contrast.value ? t('On') : t('Off') }}</span></button>
                    <label class="menu-item cursor-pointer">
                        <Languages />
                        <select class="-my-1 flex-1 cursor-pointer bg-transparent text-sm outline-none" :value="page.props.locale" :aria-label="t('Language')" @change="setLocale($event.target.value)">
                            <option v-for="(label, code) in page.props.locales" :key="code" :value="code">{{ label }}</option>
                        </select>
                    </label>
                    <div class="my-1 h-px bg-[color:var(--border)]" />
                    <button class="menu-item !text-red-600 dark:!text-red-400" @click="router.post('/logout')"><LogOut class="!text-current" />{{ t('Sign out') }}</button>
                </div>
                <button class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition-colors hover:bg-[color:var(--surface-3)]/60" @click.stop="menuOpen = !menuOpen">
                    <Avatar :name="user?.name || ''" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ user?.name }}</span>
                        <span class="block truncate text-xs text-[color:var(--muted)]">{{ page.props.auth.team?.name }}</span>
                    </span>
                    <ChevronsUpDown class="h-4 w-4 text-[color:var(--muted)]" />
                </button>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Mobile top bar -->
            <header class="glass sticky top-0 z-20 flex items-center gap-2 border-b border-[color:var(--border)] px-3 py-2 md:hidden">
                <button class="btn-icon" :aria-label="t('Open menu')" @click="drawerOpen = true"><Menu /></button>
                <BrandMark :brand="brand" size="h-7 w-7" />
                <span class="truncate text-sm font-semibold">{{ brand.name }}</span>
                <Link :href="route('chat.index')" class="btn-icon ml-auto" :aria-label="t('New chat')"><Plus /></Link>
            </header>

            <main class="min-h-0 flex-1" :class="wide ? '' : 'overflow-y-auto'">
                <div v-if="!wide" class="page animate-fade-up mx-auto max-w-5xl px-5 py-8 md:px-8 md:py-10">
                    <Flash />
                    <slot />
                </div>
                <slot v-else />
            </main>
            <footer v-if="brand.footer_text && !wide" class="px-4 py-3 text-center text-xs text-[color:var(--muted)]">{{ brand.footer_text }}</footer>
        </div>
    </div>
</template>
