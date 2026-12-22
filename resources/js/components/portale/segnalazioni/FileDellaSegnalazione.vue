<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { FileText, Maximize2, Trash2 } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import AggiungiFoto from '@/components/portale/segnalazioni/AggiungiFoto.vue';
import FinestraConfermaEliminazione from '@/components/portale/segnalazioni/FinestraConfermaEliminazione.vue';
import VisoreDelleFoto from '@/components/portale/segnalazioni/VisoreDelleFoto.vue';
import { Badge } from '@/components/ui/badge';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { classiDelBadge } from '@/lib/portale/casa';
import { chiEPesoDelFile, classiDellaSchedaDelFile } from '@/lib/portale/commenti';
import { eliminaIlFile, giornoCorto } from '@/lib/portale/segnalazioni';
import type { AggiungiFoto as DatiAggiungiFoto, FotoDellaSegnalazione } from '@/types/portale';

/*
 * Le foto e i documenti della segnalazione, nella linguetta accanto ai commenti come gli allegati della segnalazione nello studio
 * (decisione 1533; prima stavano sotto la descrizione). Dalla decisione 1534 come lì anche nella forma: le foto in miniature che si aprono
 * nel visore, i PDF in righe incorniciate, il cestino sui propri; in fondo il pulsante per aggiungerne.
 */
defineOptions({
    name: 'FileDellaSegnalazione',
});

const props = defineProps<{
    foto: FotoDellaSegnalazione[];
    aggiungiFoto: DatiAggiungiFoto | null;
    oggi: string;
}>();

/** Le frasi sui file che non sono stati aggiunti (Coda 1238): qui, perché restano anche quando con gli altri i posti sono finiti. */
const rifiutati = ref<string[]>([]);

const fileDaEliminare = ref<FotoDellaSegnalazione | null>(null);
const eliminazioneInCorso = ref(false);

const immagini = computed(() => props.foto.filter((voce) => voce.tipo === 'immagine'));
const documenti = computed(() => props.foto.filter((voce) => voce.tipo === 'pdf'));

// La foto aperta nel visore, come nello studio (1534). Un clic con Cmd, Ctrl o la rotellina apre ancora il file in una scheda nuova.
const fotoAperta = ref<number | null>(null);

function apriNelVisore(evento: MouseEvent, posto: number): void {
    if (evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.button !== 0) {
        return;
    }
    evento.preventDefault();
    fotoAperta.value = posto;
}

const CLASSE_ICONA =
    'inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground';

function confermaEliminaFile(): void {
    const voce = fileDaEliminare.value;
    if (!voce?.elimina_url || eliminazioneInCorso.value) {
        return;
    }

    eliminazioneInCorso.value = true;
    eliminaIlFile(voce.elimina_url, {
        onFinish: () => {
            eliminazioneInCorso.value = false;
            fileDaEliminare.value = null;
        },
    });
}
</script>

<template>
    <div data-pannello="file" class="min-w-0">
        <!-- Le foto come le miniature degli allegati dello studio (Vincenzo, 19/12, decisione 1534): la foto col badge in alto a sinistra, sotto il
             nome, chi l'ha caricata e il peso, «Apri» e il cestino; la scheda è ambra leggera finché lo studio non l'approva. Un clic sulla foto o
             su «Apri» la mostra grande nel visore. -->
        <div v-if="immagini.length > 0" class="px-[18px] py-3.5">
            <div data-foto-elenco class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                <article
                    v-for="(voce, posto) in immagini"
                    :key="voce.id"
                    :data-foto-voce="voce.id"
                    :class="['flex min-w-0 flex-col overflow-hidden rounded-xl border', classiDellaSchedaDelFile(voce.in_attesa)]"
                >
                    <a
                        :href="voce.apri_url"
                        target="_blank"
                        rel="noopener"
                        :data-foto="voce.id"
                        :aria-label="trans('portale.segnalazioni.scheda.apri_foto', { nome: voce.nome })"
                        aria-haspopup="dialog"
                        class="group relative block h-24 w-full cursor-zoom-in overflow-hidden bg-muted"
                        @click="apriNelVisore($event, posto)"
                    >
                        <img
                            v-if="voce.anteprima_url"
                            :src="voce.anteprima_url"
                            :alt="voce.nome"
                            loading="lazy"
                            class="size-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
                        />

                        <span
                            v-if="voce.in_attesa"
                            data-foto-in-attesa
                            :class="[
                                'absolute top-1.5 left-1.5 max-w-[calc(100%-12px)] truncate rounded-md border px-2 py-0.5 text-xs font-medium',
                                classiDelBadge('attenzione'),
                            ]"
                        >
                            {{ trans('portale.segnalazioni.scheda.in_attesa') }}
                        </span>
                    </a>

                    <div class="flex flex-1 flex-col justify-between gap-2 p-2.5">
                        <div class="min-w-0">
                            <p data-campo="nome" class="truncate text-xs font-medium text-foreground" :title="voce.nome">{{ voce.nome }}</p>
                            <p data-campo="chi" class="truncate text-xs text-muted-foreground tabular-nums">{{ chiEPesoDelFile(voce) }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-1">
                            <button
                                type="button"
                                data-azione="apri-foto"
                                aria-haspopup="dialog"
                                class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                @click="fotoAperta = posto"
                            >
                                <Maximize2 class="size-3" aria-hidden="true" />
                                <span>{{ trans('portale.segnalazioni.scheda.apri') }}</span>
                            </button>
                            <button
                                v-if="voce.tua && voce.elimina_url"
                                type="button"
                                data-azione="elimina-file"
                                :title="trans('portale.segnalazioni.scheda.elimina')"
                                :class="CLASSE_ICONA"
                                @click="fileDaEliminare = voce"
                            >
                                <Trash2 class="size-3" aria-hidden="true" />
                                <span class="sr-only">{{ trans('portale.segnalazioni.scheda.elimina') }}</span>
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </div>

        <!-- I documenti come le righe degli allegati dello studio: incorniciate, ambra leggera finché lo studio non li approva. -->
        <ul
            v-if="documenti.length > 0"
            data-documenti
            :class="['space-y-2 px-[18px] py-3.5', immagini.length > 0 ? 'border-t border-border/60' : '']"
        >
            <li
                v-for="voce in documenti"
                :key="voce.id"
                :data-documento="voce.id"
                :class="['flex items-center justify-between gap-2.5 rounded-xl border px-3 py-2', classiDellaSchedaDelFile(voce.in_attesa)]"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <span aria-hidden="true" class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground">
                        <FileText class="size-4" />
                    </span>
                    <div class="min-w-0">
                        <p data-campo="nome" class="truncate text-[13px] font-medium text-foreground" :title="voce.nome">{{ voce.nome }}</p>
                        <p class="truncate text-xs text-muted-foreground tabular-nums">
                            <span data-campo="dettaglio">{{
                                trans(voce.tua ? 'portale.segnalazioni.scheda.documento_tuo' : 'portale.segnalazioni.scheda.documento', {
                                    giorno: giornoCorto(voce.caricata_il, oggi),
                                })
                            }}</span><template v-if="voce.peso"> · {{ pesoDelFile(voce.peso) }}</template>
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <Badge
                        v-if="voce.in_attesa"
                        variant="outline"
                        data-documento-in-attesa
                        :class="['rounded-md px-1.5 font-medium whitespace-nowrap', classiDelBadge('attenzione')]"
                    >
                        {{ trans('portale.segnalazioni.scheda.in_attesa') }}
                    </Badge>
                    <a
                        :href="voce.apri_url"
                        target="_blank"
                        rel="noopener"
                        data-azione="apri-documento"
                        class="inline-flex h-6 items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium whitespace-nowrap text-foreground transition-colors hover:bg-muted/60"
                    >
                        {{ trans('portale.segnalazioni.scheda.apri') }}
                    </a>
                    <button
                        v-if="voce.tua && voce.elimina_url"
                        type="button"
                        data-azione="elimina-file"
                        :title="trans('portale.segnalazioni.scheda.elimina')"
                        :class="CLASSE_ICONA"
                        @click="fileDaEliminare = voce"
                    >
                        <Trash2 class="size-3" aria-hidden="true" />
                        <span class="sr-only">{{ trans('portale.segnalazioni.scheda.elimina') }}</span>
                    </button>
                </div>
            </li>
        </ul>

        <p v-if="foto.length === 0" data-campo="nessun-file" class="px-[18px] pt-3.5 text-[13px] text-muted-foreground">
            {{ trans('portale.segnalazioni.scheda.nessun_file') }}
        </p>
        <div v-if="aggiungiFoto || rifiutati.length > 0" :class="['px-[18px] py-3', foto.length > 0 ? 'border-t border-border/60' : '']">
            <AggiungiFoto v-if="aggiungiFoto" :aggiungi-foto="aggiungiFoto" @rifiutati="rifiutati = $event" />
            <div role="alert" :class="aggiungiFoto && rifiutati.length > 0 ? 'mt-2' : ''">
                <p v-for="(frase, i) in rifiutati" :key="i" data-errore="file" class="text-xs wrap-anywhere text-destructive tabular-nums not-first:mt-1">{{ frase }}</p>
            </div>
        </div>

        <VisoreDelleFoto v-model:indice="fotoAperta" :foto="immagini" />

        <FinestraConfermaEliminazione
            :open="fileDaEliminare !== null"
            finestra="conferma-elimina-file"
            tipo="file"
            :titolo="trans('portale.segnalazioni.scheda.elimina_file_domanda')"
            :testo="fileDaEliminare?.nome ?? null"
            :conferma-testo="trans('portale.segnalazioni.scheda.elimina_si')"
            :annulla-testo="trans('portale.segnalazioni.scheda.annulla')"
            azione-conferma="conferma-elimina-file"
            azione-annulla="annulla-elimina-file"
            :in-corso="eliminazioneInCorso"
            @update:open="(aperto) => { if (!aperto) fileDaEliminare = null; }"
            @conferma="confermaEliminaFile"
        />
    </div>
</template>
