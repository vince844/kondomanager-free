// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { Directive } from 'vue';

/**
 * Una barra che si scorre di lato (linguette, schede) e non ci sta tutta: dove c'è altro da vedere il contenuto sfuma, invece di finire con una parola
 * tagliata a metà. Si usa come direttiva sull'elemento che scorre: `<nav v-sfuma-ai-bordi class="overflow-x-auto …">`.
 *
 * - `data-sfuma` dice da che parte («sinistra», «destra», «entrambi»); senza niente da scorrere non c'è, e la barra resta com'è. L'aspetto sta in
 *   `css/app.css`: sfuma il contenuto, il bordo della barra resta intero.
 * - La sfumatura è larga quanto ciò che resta nascosto, fino a 44 px: se mancano pochi pixel non copre una parola che si legge già.
 * - Quando la pagina si apre, la voce scelta si porta nella parte che si vede; un tocco su una voce coperta a metà la scopre tutta.
 */
const MARGINE = 44;
const VOCE_SCELTA = '[aria-pressed="true"], [aria-selected="true"], [aria-current="page"]';

interface Stato {
    aggiorna: () => void;
    clic: (e: Event) => void;
    osserva: ResizeObserver | null;
}
const stati = new WeakMap<HTMLElement, Stato>();

export function doveSfuma(barra: Pick<HTMLElement, 'scrollLeft' | 'scrollWidth' | 'clientWidth'>): '' | 'sinistra' | 'destra' | 'entrambi' {
    const resto = barra.scrollWidth - barra.clientWidth;
    if (resto <= 1) return '';
    const sinistra = barra.scrollLeft > 1;
    const destra = barra.scrollLeft < resto - 1;
    return sinistra && destra ? 'entrambi' : sinistra ? 'sinistra' : 'destra';
}

/** Quanto deve scorrere la barra perché la voce si veda tutta, fuori dalla sfumatura. */
export function scorriFinoA(barra: HTMLElement, voce: HTMLElement): number {
    const b = barra.getBoundingClientRect();
    const v = voce.getBoundingClientRect();
    if (v.left < b.left + MARGINE) return Math.max(0, barra.scrollLeft - (b.left + MARGINE - v.left));
    if (v.right > b.right - MARGINE) return barra.scrollLeft + (v.right - b.right + MARGINE);
    return barra.scrollLeft;
}

function segna(barra: HTMLElement): void {
    const dove = doveSfuma(barra);
    if (!dove) {
        delete barra.dataset.sfuma;
        return;
    }
    const larga = (nascosto: number) => `${Math.min(MARGINE, Math.max(0, Math.round(nascosto)))}px`;
    barra.dataset.sfuma = dove;
    barra.style.setProperty('--sfuma-sinistra', larga(barra.scrollLeft));
    barra.style.setProperty('--sfuma-destra', larga(barra.scrollWidth - barra.clientWidth - barra.scrollLeft));
}

export const vSfumaAiBordi: Directive<HTMLElement> = {
    mounted(barra) {
        const aggiorna = () => segna(barra);
        const clic = (e: Event) => {
            const voce = (e.target as HTMLElement | null)?.closest<HTMLElement>('button, a');
            if (!voce || barra.scrollWidth <= barra.clientWidth + 1) return;
            barra.scrollTo?.({ left: scorriFinoA(barra, voce), behavior: 'smooth' });
        };
        const osserva = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(aggiorna);
        barra.addEventListener('scroll', aggiorna, { passive: true });
        barra.addEventListener('click', clic);
        osserva?.observe(barra);
        stati.set(barra, { aggiorna, clic, osserva });

        const scelta = barra.querySelector<HTMLElement>(VOCE_SCELTA);
        if (scelta && barra.scrollWidth > barra.clientWidth + 1) barra.scrollLeft = scorriFinoA(barra, scelta);
        aggiorna();
    },
    updated(barra) {
        segna(barra);
    },
    unmounted(barra) {
        const stato = stati.get(barra);
        if (!stato) return;
        barra.removeEventListener('scroll', stato.aggiorna);
        barra.removeEventListener('click', stato.clic);
        stato.osserva?.disconnect();
        stati.delete(barra);
    },
};
