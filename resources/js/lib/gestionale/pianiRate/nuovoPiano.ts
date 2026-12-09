// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Perché «Nuovo piano rate» è spento nell'elenco dei piani di un esercizio: i piani rate nascono solo nell'esercizio in corso (decisione 1081, riga P01).
 * La frase è quella che il server dà al salvataggio (`PianoRateController::fraseDelPianoNuovo`), con il nome e lo stato in parole come
 * `Esercizio::nomeEStato()`. Null nell'esercizio in corso, dove il pulsante resta acceso, e quando la pagina non dice lo stato: allora decide il server.
 */
export function motivoDelNuovoPianoSpento(esercizio: { nome?: string; stato?: string } | null | undefined): string | null {
    if (!esercizio?.stato || esercizio.stato === 'aperto') {
        return null;
    }

    return `I piani rate si creano nell'anno in corso: l'esercizio «${esercizio.nome}», ${esercizio.stato}, non ne riceve di nuovi.`;
}
