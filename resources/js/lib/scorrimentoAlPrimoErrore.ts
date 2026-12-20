// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { nextTick } from 'vue';

export interface OpzioniScorrimentoErrore {
    /** Contenitore in cui cercare i campi (predefinito: `document`). */
    contenitore?: ParentNode | null;
    /** Associazione chiave errore → selettore CSS quando l'id del campo non coincide con il nome della chiave. */
    mappaCampi?: Record<string, string>;
}

// `:not(.hidden)`: il campo file che sta nascosto dietro un pulsante non si può né raggiungere né portare in vista.
const SELETTORE_FOCALIZZABILE =
    'input:not([disabled]):not([type="hidden"]):not(.hidden), textarea:not([disabled]), select:not([disabled]), button:not([disabled]), a[href], [contenteditable="true"], [tabindex]:not([tabindex="-1"])';

/**
 * I menu `vue-select` si portano in vista e basta: il loro campo di ricerca, appena riceve il cursore, apre la lista e copre
 * proprio il messaggio d'errore; e con qualcosa già scelto il primo controllo è la «×» che toglie la scelta.
 */
const MENU_SENZA_CURSORE = '.v-select';

function escapeCss(valore: string): string {
    if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
        return CSS.escape(valore);
    }

    return valore.replace(/([^\w-])/g, '\\$1');
}

function eFocalizzabile(el: HTMLElement): boolean {
    if ((el as HTMLButtonElement).disabled) {
        return false;
    }

    const tag = el.tagName;
    if (tag === 'INPUT') {
        return (el as HTMLInputElement).type !== 'hidden';
    }
    if (tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'BUTTON') {
        return true;
    }
    if (tag === 'A' && el.hasAttribute('href')) {
        return true;
    }
    if (el.isContentEditable || el.getAttribute('contenteditable') === 'true') {
        return true;
    }

    const tabindex = el.getAttribute('tabindex');
    return tabindex !== null && tabindex !== '-1';
}

function trovaElementoFocalizzabile(el: HTMLElement): HTMLElement | null {
    if (eFocalizzabile(el)) {
        return el;
    }

    const editor = el.querySelector<HTMLElement>('[contenteditable="true"]');
    if (editor) {
        return editor;
    }

    const discendente = el.querySelector<HTMLElement>(SELETTORE_FOCALIZZABILE);
    if (discendente) {
        return discendente;
    }

    if (el.hasAttribute('data-errore') && el.parentElement) {
        return el.parentElement.querySelector<HTMLElement>(SELETTORE_FOCALIZZABILE);
    }

    return null;
}

function trovaElementoPerChiave(
    radice: ParentNode,
    chiave: string,
    mappaCampi?: Record<string, string>,
): HTMLElement | null {
    const base = chiave.split('.')[0];
    const selettoreMappato = mappaCampi?.[chiave] ?? mappaCampi?.[base];
    if (selettoreMappato) {
        const mappato = radice.querySelector<HTMLElement>(selettoreMappato);
        if (mappato) {
            return mappato;
        }
    }

    const candidatiChiave = base !== chiave ? [chiave, base] : [chiave];
    for (const nome of candidatiChiave) {
        const sicuro = escapeCss(nome);
        const perId = radice.querySelector<HTMLElement>(`#${sicuro}`);
        if (perId) {
            return perId;
        }
        const perName = radice.querySelector<HTMLElement>(`[name="${sicuro}"]`);
        if (perName) {
            return perName;
        }
        const perErrore = radice.querySelector<HTMLElement>(`[data-errore="${sicuro}"]`);
        if (perErrore) {
            return perErrore;
        }
    }

    return null;
}

function ordinaPerPosizioneDom(elementi: HTMLElement[]): HTMLElement[] {
    return elementi.sort((a, b) => {
        if (a === b) {
            return 0;
        }
        const posizione = a.compareDocumentPosition(b);
        if (posizione & Node.DOCUMENT_POSITION_FOLLOWING) {
            return -1;
        }
        if (posizione & Node.DOCUMENT_POSITION_PRECEDING) {
            return 1;
        }
        return 0;
    });
}

/**
 * Porta in vista il primo campo con errore (in ordine di pagina) e vi posiziona il cursore.
 *
 * Usa `scrollIntoView({ block: 'center' })` così funziona sia con il menu in alto (scorrimento
 * della finestra) sia con il menu a lato (scorrimento del contenitore `[scroll-region]`),
 * su computer e al telefono, restando lontano sia dalla barra in alto sia da «Salva» in basso.
 * `focus({ preventScroll: true })` evita che il focus interrompa lo scorrimento fluido.
 */
export async function scorriAlPrimoErrore(
    errors: Record<string, string | undefined> | null | undefined,
    opzioni?: OpzioniScorrimentoErrore,
): Promise<HTMLElement | null> {
    await nextTick();

    if (typeof document === 'undefined' || !errors) {
        return null;
    }

    const chiavi = Object.keys(errors).filter((k) => Boolean(errors[k]));
    if (chiavi.length === 0) {
        return null;
    }

    const radice: ParentNode = opzioni?.contenitore ?? document;
    const candidati: HTMLElement[] = [];

    for (const chiave of chiavi) {
        const elemento = trovaElementoPerChiave(radice, chiave, opzioni?.mappaCampi);
        if (elemento && !candidati.includes(elemento)) {
            candidati.push(elemento);
        }
    }

    if (candidati.length === 0) {
        const messaggioVisibile = Array.from(radice.querySelectorAll<HTMLElement>('[data-errore], p.text-red-600')).find(
            (el) => Boolean(el.textContent?.trim()) && el.style.display !== 'none' && el.parentElement?.style.display !== 'none',
        );
        if (messaggioVisibile) {
            candidati.push(messaggioVisibile);
        }
    }

    if (candidati.length === 0) {
        return null;
    }

    ordinaPerPosizioneDom(candidati);
    const bersaglio = candidati[0];
    const focalizzabile = trovaElementoFocalizzabile(bersaglio);
    const elementoDaFocalizzare = focalizzabile?.closest(MENU_SENZA_CURSORE) ? null : focalizzabile;

    let elementoDaScorrere: HTMLElement = elementoDaFocalizzare ?? bersaglio;
    // Un campo file nascosto (`sr-only` o `hidden`) non si vede: si porta in vista la sua etichetta.
    const nascosto = elementoDaScorrere.classList.contains('sr-only') || elementoDaScorrere.classList.contains('hidden');
    if (nascosto && elementoDaScorrere.id) {
        const etichettaVisibile = radice.querySelector<HTMLElement>(`label[for="${escapeCss(elementoDaScorrere.id)}"]`);
        if (etichettaVisibile) {
            elementoDaScorrere = etichettaVisibile;
        }
    }

    const riduciMovimento =
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (typeof elementoDaScorrere.scrollIntoView === 'function') {
        elementoDaScorrere.scrollIntoView({
            behavior: riduciMovimento ? 'auto' : 'smooth',
            block: 'center',
            inline: 'nearest',
        });
    }

    if (elementoDaFocalizzare && typeof elementoDaFocalizzare.focus === 'function') {
        elementoDaFocalizzare.focus({ preventScroll: true });
    }

    return elementoDaFocalizzare ?? elementoDaScorrere;
}
