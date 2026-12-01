<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClearableSearchInput from '@/Components/ClearableSearchInput.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, RefreshCw, ShieldAlert } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps({ sites: Array, error: String });
const search = ref('');
const loading = ref(false);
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
        <div class="mx-auto max-w-[1600px] space-y-5 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center gap-3">
                <div class="w-full max-w-sm"><ClearableSearchInput v-model="search" placeholder="Cerca cartella o database" /></div>
                <span class="text-sm text-gray-500">{{ rows.length }} cartelle</span>
                <button type="button" class="icon-btn ml-auto" title="Aggiorna elenco" aria-label="Aggiorna elenco" :disabled="loading" @click="refresh"><RefreshCw class="h-5 w-5" :class="{ 'animate-spin': loading }" /></button>
            </div>
            <p class="flex items-start gap-2 text-sm text-amber-700"><ShieldAlert class="h-5 w-5 shrink-0" />Eliminazione non ancora abilitata: autorizzazione server e backup da configurare.</p>
            <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
            <div class="divide-y divide-gray-200 border-y border-gray-200">
                <div v-for="row in rows" :key="row.folder" class="grid gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.4fr)_32px] sm:items-center">
                    <span class="break-all font-semibold text-gray-900">{{ row.folder }}</span>
                    <span class="break-all text-sm text-gray-500">{{ row.database || 'Nessun database rilevato' }}</span>
                    <span class="text-sm" :class="row.status === 'verified' ? 'text-emerald-700' : row.status === 'excluded' ? 'text-gray-500' : 'text-amber-700'">{{ row.detail }}</span>
                    <a :href="row.url" target="_blank" rel="noopener noreferrer" class="icon-btn" :title="`Apri ${row.folder}`" :aria-label="`Apri ${row.folder}`"><ExternalLink class="h-4 w-4" /></a>
                </div>
            </div>
            <p v-if="!rows.length && !error" class="text-sm text-gray-500">Nessuna cartella trovata.</p>
        </div>
    </AuthenticatedLayout>
</template>
