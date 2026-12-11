<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
const props = defineProps({ connectionId: String });
const state = ref(null), busy = ref(false), error = ref(''), preview = ref(''), kind = ref('snapshot');
async function run(fn) {
    busy.value = true; error.value = '';
    try { await fn(); } catch { error.value = 'Operazione non riuscita.'; }
    finally { busy.value = false; }
}
onMounted(() => run(async () => { state.value = (await axios.get(route('settings.api-connections.monitoring-email.show', props.connectionId))).data; }));
function save() {
    return run(async () => { state.value = (await axios.patch(route('settings.api-connections.monitoring-email.update', props.connectionId), { enabled: state.value.enabled })).data; });
}
function showPreview() {
    return run(async () => {
        preview.value = JSON.stringify((await axios.get(route('settings.api-connections.monitoring-email.preview', props.connectionId), { params: { kind: kind.value } })).data, null, 2);
    });
}
</script>

<template>
    <section class="mt-5 space-y-3 border-t border-gray-200 pt-4">
        <h4 class="font-semibold text-sm">Report email Dotta</h4>
        <p class="text-xs text-gray-500">Destinatario unico: luigi.pistone@lu3g.it. Invio disabilitato finché non sono attivi sia la connessione sia il trasporto dedicato.</p>
        <div v-if="state" class="space-y-2">
            <p class="text-xs">Trasporto: {{ state.transport_enabled ? 'abilitato' : 'disabilitato' }}</p>
            <label class="flex items-center gap-2 text-sm"><input v-model="state.enabled" type="checkbox" :disabled="busy"> Abilita report per questa connessione</label>
            <button type="button" class="btn btn-outline" :disabled="busy" @click="save">Salva preferenza email</button>
        </div>
        <div class="flex gap-2 items-center">
            <select v-model="kind" class="form-control"><option value="snapshot">Snapshot</option><option value="events">Eventi</option><option value="health">Salute</option></select>
            <button type="button" class="btn btn-outline" :disabled="busy" @click="showPreview">Anteprima senza invio</button>
        </div>
        <p v-if="error" role="alert" class="text-sm text-red-600">{{ error }}</p>
        <pre v-if="preview" class="max-h-72 overflow-auto whitespace-pre-wrap break-all text-xs">{{ preview }}</pre>
    </section>
</template>
