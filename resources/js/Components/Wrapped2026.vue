<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import { X } from '@lucide/vue';

const props = defineProps({ auto: Boolean });
const dialog = ref(null);
const frame = ref(null);
const loading = ref(false);
const failed = ref(false);
let timeout;
let automatic = false;

function close() {
    clearTimeout(timeout);
    dialog.value?.close();
    loading.value = false;
    failed.value = false;
}

function fail() {
    if (automatic) return close();
    failed.value = true;
    loading.value = false;
}

async function open(auto = false) {
    if (loading.value || dialog.value.open) return;
    automatic = auto;
    if (!auto) dialog.value.showModal();
    loading.value = true;
    timeout = setTimeout(fail, 15000);
}

async function receive(event) {
    const child = frame.value?.contentWindow;
    if (!child || event.origin !== location.origin || event.source !== child) return;
    if (event.data === 'wrapped:close') return close();
    if (event.data !== 'wrapped:ready') return;
    try {
        if (props.auto) {
            const { data } = await axios.post(route('wrapped.seen'));
            if (child !== frame.value?.contentWindow) return;
            if (automatic && !data.first) return close();
        }
        clearTimeout(timeout);
        if (!dialog.value.open) dialog.value.showModal();
        await nextTick();
        child.postMessage('wrapped:start', location.origin);
        frame.value?.focus();
    } catch {
        if (child === frame.value?.contentWindow) fail();
    }
}

onMounted(() => {
    window.addEventListener('message', receive);
    if (props.auto) open(true);
});
onBeforeUnmount(() => {
    window.removeEventListener('message', receive);
    close();
});
defineExpose({ open });
</script>

<template>
    <Teleport to="body">
        <dialog ref="dialog" class="wrapped-viewer" aria-label="Il tuo Wrapped 2026" @cancel.prevent="close">
            <button type="button" class="wrapped-close" aria-label="Chiudi Wrapped" @click="close">
                <X :size="20" /> Chiudi
            </button>
            <p v-if="failed">Wrapped non disponibile. Riprova dal menu.</p>
            <iframe v-if="loading" ref="frame" title="Wrapped 2026" :src="route('wrapped.show')" allow="web-share" />
        </dialog>
    </Teleport>
</template>

<style>
html:has(.wrapped-viewer[open]) { overflow: hidden; }
dialog.wrapped-viewer {
    position: fixed; inset: 0; margin: 0; border: 0; padding: 0; max-width: none; max-height: none;
    width: 100%; height: 100dvh; background: #12090f; color: white; overflow: hidden;
}
.wrapped-viewer[open] { display: grid; place-items: center; }
.wrapped-viewer iframe { width: 100%; height: 100%; border: 0; }
.wrapped-viewer p { padding: 24px; }
.wrapped-close {
    position: absolute; z-index: 1; top: max(6px, env(safe-area-inset-top)); right: 12px;
    display: flex; align-items: center; gap: 5px; background: #291e25; border: 1px solid #ffffff44;
    color: white; border-radius: 30px; padding: 0 14px; height: 42px; font-size: 14px;
}
</style>
