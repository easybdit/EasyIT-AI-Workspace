<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Link2, Trash2, UserCheck, UserPlus, UserX } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({
    members: Array,
    roles: Array,
    invites: { type: Array, default: () => [] },
    requireApproval: Boolean,
});
const t = useT();
const form = useForm({ name: '', email: '', role: 'member' });
const invite = useForm({ role: 'member', days: 7, max_uses: null });
const copied = ref(null);

const pending = computed(() => props.members.filter((m) => m.role === 'pending'));
const active = computed(() => props.members.filter((m) => m.role !== 'pending'));

function setRole(m, role) {
    router.patch(route('admin.users.update', m.id), { role }, { preserveScroll: true });
}
function setLimit(m) {
    const v = prompt(t('Monthly limit in USD for this person (empty = team default)'), m.monthly_limit_usd ?? '');
    if (v !== null) router.patch(route('admin.users.update', m.id), { monthly_limit_usd: v === '' ? null : Number(v) }, { preserveScroll: true });
}
function copy(i) {
    navigator.clipboard?.writeText(i.url);
    copied.value = i.id;
    setTimeout(() => (copied.value = null), 1500);
}
</script>

<template>
    <AppLayout :title="t('Users')">
        <AdminTabs />

        <!-- Waiting for approval -->
        <div v-if="pending.length" class="card mb-6 border-amber-300 dark:border-amber-800/70">
            <h2 class="mb-3 flex items-center gap-2 font-semibold"><UserCheck class="h-4 w-4 text-amber-600" />{{ t('Waiting for your approval') }} ({{ pending.length }})</h2>
            <div v-for="m in pending" :key="m.id" class="flex flex-wrap items-center gap-3 border-t border-[color:var(--border)] py-3 first:border-0 first:pt-0">
                <div class="min-w-0 flex-1"><div class="font-medium">{{ m.name }}</div><div class="text-xs text-slate-500">{{ m.email }}</div></div>
                <button class="btn btn-primary !py-1.5" @click="router.post(route('admin.users.approve', m.id), {}, { preserveScroll: true })"><Check />{{ t('Approve') }}</button>
                <button class="btn btn-ghost !py-1.5 hover:!text-red-600" @click="confirm(t('Turn down this sign-up?')) && router.delete(route('admin.users.destroy', m.id), { preserveScroll: true })"><UserX />{{ t('Turn down') }}</button>
            </div>
        </div>

        <div class="mb-6 grid gap-6 lg:grid-cols-2">
            <!-- Invite link -->
            <div class="card space-y-3">
                <h2 class="flex items-center gap-2 font-semibold"><Link2 class="h-4 w-4 text-brand" />{{ t('Invite with a link') }}</h2>
                <p class="text-sm text-slate-500">{{ t('Anyone with the link can create an account and join with the role you pick. Share it on WhatsApp, email or a notice.') }}</p>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="invite.post(route('admin.invites.store'), { preserveScroll: true })">
                    <label class="text-sm">{{ t('Role') }}<select v-model="invite.role" class="input mt-1 !w-auto"><option value="member">{{ t('member') }}</option><option value="viewer">{{ t('viewer') }}</option><option value="admin">{{ t('admin') }}</option></select></label>
                    <label class="text-sm">{{ t('Works for') }}<select v-model="invite.days" class="input mt-1 !w-auto"><option :value="1">1 {{ t('day') }}</option><option :value="7">7 {{ t('days') }}</option><option :value="30">30 {{ t('days') }}</option><option :value="null">{{ t('No end date') }}</option></select></label>
                    <label class="text-sm">{{ t('Uses') }}<select v-model="invite.max_uses" class="input mt-1 !w-auto"><option :value="1">1</option><option :value="10">10</option><option :value="50">50</option><option :value="null">{{ t('Unlimited') }}</option></select></label>
                    <button class="btn btn-primary" :disabled="invite.processing"><Link2 />{{ t('Make link') }}</button>
                </form>
                <div v-for="i in invites" :key="i.id" class="flex items-center gap-2 rounded-xl border border-[color:var(--border)] p-2.5 text-sm" :class="i.usable ? '' : 'opacity-50'">
                    <span class="chip">{{ t(i.role) }}</span>
                    <span class="min-w-0 flex-1 truncate font-mono text-xs">{{ i.url }}</span>
                    <span class="shrink-0 text-xs text-slate-500">{{ i.uses }}{{ i.max_uses ? `/${i.max_uses}` : '' }} {{ t('used') }}<span v-if="i.expires_at"> · {{ t('until') }} {{ i.expires_at }}</span></span>
                    <button v-if="i.usable" class="btn-icon !h-7 !w-7" :aria-label="t('Copy')" @click="copy(i)"><component :is="copied === i.id ? Check : Copy" class="!h-4 !w-4" /></button>
                    <button class="btn-icon !h-7 !w-7 hover:!text-red-600" :aria-label="t('Turn off')" @click="router.delete(route('admin.invites.destroy', i.id), { preserveScroll: true })"><Trash2 class="!h-4 !w-4" /></button>
                </div>
                <p class="text-xs text-slate-500">
                    {{ requireApproval ? t('Sign-ups without a link wait for your approval.') : t('Sign-ups without a link join at once.') }}
                    <Link :href="route('admin.settings.edit')" class="text-brand">{{ t('Change') }}</Link>
                </p>
            </div>

            <!-- Add one person -->
            <form class="card space-y-3" @submit.prevent="form.post(route('admin.users.store'), { onSuccess: () => form.reset() })">
                <h2 class="flex items-center gap-2 font-semibold"><UserPlus class="h-4 w-4 text-brand" />{{ t('Add one person') }}</h2>
                <input v-model="form.name" class="input" :placeholder="t('Name')" required />
                <input v-model="form.email" type="email" class="input" :placeholder="t('Email')" required />
                <select v-model="form.role" class="input"><option v-for="r in roles.filter((r) => r !== 'owner')" :key="r" :value="r">{{ t(r) }}</option></select>
                <button class="btn btn-primary" :disabled="form.processing">{{ t('Add person') }}</button>
                <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
            </form>
        </div>

        <div class="card !p-0">
            <table class="w-full text-sm">
                <thead><tr><th class="text-left">{{ t('Name') }}</th><th class="text-left">{{ t('Role') }}</th><th class="text-left">{{ t('This month') }}</th><th class="text-left">{{ t('Limit') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="m in active" :key="m.id">
                        <td>{{ m.name }}<div class="text-xs text-slate-500">{{ m.email }}</div></td>
                        <td><select class="input !w-auto !py-1" :value="m.role" @change="setRole(m, $event.target.value)"><option v-for="r in roles" :key="r" :value="r">{{ t(r) }}</option></select></td>
                        <td class="tabular-nums">${{ m.month_spend }}</td>
                        <td><button class="text-brand" @click="setLimit(m)">{{ m.monthly_limit_usd ? '$' + m.monthly_limit_usd : t('team default') }}</button></td>
                        <td class="text-right"><button class="btn btn-ghost !px-2.5 !py-1 !text-xs hover:!text-red-600" @click="confirm(t('Remove this person from the team?')) && router.delete(route('admin.users.destroy', m.id))">{{ t('Remove') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
