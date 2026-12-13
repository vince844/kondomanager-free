// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * La finestra di «Ricordamelo» dice che cosa resta nell'agenda quando il promemoria è un evento a parte: la scadenza per i compiti che ne hanno una; per la
 * segnalazione e il bonifico segnalato, che una scadenza non hanno, il giorno da cui aspettano.
 */
import { describe, expect, test } from 'vitest';
import { fraseDelPromemoriaAParte, rigaDelRegistroDelCompito, testoDelGestoDelCompito, vociDelMenu } from './risposteDelCompito';

describe('la frase del promemoria a parte', () => {
    test('la segnalazione e il bonifico segnalato non parlano di una scadenza', () => {
        expect(fraseDelPromemoriaAParte('segnalazione_guasto')).toBe('La segnalazione resta aperta dal giorno in cui è arrivata: il promemoria è un evento a parte, nell\'agenda.');
        expect(fraseDelPromemoriaAParte('verifica_pagamento')).toBe('Il bonifico resta segnalato dal giorno in cui è arrivato: il promemoria è un evento a parte, nell\'agenda.');
        for (const tipo of ['segnalazione_guasto', 'verifica_pagamento']) expect(fraseDelPromemoriaAParte(tipo)).not.toContain('scadenza');
    });

    test('un compito con la scadenza la nomina, e dice dove trovare il promemoria: il compito non è nell\'agenda (Coda 1027)', () => {
        expect(fraseDelPromemoriaAParte('pagamento_fornitore')).toContain('(la scadenza)');
        expect(fraseDelPromemoriaAParte('pagamento_fornitore')).toBe('Il compito tiene il suo giorno (la scadenza): nell\'agenda trovi il promemoria.');
        for (const tipo of ['pagamento_fornitore', 'commento', 'allegato', 'segnalazione_guasto', 'email_ferme', 'verifica_pagamento']) {
            expect(fraseDelPromemoriaAParte(tipo)).not.toContain('Il compito resta nell\'agenda');
        }
    });
});

describe('il compito delle email ferme', () => {
    test('nel menu ha solo «Ricordamelo»: si chiude quando le email sono decise', () => {
        expect(vociDelMenu({ type: 'email_ferme', context: {} } as never).map((v) => v.tipo)).toEqual(['ricordamelo']);
        expect(fraseDelPromemoriaAParte('email_ferme')).not.toContain('scadenza');
    });
});

describe('il nome di un gesto nel registro del compito', () => {
    test('la riapertura del programma si legge «Riaperto» (Coda 947), non con il nome interno', () => {
        expect(testoDelGestoDelCompito('riapri')).toBe('Riaperto');
        expect(testoDelGestoDelCompito('fatto')).toBe('Fatto');
        expect(testoDelGestoDelCompito('ricordamelo', { giorno: '2026-12-15' })).toBe('Ricordamelo il 15/12/2026');
    });

    test('«Elimina» dall\'agenda su un compito rimandato si legge «Rinvio tolto», con il giorno a cui il compito è tornato (Coda 1027)', () => {
        expect(testoDelGestoDelCompito('rinvio_tolto', { giorno: '2027-01-10', dal: '2027-01-20' })).toBe('Rinvio tolto: il compito torna al 10/01/2027');
    });
});

describe('la riga del registro del compito (Fase 1-bis, RC-12)', () => {
    test('il gesto del programma si legge «Il programma» con la sua frase, senza l\'autore vuoto e senza «Riaperto» due volte', () => {
        expect(rigaDelRegistroDelCompito({ tipo: 'riapri', quando: '05/12/2026 10:05', utente: '', nota: 'Riaperto: lo storno è stato annullato il 05/12/2026.', dati: { dal_programma: true } }))
            .toBe('05/12/2026 10:05 · Il programma: «Riaperto: lo storno è stato annullato il 05/12/2026.»');
        expect(rigaDelRegistroDelCompito({ tipo: 'fatto', quando: '05/12/2026 10:00', utente: '', nota: 'Chiuso: la fattura è stata stornata il 05/12/2026.', dati: { dal_programma: true } }))
            .toBe('05/12/2026 10:00 · Il programma: «Chiuso: la fattura è stata stornata il 05/12/2026.»');
    });

    test('il gesto di una persona: quando, chi, il gesto e la nota; senza la nota niente virgolette, senza l\'autore niente separatore vuoto', () => {
        expect(rigaDelRegistroDelCompito({ tipo: 'fatto', quando: '05/12/2026 11:00', utente: 'Mario Rossi', nota: 'Pagato con l\'assegno' }))
            .toBe('05/12/2026 11:00 · Mario Rossi · Fatto: «Pagato con l\'assegno»');
        expect(rigaDelRegistroDelCompito({ tipo: 'ricordamelo', quando: '05/12/2026 11:00', utente: 'Mario Rossi', nota: '', dati: { giorno: '2026-12-15' } }))
            .toBe('05/12/2026 11:00 · Mario Rossi · Ricordamelo il 15/12/2026');
        expect(rigaDelRegistroDelCompito({ tipo: 'non_serve', quando: '05/12/2026 11:00', utente: null, nota: 'Doppione' }))
            .toBe('05/12/2026 11:00 · Non serve: «Doppione»');
    });
});
