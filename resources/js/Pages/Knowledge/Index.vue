<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ChevronRight, Library, Plus } from 'lucide-vue-next';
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
                <Link v-for="kb in knowledgeBases" :key="kb.id" :href="route('knowledge.show', kb.id)" class="card group flex items-center gap-4 transition-all hover:-translate-y-0.5 hover:border-[color:var(--brand-ring)] hover:shadow-md">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[color:var(--brand-soft)] text-brand"><Library class="h-5 w-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">{{ kb.name }}</span>
                        <span v-if="kb.description" class="block truncate text-sm text-slate-500">{{ kb.description }}</span>
                        <span class="chip mt-2">{{ kb.documents_count }} {{ t('files') }}</span>
                    </span>
                    <ChevronRight class="h-5 w-5 text-slate-400 transition-transform group-hover:translate-x-0.5" />
                </Link>
                <div v-if="!knowledgeBases.length" class="rounded-2xl border border-dashed border-[color:var(--border-strong)] px-6 py-12 text-center text-sm text-slate-500">
                    <Library class="mx-auto mb-3 h-8 w-8 text-slate-400" />{{ t('No knowledge bases yet.') }}
                </div>
            </div>
            <form class="card space-y-3" @submit.prevent="form.post(route('knowledge.store'))">
                <div class="flex items-center gap-2 font-semibold"><Plus class="h-4 w-4 text-brand" />{{ t('New knowledge base') }}</div>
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
