<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ knowledgeBase: Object, documents: Array, extensions: Array, maxKb: Number, canManage: { type: Boolean, default: true } });
const t = useT();
const form = useForm({ files: [] });
const q = ref('');
const results = ref(null);
let timer = null;

onMounted(() => {
    timer = setInterval(() => {
        if (props.documents.some((d) => ['pending', 'processing'].includes(d.status))) router.reload({ only: ['documents'] });
    }, 4000);
});
onBeforeUnmount(() => clearInterval(timer));

function upload(e) {
    form.files = Array.from(e.target.files);
    form.post(route('knowledge.upload', props.knowledgeBase.id), { forceFormData: true, onSuccess: () => (e.target.value = '') });
}

async function test() {
    const res = await fetch(route('knowledge.search', props.knowledgeBase.id) + '?q=' + encodeURIComponent(q.value), { headers: { Accept: 'application/json' } });
    results.value = (await res.json()).results;
}

function size(b) {
    return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.ceil(b / 1024) + ' KB';
}
</script>

<template>
    <AppLayout :title="knowledgeBase.name">
        <div class="mb-6 flex items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">{{ knowledgeBase.name }}</h1>
                <p class="text-sm text-slate-500">{{ knowledgeBase.description }}</p>
            </div>
            <button v-if="canManage" class="btn btn-ghost text-red-600" @click="confirm(t('Delete this knowledge base and all its files?')) && router.delete(route('knowledge.destroy', knowledgeBase.id))">{{ t('Delete') }}</button>
        </div>
        <div v-if="canManage" class="card mb-6">
            <label class="mb-2 block font-semibold">{{ t('Upload files') }}</label>
            <input type="file" multiple :accept="extensions.map((e) => '.' + e).join(',')" @change="upload" :disabled="form.processing" />
            <p class="mt-2 text-xs text-slate-500">{{ extensions.join(', ') }} · {{ t('up to') }} {{ Math.round(maxKb / 1024) }} MB</p>
            <p v-for="(err, key) in form.errors" :key="key" class="text-sm text-red-600">{{ err }}</p>
        </div>
        <p v-else class="mb-6 text-sm text-slate-500">{{ t('Only the person who made this knowledge base, or an admin, can add or remove files.') }}</p>
        <table class="mb-8 w-full text-sm">
            <thead class="text-left text-slate-500"><tr><th class="py-2">{{ t('File') }}</th><th>{{ t('Size') }}</th><th>{{ t('Status') }}</th><th>{{ t('Parts') }}</th><th></th></tr></thead>
            <tbody>
                <tr v-for="d in documents" :key="d.id" class="border-t border-slate-200 dark:border-slate-800">
                    <td class="py-2">{{ d.name }}<div v-if="d.error" class="text-xs text-red-600">{{ d.error }}</div></td>
                    <td>{{ size(d.size) }}</td>
                    <td>{{ t(d.status) }}</td>
                    <td>{{ d.chunk_count }}</td>
                    <td v-if="canManage" class="space-x-2 text-right">
                        <button class="text-brand" @click="router.post(route('documents.reindex', d.id))">{{ t('Re-index') }}</button>
                        <button class="text-red-600" @click="router.delete(route('documents.destroy', d.id))">{{ t('Remove') }}</button>
                    </td>
                    <td v-else></td>
                </tr>
            </tbody>
        </table>
        <div class="card">
            <div class="mb-2 font-semibold">{{ t('Test a question') }}</div>
            <form class="flex gap-2" @submit.prevent="test"><input v-model="q" class="input" :placeholder="t('Ask something the files should answer')" /><button class="btn btn-primary">{{ t('Search') }}</button></form>
            <div v-if="results" class="mt-3 space-y-2 text-sm">
                <p v-if="!results.length" class="text-slate-500">{{ t('Nothing matched.') }}</p>
                <div v-for="r in results" :key="r.n" class="rounded-lg bg-slate-100 p-2 dark:bg-slate-900">
                    <div class="text-xs text-slate-500">[{{ r.n }}] {{ r.document }}<span v-if="r.page"> · {{ t('page') }} {{ r.page }}</span> · {{ r.score }}</div>
                    <div>{{ r.content.slice(0, 400) }}</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
