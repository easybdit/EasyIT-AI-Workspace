<script setup>
import { reactive, ref } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';
import Markdown from '../Components/Markdown.vue';
import { useT } from '../composables/useT';
import { useChatStream } from '../composables/useChatStream';
const props = defineProps({ models: Array });
const t = useT();
const prompt = ref('');
const picked = ref(props.models.slice(0, 2).map((m) => m.key));
const columns = reactive({});

function run() {
    if (!prompt.value.trim()) return;
    for (const key of picked.value) {
        columns[key] = { text: '', status: 'streaming', meta: null };
        const { send } = useChatStream();
        send(route('compare.stream'), { model: key, prompt: prompt.value }, (ev) => {
            if (ev.type === 'token') columns[key].text += ev.text;
            if (ev.type === 'done') Object.assign(columns[key], { status: 'done', meta: ev });
            if (ev.type === 'error') Object.assign(columns[key], { status: 'error', text: ev.message });
        });
    }
}
</script>

<template>
    <AppLayout :title="t('Compare')">
        <h1 class="mb-1 text-2xl font-semibold">{{ t('Compare models') }}</h1>
        <p class="mb-4 text-sm text-slate-500">{{ t('Ask once and see how each model answers, how fast, and what it costs.') }}</p>
        <div class="mb-3 flex flex-wrap gap-3 text-sm">
            <label v-for="m in models" :key="m.key" class="inline-flex items-center gap-1"><input type="checkbox" :value="m.key" v-model="picked" :disabled="!picked.includes(m.key) && picked.length >= 4" /> {{ m.label }}</label>
        </div>
        <form class="mb-6 flex gap-2" @submit.prevent="run">
            <textarea v-model="prompt" rows="2" class="input" :placeholder="t('Your question')" />
            <button class="btn btn-primary" :disabled="!picked.length">{{ t('Compare') }}</button>
        </form>
        <div class="grid gap-4" :class="picked.length > 2 ? 'md:grid-cols-3' : 'md:grid-cols-2'">
            <div v-for="key in picked" :key="key" class="card min-w-0">
                <div class="mb-2 text-sm font-semibold">{{ models.find((m) => m.key === key)?.label }}</div>
                <Markdown v-if="columns[key]" :text="columns[key].text" />
                <div v-if="columns[key]?.meta" class="mt-2 text-xs text-slate-500">{{ columns[key].meta.seconds }} s · {{ columns[key].meta.tokens }} {{ t('tokens') }} · ${{ Number(columns[key].meta.cost).toFixed(5) }}</div>
            </div>
        </div>
    </AppLayout>
</template>
