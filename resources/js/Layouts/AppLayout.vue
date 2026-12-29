<script setup>
import { computed, onMounted, ref, watchEffect } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useT } from '../composables/useT';
import Flash from '../Components/Flash.vue';

defineProps({ title: { type: String, default: '' }, wide: { type: Boolean, default: false } });

const page = usePage();
const t = useT();
const brand = computed(() => page.props.brand);
const user = computed(() => page.props.auth?.user);
const dark = ref(false);
const menuOpen = ref(false);

watchEffect(() => {
    if (typeof document !== 'undefined') {
        document.documentElement.style.setProperty('--brand', brand.value?.primary_color || '#2563eb');
    }
});

onMounted(() => {
    dark.value = localStorage.getItem('ewu-dark') === '1';
    document.documentElement.classList.toggle('dark', dark.value);
});

function toggleDark() {
    dark.value = !dark.value;
    localStorage.setItem('ewu-dark', dark.value ? '1' : '0');
    document.documentElement.classList.toggle('dark', dark.value);
}

function setLocale(locale) {
    router.post(route('account.locale'), { locale }, { preserveScroll: true });
}

const nav = computed(() => {
    const items = [
        { label: t('Chat'), href: route('chat.index'), active: route().current('chat.*') },
        { label: t('Knowledge'), href: route('knowledge.index'), active: route().current('knowledge.*') },
        { label: t('Assistants'), href: route('assistants.index'), active: route().current('assistants.*') },
        { label: t('Prompts'), href: route('prompts.index'), active: route().current('prompts.*') },
        { label: t('Compare'), href: route('compare'), active: route().current('compare') },
    ];
    if (user.value?.is_admin) {
        items.push({ label: t('Admin'), href: route('admin.providers.index'), active: route().current('admin.*') });
    }
    return items;
});
</script>

<template>
    <Head :title="title ? `${title} · ${brand.name}` : brand.name" />
    <div class="flex h-screen flex-col">
        <header class="flex items-center gap-4 border-b border-slate-200 px-4 py-2 dark:border-slate-800">
            <Link :href="route('chat.index')" class="flex items-center gap-2 font-semibold">
                <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="h-7 w-auto" />
                <span v-else class="bg-brand grid h-7 w-7 place-items-center rounded-lg text-sm text-white">{{ brand.name.charAt(0) }}</span>
                <span class="hidden sm:inline">{{ brand.name }}</span>
            </Link>
            <nav class="flex gap-1 overflow-x-auto text-sm">
                <Link v-for="item in nav" :key="item.href" :href="item.href"
                    class="rounded-lg px-3 py-1.5" :class="item.active ? 'bg-slate-200 font-semibold dark:bg-slate-800' : 'hover:bg-slate-100 dark:hover:bg-slate-900'">
                    {{ item.label }}
                </Link>
            </nav>
            <div class="ml-auto flex items-center gap-2 text-sm">
                <select class="input !w-auto !py-1" :value="page.props.locale" @change="setLocale($event.target.value)" :aria-label="t('Language')">
                    <option v-for="(label, code) in page.props.locales" :key="code" :value="code">{{ label }}</option>
                </select>
                <button class="btn btn-ghost !py-1" @click="toggleDark" :aria-label="t('Dark mode')">{{ dark ? '☀' : '☾' }}</button>
                <div class="relative">
                    <button class="btn btn-ghost !py-1" @click="menuOpen = !menuOpen">{{ user?.name }}</button>
                    <div v-if="menuOpen" class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                        <div class="px-3 py-2 text-xs text-slate-500">{{ page.props.auth.team?.name }} · {{ t(user?.role ?? '') }}</div>
                        <form v-for="tm in page.props.auth.teams.filter((x) => x.id !== page.props.auth.team?.id)" :key="tm.id"
                            @submit.prevent="router.post(route('account.team'), { team_id: tm.id })">
                            <button class="w-full rounded-lg px-3 py-2 text-left hover:bg-slate-100 dark:hover:bg-slate-800">{{ t('Switch to') }} {{ tm.name }}</button>
                        </form>
                        <Link :href="route('account.edit')" class="block rounded-lg px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-800">{{ t('Account and API keys') }}</Link>
                        <button class="w-full rounded-lg px-3 py-2 text-left hover:bg-slate-100 dark:hover:bg-slate-800" @click="router.post('/logout')">{{ t('Sign out') }}</button>
                    </div>
                </div>
            </div>
        </header>
        <main class="min-h-0 flex-1" :class="wide ? '' : 'overflow-y-auto'">
            <div v-if="!wide" class="mx-auto max-w-5xl px-4 py-6">
                <Flash />
                <slot />
            </div>
            <slot v-else />
        </main>
        <footer v-if="brand.footer_text && !wide" class="border-t border-slate-200 px-4 py-2 text-center text-xs text-slate-500 dark:border-slate-800">{{ brand.footer_text }}</footer>
    </div>
</template>
