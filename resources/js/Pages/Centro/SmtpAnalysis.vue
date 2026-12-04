<script setup>
import { ref, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Search, ShieldCheck, LoaderCircle, Plus, RefreshCw, KeyRound, Copy } from '@lucide/vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const domain = ref('');
const selector = ref('');
const localPart = ref('smtp');
const busy = ref(false);
const result = ref(null);
const error = ref('');
const plan = ref(null);
const confirmation = ref('');
const acknowledged = ref(false);
const operation = ref(null);
const history = ref([]);
const password = ref('');
const labels = { domain: 'Dominio', mailbox: 'Casella SMTP', dkim: 'Chiave e associazioni DKIM' };
const operationLabels = { complete: 'Completato', running: 'In corso o interrotto: verifica lo stato', unknown: 'Esito da verificare', needs_review: 'Operazione parziale: verifica tecnica necessaria' };
async function loadHistory() {
    try { history.value = (await window.axios.get(route('tools.smtp-provision.history'))).data.operations; } catch (_) {}
}
onMounted(loadHistory);
async function prepare() {
    if (busy.value) return;
    busy.value = true; error.value = ''; confirmation.value = ''; acknowledged.value = false; password.value = '';
    try { plan.value = (await window.axios.post(route('tools.smtp-provision.plan'), { domain: domain.value, localPart: localPart.value })).data; }
    catch (e) { error.value = e.response?.data?.message || 'Verifica non disponibile.'; }
    finally { busy.value = false; }
}
async function create() {
    if (busy.value) return;
    busy.value = true; error.value = ''; password.value = '';
    try {
        operation.value = (await window.axios.post(route('tools.smtp-provision.create'), { token: plan.value.token, confirmation: confirmation.value, acknowledged: acknowledged.value })).data;
        plan.value = null;
    } catch (e) { error.value = e.response?.data?.message || 'Esito da verificare. Non ripetere la creazione: controlla lo storico.'; plan.value = null; }
    finally { busy.value = false; await loadHistory(); }
}
async function check(id) {
    if (busy.value) return;
    busy.value = true; password.value = ''; error.value = '';
    try { operation.value = (await window.axios.get(route('tools.smtp-provision.status', { id }))).data; }
    catch (_) { error.value = 'Impossibile verificare lo stato.'; }
    finally { busy.value = false; await loadHistory(); }
}
async function reveal() {
    try { password.value = (await window.axios.post(route('tools.smtp-provision.password', { id: operation.value.id }))).data.password; }
    catch (_) { error.value = 'Credenziale non disponibile.'; }
}
async function copyPassword() {
    try { await navigator.clipboard.writeText(password.value); } catch (_) { error.value = 'Copia non disponibile. Seleziona la password manualmente.'; }
}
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
    <Head title="SMTP" />
    <AuthenticatedLayout>
        <template #header>
            <Link :href="route('tools.index')" class="inline-flex items-center gap-2 text-sm text-gray-500"><ArrowLeft class="h-4 w-4" />Torna agli strumenti</Link>
            <h2 class="mt-2 text-xl font-semibold text-gray-900">SMTP</h2>
        </template>
        <main class="mx-auto max-w-[1600px] space-y-6 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex items-center gap-2 text-sm text-gray-500"><ShieldCheck class="h-5 w-5 shrink-0" />Analisi in sola lettura · Creazione solo previa conferma<span v-if="result"> · {{ result.server?.state === 'connected' ? 'Collegamento server riuscito' : 'Inventario server non disponibile' }}</span></div>
            <form class="flex flex-wrap items-end gap-4" @submit.prevent="analyze">
                <label class="min-w-0 flex-1 basis-64 text-sm font-medium text-gray-700">Dominio<input v-model="domain" :disabled="busy" required maxlength="253" placeholder="esempio.it" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <label class="min-w-0 flex-1 basis-64 text-sm font-medium text-gray-700">Selettore DKIM (facoltativo)<input v-model="selector" :disabled="busy" maxlength="63" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <label class="min-w-0 flex-1 basis-48 text-sm font-medium text-gray-700">Casella (prima di @)<input v-model="localPart" :disabled="busy" required maxlength="64" class="form-control mt-2 w-full" autocapitalize="none" spellcheck="false" /></label>
                <button class="btn btn-primary" :disabled="busy || !domain.trim()"><LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" /><Search v-else class="h-4 w-4" />{{ busy ? 'Analisi in corso' : 'Analizza e simula' }}</button>
                <button type="button" class="btn btn-secondary" :disabled="busy || !domain.trim() || !localPart.trim()" @click="prepare"><Plus class="h-4 w-4" />Prepara creazione</button>
            </form>
            <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
            <section v-if="operation" class="space-y-3 border-y border-gray-200 py-5" aria-live="polite">
                <h3 class="font-semibold text-gray-900 break-all">{{ operation.mailbox }}</h3>
                <p class="text-sm text-gray-700">{{ operationLabels[operation.status] || operation.status }}</p>
                <p v-if="operation.result?.created?.length" class="text-sm text-gray-700">Creati: {{ operation.result.created.map(item => labels[item]).join(', ') }}</p>
                <button class="btn btn-secondary" :disabled="busy" @click="check(operation.id)"><RefreshCw class="h-4 w-4" />Verifica stato</button>
                <button v-if="operation.result?.created?.includes('mailbox')" class="btn btn-secondary" @click="reveal"><KeyRound class="h-4 w-4" />Mostra nuova password</button>
                <div v-if="password" class="flex flex-wrap items-center gap-3"><code class="select-all break-all text-gray-900">{{ password }}</code><button class="btn btn-secondary" title="Copia password" @click="copyPassword"><Copy class="h-4 w-4" /></button><button class="text-sm text-gray-600" @click="password = ''">Nascondi</button></div>
                <div v-if="operation.result?.dkimRecord" class="space-y-2 text-sm text-gray-700"><p>Record TXT da pubblicare nel DNS di {{ operation.domain }}:</p><code class="block break-all">{{ operation.result.dkimRecord.name }}</code><code class="block break-all select-all">{{ operation.result.dkimRecord.value }}</code></div>
            </section>
            <details v-if="history.length" class="text-sm text-gray-700"><summary class="cursor-pointer">Le tue ultime operazioni</summary><div v-for="item in history" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-3"><span class="min-w-0 break-all">{{ item.local_part }}@{{ item.domain }} · {{ operationLabels[item.status] || item.status }}</span><button class="btn btn-secondary" :disabled="busy" @click="check(item.id)">Dettagli</button></div></details>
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
        <Modal :show="!!plan" max-width="lg" :closeable="!busy" @close="plan = null">
            <div v-if="plan" class="space-y-4 p-6">
                <h3 class="text-lg font-semibold text-gray-900">Conferma creazione SMTP</h3>
                <p class="break-all text-sm text-gray-700">{{ plan.localPart }}@{{ plan.domain }}</p>
                <div v-for="(label, kind) in labels" :key="kind" class="flex justify-between gap-3 text-sm text-gray-700"><span>{{ label }}</span><strong>{{ plan.actions.includes(kind) ? 'Da creare' : 'Esistente: invariato' }}</strong></div>
                <template v-if="plan.actions.length">
                    <p class="text-sm text-gray-600">Le risorse esistenti non vengono aggiornate. Nessuna email inviata e nessun DNS modificato. La nuova password riguarda solo una casella appena creata.</p>
                    <p v-if="plan.actions.includes('dkim')" class="text-sm text-gray-600">Per il nuovo DKIM saranno aggiunte le associazioni e ricaricato OpenDKIM, senza riavvio.</p>
                    <label class="block text-sm text-gray-700">Scrivi {{ plan.domain }} per confermare<input v-model="confirmation" :disabled="busy" class="form-control mt-2 w-full" autocomplete="off" /></label>
                    <label class="flex items-start gap-2 text-sm text-gray-700"><input v-model="acknowledged" type="checkbox" :disabled="busy" class="mt-1" />Confermo la creazione delle sole risorse mancanti.</label>
                    <div class="flex flex-wrap justify-end gap-3"><button class="btn btn-secondary" :disabled="busy" @click="plan = null">Annulla</button><button class="btn btn-primary" :disabled="busy || !acknowledged || confirmation !== plan.domain" @click="create"><LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" /><Plus v-else class="h-4 w-4" />{{ busy ? 'Creazione in corso' : 'Conferma e crea' }}</button></div>
                </template>
                <template v-else><p class="text-sm text-gray-700">Tutte le risorse sono presenti. Nessuna operazione necessaria.</p><button class="btn btn-secondary" @click="plan = null">Chiudi</button></template>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
