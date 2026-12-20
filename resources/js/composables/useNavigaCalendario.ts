// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { eArrivato, giornoVicino, type ModoCalendario, type Periodo } from '@/lib/eventi/calendario';

/** La cache dei mesi precaricati: ogni azione su un evento la svuota. */
export const TAG_CACHE_CALENDARIO = 'agenda-calendario';

/** Le prop da rileggere dopo un'azione: non `modo` e `giorno`, che nel frattempo possono essere cambiati. ⚠️ Con `flash`: senza, l'esito non compare. */
export const PROPS_DOPO_UN_AZIONE = ['eventi', 'periodo', 'flash'];

const PROPS_DEL_MESE = ['eventi', 'periodo', 'modo', 'giorno', 'filters', 'flash'];

/** Sotto questo tempo non si dice «Carico…»: sarebbe uno sfarfallio. */
const QUANTO_ASPETTARE_PRIMA_DI_DIRLO = 600;

/** Oltre questo tempo si propone «Riprova», anche senza un errore: la richiesta può essersi persa. */
const QUANTO_ASPETTARE_IN_TUTTO = 12_000;

interface CheCosaSiGuarda {
    modo: ModoCalendario;
    giorno: string;
    /** I giorni arrivati dal server. Nullo finché la pagina, aperta al clic, aspetta i suoi eventi. */
    periodo: Periodo | null;
    filtri: { search: string; category_id: string[] };
}

/**
 * Muoversi nel calendario dell'agenda senza aspettare il server (Coda 1055).
 *
 * - Il server manda il mese intero: la settimana, il giorno e un altro giorno dello stesso mese cambiano qui (`router.replace`, senza richieste).
 * - Un altro mese di solito c'è già: quelli prima e dopo si precaricano (`router.prefetch`, 30 secondi). Se non c'è, la griglia si sposta lo stesso e gli
 *   eventi arrivano appena pronti.
 * - L'indirizzo dice sempre che cosa si guarda: si può ricaricare la pagina o salvarlo fra i segnalibri.
 */
export function useNavigaCalendario(url: () => string, stato: () => CheCosaSiGuarda, oggi: string) {
    const arrivato = computed(() => eArrivato(stato().periodo, stato().modo, stato().giorno));
    const fallito = ref(false);

    function indirizzo(modo: ModoCalendario, giorno: string): string {
        const { search, category_id } = stato().filtri;
        const parametri = new URLSearchParams({ vista: 'calendario', modo, giorno });
        if (search) parametri.set('search', search);
        category_id.forEach((id) => parametri.append('category_id[]', id));
        return `${new URL(url(), window.location.origin).pathname}?${parametri}`;
    }

    /** Cambia ciò che si guarda nel browser. L'avviso di un'azione precedente non segue in un altro mese. */
    function nelBrowser(modo: ModoCalendario, giorno: string, tieniLAvviso = false): void {
        const { search, category_id } = stato().filtri;
        router.replace({
            url: indirizzo(modo, giorno),
            preserveScroll: true,
            preserveState: true,
            props: (pagina: Record<string, unknown>) => ({
                ...pagina,
                modo,
                giorno,
                filters: { vista: 'calendario', modo, giorno, search: search || null, category_id },
                ...(tieniLAvviso ? {} : { flash: { ...(pagina.flash as Record<string, unknown> | undefined), message: null } }),
            }),
        } as never);
    }

    // ⚠️ Non si guarda `onFinish`: con un mese precaricato Inertia lo chiama prima di `onSuccess`.
    const nonArrivati = () => {
        fallito.value = true;
    };

    function dalServer(modo: ModoCalendario, giorno: string): void {
        fallito.value = false;
        router.get(indirizzo(modo, giorno), {}, {
            only: PROPS_DEL_MESE,
            preserveState: true,
            preserveScroll: true,
            replace: true,
            showProgress: false,
            onHttpException: nonArrivati,
            onNetworkError: nonArrivati,
        });
    }

    function guarda(modo: ModoCalendario, giorno: string): void {
        const pronto = !eArrivato(stato().periodo, modo, giorno) && router.getCached?.(indirizzo(modo, giorno), { method: 'get', only: PROPS_DEL_MESE });
        // Già precaricato: il mese e i suoi eventi compaiono insieme.
        if (pronto) dalServer(modo, giorno);
        else nelBrowser(modo, giorno);
    }

    const riprova = () => dalServer(stato().modo, stato().giorno);

    // Si guardano giorni che non ci sono ancora: si è cambiato mese, o un'azione partita da un altro mese ha riportato gli eventi di quello.
    watch(
        () => [stato().modo, stato().giorno, stato().periodo?.da, stato().periodo?.a],
        () => {
            if (stato().periodo && !arrivato.value) dalServer(stato().modo, stato().giorno);
        },
    );

    // ── I mesi vicini ────────────────────────────────────────────────────────────────────────────────────────────────
    function precarica(modo: ModoCalendario, giorno: string): void {
        if (!stato().periodo || eArrivato(stato().periodo, modo, giorno)) return;
        router.prefetch?.(indirizzo(modo, giorno), { method: 'get', only: PROPS_DEL_MESE }, { cacheFor: '30s', cacheTags: [TAG_CACHE_CALENDARIO] });
    }

    const precaricaVicino = (verso: 1 | -1) => precarica(stato().modo, giornoVicino(stato().modo, stato().giorno, verso, oggi));

    // Entrando si butta ciò che è rimasto: dal modulo di un evento si torna con un evento in più o cambiato.
    onMounted(() => router.flushByCacheTags?.(TAG_CACHE_CALENDARIO));

    /** @param righe le righe del mese: cambiano dopo un'azione, e i mesi vicini vanno ripresi. */
    function tieniProntiIVicini(righe: () => unknown): void {
        watchDebounced(
            [() => stato().modo, () => stato().giorno, () => stato().periodo, () => JSON.stringify(stato().filtri), righe],
            () => {
                if (!arrivato.value) return;
                precaricaVicino(1);
                precaricaVicino(-1);
            },
            { debounce: 250, immediate: true },
        );
    }

    // ── «Carico…» ────────────────────────────────────────────────────────────────────────────────────────────────────
    const lento = ref(false);
    let attese: Array<ReturnType<typeof setTimeout>> = [];
    const basta = () => {
        attese.forEach(clearTimeout);
        attese = [];
    };
    watch(
        arrivato,
        (pronto) => {
            basta();
            lento.value = false;
            if (pronto) {
                fallito.value = false;
                return;
            }
            attese = [setTimeout(() => (lento.value = true), QUANTO_ASPETTARE_PRIMA_DI_DIRLO), setTimeout(nonArrivati, QUANTO_ASPETTARE_IN_TUTTO)];
        },
        { immediate: true },
    );
    onScopeDispose(basta);

    return {
        arrivato,
        lento,
        fallito,
        guarda,
        riprova,
        precarica,
        precaricaVicino,
        tieniProntiIVicini,
        /** La ricerca o le categorie sono cambiate: filtra la pagina, qui si aggiorna solo l'indirizzo. */
        scriviIndirizzo: () => nelBrowser(stato().modo, stato().giorno, true),
    };
}
