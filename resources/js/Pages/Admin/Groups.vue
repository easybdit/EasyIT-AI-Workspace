<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ groups: Array, members: Array, models: Array });
const t = useT();
const editing = ref(null);
const form = useForm({ name: '', models: [], user_ids: [] });
function edit(g) {
    editing.value = g?.id ?? 'new';
    form.defaults({ name: g?.name || '', models: g?.models || [], user_ids: (g?.users || []).map((u) => u.id) });
    form.reset();
}
function save() {
    const o = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? form.post(route('admin.groups.store'), o) : form.put(route('admin.groups.update', editing.value), o);
}
</script>

<template>
    <AppLayout :title="t('Groups')">
        <AdminTabs />
        <div class="mb-4 flex items-center justify-between">
            <p class="text-sm text-slate-500">{{ t('Groups such as Teachers or Accounts decide which models and assistants their members get. A group with models listed overrides the role rules.') }}</p>
            <button class="btn btn-primary" @click="edit(null)">+ {{ t('New group') }}</button>
        </div>
        <form v-if="editing" class="card mb-6 space-y-3" @submit.prevent="save">
            <input v-model="form.name" class="input" :placeholder="t('Group name')" required />
            <fieldset><legend class="mb-1 text-sm font-semibold">{{ t('Members') }}</legend>
                <label v-for="m in members" :key="m.id" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="m.id" v-model="form.user_ids" /> {{ m.name }}</label>
            </fieldset>
            <fieldset><legend class="mb-1 text-sm font-semibold">{{ t('Models this group may use (empty = no change)') }}</legend>
                <label v-for="m in models" :key="m.key" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="m.key" v-model="form.models" /> {{ m.label }}</label>
            </fieldset>
            <div class="flex gap-2"><button class="btn btn-primary">{{ t('Save') }}</button><button type="button" class="btn btn-ghost" @click="editing = null">{{ t('Cancel') }}</button></div>
        </form>
        <div v-for="g in groups" :key="g.id" class="card mb-2 flex items-center justify-between">
            <div><b>{{ g.name }}</b> <span class="text-sm text-slate-500">· {{ g.users.length }} {{ t('members') }} · {{ (g.models || []).length || t('all') }} {{ t('models') }}</span></div>
            <div class="flex gap-2 text-sm"><button class="btn btn-ghost !py-1" @click="edit(g)">{{ t('Edit') }}</button><button class="btn btn-ghost !py-1 text-red-600" @click="router.delete(route('admin.groups.destroy', g.id))">{{ t('Delete') }}</button></div>
        </div>
    </AppLayout>
</template>
