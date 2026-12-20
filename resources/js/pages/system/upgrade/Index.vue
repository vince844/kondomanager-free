<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina «Aggiornamenti» con l'aggiornamento dal pannello acceso, nella cornice delle impostazioni: «‹ Impostazioni» e «Guida», le card
 * (versione installata, nuova, come si aggiorna) e un riquadro con «Scarica e installa» o «Il sistema è aggiornato». La conferma prima di
 * scaricare è una finestra del programma, non quella del browser, con i tre passi di «Che cosa succede».
 *
 * Sta nella cornice del programma perché si apre solo con il database allineato ai file: a metà aggiornamento `CheckForPendingUpdates`
 * manda alla pagina di conferma (`Confirm.vue`), che invece resta a sé.
 */
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleCheck, CloudDownload, Loader2, TriangleAlert, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import IntestazioneAggiornamenti from '@/components/aggiornamento/IntestazioneAggiornamenti.vue';
import AggiornamentoGuide from '@/components/guides/AggiornamentoGuide.vue';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { CONTENUTO, CORPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { PULSANTE_NERO, RIQUADRO, SPIEGAZIONE_RIGA, TITOLO_RIGA } from '@/components/impostazioni/caselle/classi';
import { PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

const props = defineProps<{
    currentVersion: string;
    availableRelease: { version: string } | null;
    inProgress: boolean;
    /** `null` quando il server regge la versione offerta. */
    requisiti: { php?: { richiesto: string; attuale: string } | null; estensioni?: string[] } | null;
    errors: Record<string, string>;
}>();

const form = useForm({});
const guidaAperta = ref(false);
const confermaAperta = ref(false);

// Se manca qualcosa, l'aggiornamento non si può fare: non è una raccomandazione.
// Con PHP sotto la soglia il programma non si avvia; senza le estensioni si avvia e poi
// fallisce dove servono — nel caso di `gd`, su ogni stampa.
const puoAggiornare = computed(() => !props.requisiti);

/** I passi che fa «Scarica e installa», gli stessi della frase del riquadro, uno per riga. */
const PASSI = [
    { titolo: 'Scarica il pacchetto', spiegazione: 'In sicurezza.' },
    { titolo: 'Aggiorna i file del programma', spiegazione: 'Tiene da parte una copia del file .env.' },
    { titolo: 'Ti porta alla conferma del database', spiegazione: 'Lì fai la copia del database, quando è disponibile, e poi aggiorni il database.' },
];

const startLaunch = () => {
    confermaAperta.value = false;
    form.post(route('system.upgrade.launch'));
};
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head title="Aggiornamenti" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6" data-testid="pagina-aggiornamenti">
            <IntestazioneAggiornamenti
                :installata="currentVersion"
                :nuova="availableRelease ? availableRelease.version : null"
                come="Dal pannello"
                :icona-del-come="CloudDownload"
                @guida="guidaAperta = true"
            />

            <section :class="RIQUADRO" data-testid="riquadro-aggiornamento">
                <div v-if="errors.msg" class="px-4 pt-3.5 md:px-5">
                    <div class="flex items-start gap-2 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] leading-snug text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300" data-testid="errore">
                        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <div>
                            <p class="font-semibold">Errore</p>
                            <p>{{ errors.msg }}</p>
                        </div>
                    </div>
                </div>

                <template v-if="availableRelease">
                    <div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between md:px-5">
                        <div class="min-w-0">
                            <h2 :class="TITOLO_RIGA">È disponibile un aggiornamento ufficiale</h2>
                            <p :class="['mt-0.5', SPIEGAZIONE_RIGA]">
                                Questo processo scaricherà il pacchetto in sicurezza, terrà da parte una copia del file .env e aggiornerà i file del programma. Il backup del database, quando è disponibile, si fa nella schermata successiva, prima di aggiornare il database.
                            </p>
                        </div>
                        <button
                            type="button"
                            :class="PULSANTE_NERO"
                            data-azione="scarica-e-installa"
                            :disabled="form.processing || inProgress || !puoAggiornare"
                            @click="confermaAperta = true"
                        >
                            <Loader2 v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                            <CloudDownload v-else class="size-3.5 shrink-0" aria-hidden="true" />
                            {{ form.processing ? 'Preparazione...' : 'Scarica e installa' }}
                        </button>
                    </div>

                    <!-- ⚠️ Prima del pulsante, non dopo il clic: ciò che questo server non ha. -->
                    <div v-if="requisiti" class="border-t border-border px-4 py-3.5 md:px-5">
                        <div class="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2.5 text-[13px] leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-testid="requisiti">
                            <TriangleAlert class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                            <div class="space-y-2">
                                <div>
                                    <p class="font-semibold">Il tuo server non è ancora pronto</p>
                                    <p>
                                        L'aggiornamento è disponibile, ma non può essere installato finché non
                                        sistemi quanto segue. Nessuna modifica è stata fatta.
                                    </p>
                                </div>

                                <p v-if="requisiti.php">
                                    <strong>Versione di PHP.</strong> Questa versione richiede
                                    <strong>PHP {{ requisiti.php.richiesto }}</strong>, il tuo server ha la
                                    <strong>{{ requisiti.php.attuale }}</strong>. Si cambia dal pannello del tuo
                                    hosting, di solito alla voce «Versione PHP» o «PHP Selector».
                                </p>

                                <p v-if="requisiti.estensioni && requisiti.estensioni.length">
                                    <strong>Estensioni PHP mancanti:</strong>&nbsp;<span class="font-semibold">{{ requisiti.estensioni.join(', ') }}</span>.
                                    Si attivano dallo stesso pannello, di solito accanto alla versione di PHP. Se non
                                    le trovi, le può attivare l'assistenza del tuo hosting.
                                </p>
                            </div>
                        </div>
                    </div>
                </template>

                <div v-else class="flex items-start gap-2.5 px-4 py-3.5 md:px-5" data-testid="aggiornato">
                    <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <div class="min-w-0">
                        <h2 :class="TITOLO_RIGA">Il sistema è aggiornato</h2>
                        <p :class="['mt-0.5', SPIEGAZIONE_RIGA]">Stai utilizzando l'ultima versione disponibile.</p>
                    </div>
                </div>
            </section>
        </div>

        <!-- La conferma prima di scaricare: il sito va offline per qualche minuto. -->
        <Dialog v-model:open="confermaAperta">
            <DialogContent :class="CONTENUTO" data-testid="finestra-conferma">
                <div :class="TESTA">
                    <DialogTitle>Confermi di voler scaricare e installare l'aggiornamento?</DialogTitle>
                    <DialogDescription class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Il sito andrà momentaneamente offline.</DialogDescription>
                </div>
                <div :class="CORPO">
                    <div class="space-y-2.5 py-4" data-testid="che-cosa-succede">
                        <p :class="TITOLO_GRUPPO">Che cosa succede</p>
                        <ol class="space-y-2.5">
                            <li v-for="(p, i) in PASSI" :key="i" class="flex gap-2.5" data-testid="passo">
                                <span class="flex size-5 shrink-0 items-center justify-center rounded-md bg-slate-100 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">{{ i + 1 }}</span>
                                <div class="min-w-0">
                                    <p class="text-[13px] font-medium text-slate-800 dark:text-slate-100">{{ p.titolo }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ p.spiegazione }}</p>
                                </div>
                            </li>
                        </ol>
                    </div>
                </div>
                <div :class="PIEDE">
                    <p v-if="availableRelease" :class="RIEPILOGO">Dalla {{ currentVersion }} alla {{ availableRelease.version }}</p>
                    <div :class="PULSANTI">
                        <button type="button" :class="PULSANTE_SCURO" data-azione="conferma-scarica" @click="startLaunch">
                            <CloudDownload class="size-3.5 shrink-0" aria-hidden="true" />
                            Scarica e installa
                        </button>
                        <button type="button" :class="PULSANTE_CHIARO" @click="confermaAperta = false">
                            <X class="size-3.5 shrink-0" aria-hidden="true" />
                            Annulla
                        </button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <AggiornamentoGuide v-model:open="guidaAperta" />
    </AppLayout>
</template>
