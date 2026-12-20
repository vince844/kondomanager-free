// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi dell'importazione che non dicevano il vero (Coda 759, voci 3 e 9), lette dove vivono.
 *
 * - (3) l'esito dice delle persone unite che sono state aggiornate, e la guida spiega che hanno preso i dati del file, come «Unisci» fa
 *   davvero (`LivelloSoggetti`, `fill(...)->save()`), non che nulla è stato sovrascritto;
 * - (9) l'intestazione e la guida non contano le schermate che «leggono e basta»: dicono fino a dove
 *   non entra niente in archivio, cioè fino al pulsante «Importa» della conferma.
 */
import { describe, expect, test } from 'vitest';
import fs from 'node:fs';
import { conti } from '@/components/import/esito';
import { rigaEsito } from './datiDiProva';
import { guideImport } from './intestazione';

const esito = fs.readFileSync('resources/js/pages/import/ImportEsito.vue', 'utf8').replace(/\s+/g, ' ');
const guida = fs.readFileSync('resources/js/components/guides/ImportGuide.vue', 'utf8').replace(/\s+/g, ' ');
const anteprima = fs.readFileSync('resources/js/pages/import/ImportAnteprima.vue', 'utf8').replace(/\s+/g, ' ');

describe('ImportEsito — le persone unite (759, voce 3)', () => {
    test('non dice più «senza sovrascrivere i tuoi»: dice che le ha aggiornate, e la guida dice con che cosa', () => {
        expect(esito).not.toContain('senza sovrascrivere');
        expect(conti(rigaEsito('soggetti', 'Persone', { creati: 3, uniti: 2 }))).toBe('3 nuove, 2 aggiornate');
        expect(guida).toContain('hanno preso i dati del file, perché hai scelto «Unisci»');
    });
});

describe('Le schermate che non scrivono (759, voce 9)', () => {
    test('l\'intestazione non conta le schermate: dice fino a dove in archivio non entra niente', () => {
        const card = guideImport.find((g) => g.title === 'Niente entra finché non confermi');
        expect(card?.description).not.toMatch(/prime (tre|quattro)/);
        expect(card?.description).toContain('in archivio non entra niente');
        expect(card?.description).toContain('«Importa»');
    });

    test('la guida in pagina non conta le schermate, né nel primo punto né nelle altre strade', () => {
        expect(guida).not.toMatch(/prime (tre|quattro) schermate/);
        expect(guida).toContain('in archivio non entra niente');
    });

    test('il fatto su cui poggia: il pulsante della conferma si chiama «Importa»', () => {
        expect(anteprima).toContain('data-azione="importa" @click="conferma(false)">Importa</button>');
    });
});

/**
 * Coda 939 (1.12.0 stabile): la guida contava «tre stampe» di Danea e non nominava il «Bilancio consuntivo per conto», da cui
 * l'importatore prende i capitoli di spesa. Le stampe sono quattro, come dice la pagina pubblica dell'importazione.
 */
describe('Le stampe di Danea sono quattro (Coda 939)', () => {
    const tipi = fs.readFileSync('app/Services/Import/ReportType.php', 'utf8');

    test('la guida non dice più «tre stampe» e nomina il «Bilancio consuntivo per conto»', () => {
        expect(guida).not.toMatch(/[Tt]re stampe/);
        expect(guida).toContain('Quattro stampe esportate in Excel');
        expect(guida).toContain('Servono quattro stampe');
        expect(guida).toContain('<strong>Bilancio consuntivo per conto</strong>');
        expect(guida).toContain('dal «Bilancio consuntivo per conto»');
    });

    test('il fatto su cui poggia: l\'importatore riconosce quella stampa e ne prende i capitoli', () => {
        expect(tipi).toContain("self::BilancioConsuntivo => 'Bilancio consuntivo per conto'");
        expect(tipi).toContain("self::BilancioConsuntivo => 'Struttura dei capitoli di spesa'");
    });
});
