<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le righe delle registrazioni nuove, cambiate o tolte dopo l'approvazione: nel passo «La delibera» (le prime cinque) e nel cassetto con l'elenco intero.
 *
 * - **Una tabella**, come quella delle voci: data, registrazione (con il protocollo e il giorno del cambiamento in grigio), che cosa è successo, importo, «Apri».
 * - **Al telefono** ogni riga va su due righe: registrazione e importo sopra, il badge e «Apri» sotto; la data passa nella riga grigia.
 * - «Apri» manda la chiave del cassetto: la fattura, il pagamento o la registrazione da cui nasce.
 * - Una registrazione cancellata del tutto (eliminare una fattura, un'emissione o un addebito la toglie per sempre) non ha più causale né importo: la riga lo dice,
 *   e non ha «Apri».
 */
import { ArrowRight } from 'lucide-vue-next';
import { PULSANTE_DELLA_RIGA } from '@/components/gestionale/esercizi/approvazione/pulsanteDellaRiga';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';
import { BADGE_DELLA_REGISTRAZIONE, VERBO_DELLA_REGISTRAZIONE, type CosaDellaRegistrazione, type RegistrazioneDopo } from '@/lib/gestionale/esercizi/approvazione';

defineProps<{ righe: RegistrazioneDopo[] }>();
const emit = defineEmits<{ (e: 'apri', chiave: string, titolo: string): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const COLONNE = 'grid grid-cols-[minmax(0,1fr)_auto] gap-x-2.5 sm:grid-cols-[84px_minmax(0,1fr)_84px_96px_64px]';

const cosa = (c: string): CosaDellaRegistrazione => (c === 'cambiata' || c === 'tolta' ? c : 'nuova');
const titolo = (r: RegistrazioneDopo) => (r.protocollo ? `Registrazione ${r.protocollo}` : 'La registrazione');
</script>

<template>
    <div data-testid="righe-delle-registrazioni">
        <div :class="COLONNE" class="hidden py-1 text-xs font-medium text-muted-foreground sm:grid">
            <span>Data</span><span>Registrazione</span><span>Che cosa</span><span class="text-right">Importo</span><span></span>
        </div>
        <div v-for="r in righe" :key="r.scrittura_id" :class="COLONNE" class="items-start gap-y-1.5 border-t border-border py-1.5 text-xs sm:items-center sm:gap-y-0"
            data-testid="registrazione-dopo" :data-cosa="cosa(r.cosa)">
            <span class="hidden tabular-nums text-foreground sm:col-start-1 sm:row-start-1 sm:block">{{ r.data ? giornoItaliano(r.data) : '—' }}</span>
            <span class="col-start-1 row-start-1 min-w-0 sm:col-start-2">
                <span class="block break-words text-foreground">{{ r.cancellata ? 'Registrazione cancellata' : r.causale || 'Registrazione senza causale' }}</span>
                <span v-if="r.cancellata" class="block break-words text-muted-foreground" data-testid="riga-grigia">Cancellata del tutto: non si apre più.</span>
                <span v-else class="block break-words text-muted-foreground" data-testid="riga-grigia"><span v-if="r.data" class="sm:hidden">{{ giornoItaliano(r.data) }} · </span><template v-if="r.protocollo">{{ r.protocollo }}</template><template v-if="r.protocollo && r.quando"> · </template><template v-if="r.quando">{{ VERBO_DELLA_REGISTRAZIONE[cosa(r.cosa)] }} il {{ giornoItaliano(r.quando) }}</template></span>
            </span>
            <span class="col-start-1 row-start-2 sm:col-start-3 sm:row-start-1"><span :class="[BADGE, cosa(r.cosa) === 'tolta' ? GRIGIO : AMBRA]" data-testid="badge-della-registrazione">{{ BADGE_DELLA_REGISTRAZIONE[cosa(r.cosa)] }}</span></span>
            <span class="col-start-2 row-start-1 text-right whitespace-nowrap tabular-nums text-foreground sm:col-start-4">{{ r.importo !== null && r.importo !== undefined ? euro(r.importo) : '—' }}</span>
            <span class="col-start-2 row-start-2 text-right sm:col-start-5 sm:row-start-1">
                <button v-if="r.cassetto" type="button" :class="PULSANTE_DELLA_RIGA" data-azione="apri-la-registrazione" @click="emit('apri', r.cassetto, titolo(r))">Apri<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
            </span>
        </div>
    </div>
</template>
