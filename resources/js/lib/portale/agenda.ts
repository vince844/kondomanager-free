// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans } from 'laravel-vue-i18n';
import { badge, type BadgeDellaScheda, type ColoreDelBadge } from '@/lib/portale/elenco';
import { meseEAnno } from '@/lib/portale/profilo';
import type { FiltroDellAgenda, OrdineDellAgenda, StatoRataDellAgenda, VoceDellAgenda } from '@/types/portale';

export interface GruppoDelMeseDellAgenda {
    chiave: string;
    etichetta: string;
    voci: VoceDellAgenda[];
}

function primaMaiuscola(testo: string): string {
    if (!testo) {
        return testo;
    }

    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

export function etichettaDelMese(meseIso: string): string {
    const etichetta = meseEAnno(`${meseIso}-01`);

    return primaMaiuscola(etichetta);
}

/** Le voci divise per mese, nell'ordine in cui arrivano (anche «Dalla più lontana»). */
export function gruppiDellAgenda(voci: ReadonlyArray<VoceDellAgenda>): GruppoDelMeseDellAgenda[] {
    const mappa = new Map<string, VoceDellAgenda[]>();

    for (const voce of voci) {
        const lista = mappa.get(voce.mese) ?? [];
        lista.push(voce);
        mappa.set(voce.mese, lista);
    }

    return Array.from(mappa.entries()).map(([chiave, elenco]) => ({
        chiave,
        etichetta: etichettaDelMese(chiave),
        voci: elenco,
    }));
}

/** Il colore del badge dello stato di una rata, come nella bozza A: scaduta rossa, bonifico da rivedere o in verifica ambra, non richiesta grigia come «La tua rata». */
const COLORE_DELLO_STATO: Record<Exclude<StatoRataDellAgenda, 'da_pagare'>, ColoreDelBadge> = {
    scaduta: 'rosso',
    in_verifica: 'ambra',
    rifiutata: 'ambra',
    parziale: 'ambra',
    non_emessa: 'etichetta',
};

/**
 * I badge della scheda (tappa 14, bozza A): «La tua rata» e il suo stato, grigi i due nomi; «Pagata» verde per una rata pagata con le cifre
 * accese (lo stato manca, l'importo c'è). Una data del palazzo ha «Il condominio», o «Assemblea».
 */
export function badgeDellaVoce(voce: Pick<VoceDellAgenda, 'tipo' | 'stato_rata' | 'importo' | 'non_uscita'> & Partial<Pick<VoceDellAgenda, 'richiesta_del_credito'>>): BadgeDellaScheda[] {
    const elenco = [badge('tipo', trans(`portale.agenda.categorie.${voce.tipo}`), 'etichetta')];
    if (voce.tipo !== 'rata') {
        // Un evento scritto da te che lo studio non ha ancora approvato, o approvato e non pubblicato: lo vedi solo tu.
        const nonUscita = voce.non_uscita ? trans(`portale.agenda.non_uscita.${voce.non_uscita}`) : null;

        return nonUscita ? [badge('stato', nonUscita, 'ambra', true), ...elenco] : elenco;
    }

    if (voce.stato_rata === null && voce.importo !== null) {
        elenco.push(badge('stato', trans('portale.agenda.stati_rata.pagata'), 'verde'));
    } else if (voce.stato_rata !== null && voce.stato_rata !== 'da_pagare') {
        // La richiesta «Usa il credito» in verifica o rifiutata non è un bonifico (rilievo V1 della tappa 5): lo dice il server, con `richiesta_del_credito`.
        const delCredito = voce.richiesta_del_credito === true && (voce.stato_rata === 'in_verifica' || voce.stato_rata === 'rifiutata');
        const chiave = delCredito ? (voce.stato_rata === 'in_verifica' ? 'credito_in_verifica' : 'credito_rifiutato') : voce.stato_rata;
        elenco.push(badge('stato', trans(`portale.agenda.stati_rata.${chiave}`), COLORE_DELLO_STATO[voce.stato_rata]));
    }

    return elenco;
}

export type AzioneDellaRata = 'bonifico' | 'segnala_di_nuovo' | 'dettaglio' | 'come_pagare';

/**
 * L'azione della rata nel piede (scelta 7): «Ho fatto il bonifico» (o «Segnala di nuovo», se lo studio l'ha rifiutato) quando il server accetta la
 * segnalazione; altrimenti «Come pagare», che porta a «La mia posizione», per una rata ancora da pagare. Nessuna per una rata pagata, in verifica o
 * non ancora richiesta, e nessuna con le cifre spente. Una rata che il credito copre (`coperta`, decisione 1538) non chiede di pagare: «Dettaglio»
 * apre la sua finestra, come in «Da pagare adesso» della posizione (1536).
 */
export function azioneDellaRata(
    voce: Pick<VoceDellAgenda, 'tipo' | 'stato_rata' | 'segnalabile' | 'promemoria' | 'posizione_href' | 'coperta'>,
): AzioneDellaRata | null {
    if (voce.tipo !== 'rata') {
        return null;
    }
    if (voce.coperta && voce.promemoria) {
        return 'dettaglio';
    }
    if (voce.segnalabile && voce.promemoria) {
        return voce.stato_rata === 'rifiutata' ? 'segnala_di_nuovo' : 'bonifico';
    }
    if (voce.posizione_href && voce.stato_rata !== null && ['da_pagare', 'scaduta', 'parziale', 'rifiutata'].includes(voce.stato_rata)) {
        return 'come_pagare';
    }

    return null;
}

/** Il testo sotto il titolo: la descrizione della data (la scheda la taglia a una riga), o il dettaglio della rata. */
export function testoDellaVoce(voce: Pick<VoceDellAgenda, 'tipo' | 'dettaglio' | 'descrizione'>): string {
    if (voce.tipo === 'rata') {
        return voce.dettaglio;
    }

    return voce.descrizione?.trim() || voce.dettaglio;
}

/** Ciò che l'agenda manda a `route('user.eventi.index')`: solo ciò che non è di partenza («Prossimi», «Dalla più vicina», due mesi). */
export function parametriDellAgenda(parametri: {
    condominio: number | null;
    filtro: FiltroDellAgenda;
    cerca?: string;
    ordine?: OrdineDellAgenda;
    mostraTuttiMesi: boolean;
}): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (parametri.condominio !== null) {
        query.condominio = parametri.condominio;
    }
    if (parametri.filtro !== 'prossimi') {
        query.filtro = parametri.filtro;
    }
    const cerca = (parametri.cerca ?? '').trim();
    if (cerca !== '') {
        query.cerca = cerca;
    }
    if (parametri.ordine === 'lontana') {
        query.ordine = 'lontana';
    }
    if (parametri.mostraTuttiMesi) {
        query.mesi = 'tutti';
    }

    return query;
}

/**
 * Il giorno di una ripetizione dentro la frase della domanda «Solo quella di …» (`FinestraSerieDellaVoce.vue`): «venerdì 22 gennaio», «Friday,
 * January 22». Senza anno, come nello studio (`giornoInFrase`), e senza maiuscola forzata: va a metà frase, e ogni lingua tiene la sua. Senza fuso:
 * la data è una stringa `AAAA-MM-GG`.
 */
export function giornoNellaFrase(giorno: string, lingua: string): string {
    const [anno, mese, numero] = giorno.slice(0, 10).split('-').map(Number);
    if (!anno || !mese || !numero) {
        return giorno;
    }

    return new Intl.DateTimeFormat(lingua, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(anno, mese - 1, numero)));
}
