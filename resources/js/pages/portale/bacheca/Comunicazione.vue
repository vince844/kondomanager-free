<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Building2, Download, FileText, Files, Image as ImageIcon, Info, MessageSquare, Pencil } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CommentiDellaComunicazione from '@/components/portale/bacheca/CommentiDellaComunicazione.vue';
import GuidaDellaBacheca from '@/components/portale/bacheca/GuidaDellaBacheca.vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import LinguetteDellaScheda from '@/components/portale/dettaglio/LinguetteDellaScheda.vue';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import SchedaDelTesto from '@/components/portale/dettaglio/SchedaDelTesto.vue';
import TestoCheSiApre from '@/components/portale/dettaglio/TestoCheSiApre.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { badgeDellaScheda, confermaLettura, pesoDelFile } from '@/lib/portale/bacheca';
import { classiDelBadge, giornoCorto } from '@/lib/portale/casa';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';
import { classiDelTono, giornoInItaliano } from '@/lib/portale/posizione';
import type { PaginaComunicazione } from '@/types/portale';

/*
 * La comunicazione nella forma della pagina dello studio (Vincenzo, 18/12: «le farei come quelle dello studio», decisione 1533): in alto
 * il ritorno alla bacheca, «Modifica» per chi la può cambiare (`modifica_href`, tappa 16, come nella segnalazione) e «Guida»; a sinistra la scheda col titolo, il testo e la conferma della lettura, sotto le linguette «Commenti» e
 * «Allegati»; a destra i destinatari e «Dettagli», col valore accanto all'etichetta come in tutto il portale (decisione 908).
 */
const props = defineProps<PaginaComunicazione>();

const guidaAperta = ref(false);
const confermaInCorso = ref(false);

const badge = computed(() =>
    badgeDellaScheda({
        da_confermare: props.chiedi_presa_visione && props.lettura.puo_confermare,
        priorita: props.comunicazione.priorita,
        nuova: null,
        solo_per_te: props.comunicazione.solo_per_te,
        non_uscita: props.comunicazione.non_uscita,
    }),
);

/**
 * Chi e quando: il mittente della riga della bacheca e della Casa (decisione 1490, tappa 16), «Inviata da Giulia Ferrari il 15/12/2026 alle 18:05»
 * o «Inviata da Studio Bianchi Amministrazioni …»; senza il nome dello studio (`null`) «Inviata dallo studio …», come la bacheca.
 */
const quando = computed(() => {
    const nome = props.comunicazione.mittente?.trim() || null;
    const valori = { giorno: giornoInItaliano(props.comunicazione.giorno), ora: props.comunicazione.ora };

    return nome ? trans('portale.bacheca.scheda.inviata_da', { nome, ...valori }) : trans('portale.bacheca.scheda.dallo_studio', valori);
});

const titoloCommenti = computed(() =>
    props.discussione?.tipo === 'con_lo_studio' ? trans('portale.bacheca.con_lo_studio.titolo') : trans('portale.bacheca.commenti_card.titolo'),
);

const linguette = computed(() => {
    const elenco = [];
    if (props.discussione) {
        elenco.push({ chiave: 'commenti', testo: titoloCommenti.value, icona: MessageSquare, numero: props.discussione.commenti.length });
    }
    if (props.allegati.length > 0) {
        elenco.push({ chiave: 'allegati', testo: trans('portale.bacheca.allegati_titolo'), icona: Files, numero: props.allegati.length });
    }

    return elenco;
});

const linguettaScelta = ref<string | null>(null);
const linguettaAttiva = computed(() => linguettaScelta.value ?? linguette.value[0]?.chiave ?? '');

const testoAChi = computed(() => {
    if (props.destinatari.tipo === 'solo_a_te') {
        return trans('portale.bacheca.destinatari.solo_a_te');
    }

    const palazzi = props.destinatari.palazzi;
    if (palazzi.length > 1) {
        const tradotta = trans('portale.delega.congiunzione');
        const congiunzione = tradotta === 'portale.delega.congiunzione' ? 'e' : tradotta;
        const elenco = `${palazzi.slice(0, -1).join(', ')} ${congiunzione} ${palazzi[palazzi.length - 1]}`;

        return trans('portale.bacheca.destinatari.piu_palazzi', { palazzi: elenco });
    }

    return trans('portale.bacheca.destinatari.tutto_il_palazzo', {
        palazzo: palazzi[0] ?? props.comunicazione.palazzo,
    });
});

const testoPerEmail = computed<string | null>(() =>
    props.destinatari.email_il ? trans('portale.bacheca.destinatari.mandata_il', { giorno: giornoCorto(props.destinatari.email_il) }) : null,
);

/** «Aperti», «Chiusi», «Li legge prima lo studio», «Solo con lo studio». */
const statoDeiCommenti = computed<string | null>(() => {
    const discussione = props.discussione;
    if (!discussione) {
        return null;
    }
    if (discussione.tipo === 'con_lo_studio') {
        return trans('portale.bacheca.dettagli.commenti_con_lo_studio');
    }
    if (!discussione.aperta) {
        return trans('portale.bacheca.dettagli.commenti_chiusi');
    }

    return discussione.moderata ? trans('portale.bacheca.dettagli.commenti_moderati') : trans('portale.bacheca.dettagli.commenti_aperti');
});

function onConfermaLettura(): void {
    if (!props.presa_visione_url || confermaInCorso.value) {
        return;
    }

    confermaInCorso.value = true;
    confermaLettura(props.presa_visione_url, {
        onFinish: () => {
            confermaInCorso.value = false;
        },
    });
}
</script>

<template>
    <Head :title="comunicazione.titolo" />

    <PortaleLayout :conteggi="conteggi_menu" :nome-palazzo="comunicazione.palazzo">

        <AvvisoDelPortale />

        <div class="space-y-5">
            <BarraDelDettaglio
                :torna-href="bacheca_href"
                :torna-testo="trans('portale.bacheca.azioni.torna')"
                torna-azione="bacheca"
                @guida="guidaAperta = true"
            >
                <Link v-if="modifica_href" :href="modifica_href" prefetch data-azione="modifica" :class="CLASSE_PULSANTE_CHIARO">
                    <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.bacheca.azioni.modifica') }}</span>
                </Link>
            </BarraDelDettaglio>

            <section data-riga="corpo" class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5">
                <div data-colonna="sinistra" class="min-w-0 space-y-5">
                    <SchedaDelTesto :titolo="comunicazione.titolo">
                        <template #sottotitolo>
                            <span data-campo="quando" class="tabular-nums">{{ quando }}</span>
                            <span aria-hidden="true">·</span>
                            <BadgeElenco tono="bianco" data-campo="palazzo">{{ comunicazione.palazzo }}</BadgeElenco>
                        </template>

                        <template v-if="badge.length > 0" #badge>
                            <BadgeElenco v-for="voce in badge" :key="voce.chiave" :data-badge="voce.chiave" :class="voce.classi">
                                <span v-if="voce.pallino" class="size-1.5 shrink-0 rounded-full" :class="voce.pallino" aria-hidden="true" />
                                <span>{{ voce.testo }}</span>
                            </BadgeElenco>
                        </template>

                        <TestoCheSiApre :testo="comunicazione.testo" />

                        <template v-if="chiedi_presa_visione" #sotto>
                            <div data-riquadro="conferma" class="mt-5 border-t border-border/70 pt-5">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h2 class="text-sm font-semibold text-foreground">{{ trans('portale.bacheca.conferma.titolo') }}</h2>
                                        <p class="mt-0.5 text-[13px] text-muted-foreground">
                                            {{ lettura.presa_visione ? trans('portale.bacheca.conferma.grazie') : trans('portale.bacheca.conferma.descrizione') }}
                                        </p>
                                    </div>
                                    <BadgeElenco v-if="lettura.presa_visione" data-stato-conferma :class="classiDelBadge('positivo')">{{
                                        trans('portale.bacheca.badge.confermata')
                                    }}</BadgeElenco>
                                </div>

                                <p v-if="lettura.presa_visione" data-campo="confermata" class="mt-3 flex flex-wrap gap-x-3.5 text-[13px]">
                                    <span class="text-muted-foreground">{{ trans('portale.bacheca.badge.confermata') }}</span>
                                    <span class="font-medium text-foreground tabular-nums">
                                        {{ trans('portale.bacheca.conferma.confermata_il', { giorno: lettura.presa_visione.il, ora: lettura.presa_visione.alle }) }}
                                    </span>
                                </p>

                                <div
                                    v-if="!lettura.presa_visione"
                                    class="mt-3 flex flex-col gap-3 rounded-lg border border-border bg-muted/30 px-3.5 py-3 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <p class="flex items-start gap-2 text-[13px] text-foreground">
                                        <Info class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                        <span>{{ trans('portale.bacheca.conferma.avviso') }}</span>
                                    </p>
                                    <button
                                        v-if="lettura.puo_confermare && presa_visione_url"
                                        type="button"
                                        data-azione="ho-letto"
                                        :disabled="confermaInCorso"
                                        :class="[CLASSE_PULSANTE_NERO, 'disabled:cursor-not-allowed disabled:opacity-60']"
                                        @click="onConfermaLettura"
                                    >
                                        {{ trans('portale.bacheca.conferma.ho_letto') }}
                                    </button>
                                </div>
                            </div>
                        </template>
                    </SchedaDelTesto>

                    <section
                        v-if="linguette.length > 0"
                        data-riga="commenti-allegati"
                        class="min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <LinguetteDellaScheda :linguette="linguette" :attiva="linguettaAttiva" @update:attiva="linguettaScelta = $event" />

                        <div v-if="discussione" v-show="linguettaAttiva === 'commenti'" data-pannello="commenti">
                            <CommentiDellaComunicazione :discussione="discussione" :oggi="oggi" />
                        </div>

                        <ul
                            v-if="allegati.length > 0"
                            v-show="linguettaAttiva === 'allegati'"
                            data-pannello="allegati"
                            class="divide-y divide-border/60"
                        >
                            <li v-for="allegato in allegati" :key="allegato.id" :data-allegato="allegato.id" class="flex items-center gap-3 px-4 py-3 md:px-5">
                                <span
                                    aria-hidden="true"
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"
                                >
                                    <FileText v-if="allegato.tipo === 'pdf'" class="size-4" />
                                    <ImageIcon v-else class="size-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p data-campo="nome" class="truncate text-[13px] font-semibold text-foreground">{{ allegato.nome }}</p>
                                    <p data-campo="peso" class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                        <template v-if="allegato.tipo === 'pdf'">PDF · </template>{{ pesoDelFile(allegato.peso) }}
                                    </p>
                                </div>
                                <a :href="allegato.scarica_url" data-azione="scarica" :class="CLASSE_AZIONE_DEL_PIEDE">
                                    <Download class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ trans('portale.bacheca.azioni.scarica') }}</span>
                                </a>
                            </li>
                        </ul>
                    </section>
                </div>

                <div data-colonna="destra" class="min-w-0 space-y-4">
                    <RiquadroLaterale :titolo="trans('portale.bacheca.destinatari.titolo')" riquadro="destinatari">
                        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
                            <span class="text-muted-foreground">{{ trans('portale.bacheca.destinatari.a_chi') }}</span>
                            <div
                                v-if="destinatari.tipo === 'palazzi' && destinatari.palazzi.length > 1"
                                data-campo="a-chi"
                                class="flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="nomeCondominio in destinatari.palazzi"
                                    :key="nomeCondominio"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-border bg-muted/40 px-2 py-0.5 text-xs font-medium text-foreground"
                                >
                                    <Building2 class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ nomeCondominio }}</span>
                                </span>
                            </div>
                            <span v-else data-campo="a-chi" class="font-medium text-foreground">{{ testoAChi }}</span>

                            <template v-if="testoPerEmail">
                                <span class="text-muted-foreground">{{ trans('portale.bacheca.destinatari.per_email') }}</span>
                                <span data-campo="per-email" class="font-medium text-foreground tabular-nums">{{ testoPerEmail }}</span>
                            </template>
                        </div>
                        <p v-if="comunicazione.non_uscita" data-campo="non-uscita" :class="['text-xs', classiDelTono('attenzione')]">
                            {{ trans(`portale.bacheca.destinatari.${comunicazione.non_uscita}`) }}
                        </p>
                        <p v-else-if="registra_aperture" data-campo="aperture" class="text-xs text-muted-foreground">
                            {{ trans('portale.bacheca.destinatari.aperture') }}
                        </p>
                    </RiquadroLaterale>

                    <RiquadroLaterale :titolo="trans('portale.bacheca.dettagli.titolo')" riquadro="dettagli">
                        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
                            <span class="text-muted-foreground">{{ trans(comunicazione.non_uscita ? 'portale.bacheca.dettagli.inviata' : 'portale.bacheca.dettagli.pubblicata') }}</span>
                            <span data-campo="pubblicata" class="font-medium text-foreground tabular-nums">
                                {{ trans('portale.bacheca.conferma.confermata_il', { giorno: giornoInItaliano(comunicazione.giorno), ora: comunicazione.ora }) }}
                            </span>

                            <template v-if="statoDeiCommenti">
                                <span class="text-muted-foreground">{{ titoloCommenti }}</span>
                                <span data-campo="commenti" class="font-medium text-foreground">{{ statoDeiCommenti }}</span>
                            </template>

                            <template v-if="allegati.length > 0">
                                <span class="text-muted-foreground">{{ trans('portale.bacheca.allegati_titolo') }}</span>
                                <span data-campo="allegati" class="font-medium text-foreground tabular-nums">{{ allegati.length }}</span>
                            </template>
                        </div>
                    </RiquadroLaterale>
                </div>
            </section>
        </div>

        <GuidaDellaBacheca :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
