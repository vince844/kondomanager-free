// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le card «Nelle segnalazioni» e «Nelle comunicazioni» delle pagine «Allegati» e «Commenti» (decisione 971): sono le voci
 * del gruppo «Dove» del menu «Filtri», scelte da sole, come una card di categoria nei documenti sceglie quella categoria
 * da sola nel suo menu. Le voci degli altri gruppi restano.
 */
export const VOCI_DOVE = ['segnalazioni', 'comunicazioni'] as const;

export type VoceDove = (typeof VOCI_DOVE)[number];

function eDove(voce: string): voce is VoceDove {
    return (VOCI_DOVE as readonly string[]).includes(voce);
}

/** La voce «Dove» accesa da sola nel menu, cioè la card accesa; `null` se nessuna o tutte e due. */
export function doveDaSola(voci: string[]): VoceDove | null {
    const dove = voci.filter(eDove);
    return dove.length === 1 ? dove[0] : null;
}

/**
 * Le voci del menu dopo un clic sulla card di una voce «Dove»: se era accesa da sola si spegne, altrimenti resta lei sola
 * nel gruppo. `null` quando il menu resta vuoto, così il parametro esce dall'indirizzo.
 */
export function vociDopoLaCard(voci: string[], voce: VoceDove): string[] | null {
    const altre = voci.filter((v) => !eDove(v));
    const prossime = doveDaSola(voci) === voce ? altre : [...altre, voce];
    return prossime.length > 0 ? prossime : null;
}
