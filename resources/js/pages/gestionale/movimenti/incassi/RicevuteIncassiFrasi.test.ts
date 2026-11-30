// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi della pagina delle ricevute e della sua guida che dicono un fatto: senza indirizzo di casa il PDF scrive «Gentile» e il nome (il
 * riquadro della busta non resta vuoto); di una ricevuta uscita il programma non sa se la persona l'ha avuta; il filtro delle stampate dice anche
 * le scaricate; chi ha solo la PEC ha una voce nel filtro e una frase nella colonna.
 *
 * Che cosa NON copre: il PDF (le prove del server), le frasi a video con i dati (le prove del componente).
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8').replace(/\s+/g, ' ');
const pagina = leggi('resources/js/pages/gestionale/movimenti/incassi/RicevuteIncassi.vue');
const guida = leggi('resources/js/components/guides/RicevuteIncassiGuide.vue');
const finestra = leggi('resources/js/components/gestionale/movimenti/incassi/RicevutaDialog.vue');

describe('le frasi delle ricevute', () => {
    test('senza indirizzo di casa: in alto restano «Gentile» e il nome', () => {
        for (const testo of [pagina, guida]) {
            expect(testo).not.toContain('resta vuoto');
            expect(testo).toContain('in alto restano «Gentile» e il nome, senza indirizzo');
        }
    });

    test('le annullate non dicono che la persona l\'ha avuta, e il filtro dice anche le scaricate', () => {
        expect(pagina).not.toContain('la persona l\'ha avuta');
        expect(pagina).toContain('la ricevuta era uscita (stampata, scaricata o inviata)');
        expect(pagina).toContain('Già stampata o scaricata');
        expect(guida).toContain('già stampata o scaricata');
    });

    test('lo .zip e «Prepara l\'email» non risultano «stampati»', () => {
        expect(pagina).not.toContain('risultano stampate. Aprilo');
        expect(pagina).toContain('Le ricevute risultano scaricate');
        expect(pagina).toContain('Ogni ricevuta risulta scaricata');
        expect(guida).toContain('Ogni ricevuta risulta scaricata');
        expect(finestra).not.toContain('Il PDF è pronto e la ricevuta risulta stampata');
        expect(finestra).toContain('Il PDF è pronto e la ricevuta risulta preparata per l\'email.');
    });

    test('chi ha solo la PEC: la voce del filtro e la frase della colonna', () => {
        expect(pagina).toContain("{ valore: 'solo_pec', etichetta: 'Solo PEC' }");
        expect(pagina).toContain('Ha solo la PEC: spuntala nell\\\'invio, o stampala per la posta');
        expect(guida).toContain('«Solo PEC»');
    });
});
