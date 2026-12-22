// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Quanto spazio vuole la linea del tempo delle rate per stare in orizzontale (Coda 1212). Ogni giorno ha una colonna, larga almeno quanto la sua data e il
 * suo importo: se la scheda è più stretta, la linea va in verticale, come sul telefono. Il caso: 13 scadenze da € 46,07 vogliono 608 px; su un tablet la
 * scheda ne ha 387, e le date si accavallavano. In verticale, sopra i 640 px di schermo, da sette date in su le colonne sono due: tredici righe una sotto
 * l'altra allungavano la scheda e lasciavano un vuoto sotto l'assemblea.
 *
 * Conta la scheda, non lo schermo: è la stessa linea nella Casa, accanto all'assemblea, e in «La mia posizione», larga quanto la pagina.
 */

/** Le larghezze a video dei caratteri di un importo a 12 px, misurate nel portale (Instrument Sans, cifre a larghezza fissa). */
const LARGHEZZE: Record<string, number> = { '€': 8.4, ' ': 2.4, ' ': 2.4, '.': 3.1, ',': 3.1, '-': 6.1 };
const LARGHEZZA_DI_UNA_CIFRA = 7.2;
/** «05/01» a 13 px. */
const LARGHEZZA_DELLA_DATA = 37;
/** L'aria fra una colonna e l'altra. */
const ARIA = 4;

/** Lo spazio che vuole la linea orizzontale, in px, dagli importi già scritti («€ 46,07»): colonne tutte uguali, larghe quanto la più larga. */
export function larghezzaDellaLinea(importi: ReadonlyArray<string>): number {
    const colonna = importi.reduce((massima, importo) => {
        const larga = [...importo].reduce((somma, carattere) => somma + (LARGHEZZE[carattere] ?? LARGHEZZA_DI_UNA_CIFRA), 0);

        return Math.max(massima, larga);
    }, LARGHEZZA_DELLA_DATA);

    return Math.ceil(importi.length * (colonna + ARIA));
}

interface Soglia {
    minimo: number;
    orizzontale: string;
    verticale: string;
}

/** Le classi sono scritte per esteso: Tailwind le legge dal file. Sotto i 640 px di schermo la linea è sempre verticale. */
const SOGLIE: ReadonlyArray<Soglia> = [
    { minimo: 300, orizzontale: 'sm:@min-[300px]:grid', verticale: 'sm:@min-[300px]:hidden' },
    { minimo: 360, orizzontale: 'sm:@min-[360px]:grid', verticale: 'sm:@min-[360px]:hidden' },
    { minimo: 420, orizzontale: 'sm:@min-[420px]:grid', verticale: 'sm:@min-[420px]:hidden' },
    { minimo: 480, orizzontale: 'sm:@min-[480px]:grid', verticale: 'sm:@min-[480px]:hidden' },
    { minimo: 540, orizzontale: 'sm:@min-[540px]:grid', verticale: 'sm:@min-[540px]:hidden' },
    { minimo: 600, orizzontale: 'sm:@min-[600px]:grid', verticale: 'sm:@min-[600px]:hidden' },
    { minimo: 640, orizzontale: 'sm:@min-[640px]:grid', verticale: 'sm:@min-[640px]:hidden' },
    { minimo: 690, orizzontale: 'sm:@min-[690px]:grid', verticale: 'sm:@min-[690px]:hidden' },
    { minimo: 760, orizzontale: 'sm:@min-[760px]:grid', verticale: 'sm:@min-[760px]:hidden' },
    { minimo: 840, orizzontale: 'sm:@min-[840px]:grid', verticale: 'sm:@min-[840px]:hidden' },
    { minimo: 940, orizzontale: 'sm:@min-[940px]:grid', verticale: 'sm:@min-[940px]:hidden' },
    { minimo: 1080, orizzontale: 'sm:@min-[1080px]:grid', verticale: 'sm:@min-[1080px]:hidden' },
    { minimo: 1240, orizzontale: 'sm:@min-[1240px]:grid', verticale: 'sm:@min-[1240px]:hidden' },
];

/** Da quante date la linea verticale va su due colonne, fuori dal telefono. */
const DATE_PER_DUE_COLONNE = 7;

/** Le classi delle due linee: da quale larghezza della scheda si vede quella orizzontale. Se non basta la più larga, resta la verticale. */
export function classiDellaLinea(importi: ReadonlyArray<string>): { orizzontale: string; verticale: string } {
    const serve = larghezzaDellaLinea(importi);
    const soglia = SOGLIE.find((s) => s.minimo >= serve);

    const colonne = importi.length >= DATE_PER_DUE_COLONNE ? 'sm:columns-2 sm:gap-x-6' : '';

    return { orizzontale: soglia?.orizzontale ?? '', verticale: [colonne, soglia?.verticale ?? ''].filter(Boolean).join(' ') };
}
