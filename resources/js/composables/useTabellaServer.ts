// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref, shallowRef, computed, watch, toRaw, getCurrentScope, onScopeDispose, type Ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import type { SortingState, Updater } from '@tanstack/vue-table';
import { usePreparazioneDellElenco } from './usePreparazioneDellElenco';

/** Dopo quanti millesimi di secondo d'attesa compare l'icona del caricamento: sotto, la risposta arriva prima che l'occhio se ne accorga. */
export const RITARDO_ICONA_CARICAMENTO = 250;

/** Una volta comparsa, l'icona resta almeno tanto: una risposta che arriva subito dopo non fa sparire e riapparire l'elenco in un lampo. */
export const DURATA_MINIMA_ICONA_CARICAMENTO = 300;

/**
 * L'icona del caricamento al posto delle righe (`ElencoInCaricamento`, decisione 1345): si accende solo se l'attesa supera
 * {@link RITARDO_ICONA_CARICAMENTO}, e una volta accesa resta almeno {@link DURATA_MINIMA_ICONA_CARICAMENTO}. Una risposta preparata o
 * veloce non la fa comparire.
 */
export function useCaricamentoVisibile(inCorso: Ref<boolean>): Ref<boolean> {
  const visibile = ref(false);
  let timer: ReturnType<typeof setTimeout> | undefined;
  let accesaAlle = 0;
  watch(inCorso, (attesa) => {
    clearTimeout(timer);
    if (attesa) {
      if (!visibile.value) timer = setTimeout(() => { visibile.value = true; accesaAlle = Date.now(); }, RITARDO_ICONA_CARICAMENTO);
      return;
    }
    if (!visibile.value) return;
    const resta = DURATA_MINIMA_ICONA_CARICAMENTO - (Date.now() - accesaAlle);
    if (resta <= 0) visibile.value = false;
    else timer = setTimeout(() => { visibile.value = false; }, resta);
  });
  if (getCurrentScope()) onScopeDispose(() => clearTimeout(timer));
  return visibile;
}

export interface OpzioniTabellaServer {
  /**
   * Le sole prop che il server ricalcola a ogni filtro, pagina o ordinamento (i caricamenti parziali di Inertia).
   *
   * ⚠️ Ci vanno **tutte** quelle che cambiano con l'indirizzo: le righe, `meta`, `filters`, `sort`, `direction` e i numeri delle card. Una
   * dimenticata resta quella di prima. Le altre — il menu, le categorie, i contatori in alto — non si ricalcolano: le aggiornano le azioni,
   * che ricaricano per conto loro.
   */
  only?: string[];
}


/**
 * Un parametro d'indirizzo: un valore, un elenco di valori, oppure la sua assenza.
 *
 * ⚠️ **Gli array servono davvero.** Diversi filtri sono a selezione multipla — le priorità di una
 * comunicazione, le categorie di un evento — e viaggiano come `priority[]=alta&priority[]=media`.
 * Finché la firma ammetteva solo valori singoli, l'unico modo di passarli era forzare il tipo, che
 * è il modo in cui un difetto vero si traveste da dettaglio di TypeScript.
 *
 * ⚠️ Un array **vuoto** va passato come `null`, non come `[]`: `[]` non è né nullo né stringa
 * vuota, quindi supererebbe il filtro di `vai()` e resterebbe nell'indirizzo come filtro attivo su
 * niente.
 */
export type ValoreParametro = string | number | string[] | number[] | null | undefined;

/**
 * Il cablaggio condiviso delle tabelle: **una sola richiesta che porta tutto**.
 *
 * ## Il difetto che chiude
 *
 * Ogni azione di una tabella costruiva la propria richiesta da zero, ricordandosi solo di ciò che
 * le serviva. Ne uscivano due perdite simmetriche, entrambe segnalate dagli amministratori:
 *
 * - la **ricerca** non rimandava `per_page`, quindi chi aveva impostato 40 righe tornava a 10
 *   appena cercava qualcosa — otto punti nel progetto;
 * - la **paginazione** non rimandava i filtri, quindi alla seconda pagina tornava l'elenco intero
 *   mentre il selettore continuava a dichiarare il filtro attivo — ventidue punti.
 *
 * E l'ordinamento non arrivava affatto al server: `manualPagination: true` senza
 * `manualSorting: true` significa che la libreria ordina **le righe che ha**, cioè la pagina
 * visibile. Su cinquanta record mostrati a dieci, «il più alto» era il più alto dei primi dieci.
 *
 * ## Il principio
 *
 * Lo stato di una tabella — filtri, pagina, righe per pagina, ordinamento — vive **nell'URL**, e
 * ogni azione riparte da quello che c'è invece di ricostruirlo. Chi cambia una cosa cambia una
 * cosa sola; il resto viaggia perché non è mai stato tolto.
 *
 * La fonte dei filtri è quella che il controller rimanda indietro dopo averli validati, non uno
 * stato locale del componente: due copie dello stesso dato divergono, e la prima a mentire è
 * sempre quella che l'utente vede.
 */
export function useTabellaServer(url: () => string, opzioni: OpzioniTabellaServer = {}) {
  const inCorso = ref(false);

  /** Le modifiche chieste mentre una richiesta era in volo: partono quando finisce, tutte insieme e con i valori più recenti (Coda 412). */
  let inAttesa: { modifiche: Record<string, ValoreParametro>; dopo?: () => void } | null = null;

  const caricamentoVisibile = useCaricamentoVisibile(inCorso);

  /**
   * Ciò che l'utente ha appena chiesto, mentre il server risponde: la card si accende al clic, non all'arrivo delle righe.
   *
   * Vale finché le prop della pagina sono quelle su cui è stato chiesto (`base`): appena ne arrivano di nuove comanda di nuovo il server, qualunque
   * sia l'ordine in cui Inertia chiama `onSuccess` e `onFinish` (con una risposta preparata `onFinish` arriva prima).
   */
  // `shallowRef`: con `ref` la base diventerebbe una copia reattiva, e non sarebbe mai uguale alle prop vere.
  const inArrivo = shallowRef<{ modifiche: Record<string, ValoreParametro>; base: unknown } | null>(null);

  /** La risposta di un filtro preparata passando sopra una card, e buttata quando diventa vecchia: vedi `usePreparazioneDellElenco`. */
  const preparazione = usePreparazioneDellElenco();

  const pagina = usePage<{
    filters?: Record<string, string | number | null>;
    meta?: { per_page?: number };
    sort?: string | null;
    direction?: 'asc' | 'desc' | null;
  }>();

  /**
   * Le righe per pagina con cui il server ha **davvero** paginato.
   *
   * ⚠️ Va riportata a ogni richiesta, ed è il difetto che questo composable dichiarava di aver
   * chiuso senza chiuderlo. `filters` contiene i filtri veri — `nome`, `stato` — e non `per_page`,
   * che viaggia in `meta`. Finché la si leggeva solo da lì, ogni azione che non fosse un cambio di
   * pagina la lasciava indietro: **cliccare un'intestazione riportava l'elenco a dieci righe**.
   *
   * È esattamente la segnalazione arrivata dal forum — *«ho impostato 40 elementi per pagina,
   * faccio una ricerca, me ne vengono fuori solo 10»* — e la ragione per cui va letta da `meta` e
   * rimessa dentro in `vai()` accanto ai filtri, non lasciata alle singole chiamate.
   */
  const righePerPagina = () => pagina.props.meta?.per_page ?? null;

  /**
   * L'ordinamento corrente, letto da ciò che il server ha applicato davvero.
   *
   * ⚠️ Non è uno stato locale che si tenta di tenere allineato: è **la risposta del server**. Così
   * la freccetta nell'intestazione non può dichiarare un ordinamento diverso da quello con cui le
   * righe sono state estratte — che è esattamente il difetto da cui nasce tutto questo.
   */
  const ordinamento = computed<SortingState>(() =>
    pagina.props.sort
      ? [{ id: pagina.props.sort, desc: pagina.props.direction === 'desc' }]
      : [],
  );

  /** I filtri attivi, senza i vuoti: un `nome=` nell'URL è rumore, non un filtro. */
  const filtriAttivi = () =>
    Object.fromEntries(
      Object.entries(pagina.props.filters ?? {}).filter(([, v]) => v !== null && v !== ''),
    );

  /**
   * Il valore con cui nasce una casella di ricerca: quello che il server ha già applicato, quando l'indirizzo lo porta (la pagina ricaricata, un
   * segnalibro). Una casella vuota sopra un elenco filtrato mente, e il filtro invisibile resta a ogni pagina e ordinamento (Coda 412).
   */
  const filtroIniziale = (chiave: string): string => {
    const valore: unknown = pagina.props.filters?.[chiave];

    return typeof valore === 'string' || typeof valore === 'number' ? String(valore) : '';
  };

  /**
   * Una richiesta che parte da ciò che c'è e cambia solo quello che l'utente ha toccato.
   *
   * Con una richiesta in volo non si scarta niente: la modifica aspetta e parte quando quella finisce, così l'elenco resta quello di ciò che è scritto
   * nella casella (Coda 412). Se si è andati altrove nel frattempo (richiesta annullata o interrotta) non parte più.
   */
  /**
   * I parametri di una richiesta: ciò che c'è, più le modifiche. Li usano sia il clic sia la preparazione al passaggio del mouse, e devono
   * venire **uguali**: Inertia riconosce la risposta preparata solo se indirizzo, parametri e `only` coincidono.
   */
  function parametriDi(modifiche: Record<string, ValoreParametro>): Record<string, string | number | string[] | number[]> {
    const attuale = pagina.props;

    // ⚠️ `null` significa **togli**, e va distinto da «non lo cambio». Senza questa distinzione
    // il terzo clic su un'intestazione — quello che toglie l'ordinamento — non avrebbe effetto:
    // lo stato precedente verrebbe riscritto qui sopra e la modifica non lo raggiungerebbe.
    return Object.fromEntries(
      Object.entries({
        ...filtriAttivi(),
        ...(righePerPagina() ? { per_page: righePerPagina() as number } : {}),
        ...(attuale.sort ? { sort: attuale.sort, direction: attuale.direction ?? 'asc' } : {}),
        ...modifiche,
      }).filter(([, v]) => v !== null && v !== undefined && v !== ''),
    ) as Record<string, string | number | string[] | number[]>;
  }

  /** Le opzioni che la richiesta e la sua preparazione devono avere uguali. */
  const opzioniUguali = () => (opzioni.only ? { only: opzioni.only } : {});

  function vai(
    modifiche: Record<string, ValoreParametro>,
    dopo?: () => void,
  ) {
    inArrivo.value = {
      modifiche: { ...(inArrivo.value?.base === toRaw(pagina.props) ? inArrivo.value.modifiche : {}), ...modifiche },
      base: toRaw(pagina.props),
    };
    if (inCorso.value) {
      inAttesa = { modifiche: { ...inAttesa?.modifiche, ...modifiche }, dopo };
      return;
    }
    inCorso.value = true;
    preparazione.primaDelClic();

    router.get(url(), parametriDi(modifiche), {
      ...opzioniUguali(),
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onBefore: preparazione.segnaNostra,
      onSuccess: dopo,
      onFinish: (visita?: { cancelled?: boolean; interrupted?: boolean }) => {
        inCorso.value = false;
        const prossima = inAttesa;
        inAttesa = null;
        if (visita?.cancelled || visita?.interrupted) inArrivo.value = null;
        if (prossima && !visita?.cancelled && !visita?.interrupted) vai(prossima.modifiche, prossima.dopo);
      },
      onHttpException: () => { inArrivo.value = null; },
      onNetworkError: () => { inArrivo.value = null; },
    });
  }

  /**
   * Il valore di un filtro da mostrare: quello appena chiesto finché il server non risponde, poi quello che il server ha applicato (`dalServer`,
   * di solito `props.filters.<chiave>`; senza, lo legge dalle prop della pagina). Serve alle card e alle linguette, che si accendono al clic.
   */
  function filtroMostrato(chiave: string, dalServer?: unknown): ValoreParametro {
    const chiesto = inArrivo.value;
    if (chiesto && chiesto.base === toRaw(pagina.props) && chiave in chiesto.modifiche) return chiesto.modifiche[chiave];
    return (dalServer !== undefined ? dalServer : pagina.props.filters?.[chiave]) as ValoreParametro;
  }

  /**
   * Prepara la risposta di una richiesta prima del clic (il precaricamento di Inertia): al clic l'elenco cambia senza attesa.
   *
   * Non prepara niente mentre la tabella aspetta una risposta. I dati preparati si buttano a ogni visita che non è della tabella e quando la
   * pagina si chiude (`usePreparazioneDellElenco`).
   */
  function precarica(modifiche: Record<string, ValoreParametro>) {
    if (inCorso.value) return;
    preparazione.prepara(url(), parametriDi(modifiche), opzioniUguali());
  }

  /** Come {@link precarica}, per un cambio di filtro: con la pagina 1, come fa {@link filtra}. */
  function precaricaFiltro(filtri: Record<string, ValoreParametro>) {
    precarica({ ...filtri, page: 1 });
  }

  /**
   * Cambio di un filtro dalla barra sopra la tabella.
   *
   * ⚠️ **Un filtro svuotato va passato come `null`, non omesso.** Le barre costruivano i parametri
   * aggiungendo solo i filtri valorizzati (`if (nome) params.nome = nome`): omettere basta quando
   * si riparte da zero, ma qui si riparte da ciò che c'è, e un filtro omesso resterebbe quello di
   * prima. `null` significa **togli**, ed è la distinzione su cui è costruito `vai()`.
   *
   * Si torna sempre a pagina 1: restare a pagina 4 dopo aver filtrato porta quasi sempre su una
   * pagina che il nuovo insieme non ha.
   */
  function filtra(
    filtri: Record<string, ValoreParametro>,
    dopo?: () => void,
  ) {
    vai({ ...filtri, page: 1 }, dopo);
  }

  /**
   * Cambio di pagina o di righe per pagina.
   *
   * ⚠️ **Cambiando le righe per pagina si torna alla prima.** Chi passa da 10 a 50 stando a pagina
   * 4 chiederebbe le righe dalla 151 alla 200, che su un elenco di 60 non esistono: la tabella
   * risponderebbe vuota e sembrerebbe un difetto. È il motivo per cui `page` viene forzato a 1
   * quando la dimensione cambia.
   */
  function suPaginazione(prossimaPagina: number, righePerPagina: number, righeAttuali: number) {
    vai(
      righePerPagina !== righeAttuali
        ? { page: 1, per_page: righePerPagina }
        : { page: prossimaPagina, per_page: righePerPagina },
    );
  }

  /**
   * Clic su un'intestazione ordinabile.
   *
   * Il terzo clic **toglie** l'ordinamento invece di riportarlo a crescente: è il comportamento
   * della libreria, e toglierlo significherebbe non poter più tornare all'ordine naturale.
   */
  function suOrdinamento(updater: Updater<SortingState>) {
    const prossimo = typeof updater === 'function' ? updater(ordinamento.value) : updater;

    vai(
      prossimo.length === 0
        ? { sort: null, direction: null, page: 1 }
        : { sort: prossimo[0].id, direction: prossimo[0].desc ? 'desc' : 'asc', page: 1 },
    );
  }

  return {
    inCorso,
    caricamentoVisibile,
    ordinamento,
    filtriAttivi,
    righePerPagina,
    filtroIniziale,
    filtroMostrato,
    vai,
    filtra,
    suPaginazione,
    suOrdinamento,
    precarica,
    precaricaFiltro,
  };
}
