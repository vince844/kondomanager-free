// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Lo sforo di una voce da coprire con una rata integrativa, nella pagina di un esercizio che non è in corso.
 *
 * Il collegamento «Crea il piano rate» apre la creazione del piano nell'esercizio della pagina; i piani rate nascono solo nell'esercizio in corso, e
 * il salvataggio nel terminato, nell'approvato o nel bloccato lo rifiuta (`PianoRateController::fraseDelPianoNuovo`). Lì il riquadro non offre il
 * collegamento e dice perché, con la frase di «Nuovo piano rate» spento nell'elenco dei piani (`motivoDelNuovoPianoSpento`).
 *
 * Il caso: Pulizie nell'«Esercizio 2026», preventivo € 1.200,00, speso € 1.500,00, € 300,00 da coprire con una rata integrativa.
 *
 * Che cosa non copre: la pagina intera (le due righe che portano lo stato fino al riquadro si leggono nel sorgente); il rifiuto del server, che
 * provano le prove del piano rate.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

const DettaglioConto = (await import('./DettaglioConto.vue')).default;

const pulizie = {
    id: 7, nome: 'Pulizie', tipo: 'spesa', parent_id: 3, is_capitolo: false, is_tecnico: false,
    importo: '€ 1.500,00', importo_raw: 150000, budget_originale_raw: 120000, speso_raw: 150000, impegnato: 0,
    percentuale_copertura: 0, tabelle_millesimali: [], sottoconti: [],
    strategie_sforo: [{ strategia: 'rata_integrativa', motivazione: 'Lavaggio straordinario delle scale', importo: 30000 }],
};

const monta = (esercizio?: { nome: string; stato: string }) => mount(DettaglioConto, {
    props: { conto: pulizie, condominioId: 1, esercizioId: 4, gestioneId: 9, ...(esercizio ? { esercizio } : {}) },
    global: { stubs: { Link: { props: ['href'], template: '<a :href="href"><slot /></a>' } } },
});

describe('lo sforo da coprire con una rata integrativa', () => {
    test('nell\'esercizio in corso il collegamento apre la creazione del piano, con gestione e tipo', () => {
        const w = monta({ nome: 'Esercizio 2027', stato: 'aperto' });
        const link = w.findAll('a').find((a) => a.text().includes('Crea il piano rate'));

        expect(link?.attributes('href')).toBe('/admin/gestionale/1/esercizi/4/piani-rate/create?tipo=ordinario&gestione_id=9');
        expect(w.find('[data-testid="sforo-piano-spento"]').exists()).toBe(false);
    });

    test.each([
        ['terminato', 'I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio 2026», terminato, non ne riceve di nuovi.'],
        ['approvato', 'I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio 2026», approvato, non ne riceve di nuovi.'],
        ['bloccato', 'I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio 2026», bloccato, non ne riceve di nuovi.'],
    ])('nell\'esercizio %s niente collegamento: la frase dice perché', (stato, frase) => {
        const w = monta({ nome: 'Esercizio 2026', stato });

        expect(w.text()).not.toContain('Crea il piano rate');
        expect(w.find('[data-testid="sforo-piano-spento"]').text()).toBe(frase);
        expect(w.text().replace(/\s+/g, ' ')).toContain('Da coprire con rata integrativa');
    });

    test('senza lo stato dell\'esercizio il collegamento resta: decide il server', () => {
        const w = monta();

        expect(w.text()).toContain('Crea il piano rate');
        expect(w.find('[data-testid="sforo-piano-spento"]').exists()).toBe(false);
    });

    test('la pagina porta lo stato fino al riquadro: il controller lo manda e la pagina lo passa', () => {
        const leggi = (p: string) => readFileSync(resolve(process.cwd(), p), 'utf8');

        expect(leggi('app/Http/Controllers/Gestionale/PianiConti/PianoContiController.php'))
            .toContain("'esercizio'             => ['id' => $esercizio->id, 'nome' => $esercizio->nome, 'stato' => $esercizio->stato],");
        expect(leggi('resources/js/pages/gestionale/pianiDeiConti/conti/ContiNew.vue')).toContain(':esercizio-id="props.esercizio.id" :esercizio="props.esercizio"');
    });
});
