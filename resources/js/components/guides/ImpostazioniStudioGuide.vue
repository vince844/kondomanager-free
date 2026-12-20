<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida dell'elenco delle impostazioni dello studio (`pages/impostazioni/impostazioni.vue`), nella grafica nuova: a punti brevi,
 * in bianco e nero come quella del profilo (`components/settings/GuidaDelProfiloStudio.vue`).
 *
 * Che card si vedono lo decide il server (`ImpostazioniController::SCHEDE`): la guida lo racconta con le stesse regole.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, Eye, Search, Settings, Tag } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-guida="impostazioni-studio">
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Settings class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: le impostazioni</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Da qui si apre ogni impostazione del programma. Ogni card porta alla sua pagina con «Gestisci».
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <Search class="h-4 w-4" />
                            Trovare un'impostazione
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Scrivi una parola in <strong>Cerca tra le impostazioni</strong>: restano le card che la hanno nel titolo o nella descrizione.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Maiuscole e accenti non contano: «condomini» trova anche «condòmini».</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Il numero a destra dice quante card restano; la × nel campo lo svuota.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <Eye class="h-4 w-4" />
                            Quali card vedi
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Vedi solo le card delle pagine che puoi aprire: il programma usa gli stessi permessi di quelle pagine.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Assemblee</strong> e <strong>Aggiornamenti sistema</strong> sono solo dell'amministratore.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Gestione utenti</strong> chiede «Visualizza utenti»; <strong>Registro delle modifiche</strong> chiede «Vede il registro delle modifiche».</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Le altre chiedono «Gestisci impostazioni generali». <strong>Automazione cloud</strong> non c'è dove i lavori automatici li fa partire chi gestisce l'installazione.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <Tag class="h-4 w-4" />
                            Le scritte in fondo alla card
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Backup in corso</strong>: un backup sta girando; nella sua pagina vedi a che punto è.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Disabilitati</strong>: in questa installazione i backup sono spenti, e «Gestisci» non si apre.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Versione</strong> con il numero: è uscita una versione nuova. «Aggiorna ora» apre la pagina dell'aggiornamento; dove si aggiorna cambiando l'immagine, «Come aggiornare» porta alla pagina che lo spiega.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span><strong>Scopri Patreon</strong> apre il sito di Patreon in un'altra scheda.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
