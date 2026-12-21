<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import AppDateRangeInput from '@/Components/AppDateRangeInput.vue';

defineProps({ closures: Array });
const editing = ref(null);
const form = useForm({ name: '', start_day: '', end_day: '' });
const date = value => value.split('-').reverse().join('/');
function edit(item) {
    editing.value = item?.batch_id ?? null;
    form.clearErrors();
    form.name = item?.name || '';
    form.start_day = item?.start_day || '';
    form.end_day = item?.end_day || '';
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => edit(null) };
    if (editing.value) form.patch(route('attendance.closures.update', editing.value), options);
    else form.post(route('attendance.closures.store'), options);
}
function remove(item) {
    if (!window.confirm('Rimuovere la chiusura «' + item.name + '» e ricalcolare le ferie per tutti?')) return;
    router.delete(route('attendance.closures.destroy', item.batch_id), {
        preserveScroll: true,
        onSuccess: () => { if (editing.value === item.batch_id) edit(null); },
    });
}
</script>

<template>
    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section class="surface p-5">
            <h3 class="font-semibold text-gray-900">{{ editing ? 'Modifica chiusura' : 'Nuova chiusura aziendale' }}</h3>
            <p class="mt-2 text-sm text-gray-500">Le ore lavorative di ogni dipendente saranno conteggiate come ferie (FER). Sono esclusi festività, giorni non lavorativi e ore già coperte da altre assenze approvate.</p>
            <form class="mt-5 space-y-4" @submit.prevent="save">
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Giorno o intervallo</label>
                    <AppDateRangeInput :key="editing" v-model:start-day="form.start_day" v-model:end-day="form.end_day" />
                </div>
                <label class="block text-sm font-medium text-gray-700">Nome della chiusura (facoltativo)
                    <input v-model="form.name" maxlength="120" class="form-control mt-1 w-full" placeholder="Es. Chiusura natalizia" />
                </label>
                <p v-if="form.hasErrors" role="alert" class="text-sm text-red-600">{{ Object.values(form.errors).join(' ') }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button v-if="editing" class="btn btn-outline" type="button" @click="edit(null)">Annulla</button>
                    <button class="btn btn-primary" type="submit" :disabled="!form.start_day || form.processing">{{ editing ? 'Salva modifiche' : 'Aggiungi chiusura' }}</button>
                </div>
            </form>
        </section>
        <section class="surface p-5">
            <h3 class="font-semibold text-gray-900">Chiusure aziendali</h3>
            <p v-if="!closures.length" class="mt-4 text-sm text-gray-500">Nessuna chiusura registrata.</p>
            <div class="mt-3 divide-y divide-gray-100">
                <div v-for="item in closures" :key="item.batch_id" class="flex items-center gap-2 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="break-words text-sm font-semibold text-gray-900">{{ item.name }}</p>
                        <p class="text-sm text-gray-500">{{ date(item.start_day) }}<template v-if="item.end_day !== item.start_day"> – {{ date(item.end_day) }}</template></p>
                    </div>
                    <button type="button" class="icon-btn h-9 w-9" aria-label="Modifica chiusura" @click="edit(item)"><Pencil class="h-4 w-4" /></button>
                    <button type="button" class="icon-btn h-9 w-9 text-red-600" aria-label="Rimuovi chiusura" @click="remove(item)"><Trash2 class="h-4 w-4" /></button>
                </div>
            </div>
        </section>
    </div>
</template>
