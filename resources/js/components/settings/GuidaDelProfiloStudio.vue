<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { BellRing, ChevronRight, KeyRound, ShieldAlert, ShieldCheck, UserRound } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent
            class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl"
            data-guida="profilo-studio"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <UserRound class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: il tuo profilo
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Cosa gestisci per il tuo account dello studio: dati di accesso, password, verifica in due passaggi e notifiche email.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <UserRound class="h-4 w-4" />
                            Profilo ed email di accesso
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Puoi aggiornare il tuo nome in qualsiasi momento senza ridigitare la password.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Se modifichi l’indirizzo email, compare il campo <strong>Password attuale</strong>: al salvataggio inviamo anche un avviso di sicurezza al vecchio indirizzo e chiediamo la nuova verifica.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Il riquadro <strong>Ruolo e accesso nello studio</strong> mostra il ruolo e i permessi attivi sul tuo account; i ruoli dei collaboratori si configurano nelle impostazioni dello studio.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <KeyRound class="h-4 w-4" />
                            Password e sessioni
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>La nuova password deve avere almeno <strong>10 caratteri</strong> ed essere diversa da quella attuale.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Al salvataggio questa sessione resta aperta, mentre eventuali altri computer o telefoni collegati vengono disconnessi subito e ricevi un’email di conferma.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <ShieldCheck class="h-4 w-4" />
                            Sicurezza 2FA e codici di recupero
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Aprire la scheda <strong>Sicurezza 2FA</strong> richiede una conferma recente della password (valida 15 minuti): se è scaduta, si apre una finestra sulla stessa pagina e la richiesta riparte da sola.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Dopo l’attivazione ricevi <strong>8 codici di recupero</strong>: ognuno vale una volta, e servono per entrare se perdi il telefono. Tienili fuori dal telefono.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>I codici si vedono <strong>una volta sola</strong>: all’attivazione e quando premi <strong>Nuovi codici di recupero</strong>. Copiali o scaricali in formato testo prima di lasciare la pagina: dopo, la pagina dice solo quanti ne restano.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Con <strong>Nuovi codici di recupero</strong> ne ricevi otto: quelli di prima smettono di valere e ti mandiamo un’email.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <BellRing class="h-4 w-4" />
                            Notifiche email e aspetto
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Le notifiche visibili sono filtrate in base ai tuoi permessi nello studio. <strong>Attiva tutte</strong> e <strong>Disattiva tutte</strong> aggiornano il modulo senza scrivere sul database finché non premi <strong>Salva preferenze</strong>.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                                    <span>Tema chiaro o scuro, stile della barra laterale e vista predefinita della dashboard si cambiano in qualsiasi momento cliccando sul tuo nome nel menu account e scegliendo <strong>Aspetto</strong>.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <div class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-900/20">
                        <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
                        <div class="text-[13px] leading-relaxed text-amber-900 dark:text-amber-200">
                            <strong>Eliminazione dell’account:</strong> richiede la password attuale ed è irreversibile. Se sei l’unico amministratore attivo dell’installazione, il sistema impedisce l’eliminazione per non lasciare lo studio senza accesso.
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
