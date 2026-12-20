<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import { Lock } from 'lucide-vue-next';
import CommentoDelPortale from '@/components/portale/dettaglio/CommentoDelPortale.vue';
import ScriviUnCommento from '@/components/portale/dettaglio/ScriviUnCommento.vue';
import FinestraConfermaEliminazione from '@/components/portale/segnalazioni/FinestraConfermaEliminazione.vue';
import { eliminaCommento, mandaCommento, modificaCommento } from '@/lib/portale/bacheca';
import { giornoCorto } from '@/lib/portale/casa';
import type { CommentoDellaComunicazione, DiscussioneDellaComunicazione } from '@/types/portale';

defineOptions({
    name: 'CommentiDellaComunicazione',
});

const props = defineProps<{
    discussione: DiscussioneDellaComunicazione | null;
    oggi: string;
}>();

const testoCommento = ref('');
// Il campo per scrivere è chiuso finché non lo si apre, e si richiude quando il commento è partito.
const scrivendo = ref(false);
const etichettaModifica = computed(() => trans('portale.bacheca.commenti_card.modifica'));
const invioInCorso = ref(false);
const erroreCorpo = ref<string | null>(null);
const commentoDaEliminare = ref<CommentoDellaComunicazione | null>(null);
const eliminazioneInCorso = ref(false);
const commentoInModifica = ref<number | null>(null);
const testoModificato = ref('');
const salvataggioInCorso = ref(false);
const erroreModifica = ref<string | null>(null);

const conLoStudio = computed(() => props.discussione?.tipo === 'con_lo_studio');

const numeroPubblicati = computed(() => (props.discussione ? props.discussione.commenti.filter((voce) => !voce.in_attesa).length : 0));

const titoloCard = computed(() =>
    conLoStudio.value ? trans('portale.bacheca.con_lo_studio.titolo') : trans('portale.bacheca.commenti_card.titolo'),
);

// Dentro la linguetta della pagina (decisione 1533) il titolo e il numero li dice la linguetta: resta solo la riga che dice qualcosa in più,
// chiusi, letti prima dallo studio, solo con lo studio.
const nota = computed<string | null>(() => {
    if (!props.discussione) {
        return null;
    }

    if (conLoStudio.value) {
        return trans('portale.bacheca.con_lo_studio.descrizione');
    }

    if (!props.discussione.aperta) {
        return transChoice('portale.bacheca.commenti_card.quanti_chiusi', numeroPubblicati.value);
    }

    return props.discussione.moderata ? transChoice('portale.bacheca.commenti_card.quanti_moderati', numeroPubblicati.value) : null;
});

const segnapostoScrivi = computed(() =>
    conLoStudio.value ? trans('portale.bacheca.con_lo_studio.scrivi') : trans('portale.bacheca.commenti_card.scrivi'),
);

const notaChiLoVede = computed(() => {
    if (!props.discussione) {
        return '';
    }

    if (conLoStudio.value) {
        return trans('portale.bacheca.con_lo_studio.chi_lo_legge');
    }

    if (props.discussione.moderata) {
        return trans('portale.bacheca.commenti_card.chi_lo_vede_moderati');
    }

    return trans('portale.bacheca.commenti_card.chi_lo_vede');
});

const mostraModulo = computed(() => Boolean(props.discussione && (!props.discussione.aperta || props.discussione.manda_url)));

const puoMandare = computed(() => !invioInCorso.value && testoCommento.value.trim() !== '');

function autoreDelCommento(voce: CommentoDellaComunicazione): string {
    if (voce.tuo) {
        return trans('portale.bacheca.commenti_card.tu');
    }

    if (voce.dello_studio) {
        return trans('portale.bacheca.commenti_card.lo_studio');
    }

    return voce.autore;
}

function quandoDelCommento(voce: CommentoDellaComunicazione): string {
    if (voce.giorno === props.oggi && voce.ora) {
        return trans('portale.bacheca.commenti_card.oggi_alle', { ora: voce.ora });
    }

    return giornoCorto(voce.giorno);
}

function puoSalvareModifica(voce: CommentoDellaComunicazione): boolean {
    const pulito = testoModificato.value.trim();

    return !salvataggioInCorso.value && pulito !== '' && pulito !== voce.testo.trim();
}

function apriModifica(voce: CommentoDellaComunicazione): void {
    commentoDaEliminare.value = null;
    commentoInModifica.value = voce.id;
    testoModificato.value = voce.testo;
    salvataggioInCorso.value = false;
    erroreModifica.value = null;
}

function annullaModifica(): void {
    commentoInModifica.value = null;
    testoModificato.value = '';
    salvataggioInCorso.value = false;
    erroreModifica.value = null;
}

function salvaModifica(voce: CommentoDellaComunicazione): void {
    if (!voce.modifica_url || !puoSalvareModifica(voce)) {
        return;
    }

    const testo = testoModificato.value.trim();
    salvataggioInCorso.value = true;
    erroreModifica.value = null;

    modificaCommento(voce.modifica_url, testo, {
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

function apriElimina(voce: CommentoDellaComunicazione): void {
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
    eliminaCommento(voce.elimina_url, {
        onFinish: () => {
            eliminazioneInCorso.value = false;
            commentoDaEliminare.value = null;
        },
    });
}

function inviaCommento(): void {
    if (!props.discussione?.manda_url || !puoMandare.value) {
        return;
    }

    const testo = testoCommento.value.trim();
    invioInCorso.value = true;
    erroreCorpo.value = null;

    mandaCommento(props.discussione.manda_url, testo, {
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
    <div v-if="discussione" data-riquadro="commenti" class="min-w-0">
        <h3 class="sr-only">{{ titoloCard }}</h3>
        <p
            v-if="nota"
            data-campo="nota"
            :class="['text-muted-foreground px-[18px] py-2.5 text-xs', discussione.commenti.length > 0 || mostraModulo ? 'border-border/60 border-b' : '']"
        >
            {{ nota }}
        </p>

        <!-- I commenti come nel pannello dello studio (Vincenzo, 19/12): la sigla, la nuvoletta con la punta, le icone al passaggio. -->
        <ul v-if="discussione.commenti.length > 0" data-elenco="commenti" class="space-y-5 px-[18px] pt-4 pb-1">
            <CommentoDelPortale
                v-for="voce in discussione.commenti"
                :id="voce.id"
                :key="voce.id"
                :sigla="voce.sigla"
                :autore="autoreDelCommento(voce)"
                :quando="quandoDelCommento(voce)"
                :testo="voce.testo"
                :in-attesa="voce.in_attesa"
                :etichetta-attesa="trans('portale.bacheca.commenti_card.in_attesa')"
                :tuo="voce.tuo"
                :etichetta-modifica="voce.modifica_url ? etichettaModifica : null"
                :etichetta-elimina="voce.elimina_url ? trans('portale.bacheca.commenti_card.elimina') : null"
                :in-modifica="commentoInModifica === voce.id"
                @modifica="apriModifica(voce)"
                @elimina="apriElimina(voce)"
            >
                <template v-if="voce.in_attesa" #nota>
                    <p data-campo="solo-tu" class="mt-2 text-xs text-muted-foreground">
                        {{ trans('portale.bacheca.commenti_card.solo_tu') }}
                    </p>
                </template>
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
            <p v-if="!discussione.aperta" data-campo="chiusi" class="flex items-center gap-2 rounded-lg border border-dashed border-border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                <Lock class="size-4 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.bacheca.commenti_card.chiusi') }}</span>
            </p>

            <ScriviUnCommento
                v-else-if="discussione.manda_url"
                v-model="testoCommento"
                v-model:aperto="scrivendo"
                :segnaposto="segnapostoScrivi"
                :testo-manda="trans('portale.bacheca.commenti_card.manda')"
                :puo-mandare="puoMandare"
                :errore="erroreCorpo"
                @scrive="erroreCorpo = null"
            >
                <template #nota>
                    <span data-campo="chi-lo-vede">{{ notaChiLoVede }}</span>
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
            @update:open="
                (aperto) => {
                    if (!aperto) commentoDaEliminare = null;
                }
            "
            @conferma="confermaElimina"
        />
    </div>
</template>
