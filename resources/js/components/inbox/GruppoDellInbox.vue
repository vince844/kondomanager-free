<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un gruppo dell'elenco dell'Action inbox nella grafica nuova (la 976 del registro delle decisioni): sopra il titolo con il numero del server, poi una card
 * come una tabella, con la riga delle colonne da `xl` («Compito», «Scadenza», «Prossima azione»; il condominio è sotto il titolo di ogni riga) e le righe dei compiti; in fondo, quando il
 * gruppo ne ha di più, «E altri N» per tutta la larghezza, che apre la sua scheda.
 *
 * Gli scaduti non hanno il titolo a video: lo dice già la linguetta «Scaduti» (resta per il lettore dello schermo).
 */
import { ArrowRight } from 'lucide-vue-next';
import RigaDelCompito from '@/components/inbox/RigaDelCompito.vue';
import { numero, testoEAltri, type Gruppo, type RigaCompito } from '@/lib/inbox/actionInbox';
import type { VoceDelCompito } from '@/lib/inbox/risposteDelCompito';

defineProps<{
    gruppo: Gruppo;
    titolo: string;
    /** Quanti compiti ha il gruppo, dal server: non quelli caricati. */
    totale: number;
    righe: RigaCompito[];
    /** Quanti compiti del gruppo non si vedono: con più di zero, «E altri N». */
    altri: number;
    puoChiudere: boolean;
    /** Un condominio è scelto nel filtro: le righe non lo ripetono. */
    senzaCondominio?: boolean;
}>();
const emit = defineEmits<{
    (e: 'rispondi', voce: VoceDelCompito, riga: RigaCompito): void;
    (e: 'apri'): void;
    /** «Scegli quali mandare» di una riga delle email ferme: la finestra la apre la pagina. */
    (e: 'apri-finestra', riga: RigaCompito): void;
}>();

const maiuscola = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);
</script>

<template>
    <section data-testid="gruppo" :data-gruppo="gruppo" class="space-y-2.5">
        <h2 v-if="gruppo === 'scaduti'" class="sr-only">{{ titolo }} {{ numero(totale) }}</h2>
        <div v-else data-testid="titolo-gruppo" class="flex flex-wrap items-baseline gap-x-2 px-1">
            <h2 class="text-sm font-semibold text-foreground">{{ titolo }}</h2> <span class="text-xs font-medium tabular-nums text-muted-foreground">{{ numero(totale) }}</span>
        </div>

        <div class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
            <div data-testid="intestazione-elenco"
                class="hidden grid-cols-[2.25rem_minmax(0,1fr)_7.5rem_11.5rem_2rem] gap-x-3 whitespace-nowrap border-b border-border/60 bg-muted/40 px-5 py-2 text-xs font-medium text-muted-foreground xl:grid">
                <!-- «Prossima azione» al centro, sopra i pulsanti larghi quanto la colonna e con la scritta al centro. -->
                <span></span><span>Compito</span><span>Scadenza</span><span data-testid="colonna-azione" class="text-center">Prossima azione</span><span></span>
            </div>
            <RigaDelCompito v-for="r in righe" :key="r.id" :riga="r" :puo-chiudere="puoChiudere" :senza-condominio="senzaCondominio" @rispondi="(v) => emit('rispondi', v, r)" @apri-finestra="emit('apri-finestra', r)" />
            <button v-if="altri > 0" type="button" data-testid="e-altri"
                class="flex w-full cursor-pointer items-center justify-center gap-1.5 border-t border-border/60 px-4 py-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                @click="emit('apri')">
                <span>{{ maiuscola(testoEAltri(gruppo, altri)) }}</span>
                <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
            </button>
        </div>
    </section>
</template>
