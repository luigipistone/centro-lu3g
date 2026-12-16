<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Sparkles, ArrowRight, FileImage, FileText, Files, Film, GitBranch, ImageMinus, Images, Link2, Palette, QrCode, Scissors, Send, Tags, TextCursorInput, Type } from '@lucide/vue';

defineProps({ showAiTraining: Boolean, showWebRepositories: Boolean, showTestingSites: Boolean, showSmtpAnalysis: Boolean });
</script>

<template>
    <Head title="Strumenti" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-1">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Strumenti</h2>
                <p class="text-sm text-gray-500">Utilità per i file e il lavoro quotidiano.</p>
            </div>
        </template>
        <div class="py-8">
            <div class="mx-auto max-w-[1600px] px-4 sm:px-6 lg:px-8">
                <div class="grid items-stretch gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Link v-if="showAiTraining" :href="route('tools.ai.index')" class="ai-card surface group relative isolate flex min-h-[166px] flex-col justify-between overflow-hidden p-5">
                        <span class="flex items-center justify-between">
                            <span class="grid h-11 w-11 place-items-center rounded-[var(--radius-sm)] bg-white/15"><Sparkles class="h-6 w-6" /></span>
                            <span class="rounded-full border border-white/30 px-3 py-1 text-xs font-semibold">Formazione</span>
                        </span>
                        <span class="flex items-end justify-between gap-3">
                            <span><span class="block text-lg font-semibold">AI LU3G</span><span class="mt-1 block text-sm">Guide, slide e materiali sull’AI.</span></span>
                            <ArrowRight class="mb-1 h-4 w-4 shrink-0" />
                        </span>
                    </Link>
                    <Link v-if="showSmtpAnalysis" :href="route('tools.smtp-analysis')" class="surface group order-1 flex min-h-[166px] flex-col justify-between p-5">
                        <Send class="h-6 w-6 text-[hsl(var(--primary-app))]" />
                        <span><span class="tool-card-title block text-base font-semibold text-gray-900">SMTP</span><span class="mt-1 block text-sm text-gray-500">Analisi DNS e creazione guidata di dominio, casella e DKIM.</span></span>
                    </Link>
                    <Link v-if="showWebRepositories" :href="route('tools.web-repositories')" class="web-repositories-card surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(12,83,110,0.22)]">
                        <span class="tool-card-icon flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-white/20 text-white"><GitBranch class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-white">Repository Web</span><span class="mt-1 block text-sm text-white/85">Progetti GitHub del team Web.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-white/80 transition group-hover:translate-x-0.5 group-hover:text-white" :stroke-width="1.7" /></span>
                    </Link>
                    <Link v-if="showTestingSites" :href="route('tools.testing-sites')" class="web-repositories-card testing-sites-card surface group flex min-h-[166px] flex-col justify-between gap-4 p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(12,83,70,0.22)]">
                        <span class="tool-card-icon flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-white/20 text-white"><Files class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-white">Gestione siti di test</span><span class="mt-1 block text-sm text-white/85">Gestisci i siti di test e libera i database per il riutilizzo.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-white/80 transition group-hover:translate-x-0.5 group-hover:text-white" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.airmail')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Send class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Airmail</span><span class="mt-1 block text-sm text-gray-500">Invia file di grandi dimensioni.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.compress-pdf')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><FileText class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Comprimi PDF</span><span class="mt-1 block text-sm text-gray-500">Riduci le dimensioni dei PDF.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.colors')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Palette class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Converti colori</span><span class="mt-1 block text-sm text-gray-500">HEX, RGB e HSL nello stesso pannello.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.images-to-webp')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Images class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Converti in WebP</span><span class="mt-1 block text-sm text-gray-500">Converti più immagini insieme.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.campaign-url-builder')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Tags class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Crea link UTM</span><span class="mt-1 block text-sm text-gray-500">Prepara i link per le campagne.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.qr-code')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><QrCode class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Crea QR Code</span><span class="mt-1 block text-sm text-gray-500">Genera codici statici per link e contenuti.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.split-pdf')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Scissors class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Dividi PDF</span><span class="mt-1 block text-sm text-gray-500">Separa intervalli o estrai pagine.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.extract-images')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Images class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Estrai immagini</span><span class="mt-1 block text-sm text-gray-500">Salva le immagini contenute nei PDF.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.images-to-pdf')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><FileImage class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Immagini in PDF</span><span class="mt-1 block text-sm text-gray-500">Converti e ordina le immagini.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.short-links')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Link2 class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Link brevi</span><span class="mt-1 block text-sm text-gray-500">Accorcia e monitora i tuoi link.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.text-cleaner')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><TextCursorInput class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Pulisci testo</span><span class="mt-1 block text-sm text-gray-500">Sistema testo copiato e formattazione.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.remove-background')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><ImageMinus class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Rimuovi sfondo</span><span class="mt-1 block text-sm text-gray-500">Ottieni un'immagine trasparente.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.styled-text')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Type class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3">
                            <span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Testo stilizzato</span><span class="mt-1 block text-sm text-gray-500">Crea varianti da copiare e incollare.</span></span>
                            <ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" />
                        </span>
                    </Link>
                    <Link :href="route('tools.merge-pdf')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Files class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Unisci PDF</span><span class="mt-1 block text-sm text-gray-500">Combina più PDF nell'ordine scelto.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                    <Link :href="route('tools.video-to-webm')" class="surface group flex min-h-[166px] flex-col justify-between p-5 transition hover:-translate-y-0.5 hover:shadow-[0_18px_45px_rgba(28,42,73,0.10)]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-sm)] bg-[hsl(var(--primary-app)/0.10)] text-[hsl(var(--primary-app))]"><Film class="h-6 w-6" :stroke-width="1.7" /></span>
                        <span class="flex items-end justify-between gap-3"><span class="min-w-0"><span class="tool-card-title block text-base font-semibold text-gray-900">Video in WebM</span><span class="mt-1 block text-sm text-gray-500">Converti video MOV e MP4.</span></span><ArrowRight class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-[hsl(var(--primary-app))]" :stroke-width="1.7" /></span>
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.ai-card.surface {
    color: white;
    background: linear-gradient(120deg, #171a48, #4530a3 65%, #065566);
    border-color: #ffffff38;
}
.ai-card::before, .ai-card::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 130%;
    height: 110%;
    top: -66%;
    left: -16%;
    border: 2px solid #99fff9aa;
    border-radius: 50%;
    box-shadow: 0 0 22px #38d8ff99, 0 0 0 8px #ffffff18, 0 0 0 18px #ffffff10;
    transform: rotate(-15deg);
    animation: ai-wave 7s ease-in-out infinite alternate;
}
.ai-card::after { animation-delay: -5s; opacity: .6; }
@keyframes ai-wave { to { transform: translateX(10%) rotate(9deg); } }
@media (prefers-reduced-motion: reduce) { .ai-card::before, .ai-card::after { animation: none; } }

.web-repositories-card {
    border-color: rgba(255, 255, 255, 0.16);
    background: linear-gradient(115deg, #0c6671, #155786, #235e83, #0c6671);
    background-size: 240% 240%;
    animation: web-repositories-shift 12s ease-in-out infinite;
}

@keyframes web-repositories-shift {
    0%, 100% { background-position: 0% 50%; }
    50% { background-position: 100% 50%; }
}

.testing-sites-card {
    background-image: linear-gradient(115deg, #145447, #17665e, #185347, #145447);
}

@media (prefers-reduced-motion: reduce) {
    .web-repositories-card { animation: none; }
}
</style>
