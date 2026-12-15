// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La causale di una riga di fattura: fino a 1000 caratteri, come `<Descrizione>` di `DettaglioLinee` nella fattura elettronica (Coda 1093). Il campo
 * non taglia il testo: una causale più lunga, scritta o venuta da un XML, resta intera, e sotto il campo una frase dice quanti caratteri ha. La convalida
 * la rifiuta con la stessa misura.
 */
export const CAUSALE_RIGA_MASSIMA = 1000;

const conIPunti = (n: number): string => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

/** La frase sotto il campo quando la causale è troppo lunga; nulla quando va bene. */
export function fraseCausaleTroppoLunga(testo: string | null | undefined): string | null {
    // Senza gli spazi ai bordi, come la convalida (Laravel li toglie prima di contare).
    const caratteri = [...(testo ?? '').trim()].length;
    if (caratteri <= CAUSALE_RIGA_MASSIMA) {
        return null;
    }

    return `La causale della riga può avere al massimo ${conIPunti(CAUSALE_RIGA_MASSIMA)} caratteri: questa ne ha ${conIPunti(caratteri)}.`;
}

/**
 * La causale di un addebito: 245 caratteri, perché la scrittura le mette davanti «Addebito: » e la causale del giornale ne tiene 255 (lente «decide
 * l'amministratore» della chiusura della 1.13.0-beta.4, R3). La convalida e il campo usano la stessa misura.
 */
export const CAUSALE_ADDEBITO_MASSIMA = 245;

/**
 * La causale proposta da una spesa (la riga della fattura, fino a 1000 caratteri, e l'unità): se è più lunga dei 245 dell'addebito si accorcia la riga e
 * finisce con «…», con l'unità in fondo, come la proposta del piano (`AddebitiController::causaleDellaQuota`). L'amministratore la vede e la cambia.
 */
export function causaleDellAddebitoDallaSpesa(descrizione: string | null | undefined, unita: string | null | undefined): string {
    const riga = (descrizione ?? '').trim() || 'Spesa';
    const fine = unita ? `, ${unita}` : '';
    const caratteri = [...riga];
    const spazio = Math.max(1, CAUSALE_ADDEBITO_MASSIMA - [...fine].length);
    if (caratteri.length <= spazio) {
        return riga + fine;
    }

    return caratteri.slice(0, spazio - 1).join('').trimEnd() + '…' + fine;
}
