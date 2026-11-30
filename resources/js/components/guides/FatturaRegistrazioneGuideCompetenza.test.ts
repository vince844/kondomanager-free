// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida della registrazione di una fattura spiega il riquadro «Competenza» con lo stesso schema della pagina: a che cosa serve, le tre scelte con un
 * esempio, quando conta. Prima la guida ne parlava solo per la fattura pregressa.
 *
 * Che cosa non copre: il disegno del cassetto (la prova a video).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const guida = readFileSync(resolve(process.cwd(), 'resources/js/components/guides/FatturaRegistrazioneGuide.vue'), 'utf8').replace(/\s+/g, ' ');

describe('la guida della registrazione: la competenza', () => {
    test('una parte sua, con a che cosa serve e le tre scelte', () => {
        expect(guida).toContain('La competenza: a chi tocca la spesa dopo una vendita');
        expect(guida).toContain('dice a chi tocca la spesa se l\'unità cambia proprietario');
        for (const scelta of ['<strong>Nessuna</strong>', '<strong>Costo maturato dal … al …</strong>', '<strong>Spesa deliberata il …</strong>']) {
            expect(guida).toContain(scelta);
        }
        expect(guida).toContain('in un piano approvato non si cambia più');
    });
});

/*
 * 1.12.0-beta.14, tappa 6, Coda 754 (4), (5), (6): la parte del debito dell'esercizio precedente dice il campo senza IVA con il totale sotto, la scelta
 * dell'origine nella finestra, e che con il fondo il programma prepara la copertura e nessun piano rate la chiede ai condòmini.
 */
describe('la guida della registrazione: il debito dell\'esercizio precedente', () => {
    test('il campo «Imponibile (senza IVA)» e il totale che il programma aggiunge', () => {
        expect(guida).toContain('<strong>«Imponibile (senza IVA)»</strong>');
        expect(guida).toContain('il programma aggiunge l\'IVA');
        expect(guida).not.toMatch(/Imponibile Lordo/i);
    });

    test('la finestra della parte non coperta: l\'origine si sceglie, il fondo prepara la copertura', () => {
        expect(guida).toContain('<strong>Origine dell\'incarico</strong>');
        expect(guida).toContain('con l\'urgenza la fattura resta da ratificare in assemblea; con la delibera no');
        expect(guida).toContain('<strong>Usa fondo riserva</strong>');
        expect(guida).toContain('nessun piano rate la chiede ai condòmini');
    });
});

/*
 * 1.12.0-beta.16: la guida dice ciò che la pagina fa adesso. La spunta della pregressa guarda l'inizio della gestione (Coda 192); con due ordinarie si
 * propone quella che contiene la data (Coda 195); niente promemoria dei trenta giorni sulla fattura (Coda 118); la competenza conta anche nel conguaglio
 * del rendiconto (Coda 761); la nota di credito di un fornitore con la ritenuta nasce con la ritenuta (Coda 674); la commissione senza documento va con
 * la regolazione immediata (Coda 289).
 */
describe('la guida della registrazione: ciò che la pagina fa adesso', () => {
    test('la spunta della pregressa guarda l\'inizio della gestione, non dell\'esercizio', () => {
        expect(guida).toContain('anteriore all\'inizio della gestione');
        expect(guida).not.toContain('anteriore all\'esercizio');
        expect(guida).not.toContain('documento è anteriore all\'esercizio)');
    });

    test('con due gestioni ordinarie si propone quella che contiene la data, altrimenti si sceglie', () => {
        expect(guida).toContain('con due gestioni ordinarie nello stesso esercizio il programma propone quella che contiene la data del documento; se la contengono tutte e due, la scegli tu.');
    });

    test('nessun promemoria dei trenta giorni sulla fattura', () => {
        expect(guida).not.toContain('1130');
        expect(guida).not.toContain('oltre 30 giorni');
    });

    test('la competenza conta anche nel conguaglio del rendiconto', () => {
        expect(guida).toContain('e nel conguaglio del rendiconto: dice chi era titolare quando il costo è maturato');
    });

    test('la nota di credito di un fornitore con la ritenuta, a schema', () => {
        expect(guida).toContain('Nota di credito di un fornitore con la ritenuta');
        for (const voce of ['<em>Di serie</em>', '<em>Quando toglierla</em>', '<em>Che cosa succede se la togli</em>']) {
            expect(guida).toContain(voce);
        }
    });

    test('la commissione o il bollo senza documento rimandano alla regolazione immediata', () => {
        expect(guida).toContain('Senza un documento, una commissione o un bollo si registra con la regolazione immediata, dal pulsante sopra l\'elenco delle fatture.');
    });
});
