// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { anteprimaPuntiAssemblea } from './casa';

describe('anteprimaPuntiAssemblea', () => {
    test('mostra al massimo 3 punti anche se il server ne manda molti', () => {
        const punti = Array.from({ length: 12 }, (_, indice) => ({
            numero: indice + 1,
            titolo: `Punto ${indice + 1}`,
        }));

        const esito = anteprimaPuntiAssemblea(punti);

        expect(esito.visibili).toHaveLength(3);
        expect(esito.visibili.map((p) => p.numero)).toEqual([1, 2, 3]);
        expect(esito.altri).toBe(9);
    });

    test('rispetta il conteggio altri gia calcolato dal server', () => {
        const punti = [
            { numero: 1, titolo: 'Rendiconto consuntivo' },
            { numero: 2, titolo: 'Bilancio preventivo' },
            { numero: 3, titolo: 'Nomina amministratore' },
        ];

        const esito = anteprimaPuntiAssemblea(punti, 5);

        expect(esito.visibili).toHaveLength(3);
        expect(esito.altri).toBe(5);
    });

    test('senza punti o con pochi punti non mostra eccedenza', () => {
        expect(anteprimaPuntiAssemblea(null)).toEqual({ visibili: [], altri: 0 });
        expect(
            anteprimaPuntiAssemblea([
                { numero: 1, titolo: 'Unico punto' },
                { numero: 2, titolo: 'Secondo punto' },
            ]),
        ).toEqual({
            visibili: [
                { numero: 1, titolo: 'Unico punto' },
                { numero: 2, titolo: 'Secondo punto' },
            ],
            altri: 0,
        });
    });
});
