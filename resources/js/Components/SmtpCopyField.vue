<script setup>
import { ref, watch, onBeforeUnmount } from 'vue';
import { Copy, Check } from '@lucide/vue';
const props = defineProps({ label: String, value: String, multiline: Boolean });
const feedback = ref(''); let timer;
watch(() => props.value, () => feedback.value = '');
onBeforeUnmount(() => clearTimeout(timer));
async function copy() {
    try { await navigator.clipboard.writeText(props.value); feedback.value = 'Copiato'; clearTimeout(timer); timer = setTimeout(() => feedback.value = '', 1800); }
    catch (_) { feedback.value = 'Seleziona il testo per copiarlo.'; }
}
</script>
<template><div class="smtp-copy"><div class="copy-heading"><span>{{ label }}</span><button type="button" :disabled="!value" :title="`Copia ${label}`" :aria-label="`Copia ${label}`" @click="copy"><Check v-if="feedback === 'Copiato'" :size="16" /><Copy v-else :size="16" /></button></div><textarea v-if="multiline" :aria-label="label" :value="value" readonly rows="3" spellcheck="false" /><code v-else>{{ value || 'Non disponibile' }}</code><span v-if="feedback" class="feedback" role="status">{{ feedback }}</span></div></template>
<style scoped>
.smtp-copy{min-width:0}.copy-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:12px;color:hsl(var(--muted-foreground));margin-bottom:5px}.copy-heading button{width:28px;height:28px;display:grid;place-items:center;border-radius:6px;flex:none}.copy-heading button:hover{background:hsl(var(--primary-app) / .12);color:var(--smtp-accent,hsl(var(--primary-app)))}code{display:block;font-size:13px;overflow-wrap:anywhere;user-select:all;line-height:1.6;color:hsl(var(--foreground))}textarea{display:block;width:100%;min-width:0;resize:vertical;border:1px solid hsl(var(--border-soft));border-radius:6px;background:hsl(var(--card));color:hsl(var(--foreground));font-family:ui-monospace,monospace;font-size:12px;line-height:1.6;padding:10px}.feedback{font-size:11px;color:var(--smtp-accent,hsl(var(--primary-app)))}
</style>
