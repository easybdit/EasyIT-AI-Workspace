<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Check, ChevronDown, Sparkles } from 'lucide-vue-next';
import { badgeInfo } from '../modelBadges';
import { useT } from '../composables/useT';

const props = defineProps({ providers: Array, providerId: [Number, null], model: String, compact: Boolean });
const emit = defineEmits(['pick']);
const t = useT();
const open = ref(false);
const root = ref(null);


const current = computed(() => {
    const p = props.providers.find((x) => x.id === props.providerId);
    return p ? (p.meta?.[props.model] || { label: props.model, badges: [] }) : null;
});

function pick(p, m) {
    emit('pick', { providerId: p.id, model: m });
    open.value = false;
}
function close(e) {
    if (root.value && !root.value.contains(e.target)) open.value = false;
}
onMounted(() => document.addEventListener('click', close));
onBeforeUnmount(() => document.removeEventListener('click', close));
</script>

<template>
    <div ref="root" class="relative">
        <button type="button" class="flex items-center gap-2 rounded-xl border border-[color:var(--border)] bg-[color:var(--surface)] py-1 pl-1 pr-2.5 text-sm font-medium shadow-sm transition-colors hover:border-[color:var(--border-strong)]"
            :aria-label="t('Model')" :aria-expanded="open" @click.stop="open = !open">
            <span class="bg-brand grid h-6 w-6 place-items-center rounded-lg text-white"><Sparkles class="h-3.5 w-3.5" /></span>
            <span class="max-w-[12rem] truncate">{{ current?.label || t('Pick a model') }}</span>
            <span v-if="!compact" class="hidden gap-1 sm:flex">
                <span v-for="b in (current?.badges || []).slice(0, 2)" :key="b" class="rounded-full px-1.5 py-0.5 text-[0.65rem] font-semibold" :class="badgeInfo[b]?.[2]">{{ t(badgeInfo[b]?.[1]) }}</span>
            </span>
            <ChevronDown class="h-4 w-4 text-[color:var(--muted)]" />
        </button>
        <div v-if="open" class="popover absolute left-0 top-full z-30 mt-2 max-h-[60vh] w-80 overflow-y-auto">
            <template v-for="p in providers" :key="p.id">
                <div class="px-3 pb-1 pt-2 text-[0.7rem] font-semibold uppercase tracking-wider text-[color:var(--muted)]">{{ p.name }}</div>
                <button v-for="m in p.models" :key="m" type="button" class="menu-item !items-start" @click="pick(p, m)">
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-2 font-medium">{{ p.meta?.[m]?.label || m }}</span>
                        <span class="mt-1 flex flex-wrap gap-1">
                            <span v-for="b in p.meta?.[m]?.badges || []" :key="b" class="inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[0.65rem] font-semibold" :class="badgeInfo[b]?.[2]">
                                <component :is="badgeInfo[b]?.[0]" class="!h-2.5 !w-2.5 !text-current" />{{ t(badgeInfo[b]?.[1]) }}
                            </span>
                            <span v-if="p.meta?.[m]?.label && p.meta[m].label !== m" class="font-mono text-[0.65rem] text-[color:var(--muted)]">{{ m }}</span>
                        </span>
                    </span>
                    <Check v-if="p.id === providerId && m === model" class="mt-0.5 !text-[color:var(--brand)]" />
                </button>
            </template>
        </div>
    </div>
</template>
