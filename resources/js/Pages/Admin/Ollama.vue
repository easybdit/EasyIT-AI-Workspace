<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ provider: Object, models: Array, error: String, starterModels: Array, downloads: Object });
const t = useT();
const form = useForm({ model: '' });
let timer = null;
onMounted(() => {
    timer = setInterval(() => {
        if (Object.values(props.downloads || {}).some((s) => s === 'queued' || s === 'downloading')) router.reload({ only: ['models', 'downloads'] });
    }, 5000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <AppLayout :title="t('Ollama models')">
        <AdminTabs />
        <h1 class="mb-1 text-2xl font-semibold">{{ provider.name }}</h1>
        <p class="mb-4 text-sm text-slate-500">{{ provider.url }}</p>
        <p v-if="error" class="mb-4 text-sm text-red-600">{{ error }}</p>
        <form class="card mb-6 flex flex-wrap items-end gap-2" @submit.prevent="form.post(route('admin.ollama.pull', provider.id), { onSuccess: () => form.reset() })">
            <label class="flex-1 text-sm">{{ t('Download a model by name, for example llama3.2:3b') }}<input v-model="form.model" class="input mt-1" required /></label>
            <button class="btn btn-primary" :disabled="form.processing">{{ t('Download') }}</button>
            <div class="w-full text-xs text-slate-500">
                {{ t('Suggestions:') }}
                <button v-for="m in starterModels" :key="m.name" type="button" class="text-brand mr-2" @click="form.model = m.name">{{ m.name }} ({{ m.size }})</button>
            </div>
        </form>
        <div v-for="(state, name) in downloads" :key="name" class="mb-2 text-sm">⬇ {{ name }}: {{ t(state) }}</div>
        <table class="w-full text-sm">
            <thead class="text-left text-slate-500"><tr><th class="py-2">{{ t('Model') }}</th><th>{{ t('Size') }}</th><th>{{ t('Details') }}</th><th></th></tr></thead>
            <tbody>
                <tr v-for="m in models" :key="m.name" class="border-t border-slate-200 dark:border-slate-800">
                    <td class="py-2 font-medium">{{ m.name }} <span v-if="m.name === provider.default_model" class="text-xs text-slate-500">({{ t('default') }})</span></td>
                    <td>{{ m.size_gb }} GB</td>
                    <td class="text-xs text-slate-500">{{ m.family }} {{ m.parameters }} {{ m.quantization }}</td>
                    <td class="text-right"><button class="text-red-600" @click="confirm(t('Remove this model from the Ollama computer?')) && router.delete(route('admin.ollama.destroy', provider.id), { data: { model: m.name } })">{{ t('Remove') }}</button></td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
