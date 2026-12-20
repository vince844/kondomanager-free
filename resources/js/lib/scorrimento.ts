// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scorrimento della pagina dopo un'azione, rispettando chi ha chiesto al sistema meno movimento (`prefers-reduced-motion`): lì si salta, senza
 * l'animazione.
 *
 * - `portaInVista`: «E altri N» nella pagina «Da fare» (decisione 1463). Quando l'elenco riletto arriva, la pagina torna all'inizio dell'elenco, ma solo se
 *   si era più in basso: chi vede già l'inizio non si sente spostare. Nessuna barra in alto è fissa (il menu in alto scorre con la pagina), quindi l'inizio
 *   dell'elenco va al bordo della finestra.
 * - `scorriInCima`: una scheda della barra in basso sul telefono (decisione 1464), come nel gestionale (1420): la scheda nuova si legge dall'inizio.
 */

/** Vero se il sistema chiede meno movimento. */
export function menoMovimento(): boolean {
    return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/** Porta l'elemento in cima alla finestra, se la pagina è più in basso del suo inizio. Dice se ha scorso. */
export function portaInVista(elemento: HTMLElement | null | undefined): boolean {
    if (!elemento || elemento.getBoundingClientRect().top >= 0) return false;
    elemento.scrollIntoView({ behavior: menoMovimento() ? 'auto' : 'smooth', block: 'start' });

    return true;
}

/** Porta la pagina in cima: la finestra e, nel telaio con il menu di lato, la colonna che scorre (`[scroll-region]`). */
export function scorriInCima(): void {
    const comportamento: ScrollBehavior = menoMovimento() ? 'auto' : 'smooth';
    if (typeof window.scrollTo === 'function') window.scrollTo({ top: 0, behavior: comportamento });
    document.querySelectorAll<HTMLElement>('[scroll-region]').forEach((colonna) => {
        if (colonna.scrollTop > 0 && typeof colonna.scrollTo === 'function') colonna.scrollTo({ top: 0, behavior: comportamento });
    });
}
