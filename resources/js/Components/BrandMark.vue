<script setup>
import { Sparkles } from 'lucide-vue-next';
defineProps({ brand: Object, size: { type: String, default: 'h-8 w-8' } });
</script>

<template>
    <img v-if="brand?.logo_url" :src="brand.logo_url" alt="" class="w-auto" :class="size.split(' ').filter((c) => c.startsWith('h-'))" />
    <span v-else class="bg-brand grid shrink-0 place-items-center rounded-xl text-white shadow-lg shadow-[color:var(--brand-ring)]" :class="size">
        <Sparkles class="h-1/2 w-1/2" :stroke-width="2.2" />
    </span>
</template>
