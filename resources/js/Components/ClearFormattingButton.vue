<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { RemoveFormatting } from '@lucide/vue';
import { clearFormatting, copyPlainText, pastePlainText } from '@/utils/clearFormatting';

const props = defineProps({ editor: { type: Function, required: true } });
const active = ref(false);
let listeners;

function toggle() {
    listeners?.abort();
    active.value = !active.value;
    if (!active.value) return;

    listeners = new AbortController();
    const options = { capture: true, signal: listeners.signal };
    document.addEventListener('copy', event => copyPlainText(event, props.editor()), options);
    document.addEventListener('paste', event => pastePlainText(event, props.editor()), options);
    clearFormatting(props.editor());
}

onBeforeUnmount(() => listeners?.abort());
</script>

<template>
    <button type="button" class="plain-mode" aria-label="Solo testo"
        :title="active ? 'Solo testo attivo. Clicca per disattivare' : 'Rimuovi formattazione e copia e incolla solo testo'"
        :aria-pressed="active" @mousedown.prevent @click="toggle">
        <RemoveFormatting class="h-4 w-4" :stroke-width="1.7" />
    </button>
</template>

<style scoped>
button.plain-mode[aria-pressed="true"] {
    background: hsl(var(--primary-app, 213 90% 42%)) !important;
    color: white !important;
}
</style>
