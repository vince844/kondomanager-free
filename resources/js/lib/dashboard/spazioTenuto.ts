// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un filtro dentro una card che accorcia l'elenco: se la pagina diventa più corta di dove si è arrivati scorrendo, il browser la fa
 * risalire, e il pulsante appena premuto scappa verso il basso (decisione 1054). Sotto la card resta allora lo spazio che manca, e non
 * di più: la pagina finisce esattamente al fondo dello schermo e niente si muove; la card resta compatta. Con un elenco che si
 * allunga, o se la pagina basta, non resta niente.
 */
export type MisureDellaPagina = {
    /** Dove arrivava il fondo dello schermo prima del filtro: lo scorrimento più l'altezza della finestra. */
    fondoVisibile: number;
    /** L'altezza della pagina dopo il filtro, senza spazio tenuto. */
    altezzaPagina: number;
};

/** Lo spazio da tenere sotto la card, in pixel; 0 se non serve. */
export function spazioDaTenere({ fondoVisibile, altezzaPagina }: MisureDellaPagina): number {
    // Senza misure (una pagina non ancora disegnata) non si tiene niente.
    if (altezzaPagina <= 0) return 0;

    return Math.max(0, Math.ceil(fondoVisibile - altezzaPagina));
}
