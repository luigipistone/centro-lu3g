<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Copy, ExternalLink, Sparkles, X } from '@lucide/vue';
import AppSelect from '@/Components/AppSelect.vue';
import Modal from '@/Components/Modal.vue';
import { compilePrompt, suggestPrefix, projectFigmaLink, languageCodes, withTextDocument } from '@/utils/projectPrompt';

const props = defineProps({
    model: { type: String, required: true },
    name: { type: String, default: '' },
    site: String,
    figma: String,
    figmaKey: String,
    folders: { type: Array, default: null },
    loadingFolders: Boolean,
    projectFiles: { type: Array, required: true },
    projectId: { type: String, required: true },
    hasFolder: Boolean,
});
defineEmits(['reload-folders']);
const picking = ref(false);
const folder = ref('');
const files = ref([]);
const loadingFiles = ref(false);
const fileError = ref('');

function togglePicker() {
    picking.value = !picking.value;
    if (picking.value && !props.folders && props.hasFolder && !loadingFiles.value) {
        loadFiles(props.projectId);
    }
}

async function loadFiles(id) {
    folder.value = id;
    files.value = [];
    fileError.value = '';
    if (!id) return;
    loadingFiles.value = true;
    try {
        const response = await window.axios.get(route(props.folders ? 'figma.project-files' : 'projects.prompt-figma-files', id));
        files.value = response.data.files || [];
    } catch {
        fileError.value = 'Impossibile caricare i file Figma.';
    } finally {
        loadingFiles.value = false;
    }
}

function chooseFile(key) {
    if (!key) return;
    inputs.value.LINKFIGMA = projectFigmaLink('', key);
    picking.value = false;
}

const visible = ref(false);
const inputs = ref({});
const languages = ref([]);
const other = ref('');
const expanded = ref(false);
const preview = ref(null);
const message = ref('');
const options = { IT: 'Italiano', EN: 'Inglese', FR: 'Francese', DE: 'Tedesco', ES: 'Spagnolo' };
const linkedFigma = computed(() => projectFigmaLink(props.figma, props.figmaKey));
const labels = {
    NOMEPROGETTO: 'Nome progetto',
    SITOTESTINGDIPROVA: 'Sito di prova',
    LINKFIGMA: 'Link Figma',
    PREFISSO: 'Prefisso classi e variabili',
};
const values = computed(() => ({
    NOMEPROGETTO: props.name,
    SITOTESTINGDIPROVA: props.site || '',
    LINKFIGMA: linkedFigma.value,
    PREFISSO: suggestPrefix(props.name),
    ...inputs.value,
    LINGUE: languageCodes(languages.value, other.value),
}));
const documentPickerOpen = ref(false);
const documentLink = ref('');
const driveFiles = ref([]);
const loadingDocuments = ref(false);
const documentError = ref(false);
const documentOptions = computed(() => [
    ...driveFiles.value.map(file => ({ value: file.url, label: file.name + ' · Drive' })),
    ...props.projectFiles.map(file => ({
        value: route('projects.files.download', [props.projectId, file.id]),
        label: file.original_name + ' · Centro',
    })),
]);

async function loadDocuments() {
    if (loadingDocuments.value) return;
    loadingDocuments.value = true;
    documentError.value = false;
    driveFiles.value = [];
    try {
        const { data } = await window.axios.get(route('projects.drive.index', props.projectId), {
            params: { prompt_links: 1 },
        });
        driveFiles.value = data.files;
    } catch {
        documentError.value = true;
    } finally {
        loadingDocuments.value = false;
    }
}

function chooseDocument(url) {
    documentLink.value = url;
    documentPickerOpen.value = false;
}

function toggleDocument() {
    documentPickerOpen.value = !documentPickerOpen.value;
    if (documentPickerOpen.value) loadDocuments();
}

const result = computed(() => {
    const prompt = compilePrompt(props.model, values.value);
    return documentLink.value.trim() ? withTextDocument(prompt, documentLink.value) : prompt;
});
watch(result, () => { message.value = ''; });

async function copy() {
    if (result.value.missing.length) return;
    try {
        await navigator.clipboard.writeText(result.value.text);
        message.value = 'Copiato. Incolla il prompt nella nuova chat di Claude.';
    } catch {
        expanded.value = true;
        await nextTick();
        preview.value?.select();
        message.value = 'Copia il testo selezionato con Ctrl+C o ⌘C.';
    }
}
</script>

<template>
    <button type="button" class="btn btn-outline" @click="visible = true; message = ''">
        <Sparkles class="h-4 w-4" /> Prompt per Claude
    </button>
    <Modal :show="visible" max-width="2xl" @close="visible = false">
        <form class="space-y-5 p-5 sm:p-7" @submit.prevent="copy">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold text-gray-900">Avvio sito · Claude</h2>
                    <p class="mt-1 text-sm text-gray-500">Le modifiche qui valgono solo per il prompt.</p>
                </div>
                <button type="button" aria-label="Chiudi" class="p-1 text-gray-500" @click="visible = false"><X class="h-5 w-5" /></button>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div v-for="(label, key) in labels" :key="key" class="min-w-0 text-sm font-medium text-gray-700">
                    <label :for="'prompt-' + key">{{ label }}</label>
                    <button v-if="key === 'LINKFIGMA' && linkedFigma" type="button"
                        class="ml-2 text-xs font-semibold text-[hsl(var(--primary-app))] hover:underline"
                        @click="delete inputs.LINKFIGMA">Usa link del progetto</button>
                    <span v-if="key === 'PREFISSO' && !Object.hasOwn(inputs, key) && values[key]" class="text-xs font-normal text-gray-500">· suggerito</span>
                    <input :id="'prompt-' + key" :value="values[key]" :type="['LINKFIGMA','SITOTESTINGDIPROVA'].includes(key) ? 'url' : 'text'"
                        class="form-control mt-1 w-full" required :placeholder="key === 'PREFISSO' ? 'Es. abc' : 'Da compilare'"
                        @input="inputs[key] = $event.target.value" />
                </div>
            </div>
            <div class="space-y-1">
                <label for="prompt-document" class="text-sm font-medium text-gray-700">Link documento testi</label>
                <input id="prompt-document" v-model="documentLink" class="form-control w-full" type="url"
                    placeholder="Facoltativo · Incolla un link o scegli Aggiungi Testo" />
                <p v-if="documentLink" class="text-xs text-gray-500">Claude deve avere accesso al documento. I file interni richiedono l’accesso al Centro.</p>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:gap-4">
                <button type="button" class="btn btn-outline min-w-0 !whitespace-normal !px-2 sm:!px-4" :aria-expanded="picking" @click="togglePicker">
                    {{ picking ? 'Chiudi selezione' : 'Seleziona da Figma' }}
                </button>
                <button type="button" class="btn btn-outline min-w-0 !whitespace-normal !px-2 sm:!px-4" :aria-expanded="documentPickerOpen" @click="toggleDocument">
                    {{ documentPickerOpen ? 'Chiudi selezione testi' : 'Aggiungi Testo' }}
                </button>
            </div>
            <div v-if="picking" class="space-y-3">
                <p v-if="!folders && !hasFolder" class="text-sm text-gray-500">Nessuna cartella Figma collegata. Incolla il link nel campo sopra.</p>
                <p v-else-if="loadingFolders" role="status">Caricamento cartelle…</p>
                <div v-else-if="folders && !folders.length" class="text-sm text-gray-600">
                    Nessuna cartella disponibile.
                    <button type="button" class="font-semibold underline" @click="$emit('reload-folders')">Riprova</button>
                </div>
                <div v-else class="grid gap-3" :class="{ 'sm:grid-cols-2': folders }">
                    <AppSelect v-if="folders" searchable aria-label="Cartella Figma" placeholder="Seleziona cartella Figma"
                        :model-value="folder" :disabled="loadingFiles"
                        :options="folders.map(item => ({ value: item.id, label: item.name }))"
                        @update:model-value="loadFiles" />
                    <AppSelect searchable aria-label="File Figma" :model-value="''"
                        :placeholder="loadingFiles ? 'Caricamento file…' : folder && !files.length ? 'Nessun file disponibile' : 'Seleziona file Figma'"
                        :disabled="loadingFiles || !files.length"
                        :options="files.map(item => ({ value: item.key, label: item.name }))"
                        @update:model-value="chooseFile" />
                </div>
                <p v-if="fileError" role="alert" class="text-sm text-red-600">
                    {{ fileError }}
                    <button type="button" class="underline" @click="loadFiles(folder)">Riprova</button>
                </p>
            </div>
            <div v-if="documentPickerOpen" class="space-y-2">
                <AppSelect v-if="documentOptions.length" searchable aria-label="File del progetto"
                    placeholder="Scegli dai file del progetto" :options="documentOptions"
                    :model-value="documentLink" @update:model-value="chooseDocument" />
                <p v-if="loadingDocuments" role="status">Caricamento file Drive…</p>
                <p v-else-if="documentError" role="alert" class="text-sm text-gray-600">
                    File Drive non disponibili.
                    <button type="button" class="underline" @click="loadDocuments">Riprova</button>
                </p>
                <p v-else-if="!documentOptions.length" class="text-sm text-gray-500">Nessun file nel progetto. Puoi incollare il link.</p>
            </div>
            <fieldset>
                <legend class="mb-2 text-sm font-medium text-gray-700">Lingue del sito</legend>
                <div class="flex flex-wrap gap-2">
                    <button v-for="(name, language) in options" :title="name" :key="language" type="button" :aria-pressed="languages.includes(language)"
                        class="btn !px-3 !py-1.5 !text-sm" :class="languages.includes(language) ? 'btn-primary' : 'btn-outline'"
                        @click="languages = languages.includes(language) ? languages.filter(item => item !== language) : [...languages, language]">
                        {{ language }} · {{ name }}
                    </button>
                </div>
                <input v-model="other" class="form-control mt-3 w-full" aria-label="Altre lingue" placeholder="Altri codici, es. PT, NL" pattern="[a-zA-Z]{2}(\s*,\s*[a-zA-Z]{2})*" title="Usa codici di due lettere separati da virgole" />
            </fieldset>
            <button type="button" class="text-sm font-semibold text-[hsl(var(--primary-app))]" :aria-expanded="expanded" @click="expanded = !expanded">
                {{ expanded ? 'Nascondi anteprima' : 'Mostra anteprima' }}
            </button>
            <textarea v-if="expanded" ref="preview" :value="result.text" aria-label="Prompt compilato" class="form-control w-full" rows="8" readonly />
            <p v-if="result.missing.length" class="text-sm text-gray-500" role="status">
                Da completare · {{ result.missing.map(key => key === 'TESTI' ? 'Link documento testi (HTTPS)' : labels[key] || 'Lingue').join(', ') }}
            </p>
            <p v-if="message" role="status" class="text-sm text-gray-600">{{ message }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="submit" class="btn btn-primary" :disabled="!!result.missing.length"><Copy class="h-4 w-4" /> Copia prompt</button>
                <a class="btn btn-outline" href="https://claude.ai/new" target="_blank" rel="noopener noreferrer">Apri Claude <ExternalLink class="h-4 w-4" /></a>
            </div>
        </form>
    </Modal>
</template>
