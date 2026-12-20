<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un'assemblea nella forma delle pagine di dettaglio dello studio (tappa 15, decisione 1533): in alto il ritorno alle assemblee, «Dai la delega» o
 * «Cambia la delega» quando si può e «Guida»; a sinistra la scheda con il titolo, i badge, le convocazioni, l'ordine del giorno e, dopo la
 * riunione, le delibere con il voto; a destra i riquadri «La tua delega», «Rappresenti anche», «La tua convocazione», «Il verbale» e «Com'eri», solo
 * quelli che il server manda. Con `apri_la_delega` la finestra della delega si apre da sola, una volta.
 */
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import SchedaDelTesto from '@/components/portale/dettaglio/SchedaDelTesto.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ComeCEri from '@/components/portale/assemblee/ComeCEri.vue';
import ConvocazioniDellAssemblea from '@/components/portale/assemblee/ConvocazioniDellAssemblea.vue';
import FinestraDelega from '@/components/portale/assemblee/FinestraDelega.vue';
import GuidaDelleAssemblee from '@/components/portale/assemblee/GuidaDelleAssemblee.vue';
import IlVerbale from '@/components/portale/assemblee/IlVerbale.vue';
import LaTuaConvocazione from '@/components/portale/assemblee/LaTuaConvocazione.vue';
import LaTuaDelega from '@/components/portale/assemblee/LaTuaDelega.vue';
import LeDelibere from '@/components/portale/assemblee/LeDelibere.vue';
import OrdineDelGiorno from '@/components/portale/assemblee/OrdineDelGiorno.vue';
import RappresentiAnche from '@/components/portale/assemblee/RappresentiAnche.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import {
    avvisoDellAssemblea,
    badgeDelTipoDellAssemblea,
    badgeDelloStatoDellAssemblea,
    chiaveDelPulsanteDellaDelega,
    primaDeserta,
    rigaDellAltra,
    rigaDellInArrivo,
    siPuoDelegare,
    titoloDellAssemblea,
} from '@/lib/portale/assemblee';
import { CLASSE_PULSANTE_CHIARO } from '@/lib/portale/elenco';
import type { PaginaAssemblea } from '@/types/portale';

const props = defineProps<PaginaAssemblea>();

const guidaAperta = ref(false);

const puoDelegare = computed(() => siPuoDelegare(props.assemblea));
const delegaAperta = ref(props.apri_la_delega && puoDelegare.value);

watch(
    () => props.apri_la_delega,
    (valore) => {
        if (valore && puoDelegare.value) {
            delegaAperta.value = true;
        }
    },
);

const titolo = computed(() => titoloDellAssemblea(props.assemblea.tipo, props.assemblea.giorno));

const badge = computed(() => [badgeDelloStatoDellAssemblea(props.assemblea.stato), badgeDelTipoDellAssemblea(props.assemblea.tipo)]);

const riga = computed(() =>
    props.assemblea.stato === 'convocata'
        ? rigaDellInArrivo(props.assemblea.punti.length, props.assemblea.convocazione)
        : rigaDellAltra({
              stato: props.assemblea.stato,
              punti: props.assemblea.punti.length,
              tenuta_in: props.assemblea.tenuta_in,
              prima_deserta: primaDeserta(props.assemblea),
          }),
);

const avviso = computed(() => avvisoDellAssemblea(props.assemblea));

const conConvocazione = computed(() => props.assemblea.convocazione !== null || props.assemblea.stato === 'convocata');
</script>

<template>
    <Head :title="titolo" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="palazzo">
        <AvvisoDelPortale />

        <div class="space-y-5">
            <BarraDelDettaglio
                :torna-href="elenco_href"
                :torna-testo="trans('portale.assemblee.titolo')"
                torna-azione="elenco"
                @guida="guidaAperta = true"
            >
                <button v-if="puoDelegare" type="button" data-azione="delega" :class="CLASSE_PULSANTE_CHIARO" @click="delegaAperta = true">
                    <span>{{ trans(chiaveDelPulsanteDellaDelega(assemblea)) }}</span>
                </button>
            </BarraDelDettaglio>

            <section data-riga="corpo" class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5">
                <div data-colonna="sinistra" class="min-w-0 space-y-5">
                    <SchedaDelTesto :titolo="titolo">
                        <template #sottotitolo>
                            <span data-campo="riga" class="tabular-nums">{{ riga }}</span>
                        </template>

                        <template #badge>
                            <BadgeElenco v-for="voce in badge" :key="voce.chiave" :data-badge="voce.chiave" :class="voce.classi">
                                <span v-if="voce.pallino" class="size-1.5 shrink-0 rounded-full" :class="voce.pallino" aria-hidden="true" />
                                <span>{{ voce.testo }}</span>
                            </BadgeElenco>
                        </template>

                        <ConvocazioniDellAssemblea :prima="assemblea.prima" :seconda="assemblea.seconda" :luogo="assemblea.luogo" />

                        <div v-if="assemblea.punti.length > 0" data-riga="ordine-del-giorno" class="mt-4">
                            <p class="mb-1.5 text-xs font-medium text-muted-foreground">{{ trans('portale.assemblee.ordine_del_giorno') }}</p>
                            <OrdineDelGiorno :punti="assemblea.punti" con-frase />
                        </div>

                        <div v-if="assemblea.delibere && assemblea.delibere.length > 0" class="mt-5 border-t border-border/70 pt-4">
                            <LeDelibere :delibere="assemblea.delibere" />
                        </div>

                        <template #sotto>
                            <p data-campo="avviso" class="mt-5 border-t border-border/70 pt-3.5 text-xs leading-relaxed text-muted-foreground">{{ avviso }}</p>
                        </template>
                    </SchedaDelTesto>
                </div>

                <div data-colonna="destra" class="min-w-0 space-y-4">
                    <LaTuaDelega v-if="assemblea.delega" :delega="assemblea.delega" :punti="assemblea.punti.length" @apri="delegaAperta = true" />
                    <RappresentiAnche v-if="assemblea.deleghe_ricevute.length > 0" :deleghe="assemblea.deleghe_ricevute" :punti="assemblea.punti.length" />
                    <LaTuaConvocazione v-if="conConvocazione" :convocazione="assemblea.convocazione" />
                    <IlVerbale v-if="assemblea.verbale" :verbale="assemblea.verbale" />
                    <ComeCEri v-if="assemblea.come_c_eri" :come-c-eri="assemblea.come_c_eri" />
                </div>
            </section>
        </div>

        <GuidaDelleAssemblee :open="guidaAperta" @update:open="guidaAperta = $event" />

        <FinestraDelega v-if="assemblea.delega" :open="delegaAperta" :assemblea="assemblea" :palazzo="palazzo" @update:open="delegaAperta = $event" />
    </PortaleLayout>
</template>
