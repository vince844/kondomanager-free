// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le parole dell'esito dell'invio (Coda 945, decisioni 991 e 992), per il cassetto e per la riga: il titolo con i numeri al
 * singolare e al plurale, la riga sotto il titolo, e per ogni indirizzo il badge, il perché e l'azione.
 */

import { describe, expect, test } from 'vitest';
import { descrizioneDeiPartiti, descrizioneDellaRiga, descrizioneDellEsito, titoloDellEsito, voceFuori, vocePartito, type IndirizzoFuori } from './esitoInvio';

const partito = (email: string, rinnovato = false) => ({ email, rinnovato, scade_il: '2026-12-07' });
const fuori = (motivo: IndirizzoFuori['motivo'], altro: Partial<IndirizzoFuori> = {}): IndirizzoFuori => ({
    email: `${motivo}@esempio.it`, motivo, scheda_href: null, scade_il: null, ...altro,
});

describe('il titolo e la riga sotto', () => {
    test('tutti partiti', () => {
        expect(titoloDellEsito({ partiti: [partito('a')], fuori: [] })).toBe('Un invito partito');
        expect(descrizioneDellEsito({ partiti: [partito('a')], fuori: [] })).toBe("Lo trovi in cima all'elenco.");
        expect(titoloDellEsito({ partiti: [partito('a'), partito('b')], fuori: [] })).toBe('2 inviti partiti');
        expect(descrizioneDellEsito({ partiti: [partito('a'), partito('b')], fuori: [] })).toBe("Li trovi in cima all'elenco.");
    });

    test('qualcuno partito e qualcuno fuori', () => {
        const esito = { partiti: [partito('a'), partito('b')], fuori: [fuori('account')] };
        expect(titoloDellEsito(esito)).toBe('2 inviti partiti, un indirizzo rimasto fuori');
        expect(descrizioneDellEsito(esito)).toBe("Gli inviti partiti sono in cima all'elenco. Qui sotto chi è rimasto fuori, e che cosa fare.");
        expect(descrizioneDellEsito({ partiti: [partito('a')], fuori: [fuori('account')] }))
            .toBe("L'invito partito è in cima all'elenco. Qui sotto chi è rimasto fuori, e che cosa fare.");
    });

    test('nessuno partito', () => {
        const esito = { partiti: [], fuori: [fuori('account'), fuori('invitato')] };
        expect(titoloDellEsito(esito)).toBe('Nessun invito partito, 2 indirizzi rimasti fuori');
        expect(descrizioneDellEsito(esito)).toBe('Qui sotto gli indirizzi rimasti fuori, e che cosa fare.');
        expect(descrizioneDellEsito({ partiti: [], fuori: [fuori('account')] })).toBe("Qui sotto l'indirizzo rimasto fuori, e che cosa fare.");
    });

    test('la riga quando sono partiti tutti dice anche quanti si sono rinnovati', () => {
        expect(descrizioneDeiPartiti({ partiti: [partito('a')], fuori: [] })).toBe("Lo trovi in cima all'elenco.");
        expect(descrizioneDeiPartiti({ partiti: [partito('a', true)], fuori: [] })).toBe("Lo trovi in cima all'elenco. Era scaduto e si è rinnovato.");
        expect(descrizioneDeiPartiti({ partiti: [partito('a', true), partito('b')], fuori: [] }))
            .toBe("Li trovi in cima all'elenco. Uno era scaduto e si è rinnovato.");
        expect(descrizioneDeiPartiti({ partiti: [partito('a', true), partito('b', true)], fuori: [] }))
            .toBe("Li trovi in cima all'elenco. 2 erano scaduti e si sono rinnovati.");
    });
    test('la riga sopra i numeri: con qualcuno fuori rimanda al cassetto (decisione 994)', () => {
        expect(descrizioneDellaRiga({ partiti: [partito('a')], fuori: [fuori('account')] })).toBe('Il dettaglio è nel cassetto.');
        expect(descrizioneDellaRiga({ partiti: [partito('a', true)], fuori: [] })).toBe("Lo trovi in cima all'elenco. Era scaduto e si è rinnovato.");
    });
});

describe('un indirizzo partito', () => {
    test('dice quando scade, e se si è rinnovato', () => {
        expect(vocePartito(partito('a'))).toEqual({ badge: 'Partito', testo: 'Vale tre giorni: scade il 07/12.' });
        expect(vocePartito(partito('a', true))).toEqual({ badge: 'Rinnovato', testo: 'Il suo invito era scaduto. Vale tre giorni: scade il 07/12.' });
    });
});

describe('un indirizzo rimasto fuori', () => {
    test('ha già un account, con la scheda: «Apri la scheda» porta lì', () => {
        expect(voceFuori(fuori('account', { scheda_href: '/admin/anagrafiche/7' }))).toEqual({
            badge: 'Ha già un account',
            tono: 'ambra',
            testo: 'Non serve un invito: collegalo ai condomini dalla sua scheda, in Rubrica.',
            azione: { etichetta: 'Apri la scheda', href: '/admin/anagrafiche/7' },
        });
    });

    test('ha già un account ma non i suoi dati: nessuna azione, dice quando lo troverà', () => {
        const voce = voceFuori(fuori('account_senza_dati'));
        expect(voce.azione).toBeNull();
        expect(voce.testo).toBe('Non ha ancora salvato i suoi dati: quando li salva lo trovi in Rubrica e lo colleghi dalla sua scheda.');
    });

    test('già invitato: badge neutro e la scadenza all\'italiana', () => {
        const voce = voceFuori(fuori('invitato', { scade_il: '2026-12-07' }));
        expect(voce.tono).toBe('neutro');
        expect(voce.testo).toBe('Ha già un invito che aspetta: scade il 07/12.');
    });
});
