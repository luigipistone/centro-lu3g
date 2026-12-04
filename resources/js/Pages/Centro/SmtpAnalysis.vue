<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Search, ShieldCheck, LoaderCircle } from '@lucide/vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const domain = ref('');
const selector = ref('');
const localPart = ref('smtp');
const busy = ref(false);
const result = ref(null);
const error = ref('');
const states = { present: 'Record presente', missing: 'Record assente', error: 'Lettura non riuscita', unknown: 'Non verificato' };
async function analyze() {
    if (busy.value) return;
    busy.value = true; error.value = ''; result.value = null;
    try {
        const response = await window.axios.post(route('tools.smtp-analysis.analyze'), { domain: domain.value, selector: selector.value.trim() || null, localPart: localPart.value.trim() });
        result.value = response.data;
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors || {}).flat().join(' ') || (e.response?.status === 429 ? 'Troppe analisi ravvicinate. Riprova tra un minuto.' : 'Analisi non disponibile. Riprova.');
    } finally { busy.value = false; }
}
</script>

<template>
    <Head title="SMTP · Analisi" />
    <AuthenticatedLayout>
        <template #header>
            <Link :href="route('tools.index')" class="inline-flex items-center gap-2 text-sm text-gray-500"><ArrowLeft class="h-4 w-4" />Torna agli strumenti</Link>
            <h2 class="mt-2 text-xl font-semibold text-gray-900">SMTP · Analisi</h2>
        </template>
        <main class="mx-auto max-w-[1600px] space-y-6 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex items-center gap-2 text-sm text-gray-500"><ShieldCheck class="h-5 w-5 shrink-0" />Sola lettura · Nessuna modifica applicata<span v-if="result"> · {{ result.server?.state === 'connected' ? 'Collegamento server riuscito' : 'Inventario server non disponibile' }}</span></div>
            <form class="flex flex-wrap items-end gap-4" @submit.prevent="analyze">
                <label class="min-w-0 flex-1 basis-64 text-sm font-medium text-gray-700">Dominio<input v-model="domain" :disabled="busy" required maxlength="253" placeholder="esempio.it" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <label class="min-w-0 flex-1 basis-64 text-sm font-medium text-gray-700">Selettore DKIM (facoltativo)<input v-model="selector" :disabled="busy" maxlength="63" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <label class="min-w-0 flex-1 basis-48 text-sm font-medium text-gray-700">Casella (prima di @)<input v-model="localPart" :disabled="busy" required maxlength="64" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <button class="btn btn-primary" :disabled="busy || !domain.trim()"><LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" /><Search v-else class="h-4 w-4" />{{ busy ? 'Analisi in corso' : 'Analizza e simula' }}</button>
            </form>
            <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
            <div v-if="result" class="space-y-6" aria-live="polite">
                <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-lg font-semibold text-gray-900 break-all">{{ result.domain }}</h3><span class="text-xs text-gray-500">{{ new Date(result.checkedAt).toLocaleString('it-IT', { timeZone: 'Europe/Rome' }) }} · DNS Google</span></div>
                <section>
                    <h3 class="mb-3 text-base font-semibold text-gray-900">Piano di simulazione</h3>
                    <div v-for="step in result.plan" :key="step.item" class="grid gap-2 border-b border-gray-200 py-4 sm:grid-cols-[180px_150px_minmax(0,1fr)]">
                        <strong class="text-sm text-gray-900">{{ step.item }}</strong><span class="text-sm text-gray-600">{{ step.state }}</span>
                        <div class="min-w-0 text-sm text-gray-600"><p>{{ step.detail }}</p><code v-if="step.proposal" class="mt-2 block break-all text-gray-900">{{ step.proposal }}</code></div>
                    </div>
                </section>
                <section>
                    <h3 class="mb-3 text-base font-semibold text-gray-900">Record rilevati</h3>
                    <details v-for="(record, name) in result.records" :key="name" class="border-b border-gray-200 py-3">
                        <summary class="cursor-pointer text-sm text-gray-900">{{ name }} · {{ states[record.state] }} <span v-if="record.values.length">({{ record.values.length }})</span></summary>
                        <code v-for="(value, index) in record.values" :key="index" class="mt-3 block whitespace-pre-wrap break-all text-xs text-gray-600">{{ value }}</code>
                    </details>
                </section>
            </div>
        </main>
    </AuthenticatedLayout>
</template>
