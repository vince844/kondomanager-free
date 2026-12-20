<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, LoaderCircle, Sparkles, Trash2, X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

const props = defineProps<{
    condominioDemo?: { id: number; nome: string } | null;
}>();

/**
 * Legge sempre la prop aggiornata dalla pagina Inertia (oltre alla prop diretta) così dopo creazione
 * o rimozione il pulsante aggiorna subito colore, verbo e stato della finestra senza ricaricare a mano.
 */
const page = usePage<{ condominioDemo?: { id: number; nome: string } | null }>();
const demo = computed(() => props.condominioDemo ?? page.props.condominioDemo ?? null);

const modaleAperto = ref(false);
const inCorso = ref(false);
const confermaRimozione = ref(false);

watch(modaleAperto, (aperto) => {
    if (!aperto) {
        confermaRimozione.value = false;
    }
});

const creaDemo = () => {
    inCorso.value = true;
    router.post(route('condomini.dimostrativo.crea'), {}, {
        onFinish: () => {
            inCorso.value = false;
            modaleAperto.value = false;
        },
    });
};

/**
 * La conferma in due passi evita cancellazioni accidentali della contabilità dimostrativa.
 */
const rimuoviDemo = () => {
    if (!confermaRimozione.value) {
        confermaRimozione.value = true;
        return;
    }
    if (!demo.value) return;

    inCorso.value = true;
    router.delete(route('condomini.dimostrativo.elimina', { condominio: demo.value.id }), {
        onFinish: () => {
            inCorso.value = false;
            confermaRimozione.value = false;
            modaleAperto.value = false;
        },
    });
};
</script>

<template>
    <button
        type="button"
        data-azione="condominio-demo"
        class="inline-flex h-[30px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 sm:flex-none"
        @click="modaleAperto = true"
    >
        <Trash2 v-if="demo" class="size-3.5 shrink-0" aria-hidden="true" />
        <Sparkles v-else class="size-3.5 shrink-0" aria-hidden="true" />
        <span>{{ demo ? 'Rimuovi il condominio di esempio' : 'Crea un condominio di esempio' }}</span>
    </button>

    <Dialog v-model:open="modaleAperto">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader class="text-left">
                <DialogTitle>{{ demo ? 'Rimuovere il condominio di esempio?' : 'Un condominio già pronto' }}</DialogTitle>
                <DialogDescription>
                    {{
                        demo
                            ? 'Sparirà con tutti i dati che contiene. Puoi ricrearlo quando vuoi: sarà identico.'
                            : 'Serve a vedere cosa fa KondoManager senza dover inserire tutto a mano.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3 text-[13px] leading-relaxed text-slate-700 dark:text-slate-300">
                <p>{{ demo ? 'Contiene:' : 'Il programma ne costruisce uno completo, con dati realistici:' }}</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li>quattro unità con proprietari, un inquilino e due comproprietari;</li>
                    <li>le tabelle millesimali, compreso il <strong>lastrico diviso secondo l'art. 1126 c.c.</strong> — un terzo a chi ne ha l'uso esclusivo, due terzi agli altri;</li>
                    <li>il preventivo e il piano rate;</li>
                    <li>due incassi, di cui uno parziale: così si vede anche una morosità;</li>
                    <li>una fattura con ritenuta d'acconto e una nota di credito compensata;</li>
                    <li>un giroconto che alimenta il fondo lavori.</li>
                </ul>
                <p v-if="!demo" class="text-slate-500 dark:text-slate-400">
                    Non tocca gli altri condomini. Puoi modificarlo o rimuoverlo quando vuoi, e finché
                    esiste il programma non ne crea un secondo.
                </p>
                <p v-else class="text-slate-500 dark:text-slate-400">
                    Nessun altro condominio viene toccato.
                </p>

                <p
                    v-if="confermaRimozione"
                    class="rounded-md bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:bg-rose-900/20 dark:text-rose-300"
                >
                    Verranno cancellati anche i suoi movimenti contabili. Su un condominio vero non sarebbe
                    possibile: qui si può perché quei dati li ha scritti il programma.
                </p>
            </div>

            <div :class="FILA_PULSANTI">
                <template v-if="demo">
                    <button type="button" data-azione="demo-rimuovi" :class="PULSANTE_ROSSO" :disabled="inCorso" @click="rimuoviDemo">
                        <LoaderCircle v-if="inCorso" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
                        <Trash2 v-else :class="ICONA" aria-hidden="true" />
                        <span>{{ confermaRimozione ? 'Confermi? Sparisce tutto' : 'Rimuovilo' }}</span>
                    </button>
                    <Link :href="route('admin.gestionale.index', { condominio: demo.id })" :class="PULSANTE_CHIARO">
                        <span>Aprilo invece</span>
                        <ArrowRight :class="ICONA" aria-hidden="true" />
                    </Link>
                </template>
                <template v-else>
                    <button type="button" data-azione="demo-crea" :class="PULSANTE_SCURO" :disabled="inCorso" @click="creaDemo">
                        <LoaderCircle v-if="inCorso" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
                        <Sparkles v-else :class="ICONA" aria-hidden="true" />
                        <span>{{ inCorso ? 'Lo sto costruendo…' : 'Crea il condominio di esempio' }}</span>
                    </button>
                    <button type="button" data-azione="demo-annulla" :class="PULSANTE_CHIARO" :disabled="inCorso" @click="modaleAperto = false">
                        <X :class="ICONA" aria-hidden="true" />
                        <span>Annulla</span>
                    </button>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
