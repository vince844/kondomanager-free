// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La causale di una riga di fattura fino a 1000 caratteri (1.13.0-beta.4, Coda 1093, decisione 1414): la frase sotto il campo, nelle due pagine della
 * fattura, e la guida che la spiega. La convalida e la colonna le prova `tests/Feature/Gestionale/Beta4_113CausaleRigaFatturaTest.php`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it, test } from 'vitest';
import { CAUSALE_ADDEBITO_MASSIMA, CAUSALE_RIGA_MASSIMA, causaleDellAddebitoDallaSpesa, fraseCausaleTroppoLunga } from './causaleRiga';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8').replace(/\s+/g, ' ');

describe('la causale della riga di fattura', () => {
    test('fino a 1000 caratteri nessuna frase, anche vuota', () => {
        expect(CAUSALE_RIGA_MASSIMA).toBe(1000);
        expect(fraseCausaleTroppoLunga('x'.repeat(1000))).toBeNull();
        expect(fraseCausaleTroppoLunga('')).toBeNull();
        expect(fraseCausaleTroppoLunga(null)).toBeNull();
        expect(fraseCausaleTroppoLunga(undefined)).toBeNull();
    });

    test('gli spazi ai bordi non contano, come nella convalida', () => {
        expect(fraseCausaleTroppoLunga('x'.repeat(1000) + '   ')).toBeNull();
        expect(fraseCausaleTroppoLunga('  ' + 'x'.repeat(1001))).toBe('La causale della riga può avere al massimo 1.000 caratteri: questa ne ha 1.001.');
    });

    test('oltre, la frase dice quanti caratteri ha, con il punto delle migliaia', () => {
        expect(fraseCausaleTroppoLunga('x'.repeat(1240))).toBe('La causale della riga può avere al massimo 1.000 caratteri: questa ne ha 1.240.');
    });

    test('conta i caratteri come la convalida, non le unità di JavaScript', () => {
        // «😀» sono due unità per `length` ma un carattere per `max:1000` (mb_strlen) e per la colonna.
        expect(fraseCausaleTroppoLunga('😀'.repeat(1000))).toBeNull();
        expect(fraseCausaleTroppoLunga('è'.repeat(1001))).toBe('La causale della riga può avere al massimo 1.000 caratteri: questa ne ha 1.001.');
    });

    test('le due pagine della fattura la mostrano sotto il campo, e la convalida dice la stessa misura', () => {
        for (const pagina of ['FatturaRegisterNew.vue', 'FatturaRegisterEdit.vue']) {
            const testo = leggi(`resources/js/pages/gestionale/movimenti/fatture/${pagina}`);
            expect(testo).toContain("import { fraseCausaleTroppoLunga } from '@/lib/causaleRiga';");
            expect(testo).toContain('v-else-if="fraseCausaleTroppoLunga(riga.descrizione)" data-testid="causale-troppo-lunga"');
        }
        // Dalla 1.13.0-beta.6 (Coda 1111) la convalida dice anche quanti caratteri ha la riga, con la stessa frase del campo: la regola è una sola,
        // `StoreFatturaRequest::regolaCausaleRiga()`, e la usano tutte e due le richieste.
        const registra = leggi('app/Http/Requests/Gestionale/Movimenti/StoreFatturaRequest.php');
        expect(registra).toContain('public const CAUSALE_RIGA_MASSIMA = 1000;');
        expect(registra).toContain("'La causale della riga può avere al massimo ' . number_format(self::CAUSALE_RIGA_MASSIMA, 0, ',', '.') . ' caratteri: questa ne ha '");
        expect(registra).toContain("$rules['righe.*.descrizione'] = self::regolaCausaleRiga();");
        expect(leggi('app/Http/Requests/Gestionale/Movimenti/UpdateFatturaRequest.php')).toContain("'righe.*.descrizione' => StoreFatturaRequest::regolaCausaleRiga(),");
    });

    test('la guida della registrazione lo spiega', () => {
        const guida = leggi('resources/js/components/guides/FatturaRegistrazioneGuide.vue');
        expect(guida).toContain('<strong>Righe lunghe</strong>: la causale di una riga può avere fino a 1.000 caratteri, come nella fattura elettronica, e arriva intera.');
        expect(guida).toContain('sotto il campo una frase dice quanti caratteri ha, e la fattura non si registra finché non la accorci.');
    });
});

describe('la causale dell\'addebito proposta da una spesa (R3 della lente «decide», chiusura della 1.13.0-beta.4)', () => {
    it('una riga corta resta com\'è, con l\'unità in fondo', () => {
        expect(causaleDellAddebitoDallaSpesa('Riparazione citofono', 'U3')).toBe('Riparazione citofono, U3');
        expect(causaleDellAddebitoDallaSpesa('', null)).toBe('Spesa');
    });

    it('una riga di 1000 caratteri si accorcia ai 245 con «…» e l\'unità resta in fondo', () => {
        const c = causaleDellAddebitoDallaSpesa('à'.repeat(1000), 'Interno 12');
        expect([...c].length).toBe(CAUSALE_ADDEBITO_MASSIMA);
        expect(c.endsWith('…, Interno 12')).toBe(true);
    });

    it('una riga che entra giusta nei 245 non prende i puntini', () => {
        const riga = 'x'.repeat(CAUSALE_ADDEBITO_MASSIMA - ', U3'.length);
        expect(causaleDellAddebitoDallaSpesa(riga, 'U3')).toBe(riga + ', U3');
    });
});
