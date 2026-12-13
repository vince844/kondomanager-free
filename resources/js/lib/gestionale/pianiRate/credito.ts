// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il credito su una quota rata ha due forme, non una — Coda 69.
 *
 * `PianiRateShow.vue` riconosceva solo il saldo iniziale/anticipo a importo negativo, ignorando lo
 * strapagamento (`importo_pagato > importo`): la seconda forma che
 * `RataQuote::getCreditoDisponibileAttribute()` (app/Models/Gestionale/RataQuote.php) riconosce dalla
 * beta.9. Le funzioni qui sotto ricalcano esattamente quella formula, così la pagina non ne tiene
 * più una copia propria destinata a scollarsi dal motore.
 *
 * Tutti gli importi sono in **centesimi interi**, come il payload che arriva dal server — vedi
 * `PianoRateQuoteService::quotePerAnagrafica()`/`quotePerImmobile()`, che non li divide mai per 100.
 */

export interface RataConCredito {
    importo: number;
    importo_pagato?: number | null;
    riportato?: number | null;
}

export interface RataConStatoEImporto {
    stato: string;
    importo: number;
    importo_pagato?: number | null;
    /** La parte che la chiusura dell'esercizio ha portato nel nuovo: il server la manda a parte, e `importo_pagato` è il versato davvero. */
    riportato?: number | null;
    /** La parte di `importo_pagato` che non è denaro: il credito arrivato (più), o usato e rimborsato (meno). Manca quando è zero. */
    credito_mosso?: number | null;
}

/**
 * Ricalca `RataQuote::getCreditoDisponibileAttribute()`:
 * - importo negativo (saldo iniziale/anticipo): credito = residuo non consumato del valore assoluto;
 * - importo positivo: credito = eccedenza versata oltre il dovuto (lo strapagamento).
 * Non scende mai sotto zero.
 */
export function creditoDisponibileCents(importoCents: number, importoPagatoCents: number): number {
    if (importoCents < 0) {
        return Math.max(0, Math.abs(importoCents) - Math.abs(importoPagatoCents));
    }
    return Math.max(0, importoPagatoCents - importoCents);
}

export function haCreditoDisponibile(rata: RataConCredito): boolean {
    return creditoDisponibileCents(rata.importo, (rata.importo_pagato ?? 0) + (rata.riportato ?? 0)) > 0;
}

/**
 * Quanto è stato pagato su questa rata, con il denaro o con un credito — non quanto valeva sulla carta. Per il solo denaro: {@see denaroDellaRataCents()}.
 *
 * Il bug era qui: per una rata `'pagata'` la pagina sommava l'importo teorico invece di
 * `importo_pagato`. Per una rata pagata esattamente i due coincidono, quindi il caso comune non
 * cambiava; per una rata strapagata l'incassato risultava sotto di esattamente l'eccedenza.
 */
export function versatoRataCents(rata: RataConStatoEImporto): number {
    if (rata.stato === 'pagata' || rata.stato === 'parzialmente_pagata' || rata.stato === 'riportata') {
        return rata.importo_pagato ?? 0;
    }
    return 0;
}

/**
 * Il pagato della rata per il conto del saldo — Coda 1044 (1.13.0-beta.3): `importo_pagato` com'è, di qualunque segno e in qualunque stato.
 *
 * Usare un credito scrive due volte: + € 50,00 sulla rata che paga e − € 50,00 sulla riga a credito. Contando solo il primo, chi ha rate per € 450,00
 * e un credito di € 50,00 (€ 400,00 in tutto) risultava a «Deve € 350,00» dopo averlo usato; deve ancora € 400,00.
 * Non si guarda lo stato: chi ha due unità nella stessa rata ha una cifra sola, la somma, che può essere negativa su una rata da pagare (il credito di
 * un'unità usato) o positiva su una rata a credito (i contanti dell'altra unità).
 */
export function pagatoPerIlSaldoCents(rata: RataConStatoEImporto): number {
    return rata.stato === 'annullata' ? 0 : (rata.importo_pagato ?? 0);
}

/**
 * Il denaro entrato per questa rata: il pagato senza la parte mossa dal credito, che il server legge dai pagamenti (`credito_mosso`). Un credito usato o
 * rimborsato non è denaro entrato, nemmeno quando viene da un altro piano o ci va.
 */
export function denaroDellaRataCents(rata: RataConStatoEImporto): number {
    return rata.stato === 'annullata' ? 0 : Math.max(0, (rata.importo_pagato ?? 0) - (rata.credito_mosso ?? 0));
}

/** Quanto della rata è passato nel nuovo esercizio con la chiusura: qui non si deve più, e non è un incasso (1.13.0-beta.3). */
export function riportatoRataCents(rata: RataConStatoEImporto): number {
    return rata.riportato ?? 0;
}
