<script setup>
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
defineProps({ members: Array, roles: Array });
const t = useT();
const form = useForm({ name: '', email: '', role: 'member' });

function setRole(m, role) {
    router.patch(route('admin.users.update', m.id), { role }, { preserveScroll: true });
}
function setLimit(m) {
    const v = prompt(t('Monthly limit in USD for this person (empty = team default)'), m.monthly_limit_usd ?? '');
    if (v !== null) router.patch(route('admin.users.update', m.id), { monthly_limit_usd: v === '' ? null : Number(v) }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="t('Users')">
        <AdminTabs />
        <form class="card mb-6 grid gap-2 md:grid-cols-4" @submit.prevent="form.post(route('admin.users.store'), { onSuccess: () => form.reset() })">
            <input v-model="form.name" class="input" :placeholder="t('Name')" required />
            <input v-model="form.email" type="email" class="input" :placeholder="t('Email')" required />
            <select v-model="form.role" class="input"><option v-for="r in roles.filter((r) => r !== 'owner')" :key="r" :value="r">{{ t(r) }}</option></select>
            <button class="btn btn-primary" :disabled="form.processing">{{ t('Add person') }}</button>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600 md:col-span-4">{{ e }}</p>
        </form>
        <table class="w-full text-sm">
            <thead class="text-left text-slate-500"><tr><th class="py-2">{{ t('Name') }}</th><th>{{ t('Role') }}</th><th>{{ t('This month') }}</th><th>{{ t('Limit') }}</th><th></th></tr></thead>
            <tbody>
                <tr v-for="m in members" :key="m.id" class="border-t border-slate-200 dark:border-slate-800">
                    <td class="py-2">{{ m.name }}<div class="text-xs text-slate-500">{{ m.email }}</div></td>
                    <td><select class="input !w-auto !py-1" :value="m.role" @change="setRole(m, $event.target.value)"><option v-for="r in roles" :key="r" :value="r">{{ t(r) }}</option></select></td>
                    <td>${{ m.month_spend }}</td>
                    <td><button class="text-brand" @click="setLimit(m)">{{ m.monthly_limit_usd ? '$' + m.monthly_limit_usd : t('team default') }}</button></td>
                    <td class="text-right"><button class="text-red-600" @click="confirm(t('Remove this person from the team?')) && router.delete(route('admin.users.destroy', m.id))">{{ t('Remove') }}</button></td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
