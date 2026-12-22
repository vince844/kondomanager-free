// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole del cassetto che si apre sul punto della linea del tempo (decisione 1533 (5)): `CassettoDelGiorno.vue`.
 * Funzioni pure; le cifre e lo stato di ogni rata li manda il server (`parti` del punto), qui non si somma niente.
 */
import type { ParteDelPunto, RataNelGrafico, StatoRata } from '@/types/portale';

/** Il giorno della scadenza per esteso, con la maiuscola: «Lunedì 5 gennaio 2026». Senza fuso: la data è una stringa `AAAA-MM-GG`. */
export function giornoPerEsteso(giorno: string, lingua: string): string {
    const [anno, mese, numero] = giorno.split('-').map(Number);
    if (!anno || !mese || !numero) {
        return giorno;
    }

    const testo = new Intl.DateTimeFormat(lingua, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(Date.UTC(anno, mese - 1, numero)),
    );

    return testo.charAt(0).toLocaleUpperCase(lingua) + testo.slice(1);
}

/** Il punto si apre solo se il server ha mandato le sue rate. */
export function haLeParti(punto: RataNelGrafico | undefined): boolean {
    return (punto?.parti?.length ?? 0) > 0;
}

/** Il punto apribile più vicino prima (`-1`) o dopo (`1`) di quello aperto, o `null`. */
export function puntoVicino(punti: RataNelGrafico[], indice: number, verso: -1 | 1): number | null {
    for (let i = indice + verso; i >= 0 && i < punti.length; i += verso) {
        if (haLeParti(punti[i])) {
            return i;
        }
    }

    return null;
}

/** Quanto è versato del punto, in percentuale intera, fra 0 e 100. */
export function percentoVersato(punto: RataNelGrafico): number {
    if (punto.importo <= 0) {
        return 0;
    }

    return Math.min(100, Math.max(0, Math.round(((punto.versato ?? 0) / punto.importo) * 100)));
}

/**
 * La rata di una gestione che si paga a parte (decisione 1611 (3)) non è nel totale del giorno, se quel giorno scade anche una rata del palazzo:
 * il server la lascia fuori dalla somma del punto. Il giorno con le sole rate a parte (`a_parte` sul punto) le conta tutte.
 *
 * Fuori anche la rata non ancora richiesta, se quel giorno c'è qualcosa da pagare (decisione 1672): il 05/01 di Cecilia il punto dice € 60,00, la P2
 * delle pulizie, e la rata 3 da € 120,00 è nel cassetto. Il giorno grigio conta tutto. Il motivo decide la frase del cassetto.
 */
export function fuoriDalTotale(punto: RataNelGrafico, parte: ParteDelPunto): 'a_parte' | 'non_richiesta' | null {
    if (!punto.a_parte && (parte.a_parte ?? false)) {
        return 'a_parte';
    }

    return parte.stato === 'non_emessa' && ['scaduta', 'parziale', 'da_pagare'].includes(punto.stato) ? 'non_richiesta' : null;
}

/** Quanto resta da pagare del giorno: la somma dei resti delle sue rate, che manda il server, senza quelle fuori dal totale. */
export function residuoDelPunto(punto: RataNelGrafico): number {
    return (punto.parti ?? []).filter((parte) => fuoriDalTotale(punto, parte) === null).reduce((somma, parte) => somma + parte.residuo, 0);
}

/** Il segno del punto sulla linea: quattro disegni per sei stati (il verde pieno, l'ambra, il rosso, il grigio tratteggiato). */
function segno(stato: StatoRata): string {
    switch (stato) {
        case 'pagata':
        case 'credito':
            return 'pieno';
        case 'parziale':
        case 'da_pagare':
            return 'ambra';
        case 'scaduta':
            return 'rosso';
        default:
            return 'grigio';
    }
}

/**
 * La nota in fondo al cassetto, una sola:
 * - rate con segni diversi: il punto prende il segno della rata più grave del giorno (decisione 1555 (2), lo stato lo sceglie il server), e la nota
 *   dice quale («Rata S1» il 05/01 di Cecilia, «Rata 5» scaduta il 05/05 di Anna accanto alla S1 non richiesta);
 * - rate scadute che il credito copre tutte (1525 (2)): lo studio le compensa. Gestione per gestione (decisione 1554 (4)): il credito di una gestione
 *   copre solo lo scaduto della sua, e la nota si mostra solo se ogni gestione copre il suo. Il server lo dice con il credito netto: è il credito meno
 *   lo scaduto solo quando nessuna gestione resta indietro (Anna, € 500,00 sull'ordinaria e € 300,00 scaduti sui lavori: netto € 500,00, niente nota).
 *   Senza il credito netto vale il confronto di prima;
 * - rate non ancora richieste: si pagano quando lo studio le emette;
 * - altrimenti niente.
 */
export type NotaDelGiorno = { tipo: 'segno'; rata: string } | { tipo: 'credito' } | { tipo: 'non_emesse' } | null;

export function notaDelGiorno(punto: RataNelGrafico, credito: number, scaduto: number, creditoNetto?: number | null): NotaDelGiorno {
    const parti = punto.parti ?? [];
    if (parti.length > 1 && new Set(parti.map((p) => segno(p.stato))).size > 1) {
        const grave = parti.find((p) => p.stato === punto.stato) ?? parti[0];

        return { tipo: 'segno', rata: grave.titolo };
    }

    if (parti.some((p) => p.stato === 'scaduta') && copreLoScaduto(credito, scaduto, creditoNetto)) {
        return { tipo: 'credito' };
    }

    if (parti.some((p) => p.stato === 'non_emessa')) {
        return { tipo: 'non_emesse' };
    }

    return null;
}

/**
 * Il credito copre lo scaduto in ogni gestione (decisioni 1525 (2) e 1554 (4)). Il credito netto è la somma, gestione per gestione, del credito meno lo
 * scaduto, mai sotto zero: è uguale al credito meno lo scaduto solo se ogni gestione copre il suo.
 */
export function copreLoScaduto(credito: number, scaduto: number, creditoNetto?: number | null): boolean {
    if (credito <= 0 || scaduto <= 0 || credito < scaduto) {
        return false;
    }

    return creditoNetto === undefined || creditoNetto === null || creditoNetto === credito - scaduto;
}

/** Le chiavi della riga dello stato di una rata, con i loro valori (le cifre le scrive il componente). */
export type PezzoDelloStato =
    | { chiave: 'pagata_il'; giorno: string }
    | { chiave: 'scaduta_da'; giorni: number }
    | { chiave: 'stato'; stato: StatoRata }
    | { chiave: 'versati'; importo: number }
    | { chiave: 'da_pagare'; importo: number }
    | { chiave: 'coperta' }
    | { chiave: 'dal_credito'; importo: number };

/**
 * La riga dello stato di una rata, a pezzi: «pagata il 28/06/2026»; «non ancora richiesta · € 6,62 versati»; «scaduta da 30 giorni»;
 * «pagata in parte · € 40,00 versati · € 60,00 da pagare». I versati e il resto solo quando ci sono e la rata non è pagata.
 *
 * Il credito degli anni prima già nella rata (decisione 1537 (2)): la rata che ha pagato tutta, a € 0,00, dice «coperta dal tuo credito» al posto di
 * «pagata» (non ancora richiesta: «non ancora richiesta · coperta dal tuo credito»; con il credito che avanza: «a credito · coperta dal tuo
 * credito»); quella che ne ha pagato una parte aggiunge «€ 17,00 già scalati dal tuo credito».
 */
export function pezziDelloStato(parte: ParteDelPunto): PezzoDelloStato[] {
    const pezzi: PezzoDelloStato[] = [];
    const dalCredito = parte.dal_credito ?? 0;
    const coperta = dalCredito > 0 && parte.importo === 0;
    if (coperta && parte.stato === 'pagata') {
        pezzi.push({ chiave: 'coperta' });

        return pezzi;
    }
    if (parte.stato === 'pagata' && parte.pagata_il) {
        pezzi.push({ chiave: 'pagata_il', giorno: parte.pagata_il });
    } else if (parte.stato === 'scaduta' && parte.giorni_ritardo !== null && parte.giorni_ritardo > 0) {
        pezzi.push({ chiave: 'scaduta_da', giorni: parte.giorni_ritardo });
    } else {
        pezzi.push({ chiave: 'stato', stato: parte.stato });
    }

    if (parte.stato !== 'pagata' && parte.stato !== 'credito' && parte.versato > 0) {
        pezzi.push({ chiave: 'versati', importo: parte.versato });
        if (parte.stato !== 'non_emessa' && parte.residuo > 0) {
            pezzi.push({ chiave: 'da_pagare', importo: parte.residuo });
        }
    }
    if (coperta) {
        pezzi.push({ chiave: 'coperta' });
    } else if (dalCredito > 0) {
        pezzi.push({ chiave: 'dal_credito', importo: dalCredito });
    }

    return pezzi;
}
