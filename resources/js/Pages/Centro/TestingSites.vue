<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClearableSearchInput from '@/Components/ClearableSearchInput.vue';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Camera, ExternalLink, LoaderCircle, RefreshCw, ShieldAlert, Trash2, X } from '@lucide/vue';
import { computed, ref, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';

const props = defineProps({ sites: Array, error: String, deletionReady: Boolean, operations: Array });
const operations = ref(props.operations || []);
watch(() => props.operations, value => { operations.value = value || []; });
const target = ref(null);
const form = useForm({ confirmation_token: '', confirmation: '', backup_acknowledged: false });
const labels = { pending: 'In attesa', running: 'Verifiche e backup in corso', complete: 'Eliminato', failed: 'Non eliminato', partial: 'Intervento manuale necessario' };
const blocked = folder => operations.value.some(item => item.active_folder === folder);
const completed = folder => operations.value.some(item => item.folder === folder && item.status === 'complete' && props.operations?.find(previous => previous.id === item.id)?.status !== 'complete');
function confirm(row) {
    form.reset(); form.clearErrors(); form.confirmation_token = row.confirmation_token;
    target.value = row;
}
function remove() {
    if (!target.value || form.processing || form.confirmation !== target.value.folder || !form.backup_acknowledged) return;
    form.post(route('tools.testing-sites.delete'), { preserveScroll: true, onSuccess: () => { target.value = null; } });
}
let poller;
let polling = false;
onMounted(() => {
    poller = window.setInterval(async () => {
        if (polling || document.hidden) return;
        polling = true;
        try { operations.value = (await axios.get(route('tools.testing-sites.status'))).data.operations; }
        catch { /* Leave the last known outcome visible until the next successful check. */ }
        finally { polling = false; }
    }, 5000);
});
onUnmounted(() => window.clearInterval(poller));
const search = ref('');
const loading = ref(false);
const exportContent = ref(null);
const exporting = ref(false);
const exportError = ref('');
async function exportImage() {
    if (exporting.value || loading.value || !exportContent.value) return;
    exporting.value = true;
    exportError.value = '';
    try {
        const { toBlob } = await import('html-to-image');
        await document.fonts.ready;
        const node = exportContent.value;
        let backgroundColor = document.documentElement.classList.contains('dark') ? '#111827' : '#f5f7fa';
        for (let parent = node; parent; parent = parent.parentElement) {
            const color = getComputedStyle(parent).backgroundColor;
            if (color !== 'transparent' && color !== 'rgba(0, 0, 0, 0)') { backgroundColor = color; break; }
        }
        const blob = await toBlob(node, {
            backgroundColor,
            width: node.scrollWidth,
            height: node.scrollHeight,
            pixelRatio: 1,
            filter: element => !element.hasAttribute?.('data-export-ignore'),
        });
        if (!blob) throw new Error('Empty image');
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `siti-di-test-${new Date().toISOString().slice(0, 10)}.png`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch {
        exportError.value = 'Impossibile esportare l’immagine. Riprova.';
    } finally {
        exporting.value = false;
    }
}
const rows = computed(() => (props.sites || []).filter(row => `${row.folder} ${row.database || ''}`.toLowerCase().includes(search.value.trim().toLowerCase())));
function refresh() {
    if (loading.value) return;
    loading.value = true;
    router.reload({ only: ['sites', 'error'], onFinish: () => { loading.value = false; } });
}
</script>

<template>
    <Head title="Gestione siti di test" />
    <AuthenticatedLayout>
        <template #header>
            <Link :href="route('tools.index')" class="mb-2 inline-flex items-center gap-2 text-sm text-gray-500"><ArrowLeft class="h-4 w-4" />Torna agli strumenti</Link>
            <h2 class="text-xl font-semibold text-gray-800">Gestione siti di test</h2>
        </template>
        <div ref="exportContent" class="mx-auto max-w-[1600px] space-y-5 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center gap-3">
                <div class="w-full max-w-sm"><ClearableSearchInput v-model="search" placeholder="Cerca cartella o database" /></div>
                <span class="text-sm text-gray-500">{{ rows.length }} cartelle</span>
                <button type="button" class="icon-btn ml-auto" title="Aggiorna elenco" aria-label="Aggiorna elenco" :disabled="loading || exporting" @click="refresh"><RefreshCw class="h-5 w-5" :class="{ 'animate-spin': loading }" /></button>
                <button type="button" data-export-ignore class="icon-btn" title="Esporta tutte le righe in PNG" aria-label="Esporta tutte le righe in PNG" :disabled="exporting || loading" :aria-busy="exporting" @click="exportImage"><LoaderCircle v-if="exporting" class="h-5 w-5 animate-spin" /><Camera v-else class="h-5 w-5" /></button>
            </div>
            <p v-if="exportError" data-export-ignore role="alert" class="text-sm text-red-600">{{ exportError }}</p>
            <p v-if="!deletionReady" class="flex items-start gap-2 text-sm text-amber-700"><ShieldAlert class="h-5 w-5 shrink-0" />Eliminazione non abilitata: installazione del servizio server necessaria.</p>
            <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
            <div class="divide-y divide-gray-200 border-y border-gray-200">
                <div v-for="row in rows" :key="row.folder" class="grid gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.4fr)_80px] sm:items-center">
                    <span class="break-all font-semibold text-gray-900">{{ row.folder }}</span>
                    <span class="break-all text-sm text-gray-500">{{ row.database || 'Nessun database rilevato' }}</span>
                    <span class="text-sm" :class="row.status === 'verified' ? 'text-emerald-700' : row.status === 'excluded' ? 'text-gray-500' : 'text-amber-700'">{{ completed(row.folder) ? 'Eliminato: aggiorna elenco' : row.detail }}</span>
                    <div class="flex items-center gap-1">
                        <a :href="row.url" target="_blank" rel="noopener noreferrer" class="icon-btn" :title="`Apri ${row.folder}`" :aria-label="`Apri ${row.folder}`"><ExternalLink class="h-4 w-4" /></a>
                        <button type="button" class="icon-btn text-red-600 disabled:opacity-30" :disabled="!deletionReady || !row.confirmation_token || blocked(row.folder) || completed(row.folder)" :title="`Elimina ${row.folder}`" :aria-label="`Elimina ${row.folder}`" @click="confirm(row)"><Trash2 class="h-4 w-4" /></button>
                    </div>
                </div>
            </div>
            <p v-if="!rows.length && !error" class="text-sm text-gray-500">Nessuna cartella trovata.</p>
            <section v-if="operations.length" class="pt-4">
                <h3 class="text-base font-semibold text-gray-900">Storico eliminazioni</h3>
                <div v-for="item in operations" :key="item.id" class="border-b border-gray-200 py-3 text-sm">
                    <div class="flex flex-wrap justify-between gap-2"><span class="font-semibold text-gray-900">{{ item.folder }} · {{ item.database_name }}</span><span class="text-gray-600">{{ labels[item.status] }}</span></div>
                    <p class="mt-1 text-gray-500">{{ item.message || 'In attesa del servizio server.' }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ item.requested_by_name }} · {{ item.created_at }}<span v-if="item.backup_reference"> · Riferimento backup: {{ item.backup_reference }}</span></p>
                </div>
            </section>
        </div>
        <Modal :show="Boolean(target)" max-width="lg" :closeable="!form.processing" @close="target = null">
            <form v-if="target" class="space-y-5 p-6" @submit.prevent="remove">
                <div class="flex items-center justify-between gap-3"><h3 class="text-lg font-semibold text-gray-900">Elimina sito di test</h3><button type="button" class="icon-btn" :disabled="form.processing" aria-label="Chiudi" @click="target = null"><X class="h-5 w-5" /></button></div>
                <dl class="space-y-2 break-all text-sm text-gray-700"><div><dt class="font-semibold">Cartella</dt><dd>testing.lu3g.com/{{ target.folder }}</dd></div><div><dt class="font-semibold">Database</dt><dd>{{ target.database }}</dd></div></dl>
                <p class="text-sm text-gray-600">Il sito sarà temporaneamente non raggiungibile durante il backup. Dopo le verifiche, la cartella sarà eliminata e il database svuotato di tutte le tabelle e degli altri oggetti. Database, utente e credenziali resteranno disponibili per il riutilizzo. Il ripristino dei contenuti richiede un intervento sul server.</p>
                <label class="flex items-start gap-2 text-sm text-gray-700"><input v-model="form.backup_acknowledged" type="checkbox" class="mt-1 rounded" />Confermo l'eliminazione della cartella e lo svuotamento del database, con backup preventivo.</label>
                <label class="block text-sm font-medium text-gray-700">Scrivi {{ target.folder }} per confermare<input v-model="form.confirmation" class="form-control mt-2" autocomplete="off" :disabled="form.processing" /></label>
                <p v-for="(message, key) in form.errors" :key="key" role="alert" class="text-sm text-red-600">{{ message }}</p>
                <div class="flex flex-wrap justify-end gap-3"><button type="button" class="btn btn-outline" :disabled="form.processing" @click="target = null">Annulla</button><button type="submit" class="btn bg-red-600 text-white" :disabled="form.processing || form.confirmation !== target.folder || !form.backup_acknowledged"><Trash2 class="h-4 w-4" />{{ form.processing ? 'Invio...' : 'Elimina sito e svuota DB' }}</button></div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
