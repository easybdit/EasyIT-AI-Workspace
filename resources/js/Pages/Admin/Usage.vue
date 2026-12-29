<script setup>
import { computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import AdminTabs from '../../Layouts/AdminTabs.vue';
import { useT } from '../../composables/useT';
const props = defineProps({ byUser: Array, byModel: Array, byDay: Array });
const t = useT();
const max = computed(() => Math.max(0.000001, ...props.byDay.map((d) => Number(d.tokens))));
const money = (v) => '$' + Number(v || 0).toFixed(4);
</script>

<template>
    <AppLayout :title="t('Usage')">
        <AdminTabs />
        <h2 class="mb-2 font-semibold">{{ t('Tokens per day, last 30 days') }}</h2>
        <div class="card mb-6 flex h-40 items-end gap-1">
            <div v-for="d in byDay" :key="d.day" class="bg-brand flex-1 rounded-t" :style="{ height: (Number(d.tokens) / max) * 100 + '%' }" :title="`${d.day}: ${d.tokens} tokens, ${money(d.cost_usd)}`" />
            <p v-if="!byDay.length" class="m-auto text-sm text-slate-500">{{ t('No usage yet.') }}</p>
        </div>
        <div class="grid gap-6 md:grid-cols-2">
            <div>
                <h2 class="mb-2 font-semibold">{{ t('This month by person') }}</h2>
                <table class="w-full text-sm"><tbody>
                    <tr v-for="r in byUser" :key="r.user_id" class="border-t border-slate-200 dark:border-slate-800"><td class="py-1">{{ r.user || '-' }}</td><td>{{ r.calls }} {{ t('calls') }}</td><td class="text-right">{{ money(r.cost_usd) }}</td></tr>
                </tbody></table>
            </div>
            <div>
                <h2 class="mb-2 font-semibold">{{ t('This month by model') }}</h2>
                <table class="w-full text-sm"><tbody>
                    <tr v-for="r in byModel" :key="r.provider + r.model" class="border-t border-slate-200 dark:border-slate-800"><td class="py-1">{{ r.provider }} · {{ r.model }}</td><td>{{ r.tokens }}</td><td class="text-right">{{ money(r.cost_usd) }}</td></tr>
                </tbody></table>
            </div>
        </div>
    </AppLayout>
</template>
