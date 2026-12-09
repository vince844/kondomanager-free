<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il rifiuto «apri il 2027» (decisioni 1095, 1110 e 1125), uguale in ogni pagina che registra: una data dopo la fine dell'esercizio in corso non cade in
 * nessun esercizio, e l'esercizio dopo l'in corso nasce solo dall'apertura. Il server manda la frase sotto `errors.esercizio_da_aprire` e i dati
 * del pulsante nel flash `esercizio_da_aprire` (`{ da_aprire, dal, al }`, da `HandleInertiaRequests`); per una richiesta JSON li manda nella risposta,
 * e la pagina li passa con `pulsante`.
 *
 * - La frase in ambra, con il pulsante nero «Apri il 2027» (per un anno che sta in due anni «Apri il 2027/2028»): porta all'apertura guidata con
 *   `?ritorno=` la pagina di adesso, così finita l'apertura «‹ Torna» riporta qui.
 * - Prima del primo giorno del nuovo esercizio l'apertura non si fa (1094): il pulsante è spento, dice «Apri il 2027 dal 01/01/2027» e una riga dice
 *   perché.
 * - Senza i dati del pulsante (una pagina ricaricata, un flash già letto) il pulsante resta, «Apri il nuovo esercizio»: l'apertura propone da sé le date.
 *
 * Il riepilogo degli errori (`FormErrorSummary`) non ripete la frase.
 *
 * Il ritorno: finita l'apertura, il server riporta alla pagina con il flash `esercizio_aperto` (`{ aperto, terminato }`, i due nomi). Senza un rifiuto
 * nuovo il componente lo dice in una riga verde, «L'«Esercizio 2026/2027» è aperto e l'«Esercizio 2025/2026» è terminato: registra di nuovo.» Per questo
 * ogni pagina a cui si torna lo monta anche senza errore, in un punto che si vede; quello dentro una finestra ha `solo-rifiuto`, così la riga non si ripete.
 * Quando il flash porta anche `riepilogo` (l'indirizzo del riepilogo dell'apertura in PDF, decisione 1154), la riga ha «Scarica il riepilogo»; con `piano_rate` e `anni` anche «Crea il piano rate del 2027» (decisione 1170).
 */
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarCheck, CalendarOff, CalendarPlus, FileDown } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { giornoItaliano, oggiLocale } from '@/lib/giorno';
import { nominato } from '@/lib/gestionale/esercizi/nomeDellEsercizio';
import type { EsercizioAperto, FlashDellApertura, PulsanteEsercizioDaAprire } from '@/types/gestionale/esercizi';

export type { EsercizioAperto, PulsanteEsercizioDaAprire };

const props = withDefaults(defineProps<{
    /** La frase del server, sotto `errors.esercizio_da_aprire`; senza, il componente non c'è. */
    errore?: string | null;
    condominioId: number | string;
    /** I dati del pulsante, se la pagina li ha (una risposta JSON); altrimenti dal flash. */
    pulsante?: PulsanteEsercizioDaAprire | null;
    /** La pagina a cui tornare dopo l'apertura; di serie quella di adesso. */
    ritorno?: string | null;
    /** Dentro una finestra: solo il rifiuto, la riga verde del ritorno la dice la pagina. */
    soloRifiuto?: boolean;
}>(), { errore: null, pulsante: null, ritorno: null, soloRifiuto: false });

const page = usePage<{ flash?: FlashDellApertura }>();
const { generatePath } = usePermission();

/** Il pulsante nero di 30 px della grafica nuova (decisione 1087). */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const dati = computed<PulsanteEsercizioDaAprire | null>(() => props.pulsante ?? page.props.flash?.esercizio_da_aprire ?? null);

const etichetta = computed(() => (dati.value?.da_aprire ? `Apri il ${dati.value.da_aprire}` : 'Apri il nuovo esercizio'));

/** Prima del giorno dopo la fine dell'in corso l'apertura non si fa (1094): il giorno di oggi è quello di chi usa la pagina. */
const primaDelGiorno = computed(() => !!dati.value?.dal && oggiLocale() < dati.value.dal.slice(0, 10));

/** La riga verde del ritorno: solo senza un rifiuto nuovo, e non dentro una finestra. */
const aperto = computed<EsercizioAperto | null>(() => {
    if (props.errore || props.soloRifiuto) return null;
    const flash = page.props.flash?.esercizio_aperto;

    return flash?.aperto ? flash : null;
});

/** I due nomi come li scrive il server (`AperturaDellEsercizio::nominato`): «L'«Esercizio 2026/2027» è aperto», «L'esercizio «2027» è aperto». */
const fraseAperto = computed(() => (aperto.value
    ? (aperto.value.terminato
      ? `${nominato(aperto.value.aperto, 'il', true)} è aperto e ${nominato(aperto.value.terminato)} è terminato: registra di nuovo.`
      // Senza un esercizio in corso si è partiti dall'ultimo, che resta com'è (1219): nessun terminato.
      : `${nominato(aperto.value.aperto, 'il', true)} è aperto: registra di nuovo.`)
    : ''));

const href = computed(() => {
    const apertura = generatePath('gestionale/:condominio/esercizi/apertura', { condominio: props.condominioId });
    const torna = props.ritorno ?? page.url ?? '';

    return torna ? `${apertura}?ritorno=${encodeURIComponent(torna)}` : apertura;
});
</script>

<template>
    <div
        v-if="errore"
        role="alert"
        data-testid="rifiuto-esercizio-da-aprire"
        class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 sm:flex-row sm:items-center sm:justify-between sm:gap-3 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
    >
        <span class="flex min-w-0 items-start gap-1.5">
            <CalendarOff class="mt-px size-3.5 shrink-0" aria-hidden="true" />
            <span class="min-w-0">
                <span class="block" data-testid="frase-del-rifiuto">{{ errore }}</span>
                <span v-if="primaDelGiorno && dati" class="mt-0.5 block text-amber-800 dark:text-amber-300">
                    L'apertura del {{ dati.da_aprire }} si fa dal {{ giornoItaliano(dati.dal) }}, il giorno dopo la fine dell'esercizio in corso.
                </span>
            </span>
        </span>
        <button v-if="primaDelGiorno && dati" type="button" disabled :class="PULSANTE_NERO" data-testid="apri-esercizio">
            <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />{{ etichetta }} dal {{ giornoItaliano(dati.dal) }}
        </button>
        <Link v-else :href="href" :class="PULSANTE_NERO" data-testid="apri-esercizio">
            <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />{{ etichetta }}
        </Link>
    </div>
    <p
        v-else-if="aperto"
        role="status"
        data-testid="esercizio-aperto"
        class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs leading-snug text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
    >
        <span class="flex min-w-0 items-start gap-1.5"><CalendarCheck class="mt-px size-3.5 shrink-0" aria-hidden="true" /><span>{{ fraseAperto }}</span></span>
        <!-- Il riepilogo dell'apertura in PDF (1154): com'erano le cose al clic, conservato con il nuovo esercizio. -->
        <a
            v-if="aperto.riepilogo"
            :href="aperto.riepilogo"
            target="_blank"
            rel="noopener"
            data-testid="scarica-riepilogo"
            class="inline-flex shrink-0 items-center gap-1 font-semibold whitespace-nowrap underline underline-offset-2 hover:text-emerald-700 dark:hover:text-emerald-100"
        >
            <FileDown class="size-3.5 shrink-0" aria-hidden="true" />Scarica il riepilogo
        </a>
        <!-- «Crea il piano rate del 2027» (1170): come sulla riga verde dell'elenco degli esercizi, apre «Nuovo piano rate» già compilato; non crea niente. -->
        <Link v-if="aperto.piano_rate" :href="aperto.piano_rate" :class="PULSANTE_NERO" data-testid="crea-piano-rate">
            <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Crea il piano rate {{ aperto.anni ? `del ${aperto.anni}` : 'del nuovo esercizio' }}
        </Link>
    </p>
</template>
