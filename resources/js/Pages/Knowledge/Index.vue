<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useT } from '../../composables/useT';
defineProps({ knowledgeBases: Array, providers: Array });
const t = useT();
const form = useForm({ name: '', description: '', provider_id: null, embedding_model: '' });
</script>

<template>
    <AppLayout :title="t('Knowledge')">
        <h1 class="mb-1 text-2xl font-semibold">{{ t('Knowledge') }}</h1>
        <p class="mb-6 text-sm text-slate-500">{{ t('Upload files once, then attach them to chats or assistants. Answers cite the file and page.') }}</p>
        <div class="grid gap-6 md:grid-cols-3">
            <div class="space-y-3 md:col-span-2">
                <Link v-for="kb in knowledgeBases" :key="kb.id" :href="route('knowledge.show', kb.id)" class="card block hover:border-[var(--brand)]">
                    <div class="font-semibold">{{ kb.name }}</div>
                    <div class="text-sm text-slate-500">{{ kb.description }}</div>
                    <div class="mt-1 text-xs text-slate-500">{{ kb.documents_count }} {{ t('files') }}</div>
                </Link>
                <p v-if="!knowledgeBases.length" class="text-sm text-slate-500">{{ t('No knowledge bases yet.') }}</p>
            </div>
            <form class="card space-y-3" @submit.prevent="form.post(route('knowledge.store'))">
                <div class="font-semibold">{{ t('New knowledge base') }}</div>
                <input v-model="form.name" class="input" :placeholder="t('Name')" required />
                <textarea v-model="form.description" class="input" rows="2" :placeholder="t('What is in it?')" />
                <label class="block text-xs text-slate-500">{{ t('Provider for embeddings') }}</label>
                <select v-model="form.provider_id" class="input">
                    <option :value="null">{{ t('First enabled provider') }}</option>
                    <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <input v-model="form.embedding_model" class="input" :placeholder="t('Embedding model (optional)')" />
                <p v-if="form.errors.name" class="text-sm text-red-600">{{ form.errors.name }}</p>
                <button class="btn btn-primary" :disabled="form.processing">{{ t('Create') }}</button>
            </form>
        </div>
    </AppLayout>
</template>
