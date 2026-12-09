// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Nuovo piano rate» si spegne fuori dall'esercizio in corso (decisione 1081, riga P01; 1.13.0-beta.2), con la frase che il server dà al
 * salvataggio (`PianoRateController::fraseDelPianoNuovo`): «I piani rate si creano nell'anno in corso: l'esercizio «Esercizio anno 2026», terminato, non
 * ne riceve di nuovi.»
 *
 * Che cosa non copre: il rifiuto del server, che prova `tests/Feature/Gestionale/Esercizi/` con la riga P01.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { motivoDelNuovoPianoSpento } from './nuovoPiano';

describe('«Nuovo piano rate» fuori dall\'esercizio in corso', () => {
    test('nell\'esercizio in corso il pulsante resta acceso', () => {
        expect(motivoDelNuovoPianoSpento({ nome: 'Esercizio anno 2027', stato: 'aperto' })).toBeNull();
    });

    test('nel terminato, nell\'approvato e nel bloccato: spento, con il nome e lo stato in parole', () => {
        expect(motivoDelNuovoPianoSpento({ nome: 'Esercizio anno 2026', stato: 'terminato' }))
            .toBe('I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio anno 2026», terminato, non ne riceve di nuovi.');
        expect(motivoDelNuovoPianoSpento({ nome: 'Esercizio 2025', stato: 'approvato' }))
            .toBe('I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio 2025», approvato, non ne riceve di nuovi.');
        expect(motivoDelNuovoPianoSpento({ nome: 'Esercizio 2024', stato: 'bloccato' })).toContain('«Esercizio 2024», bloccato');
    });

    test('la stessa frase del server, pezzo per pezzo', () => {
        const server = readFileSync(resolve(process.cwd(), 'app/Http/Controllers/Gestionale/PianiRate/PianoRateController.php'), 'utf8');
        expect(server).toContain('return \'I piani rate si creano nell\\\'anno in corso: l\\\'esercizio \' . $esercizio->nomeEStato() . \', non ne riceve di nuovi.\';');
    });
});
