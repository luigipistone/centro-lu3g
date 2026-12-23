<script setup>
import { RemoveFormatting } from '@lucide/vue';
import { clearFormatting } from '@/utils/clearFormatting';

defineProps({ editor: { type: Function, required: true } });
</script>

<template>
    <button type="button" title="Rimuovi formattazione" aria-label="Rimuovi formattazione"
        @mousedown.prevent @click="clearFormatting(editor())">
        <RemoveFormatting class="h-4 w-4" :stroke-width="1.7" />
    </button>
</template>
