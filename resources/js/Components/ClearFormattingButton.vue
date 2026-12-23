<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { RemoveFormatting } from '@lucide/vue';
import { clearFormatting, copyPlainText } from '@/utils/clearFormatting';

const props = defineProps({ editor: { type: Function, required: true } });
const active = ref(false);

function handleCopy(event) {
    copyPlainText(event, props.editor());
}

function toggle() {
    active.value = !active.value;
    if (active.value) {
        document.addEventListener('copy', handleCopy);
        clearFormatting(props.editor());
    } else {
        document.removeEventListener('copy', handleCopy);
    }
}

onBeforeUnmount(() => document.removeEventListener('copy', handleCopy));
</script>

<template>
    <button type="button" aria-label="Rimuovi formattazione e copia come testo semplice"
        :title="active ? 'Copia senza formattazione attiva. Clicca per disattivarla' : 'Rimuovi formattazione e copia come testo semplice'"
        :aria-pressed="active" @mousedown.prevent @click="toggle">
        <RemoveFormatting class="h-4 w-4" :stroke-width="1.7" />
    </button>
</template>

<style scoped>
button[aria-pressed="true"] {
    background: hsl(var(--primary-app) / 0.18) !important;
    color: hsl(var(--primary-app)) !important;
    box-shadow: inset 0 0 0 1px currentColor;
}
</style>
