// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * «Apri gli esercizi» (tappa 4b; Coda 990, decisione 1195): le frasi della fila dei wizard, come la bozza approvata
 * (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`), e il prossimo.
 */
import { describe, expect, test } from 'vitest';
import {
    fraseDeiControlli, fraseDeiNonFiniti, fraseDellaTesta, fraseDellEsercizio, fraseSenzaProssimo, posto, prossimo, type Riga,
} from './aperturaInBlocco';

const riga = (id: number, nome: string, stato: Riga['stato'] = 'da_aprire', extra: Partial<Riga> = {}): Riga => ({
    condominio_id: id, nome, stato, uscente: { id: id * 10, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
    da_guardare: stato === 'da_aprire' ? 0 : null, avviso: null, apribile: stato === 'da_aprire', wizard: stato === 'da_aprire' ? `/w/${id}` : null,
    nuovo: stato === 'aperto_oggi' ? { nome: 'Esercizio 2027', anni: '2027' } : null, riepilogo: null, piano_rate: null, ...extra,
});

describe('le frasi della fila', () => {
    test('la testa: sei da aprire, uno, nessuno da aprire su sei, nessuno in fila', () => {
        expect(fraseDellaTesta(6, 6)).toBe('6 condomini hanno l\'esercizio in corso già finito. Si aprono uno alla volta, ognuno con il suo wizard: i controlli, '
            + 'le date, le gestioni, il preventivo e la conferma. Nessun clic li apre tutti insieme.');
        expect(fraseDellaTesta(1, 6)).toMatch(/^1 condominio ha l'esercizio in corso già finito\. Si aprono uno alla volta/);
        expect(fraseDellaTesta(0, 6)).toBe('Tutti i 6 condomini con l\'esercizio finito sono aperti. Domani le righe «Aperto oggi» non ci sono più.');
        expect(fraseDellaTesta(0, 1)).toBe('Il condominio con l\'esercizio finito è aperto. Domani le righe «Aperto oggi» non ci sono più.');
        expect(fraseDellaTesta(0, 0)).toBe('Nessun condominio ha l\'esercizio in corso già finito: non c\'è niente da aprire.');
    });

    test('l\'esercizio da chiudere: «finito il 31/12/2026», «finito il 30/06/2026»; aperto oggi «terminato oggi, il 2027 è in corso» o con il nome', () => {
        expect(fraseDellEsercizio(riga(1, 'Via Roma 12'))).toBe('finito il 31/12/2026');
        expect(fraseDellEsercizio(riga(4, 'Piazza Garibaldi 2', 'da_aprire', {
            uscente: { id: 40, nome: 'Esercizio 2025/2026', data_inizio: '2025-07-01', data_fine: '2026-06-30' } }))).toBe('finito il 30/06/2026');
        expect(fraseDellEsercizio(riga(1, 'Via Roma 12', 'aperto_oggi'))).toBe('terminato oggi, il 2027 è in corso');
        expect(fraseDellEsercizio(riga(4, 'Piazza Garibaldi 2', 'aperto_oggi', { nuovo: { nome: 'Esercizio 2026/2027', anni: '2026/2027' } })))
            .toBe('terminato oggi, l\'«Esercizio 2026/2027» è in corso');
        expect(fraseDellEsercizio(riga(1, 'Via Roma 12', 'aperto_oggi', { nuovo: null }))).toBe('terminato oggi');
    });

    test('i controlli: «Niente», «2 da guardare»; null quando non si leggono', () => {
        expect(fraseDeiControlli(0)).toBe('Niente');
        expect(fraseDeiControlli(1)).toBe('1 da guardare');
        expect(fraseDeiControlli(2)).toBe('2 da guardare');
        expect(fraseDeiControlli(null)).toBeNull();
    });

    test('i non finiti: due, uno, nessuno', () => {
        expect(fraseDeiNonFiniti(2)).toBe('2 condomini hanno l\'esercizio in corso non ancora finito: non sono in elenco.');
        expect(fraseDeiNonFiniti(1)).toBe('1 condominio ha l\'esercizio in corso non ancora finito: non è in elenco.');
        expect(fraseDeiNonFiniti(0)).toBeNull();
    });
});

describe('il prossimo e il posto', () => {
    test('il prossimo è il primo da aprire nell\'ordine della pagina; il posto conta gli aperti oggi più uno, su tutta la fila', () => {
        const righe = [riga(3, 'Corso Italia 30', 'aperto_oggi'), riga(2, 'Via Bianchi 4'), riga(1, 'Via Roma 12', 'aperto_oggi'), riga(5, 'Via Verdi 9')];
        expect(prossimo(righe)?.nome).toBe('Via Bianchi 4');
        expect(posto(righe)).toBe('3 di 4');
    });

    test('tutti aperti: nessun prossimo', () => {
        expect(prossimo([riga(1, 'Via Roma 12', 'aperto_oggi')])).toBeNull();
        expect(prossimo([])).toBeNull();
        expect(fraseSenzaProssimo([riga(1, 'Via Roma 12', 'aperto_oggi')])).toBe('Nessun condominio da aprire.');
    });

    test('una riga con l\'avviso non è mai il prossimo; se restano solo quelle, la barra lo dice', () => {
        const doppio = riga(3, 'Corso Italia 30', 'da_aprire', { apribile: false, avviso: 'Due esercizi in corso', da_guardare: null });
        expect(prossimo([doppio, riga(2, 'Via Bianchi 4')])?.nome).toBe('Via Bianchi 4');
        expect(prossimo([doppio, riga(1, 'Via Roma 12', 'aperto_oggi')])).toBeNull();
        expect(fraseSenzaProssimo([doppio, riga(1, 'Via Roma 12', 'aperto_oggi')])).toBe('Nessun condominio da aprire col wizard: 1 condominio ha un avviso nella riga.');
        expect(fraseSenzaProssimo([doppio, { ...doppio, condominio_id: 4 }])).toBe('Nessun condominio da aprire col wizard: 2 condomini hanno un avviso nella riga.');
    });
});
