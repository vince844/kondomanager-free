<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Lock } from 'lucide-vue-next';
import CommentoDelPortale from '@/components/portale/dettaglio/CommentoDelPortale.vue';
import ScriviUnCommento from '@/components/portale/dettaglio/ScriviUnCommento.vue';
import FinestraConfermaEliminazione from '@/components/portale/segnalazioni/FinestraConfermaEliminazione.vue';
import {
    eliminaIlCommento,
    giornoCorto,
    mandaIlCommento,
    modificaIlCommento,
    siglaDi,
} from '@/lib/portale/segnalazioni';
import type { CommentiDellaSegnalazione, CommentoDellaSegnalazione } from '@/types/portale';

defineOptions({
    name: 'CommentiDellaSegnalazione',
});

const props = defineProps<{
    commenti: CommentiDellaSegnalazione;
    oggi: string;
}>();

const testoCommento = ref('');
// Il campo per scrivere è chiuso finché non lo si apre, e si richiude quando il commento è partito.
const scrivendo = ref(false);
const etichettaModifica = computed(() => trans('portale.segnalazioni.scheda.modifica_commento'));
const invioInCorso = ref(false);
const erroreCorpo = ref<string | null>(null);
const commentoDaEliminare = ref<CommentoDellaSegnalazione | null>(null);
const eliminazioneInCorso = ref(false);
const commentoInModifica = ref<number | null>(null);
const testoModificato = ref('');
const salvataggioInCorso = ref(false);
const erroreModifica = ref<string | null>(null);


const mostraModulo = computed(
    () => Boolean(props.commenti.manda_url || props.commenti.chiusi),
);

const puoMandare = computed(
    () => !invioInCorso.value && testoCommento.value.trim() !== '',
);

function siglaDelCommento(voce: CommentoDellaSegnalazione): string {
    return voce.dallo_studio
        ? trans('portale.segnalazioni.scheda.sigla_studio')
        : siglaDi(voce.autore);
}

function autoreDelCommento(voce: CommentoDellaSegnalazione): string {
    if (voce.tuo) {
        return trans('portale.segnalazioni.scheda.tu');
    }

    return voce.dallo_studio
        ? trans('portale.segnalazioni.scheda.lo_studio')
        : (voce.autore ?? '');
}

function quandoDelCommento(voce: CommentoDellaSegnalazione): string {
    const giorno = giornoCorto(voce.giorno, props.oggi);

    return voce.scala ? `${voce.scala} · ${giorno}` : giorno;
}

function puoSalvareModifica(voce: CommentoDellaSegnalazione): boolean {
    const pulito = testoModificato.value.trim();

    return !salvataggioInCorso.value && pulito !== '' && pulito !== voce.testo.trim();
}

function apriModifica(voce: CommentoDellaSegnalazione): void {
    commentoDaEliminare.value = null;
    commentoInModifica.value = voce.id;
    testoModificato.value = voce.testo;
    erroreModifica.value = null;
}

function annullaModifica(): void {
    commentoInModifica.value = null;
    testoModificato.value = '';
    erroreModifica.value = null;
}

function salvaModifica(voce: CommentoDellaSegnalazione): void {
    if (!voce.modifica_url || !puoSalvareModifica(voce)) {
        return;
    }

    const testo = testoModificato.value.trim();
    salvataggioInCorso.value = true;
    erroreModifica.value = null;

    modificaIlCommento(voce.modifica_url, testo, {
        onSuccess: () => {
            commentoInModifica.value = null;
            testoModificato.value = '';
            erroreModifica.value = null;
        },
        onError: (errori) => {
            erroreModifica.value = (errori as Record<string, string>).corpo ?? null;
        },
        onFinish: () => {
            salvataggioInCorso.value = false;
        },
    });
}

function apriElimina(voce: CommentoDellaSegnalazione): void {
    if (commentoInModifica.value === voce.id) {
        annullaModifica();
    }
    commentoDaEliminare.value = voce;
}

function confermaElimina(): void {
    const voce = commentoDaEliminare.value;
    if (!voce?.elimina_url || eliminazioneInCorso.value) {
        return;
    }

    eliminazioneInCorso.value = true;
    eliminaIlCommento(voce.elimina_url, {
        onFinish: () => {
            eliminazioneInCorso.value = false;
            commentoDaEliminare.value = null;
        },
    });
}

function inviaCommento(): void {
    if (!props.commenti.manda_url || !puoMandare.value) {
        return;
    }

    const testo = testoCommento.value.trim();
    invioInCorso.value = true;
    erroreCorpo.value = null;

    mandaIlCommento(props.commenti.manda_url, testo, {
        onSuccess: () => {
            testoCommento.value = '';
            erroreCorpo.value = null;
            scrivendo.value = false;
        },
        onError: (errori) => {
            erroreCorpo.value = (errori as Record<string, string>).corpo ?? null;
        },
        onFinish: () => {
            invioInCorso.value = false;
        },
    });
}
</script>

<template>
    <!-- Dentro la linguetta «Commenti» della pagina (decisione 1533): senza cornice, il titolo e il numero li dice la linguetta. -->
    <div data-riquadro="commenti" class="min-w-0">
        <h3 class="sr-only">{{ trans('portale.segnalazioni.scheda.commenti') }}</h3>

        <!-- I commenti come nel pannello dello studio (Vincenzo, 19/12): la sigla, la nuvoletta con la punta, le icone al passaggio. -->
        <ul v-if="commenti.elenco.length > 0" data-elenco="commenti" class="space-y-5 px-[18px] pt-4 pb-1">
            <CommentoDelPortale
                v-for="voce in commenti.elenco"
                :id="voce.id"
                :key="voce.id"
                :sigla="siglaDelCommento(voce)"
                :autore="autoreDelCommento(voce)"
                :quando="quandoDelCommento(voce)"
                :testo="voce.testo"
                :in-attesa="voce.in_attesa"
                :etichetta-attesa="trans('portale.segnalazioni.scheda.in_attesa')"
                :etichetta-modifica="voce.modifica_url ? etichettaModifica : null"
                :etichetta-elimina="voce.elimina_url ? trans('portale.segnalazioni.scheda.elimina') : null"
                :in-modifica="commentoInModifica === voce.id"
                @modifica="apriModifica(voce)"
                @elimina="apriElimina(voce)"
            >
                    <template #modifica>
                        <textarea
                            v-model="testoModificato"
                            rows="3"
                            data-campo="testo-modificato"
                            :aria-label="etichettaModifica"
                            class="block min-h-[72px] w-full resize-y rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground focus:border-foreground focus:outline-none"
                            @input="erroreModifica = null"
                        />
                        <p v-if="erroreModifica" data-errore="modifica" class="mt-1.5 text-xs text-destructive">
                            {{ erroreModifica }}
                        </p>
                        <div class="mt-2 flex justify-end gap-2">
                            <button
                                type="button"
                                data-azione="annulla-modifica"
                                :disabled="salvataggioInCorso"
                                class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                @click="annullaModifica"
                            >
                                {{ trans('portale.segnalazioni.scheda.annulla') }}
                            </button>
                            <button
                                type="button"
                                data-azione="salva-commento"
                                :disabled="!puoSalvareModifica(voce)"
                                class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-2.5 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                                @click="salvaModifica(voce)"
                            >
                                {{ trans('portale.segnalazioni.scheda.salva') }}
                            </button>
                        </div>
                    </template>
            </CommentoDelPortale>
        </ul>

        <form v-if="mostraModulo" data-modulo="commento" class="px-[18px] pt-4 pb-[18px]" @submit.prevent="inviaCommento">
            <p v-if="commenti.chiusi" data-campo="chiusi" class="flex items-center gap-2 rounded-lg border border-dashed border-border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                <Lock class="size-4 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.segnalazioni.scheda.chiusi') }}</span>
            </p>

            <ScriviUnCommento
                v-else-if="commenti.manda_url"
                v-model="testoCommento"
                v-model:aperto="scrivendo"
                :segnaposto="trans('portale.segnalazioni.scheda.scrivi')"
                :testo-manda="trans('portale.segnalazioni.scheda.manda')"
                :puo-mandare="puoMandare"
                :errore="erroreCorpo"
                @scrive="erroreCorpo = null"
            >
                <template v-if="commenti.moderati" #nota>
                    <span data-campo="moderati">{{ trans('portale.segnalazioni.scheda.moderati') }}</span>
                </template>
            </ScriviUnCommento>
        </form>

        <FinestraConfermaEliminazione
            :open="commentoDaEliminare !== null"
            finestra="conferma-elimina-commento"
            tipo="commento"
            :titolo="trans('portale.segnalazioni.scheda.elimina_domanda')"
            :testo="commentoDaEliminare?.testo ?? null"
            :conferma-testo="trans('portale.segnalazioni.scheda.elimina_si')"
            :annulla-testo="trans('portale.segnalazioni.scheda.annulla')"
            azione-conferma="conferma-elimina"
            azione-annulla="annulla-elimina"
            :in-corso="eliminazioneInCorso"
            @update:open="(aperto) => { if (!aperto) commentoDaEliminare = null; }"
            @conferma="confermaElimina"
        />
    </div>
</template>
