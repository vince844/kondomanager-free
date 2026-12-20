<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un documento nelle pagine dei documenti del portale, nella forma degli elenchi della bacheca e delle segnalazioni (decisione 1533):
 * la scheda comune (`SchedaDellElenco`) col quadratino del giorno di caricamento, il nome (che scarica il file) e la descrizione; a
 * destra «Nuovo» e il tipo («PDF»). Nel piede «Caricato il 31/08/2026», con `mostraCartella` anche la cartella (la ricerca in tutte
 * le cartelle); a destra il peso, «Modifica» per chi lo può cambiare (`modifica_href`, tappa 16) e «Scarica». Al telefono il piede resta aperto:
 * «Scarica» si vede subito. Un tuo documento non ancora uscito ha per primo il badge dello stato, «Da approvare» o «Bozza», grigio con il pallino come
 * il segno della Coda 389 (19/12/2026); non è mai «Nuovo».
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Download, Pencil } from 'lucide-vue-next';
import { computed } from 'vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import { CLASSE_AZIONE_PIEDE } from '@/lib/cardElenco';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { etichettaStatoDocumento, etichettaTipoDocumento } from '@/lib/portale/documenti';
import { badge, quadratinoDelGiorno } from '@/lib/portale/elenco';
import type { BadgeDellaScheda } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { DocumentoDelPortale } from '@/types/portale';

const props = withDefaults(
    defineProps<{
        documento: DocumentoDelPortale;
        mostraCartella?: boolean;
    }>(),
    { mostraCartella: false },
);

const giorno = computed(() => quadratinoDelGiorno(props.documento.caricato_il));

const statoDelDocumento = computed(() => etichettaStatoDocumento(props.documento.stato));

const badgeDelDocumento = computed<BadgeDellaScheda[]>(() => [
    ...(statoDelDocumento.value ? [badge('stato', statoDelDocumento.value, 'grigio', true)] : []),
    ...(props.documento.nuovo ? [badge('nuovo', trans('portale.documenti.nuovo_badge'), 'azzurro')] : []),
    badge('tipo', etichettaTipoDocumento(props.documento.tipo), 'etichetta'),
]);
</script>

<template>
    <SchedaDellElenco
        :data-documento="documento.id"
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="documento.nome"
        :href="documento.scarica_url"
        scarica
        :testo="documento.descrizione"
        :badge="badgeDelDocumento"
    >
        <template #piede>
            <span data-campo="caricato">{{ trans('portale.documenti.caricato_il', { giorno: giornoInItaliano(documento.caricato_il) }) }}</span>
            <template v-if="mostraCartella">
                <span aria-hidden="true">·</span>
                <span data-campo="cartella">{{ documento.cartella_nome }}</span>
            </template>
        </template>
        <template #piede-destra>
            <span v-if="documento.peso" data-campo="peso">{{ pesoDelFile(documento.peso) }}</span>
            <Link v-if="documento.modifica_href" :href="documento.modifica_href" data-azione="modifica" :class="CLASSE_AZIONE_PIEDE">
                <Pencil class="size-3 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.documenti.azioni.modifica') }}</span>
            </Link>
            <a :href="documento.scarica_url" data-azione="scarica" :class="CLASSE_AZIONE_PIEDE">
                <Download class="size-3 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.documenti.azioni.scarica') }}</span>
            </a>
        </template>
    </SchedaDellElenco>
</template>
