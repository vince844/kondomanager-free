<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga dell'esito dell'invio sopra i numeri (Coda 945, decisioni 992 e 994), al posto del riquadro del messaggio.
 *
 * - Sono partiti tutti: «2 inviti partiti · Li trovi in cima all'elenco.», e basta.
 * - Qualcuno è rimasto fuori: l'esito sta nel cassetto (`CassettoEsitoInvio`), che si apre da solo; chiuso il cassetto, la
 *   riga dice «Il dettaglio è nel cassetto.» e «Vedi com'è andata» lo riapre.
 *
 * La × la toglie. Le parole sono in `lib/inviti/esitoInvio.ts`.
 */
import { computed } from 'vue';
import { ChevronRight, Send, X } from 'lucide-vue-next';
import { descrizioneDellaRiga, titoloDellEsito, type EsitoInvio } from '@/lib/inviti/esitoInvio';

const props = defineProps<{ esito: EsitoInvio }>();
const emit = defineEmits<{ (e: 'chiudi'): void; (e: 'apri'): void }>();

const conCassetto = computed(() => props.esito.fuori.length > 0);
</script>

<template>
    <div
        data-riga-esito-invio
        role="status"
        class="flex items-center gap-2.5 rounded-xl border border-border bg-card px-4 py-2.5 shadow-2xs md:px-5"
    >
        <Send class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
        <p class="min-w-0 flex-1 text-[13px] text-muted-foreground">
            <span data-esito-titolo class="font-semibold text-foreground">{{ titoloDellEsito(esito) }}</span>
            <span aria-hidden="true"> · </span>
            <span>{{ descrizioneDellaRiga(esito) }}</span>
        </p>
        <button
            v-if="conCassetto"
            type="button"
            data-azione="apri-esito"
            class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
            @click="emit('apri')"
        >
            <span>Vedi com'è andata</span>
            <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
        </button>
        <button
            type="button"
            data-azione="chiudi-esito"
            aria-label="Chiudi"
            class="inline-flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
            @click="emit('chiudi')"
        >
            <X class="size-3.5" aria-hidden="true" />
        </button>
    </div>
</template>
