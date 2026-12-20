// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import {
    filtraSeriePerPeriodo,
    formatEuroCents,
    formatEuroCompatto,
    ordinaSaluteCondomini,
    type PuntoMensileStudio,
    type SaluteCondominio,
} from './statisticheStudio';

describe('statisticheStudio', () => {
    test('formatta importi in centesimi con simbolo euro prima e punto delle migliaia', () => {
        expect(formatEuroCents(100000)).toBe('€ 1.000,00');
        expect(formatEuroCents(0)).toBe('€ 0,00');
        expect(formatEuroCents(12545)).toBe('€ 125,45');
        expect(formatEuroCents(-25050)).toBe('−€ 250,50');
    });

    test('formatta etichette compatte per gli assi dei grafici', () => {
        expect(formatEuroCompatto(0)).toBe('€ 0');
        expect(formatEuroCompatto(250000)).toBe('€ 2,5k');
        expect(formatEuroCompatto(1400000)).toBe('€ 14k');
    });

    test('filtra la serie mensile sugli ultimi 6 mesi o su tutti i 12 mesi', () => {
        const serie: PuntoMensileStudio[] = Array.from({ length: 12 }, (_, i) => ({
            chiave: `2026-${String(i + 1).padStart(2, '0')}`,
            etichetta: `M${i + 1}`,
            incassi_cents: (i + 1) * 10000,
            uscite_cents: (i + 1) * 5000,
        }));

        expect(filtraSeriePerPeriodo(serie, '12m')).toHaveLength(12);
        const sei = filtraSeriePerPeriodo(serie, '6m');
        expect(sei).toHaveLength(6);
        expect(sei[0].etichetta).toBe('M7');
        expect(sei[5].etichetta).toBe('M12');
    });

    test('ordina la classifica condomini per insoluti, tasso di riscossione o liquidita', () => {
        const elenco: SaluteCondominio[] = [
            {
                id: 1, nome: 'Aurora', unita: 10, emesso_cents: 100000, incassato_cents: 95000,
                tasso_riscossione: 95, insoluto_cents: 5000, liquidita_cents: 200000, stato: 'in_linea',
                gestionale_url: '/admin/gestionale/1',
            },
            {
                id: 2, nome: 'Pineta', unita: 20, emesso_cents: 200000, incassato_cents: 120000,
                tasso_riscossione: 60, insoluto_cents: 80000, liquidita_cents: 50000, stato: 'critico',
                gestionale_url: '/admin/gestionale/2',
            },
            {
                id: 3, nome: 'Magnolie', unita: 15, emesso_cents: 150000, incassato_cents: 120000,
                tasso_riscossione: 80, insoluto_cents: 30000, liquidita_cents: 400000, stato: 'attenzione',
                gestionale_url: '/admin/gestionale/3',
            },
        ];

        expect(ordinaSaluteCondomini(elenco, 'insoluti').map((c) => c.nome)).toEqual(['Pineta', 'Magnolie', 'Aurora']);
        expect(ordinaSaluteCondomini(elenco, 'riscossione').map((c) => c.nome)).toEqual(['Pineta', 'Magnolie', 'Aurora']);
        expect(ordinaSaluteCondomini(elenco, 'liquidita').map((c) => c.nome)).toEqual(['Magnolie', 'Aurora', 'Pineta']);
    });
});
