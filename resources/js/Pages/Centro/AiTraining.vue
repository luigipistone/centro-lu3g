<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Download, FileText, Upload, Users, Sparkles } from '@lucide/vue';
import { ref } from 'vue';
import axios from 'axios';

const props = defineProps({ files: Object, people: Array, configured: Boolean });
const people = ref(props.people);
const picker = ref(null);
const pending = ref(null);
const progress = ref('');
const errors = ref([]);
const accessError = ref('');
const uploaded = ref(0);

async function toggle(person) {
    if (pending.value) return;
    pending.value = person.id;
    accessError.value = '';
    const enabled = !person.enabled;
    try {
        await axios.put(route('tools.ai.access', person.id), { enabled });
        person.enabled = enabled;
    } catch {
        accessError.value = 'Accesso non aggiornato. Ricarica la pagina e riprova.';
    } finally {
        pending.value = null;
    }
}

async function upload(list) {
    if (!list.length || progress.value || !props.configured) return;
    const queue = Array.from(list);
    picker.value.value = '';
    uploaded.value = 0;
    errors.value = [];
    for (const [i, file] of queue.entries()) {
        progress.value = `Caricamento ${i+1} di ${queue.length} · ${file.name}`;
        if (file.size > 20 * 1024 * 1024) {
            errors.value.push(file.name + ' supera i 20 MB.');
            continue;
        }
        const body = new FormData();
        body.append('file', file);
        try {
            await axios.post(route('tools.ai.store'), body);
            uploaded.value++;
        } catch (e) {
            const status = e.response?.status;
            const message = status === 422 ? Object.values(e.response.data.errors ?? {}).flat()[0]
                : status === 403 ? 'Accesso negato.' : 'Salvataggio non confermato. Controlla Drive prima di riprovare.';
            errors.value.push(file.name + ' · ' + (message || 'File non valido.'));
            if (status !== 422) break;
        }
    }
    progress.value = '';
    if (uploaded.value) router.get(route('tools.ai.index'), {}, { only: ['files'], preserveState: true, preserveScroll: true, replace: true });
}
</script>

<template>
    <Head title="AI LU3G" />
    <AuthenticatedLayout>
        <template #header>
            <Link :href="route('tools.index')" class="text-sm text-gray-500">← Strumenti</Link>
            <h2 class="mt-1 text-xl font-semibold text-gray-900">AI LU3G</h2>
        </template>
        <div class="mx-auto grid max-w-[1400px] gap-6 px-4 py-8 sm:px-6 lg:px-8">
            <section class="min-w-0 space-y-5">
                <div class="surface p-6" @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h3 class="flex items-center gap-2 text-lg font-semibold text-gray-900"><Sparkles :size="20" /> Materiali di formazione</h3>
                            <p class="mt-1 text-sm text-gray-500">Google Drive · Work → AI LU3G</p>
                        </div>
                        <input ref="picker" hidden multiple type="file" @change="upload($event.target.files)" />
                        <div class="flex items-center gap-2">
                            <button class="btn btn-primary inline-flex items-center gap-2 px-4 py-3" :disabled="!!progress || !configured" @click="picker.click()"><Upload :size="17" /> Carica file</button>
                            <button v-if="people" type="button" class="btn btn-secondary access-trigger inline-flex h-11 w-11 items-center justify-center"
                                popovertarget="training-access" aria-label="Gestisci accessi" title="Gestisci accessi">
                                <Users :size="19" aria-hidden="true" />
                            </button>
                            <div v-if="people" id="training-access" popover="auto" role="region" aria-label="Accessi"
                                class="surface access-panel p-5 shadow-xl">
                                <h3 class="flex items-center gap-2 font-semibold text-gray-900"><Users :size="18" /> Accessi</h3>
                                <p class="my-3 text-sm text-gray-500">Luigi e Vincenzo gestiscono gli accessi. Chi abiliti può caricare e scaricare i materiali. I permessi su Drive restano invariati.</p>
                                <p v-if="accessError" role="alert" class="text-sm text-red-600">{{ accessError }}</p>
                                <div v-for="person in people" :key="person.id" class="flex items-center justify-between gap-2 border-t border-gray-200 py-3">
                                    <span class="min-w-0 text-sm font-medium text-gray-900">{{ person.name }}
                                        <span class="block break-all text-xs text-gray-500">{{ person.email }}</span>
                                        <span v-if="!person.eligible" class="text-xs text-gray-500">Sezione Strumenti non abilitata</span>
                                    </span>
                                    <button role="switch" :aria-checked="person.enabled" :aria-label="'Accesso per ' + person.name" :disabled="!!pending || (!person.eligible && !person.enabled)" @click="toggle(person)"
                                        class="flex h-6 w-11 shrink-0 items-center rounded-full p-1 transition disabled:opacity-50" :class="person.enabled ? 'bg-[hsl(var(--primary-app))]' : 'bg-gray-300'">
                                        <span class="h-4 w-4 rounded-full bg-white shadow transition-transform" :class="{ 'translate-x-5': person.enabled }"></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="mt-5 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-500">
                        {{ configured ? 'Trascina qui PDF, documenti, slide, fogli di calcolo o immagini. Massimo 20 MB per file.' : 'Drive non configurato. Caricamento non disponibile.' }}
                    </p>
                    <div role="status" class="break-words text-sm text-gray-700">
                        <p v-if="progress" class="mt-3">{{ progress }}</p>
                        <p v-else-if="uploaded" class="mt-3">File salvati su Drive · {{ uploaded }}</p>
                        <p v-for="(error,i) in errors" :key="i" class="mt-2 text-red-600">{{ error }}</p>
                    </div>
                </div>
                <div class="surface p-6">
                    <h3 class="mb-3 font-semibold text-gray-900">Documenti caricati dal Centro</h3>
                    <p v-if="!files.data.length" class="text-sm text-gray-500">Carica il primo materiale per iniziare la raccolta.</p>
                    <a v-for="file in files.data" :key="file.id" :href="route('tools.ai.download', file.id)" class="flex items-center gap-3 border-t border-gray-200 py-4 text-gray-800 hover:underline">
                        <FileText class="shrink-0" :size="20" />
                        <span class="min-w-0 flex-1"><span class="block break-words font-medium">{{ file.name }}</span>
                            <span class="text-xs text-gray-500">{{ file.created_at.slice(0,10).split('-').reverse().join('/') }} · {{ Math.ceil(file.size / 1024).toLocaleString('it-IT') }} KB</span>
                        </span>
                        <Download :size="18" class="shrink-0" />
                    </a>
                    <div class="flex justify-between text-sm font-medium">
                        <Link v-if="files.prev_page_url" :href="files.prev_page_url">← Precedenti</Link>
                        <Link v-if="files.next_page_url" :href="files.next_page_url" class="ml-auto">Successivi →</Link>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.access-trigger { anchor-name: --training-trigger; }
.access-panel {
    position: fixed;
    inset: 0;
    margin: auto;
    width: min(360px, 100vw - 32px);
    max-height: min(520px, 85dvh);
    overflow-y: auto;
    overscroll-behavior: contain;
}
@supports (position-anchor: --training-trigger) {
    @media (min-width: 640px) and (min-height: 600px) {
        .access-panel {
            position-anchor: --training-trigger;
            inset: calc(anchor(bottom) + 8px) anchor(right) 16px auto;
            margin: 0;
            height: fit-content;
            max-height: min(520px, 100dvh - 300px);
        }
    }
}
</style>
