<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { CloudDownload, CheckCircle2, Loader2, AlertTriangle, ArrowRight } from 'lucide-vue-next';

const props = defineProps({
    currentVersion: String,
    availableRelease: Object, // Oggetto o null
    inProgress: Boolean,
    requisiti: Object,        // null quando il server regge la versione offerta
    errors: Object
});

const form = useForm({});

// Se manca qualcosa, l'aggiornamento non si può fare: non è una raccomandazione.
// Con PHP sotto la soglia il programma non si avvia; senza le estensioni si avvia e poi
// fallisce dove servono — nel caso di `gd`, su ogni stampa.
const puoAggiornare = computed(() => !props.requisiti);

const startLaunch = () => {
    if(confirm('Confermi di voler scaricare e installare l\'aggiornamento? Il sito andrà momentaneamente offline.')) {
        form.post(route('system.upgrade.launch'));
    }
};
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center gap-4 bg-muted/40 p-4">
        <div class="w-full max-w-[560px] overflow-hidden rounded-[14px] border bg-card text-card-foreground shadow-xl">
            <div class="flex items-start gap-3 border-b px-[22px] pt-[18px] pb-3.5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-[9px] bg-foreground text-background">
                    <CloudDownload class="size-[18px]" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-[17px] font-semibold leading-snug">Gestione aggiornamenti</h1>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ availableRelease ? 'È disponibile un aggiornamento ufficiale.' : 'Nessun aggiornamento da installare.' }}
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-3.5 px-[22px] py-4">
                <div v-if="errors.msg" class="flex items-start gap-2.5 rounded-[10px] border border-rose-200 bg-rose-50 px-3 py-2.5 text-[13px] text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                    <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                    <div>
                        <div class="font-semibold">Errore</div>
                        <div>{{ errors.msg }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-[13px]">
                    <span>Installata</span>
                    <span class="inline-flex items-center rounded-md border bg-muted/40 px-2 py-px text-xs font-medium text-muted-foreground">{{ currentVersion }}</span>
                    <template v-if="availableRelease">
                        <ArrowRight class="size-3.5 text-muted-foreground" />
                        <span>Nuova</span>
                        <span class="inline-flex items-center rounded-md border border-foreground bg-muted/40 px-2 py-px text-xs font-medium text-foreground">{{ availableRelease.version }}</span>
                    </template>
                </div>

                <!-- ⚠️ Prima del pulsante, non dopo il clic: ciò che questo server non ha. -->
                <div v-if="availableRelease && requisiti" class="flex items-start gap-2.5 rounded-[10px] border border-amber-200 bg-amber-50 px-3 py-2.5 text-[13px] text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">
                    <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                    <div class="space-y-2">
                        <div>
                            <div class="font-semibold">Il tuo server non è ancora pronto</div>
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

                <p v-if="availableRelease" class="text-xs leading-relaxed text-muted-foreground">
                    Questo processo scaricherà il pacchetto in sicurezza, terrà da parte una copia del file .env e aggiornerà i file del programma. Il backup del database, quando è disponibile, si fa nella schermata successiva, prima di aggiornare il database.
                </p>

                <div v-else class="py-6 text-center">
                    <div class="mx-auto mb-3 flex size-14 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">
                        <CheckCircle2 class="size-7" />
                    </div>
                    <h2 class="text-base font-semibold">Il sistema è aggiornato</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">Stai utilizzando l'ultima versione disponibile.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t bg-muted/40 px-[22px] py-3">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="route('admin.dashboard')">Torna alla dashboard</Link>
                </Button>

                <Button
                    v-if="availableRelease"
                    size="sm"
                    @click="startLaunch"
                    :disabled="form.processing || inProgress || !puoAggiornare"
                >
                    <Loader2 v-if="form.processing" class="size-3.5 animate-spin" />
                    <CloudDownload v-else class="size-3.5" />
                    {{ form.processing ? 'Preparazione...' : 'Scarica e installa' }}
                </Button>
            </div>
        </div>

        <NotaDiLicenza class="w-full max-w-[560px] px-2" />
    </div>
</template>
