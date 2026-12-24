<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Images, MessageSquare, Pencil } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import LinguetteDellaScheda from '@/components/portale/dettaglio/LinguetteDellaScheda.vue';
import SchedaDelTesto from '@/components/portale/dettaglio/SchedaDelTesto.vue';
import TestoCheSiApre from '@/components/portale/dettaglio/TestoCheSiApre.vue';
import AChePuntoE from '@/components/portale/segnalazioni/AChePuntoE.vue';
import ComEAndata from '@/components/portale/segnalazioni/ComEAndata.vue';
import CommentiDellaSegnalazione from '@/components/portale/segnalazioni/CommentiDellaSegnalazione.vue';
import FileDellaSegnalazione from '@/components/portale/segnalazioni/FileDellaSegnalazione.vue';
import GuidaDellaSegnalazione from '@/components/portale/segnalazioni/GuidaDellaSegnalazione.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { CLASSE_PULSANTE_CHIARO } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import { badgeDellaPriorita, badgeDelloStato, badgeNonUscita, doveBreve } from '@/lib/portale/segnalazioni';
import type { PaginaSegnalazione } from '@/types/portale';

/*
 * La segnalazione nella forma della pagina dello studio (Vincenzo, 18/12: «le farei come quelle dello studio», decisione 1533): in alto il
 * ritorno all'elenco, «Modifica» e «Guida»; a sinistra la scheda col titolo, chi e quando, lo stato e la descrizione, sotto le linguette
 * «Commenti» e quella dei file (come gli allegati dello studio); a destra lo stato e le tappe.
 */
const props = defineProps<PaginaSegnalazione>();

const guidaAperta = ref(false);

const chiEQuando = computed(() => {
    const giorno = giornoInItaliano(props.segnalazione.giorno);
    if (props.segnalazione.tua) {
        return trans('portale.com_e_andata.segnalata_da_te', { giorno });
    }

    return props.segnalazione.autore
        ? trans('portale.segnalazioni.scheda.segnalata_da', { nome: props.segnalazione.autore, giorno })
        : trans('portale.com_e_andata.segnalata_il', { giorno });
});

const luogo = computed(() => doveBreve(props.segnalazione.dove, props.segnalazione.dove_altro));

const chiLaVede = computed(() => trans(`portale.segnalazioni.scheda.chi_la_vede.${props.segnalazione.chi_la_vede}`));

/** Accanto al titolo lo stato e, della priorità, solo «Urgente» (decisione 706). */
const badge = computed(() => {
    const elenco = [...badgeNonUscita(props.segnalazione.non_uscita), badgeDelloStato(props.segnalazione.stato)];
    if (props.segnalazione.priorita === 'urgente') {
        elenco.push(badgeDellaPriorita('urgente'));
    }

    return elenco;
});

const conFile = computed(() => props.segnalazione.foto.length > 0 || props.segnalazione.aggiungi_foto !== null);

const linguette = computed(() => {
    const elenco = [];
    if (props.segnalazione.commenti !== null) {
        elenco.push({ chiave: 'commenti', testo: trans('portale.segnalazioni.scheda.commenti'), icona: MessageSquare, numero: props.segnalazione.commenti.elenco.length });
    }
    if (conFile.value) {
        elenco.push({ chiave: 'file', testo: trans('portale.segnalazioni.scheda.file'), icona: Images, numero: props.segnalazione.foto.length });
    }

    return elenco;
});

const linguettaScelta = ref<string | null>(null);
const linguettaAttiva = computed(() => linguettaScelta.value ?? linguette.value[0]?.chiave ?? '');
</script>

<template>
    <Head :title="segnalazione.titolo" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="palazzo">

        <AvvisoDelPortale />

        <div class="space-y-5">
            <BarraDelDettaglio
                :torna-href="elenco_href"
                :torna-testo="trans('portale.segnalazioni.titolo')"
                torna-azione="elenco"
                @guida="guidaAperta = true"
            >
                <Link v-if="segnalazione.modifica_href" :href="segnalazione.modifica_href" prefetch data-azione="modifica" :class="CLASSE_PULSANTE_CHIARO">
                    <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.segnalazioni.scheda.modifica') }}</span>
                </Link>
            </BarraDelDettaglio>

            <section data-riga="corpo" class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5">
                <div data-colonna="sinistra" class="min-w-0 space-y-5">
                    <SchedaDelTesto :titolo="segnalazione.titolo">
                        <template #sottotitolo>
                            <span data-campo="chi-e-quando" class="tabular-nums">{{ chiEQuando }}</span>
                            <template v-if="luogo">
                                <span aria-hidden="true">·</span>
                                <span data-campo="luogo">{{ luogo }}</span>
                            </template>
                            <span aria-hidden="true">·</span>
                            <span data-campo="chi-la-vede">{{ chiLaVede }}</span>
                        </template>

                        <template #badge>
                            <BadgeElenco v-for="voce in badge" :key="voce.chiave" :data-badge="voce.chiave" :class="voce.classi">
                                <span v-if="voce.pallino" class="size-1.5 shrink-0 rounded-full" :class="voce.pallino" aria-hidden="true" />
                                <span>{{ voce.testo }}</span>
                            </BadgeElenco>
                        </template>

                        <TestoCheSiApre data-campo="descrizione" :testo="segnalazione.descrizione" />
                    </SchedaDelTesto>

                    <section
                        v-if="linguette.length > 0"
                        data-riga="commenti-file"
                        class="min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <LinguetteDellaScheda :linguette="linguette" :attiva="linguettaAttiva" @update:attiva="linguettaScelta = $event" />

                        <div v-if="segnalazione.commenti !== null" v-show="linguettaAttiva === 'commenti'">
                            <CommentiDellaSegnalazione :commenti="segnalazione.commenti" :oggi="oggi" />
                        </div>

                        <div v-if="conFile" v-show="linguettaAttiva === 'file'">
                            <FileDellaSegnalazione :foto="segnalazione.foto" :aggiungi-foto="segnalazione.aggiungi_foto" :oggi="oggi" />
                        </div>
                    </section>
                </div>

                <div data-colonna="destra" class="min-w-0 space-y-4">
                    <AChePuntoE
                        :stato="segnalazione.stato"
                        :priorita="segnalazione.priorita"
                        :seguita-da="segnalazione.seguita_da"
                        :prossimo="segnalazione.prossimo"
                        :oggi="oggi"
                    />
                    <ComEAndata :tappe="segnalazione.tappe" :tua="segnalazione.tua" />
                </div>
            </section>
        </div>

        <GuidaDellaSegnalazione :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
