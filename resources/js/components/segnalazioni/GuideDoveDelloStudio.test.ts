// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le guide a cassetto dello studio dicono la verità su «Dove» (1.13.0-beta.6, Coda 1179): lo studio non vede mai «Casa mia», nel suo menu, nella scheda e nel
 * registro la parte si legge «Appartamento». Il caso di Lucia (che nel portale aveva scelto «Casa mia») lo dice con tutti e due i nomi.
 */

import { describe, expect, test } from 'vitest';
import fs from 'node:fs';

const guida = (nome: string) => fs.readFileSync(`resources/js/components/segnalazioni/${nome}.vue`, 'utf8').replace(/\s+/g, ' ');

describe('le guide dello studio e «Casa mia»', () => {
    test('la guida della nuova segnalazione dice «Appartamento» (nel portale «Casa mia») e «Tetto e facciata»', () => {
        const g = guida('GuidaNuovaSegnalazioneStudio');
        expect(g).toContain('Lucia aveva scelto «Appartamento» (nel portale «Casa mia») per una macchia che viene dal tetto: scegli «Tetto e facciata», e il portale di Lucia lo dice sotto il titolo.');
        expect(g).not.toContain('Lucia aveva scelto «Casa mia» per');
    });

    test('nessuna delle tre guide manda a cercare «Casa mia» nei menu dello studio', () => {
        for (const nome of ['GuidaNuovaSegnalazioneStudio', 'GuidaDellaSchedaSegnalazione', 'GuidaElencoSegnalazioniStudio']) {
            expect(guida(nome).replace('(nel portale «Casa mia»)', '')).not.toContain('Casa mia');
        }
    });
});
