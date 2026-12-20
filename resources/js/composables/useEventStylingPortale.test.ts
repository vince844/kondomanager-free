// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Nel portale dei condòmini la finestra di una rata non ha indigo, viola né porpora (decisione 1515); lo studio resta com'è.
 *
 * Il caso: la rata 3 di € 100,00 coperta in parte dal credito, con € 40,00 ancora da pagare e nessun versamento. Nello studio è «Parz. Coperta»
 * in indigo; nel portale la stessa etichetta prende l'ambra di ciò che resta da pagare.
 */

import { describe, expect, it } from 'vitest';
import { stileSenzaViola, useEventStyling } from '@/composables/useEventStyling';

const VIOLA = /indigo|violet|purple|fuchsia/;

const rataCopertaInParte = {
    id: 3,
    start_time: '2027-03-05',
    meta: { type: 'rata', status: 'pending', totale_rata: 100, importo_restante: 40, importo_pagato: 0 },
};

describe('i colori della rata nel portale', () => {
    it('nello studio «Parz. Coperta» resta in indigo', () => {
        const stile = useEventStyling().getEventStyle(rataCopertaInParte);
        expect(stile.label).toBe('Parz. Coperta');
        expect(stile.color).toMatch(/indigo/);
    });

    it('nel portale la stessa rata è in ambra, con la stessa etichetta', () => {
        const stile = useEventStyling({ portale: true }).getEventStyle(rataCopertaInParte);
        expect(stile.label).toBe('Parz. Coperta');
        expect(`${stile.color} ${stile.bgColor} ${stile.borderColor}`).not.toMatch(VIOLA);
        expect(stile.color).toMatch(/amber/);
    });

    it('il porpora di «Verifica incassi» diventa ardesia', () => {
        const stile = stileSenzaViola({
            color: 'text-purple-600 dark:text-purple-400',
            bgColor: 'bg-purple-50 dark:bg-purple-900/20',
            borderColor: 'border-purple-200 dark:border-purple-800',
            icon: (() => null) as never,
            label: 'Verifica incassi',
        });
        expect(`${stile.color} ${stile.bgColor} ${stile.borderColor}`).not.toMatch(VIOLA);
        expect(stile.color).toMatch(/slate/);
    });

    it('un colore che non è viola non cambia', () => {
        const stile = { color: 'text-red-700', bgColor: 'bg-red-50', borderColor: 'border-red-200', icon: (() => null) as never, label: 'Scaduta' };
        expect(stileSenzaViola(stile)).toEqual(stile);
    });
});
