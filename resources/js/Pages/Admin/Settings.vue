<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ team: Object, settings: Object, providers: Array });
const t = useT();
const page = usePage();
const roles = ['admin', 'member', 'viewer'];
const form = useForm({
    team_name: props.team.name,
    brand: { ...props.settings.brand },
    limits: { ...props.settings.limits },
    privacy: { ...props.settings.privacy },
    models_by_role: Object.fromEntries(roles.map((r) => [r, props.settings.models_by_role?.[r] || []])),
    logo: null,
    remove_logo: false,
});
const allModels = props.providers.flatMap((p) => p.models.map((m) => ({ key: `${p.id}:${m}`, label: `${p.name} · ${m}` })));
</script>

<template>
    <AppLayout :title="t('Settings')">
        <AdminTabs />
        <form class="space-y-6" @submit.prevent="form.post(route('admin.settings.update'), { forceFormData: true, preserveScroll: true })">
            <section class="card space-y-3">
                <h2 class="font-semibold">{{ t('White-label branding') }}</h2>
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm">{{ t('Organisation name') }}<input v-model="form.team_name" class="input mt-1" required /></label>
                    <label class="text-sm">{{ t('App name shown to users') }}<input v-model="form.brand.name" class="input mt-1" :placeholder="page.props.brand.name" /></label>
                    <label class="text-sm">{{ t('Main colour') }}<input v-model="form.brand.primary_color" type="color" class="input mt-1 h-10" /></label>
                    <label class="text-sm">{{ t('Logo (PNG, JPG or SVG, up to 1 MB)') }}<input type="file" accept="image/*" class="mt-2 block" @input="form.logo = $event.target.files[0]" /></label>
                    <label class="text-sm md:col-span-2">{{ t('Text on the sign-in page') }}<input v-model="form.brand.login_text" class="input mt-1" /></label>
                    <label class="text-sm md:col-span-2">{{ t('Footer text') }}<input v-model="form.brand.footer_text" class="input mt-1" /></label>
                    <label v-if="page.props.brand.logo_url" class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="form.remove_logo" /> {{ t('Remove the current logo') }}</label>
                </div>
            </section>
            <section class="card space-y-3">
                <h2 class="font-semibold">{{ t('Spend limits') }}</h2>
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm">{{ t('Team limit per month (USD)') }}<input v-model="form.limits.team_monthly_usd" type="number" step="0.01" min="0" class="input mt-1" /></label>
                    <label class="text-sm">{{ t('Default limit per person per month (USD)') }}<input v-model="form.limits.user_monthly_usd" type="number" step="0.01" min="0" class="input mt-1" /></label>
                    <label class="text-sm">{{ t('When a limit is reached, switch to') }}
                        <select v-model="form.limits.fallback_provider_id" class="input mt-1"><option :value="null">{{ t('Stop chat until next month') }}</option><option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                    </label>
                    <label class="text-sm">{{ t('Fallback model') }}
                        <select v-model="form.limits.fallback_model" class="input mt-1"><option :value="null">{{ t('Provider default') }}</option><option v-for="m in providers.find((p) => p.id === form.limits.fallback_provider_id)?.models || []" :key="m" :value="m">{{ m }}</option></select>
                    </label>
                </div>
            </section>
            <section class="card space-y-3">
                <h2 class="font-semibold">{{ t('Model access by role') }}</h2>
                <p class="text-sm text-slate-500">{{ t('Leave a role empty to allow every model.') }}</p>
                <div v-for="r in roles" :key="r">
                    <div class="text-sm font-semibold">{{ t(r) }}</div>
                    <label v-for="m in allModels" :key="m.key" class="mr-3 inline-flex items-center gap-1 text-sm"><input type="checkbox" :value="m.key" v-model="form.models_by_role[r]" /> {{ m.label }}</label>
                </div>
            </section>
            <section class="card space-y-2">
                <h2 class="font-semibold">{{ t('Privacy') }}</h2>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="form.privacy.store_message_text" /> {{ t('Store the text of AI replies (turn off to keep only usage numbers)') }}</label>
            </section>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
            <button class="btn btn-primary" :disabled="form.processing">{{ t('Save settings') }}</button>
        </form>
    </AppLayout>
</template>
