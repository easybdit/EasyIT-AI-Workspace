<script setup>
import { computed } from 'vue';
const props = defineProps({ name: { type: String, default: '' }, size: { type: String, default: 'h-8 w-8 text-xs' } });
const initials = computed(() => props.name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase() || '?');
</script>

<template>
    <span class="bg-brand grid shrink-0 place-items-center rounded-full font-semibold text-white ring-2 ring-white/60 dark:ring-white/10" :class="size">{{ initials }}</span>
</template>
