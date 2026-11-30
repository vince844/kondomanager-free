// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La pagina si monta quando la lingua è arrivata (Code 188 e 885). Il file della lingua si carica a parte: montata subito, la pagina mostrava le chiavi al
 * posto del testo, e ciò che si legge una volta sola (un titolo preso nello script, il nome di un campo per i lettori di schermo) restava una chiave.
 *
 * Si dà il risultato a `onLoad` di `laravel-vue-i18n`. Se il file non arriva, dopo la riserva la pagina si monta lo stesso, come prima, invece di restare
 * bianca. Si monta una volta sola; il montaggio parte dopo che `onLoad` è tornato, quando il plugin ha finito di installarsi.
 */
export function montaDopoLaLingua(monta: () => void, riservaMs = 3000): () => void {
    let montata = false;
    const unaVolta = () => {
        if (montata) return;
        montata = true;
        clearTimeout(riserva);
        monta();
    };
    const riserva = setTimeout(unaVolta, riservaMs);

    return () => queueMicrotask(unaVolta);
}
