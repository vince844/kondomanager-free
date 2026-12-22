// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le date che si digitano (`VueDatePicker` con `text-input`): entrando nel campo la data scritta si seleziona, così scrivendo la nuova la sostituisce.
 * Senza, il testo si accodava («15/12/202630/06/2026») e la data restava quella di prima, senza dirlo.
 *
 * Va su `@focus`. L'opzione `selectOnFocus` della libreria non basta: seleziona subito, e il clic che ha dato il fuoco rimette il cursore dopo. Qui si aspetta
 * che il clic abbia finito; un secondo clic nel campo mette il cursore dove serve, per correggere una cifra sola.
 */
export function selezionaLaData(): void {
    setTimeout(() => {
        const campo = document.activeElement;
        if (campo instanceof HTMLInputElement && campo.classList.contains('dp__input')) campo.select();
    }, 0);
}
