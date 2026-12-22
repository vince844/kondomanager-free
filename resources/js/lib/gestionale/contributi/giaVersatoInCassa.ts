// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La cassa segue il già versato dichiarato «ancora fermo» (Coda 1234, decisioni 1696 e 1705).
 *
 * La regola è quella del server (`GiaVersatoInCassa` e `ContributoVersatoController::portaInCassa`): i soldi di una voce in una cassa sono la somma delle
 * righe «registrata in cassa» di tutti i suoi esercizi, e «Salva» scrive la differenza con ciò che è già entrato. Qui serve a dirlo prima di salvare.
 */

/** Una cassa con del già versato della voce, come la manda la pagina. Importi in centesimi. */
export interface CassaDellaVoce {
    cassa_id: number;
    nome: string;
    saldo_cents: number;
    /** Quanto della voce è entrato nella cassa, a giornale. */
    accreditato: number;
    /** Quanto ne dichiarano le righe salvate, di tutti gli esercizi. */
    dichiarato: number;
    /** La parte di `dichiarato` di righe che questo salvataggio non tocca: quelle degli altri esercizi. */
    altri: number;
}

export interface MovimentoDellaCassa {
    cassa_id: number;
    nome: string;
    da: number;
    a: number;
    movimento: number;
}

/** Le casse già diverse dal già versato salvato: `di_piu` positivo se la cassa ha troppo, negativo se le manca. */
export function casseDiverse(inCassa: CassaDellaVoce[]): (CassaDellaVoce & { di_piu: number })[] {
    return inCassa.filter((c) => c.accreditato !== c.dichiarato).map((c) => ({ ...c, di_piu: c.accreditato - c.dichiarato }));
}

/**
 * Che cosa farà «Salva» alle casse, con il totale scritto adesso nella pagina. `cassaId` è la cassa della risposta «ancora fermi», nulla con un'altra
 * risposta: allora le righe della pagina non contano per nessuna cassa.
 */
export function movimentiDelSalvataggio(
    inCassa: CassaDellaVoce[],
    casse: { id: number; nome: string; saldo_cents: number }[],
    cassaId: number | null,
    versato: number,
): MovimentoDellaCassa[] {
    const scelta = casse.find((c) => c.id === cassaId);
    const tutte = scelta && !inCassa.some((c) => c.cassa_id === scelta.id)
        ? [...inCassa, { cassa_id: scelta.id, nome: scelta.nome, saldo_cents: scelta.saldo_cents, accreditato: 0, dichiarato: 0, altri: 0 }]
        : inCassa;
    return tutte
        .map((c) => {
            const movimento = c.altri + (c.cassa_id === cassaId ? versato : 0) - c.accreditato;
            return { cassa_id: c.cassa_id, nome: c.nome, da: c.saldo_cents, a: c.saldo_cents + movimento, movimento };
        })
        .filter((m) => m.movimento !== 0);
}
