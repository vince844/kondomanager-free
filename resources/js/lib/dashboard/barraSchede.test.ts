// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { readFileSync } from 'node:fs';
import { describe, expect, test } from 'vitest';
import { BARRA_SCHEDE, classiNumeroScheda, classiScheda } from './barraSchede';

describe('Le barre di schede della dashboard', () => {
    test('sul telefono una riga sola che si scorre, a capo solo dal tablet in su; le schede non si stringono', () => {
        const classi = BARRA_SCHEDE.split(/\s+/);
        expect(classi).toContain('overflow-x-auto');
        expect(classi).toContain('max-w-full');
        expect(classi).toContain('sm:flex-wrap');
        expect(classi).not.toContain('flex-wrap');
        for (const attiva of [true, false]) {
            expect(classiScheda(attiva)).toContain('shrink-0');
            expect(classiScheda(attiva)).toContain('whitespace-nowrap');
        }
    });

    test('la scheda in cui si è ha il fondo grigio e il numero nero; niente blu', () => {
        expect(classiScheda(true)).toContain('bg-secondary');
        expect(classiScheda(false)).not.toContain('bg-secondary');
        expect(classiNumeroScheda(true)).toContain('bg-neutral-900');
        expect(classiNumeroScheda(true) + classiNumeroScheda(false)).not.toContain('slate');
    });

    test('nessuna barra si rimette ad andare a capo da sola', () => {
        for (const nome of ['AttivitaRecentiStudio', 'SchedaScadenzeStudio', 'SchedaMonitoraggioStudio', 'SchedaStatisticheStudio']) {
            const testo = readFileSync(`resources/js/components/dashboard/${nome}.vue`, 'utf8');
            const barre = testo.match(/class="[^"]*"(?:\s+v-sfuma-ai-bordi)?\s+:class="BARRA_SCHEDE"/g) ?? [];
            expect(barre.length).toBeGreaterThan(0);
            for (const barra of barre) expect(barra).not.toContain('flex-wrap');
        }
    });
});
