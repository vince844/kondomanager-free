// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { aliquotaScritta } from './aliquotaIva';
import { lordoRigaCents } from './budget';
import { calcolaTotali } from './totali';

describe('l\'aliquota IVA come è scritta nella casella (Coda 1307)', () => {
    it.each([['10,00', 10], ['22,00', 22], ['10,5', 10.5], ['10.5', 10.5], [' 22 ', 22], ['10,', 10], [4, 4], [0, 0], ['0', 0], ['', 0], [null, 0], [undefined, 0]])('%j vale %j', (scritta, attesa) => {
        expect(aliquotaScritta(scritta)).toBe(attesa);
    });

    it.each(['dieci', '10,5,3', '10%', '1.000,5'])('%j non è un numero: nessuna aliquota al suo posto', (scritta) => {
        expect(aliquotaScritta(scritta)).toBeNull();
    });

    it('€ 100,00 con «10,5» fa € 110,50, nella riga e nei totali', () => {
        expect(lordoRigaCents(100, '10,5')).toBe(11050);
        const totali = calcolaTotali({ is_pregresso: false, righe: [{ importo_imponibile: 100, aliquota_iva: '10,5' }], ritenuta: null });
        expect([totali.iva_cents, totali.totale_documento_cents]).toEqual([1050, 11050]);
        const pregressa = calcolaTotali({ is_pregresso: true, imponibile_pregresso: 100, aliquota_iva_pregressa: '10,5', righe: [], ritenuta: null });
        expect(pregressa.totale_documento_cents).toBe(11050);
    });

    it('€ 100,00 con «10,00», il caso più comune, fa € 110,00: prima a video € 100,00 e registrata € 122,00', () => {
        expect(lordoRigaCents(100, '10,00')).toBe(11000);
        expect(calcolaTotali({ is_pregresso: false, righe: [{ importo_imponibile: 100, aliquota_iva: '10,00' }], ritenuta: null }).totale_documento_cents).toBe(11000);
    });

    it('il riepilogo del file al 10,5 riconosce la riga scritta con la virgola: vale l\'imposta dichiarata, € 10,51', () => {
        const totali = calcolaTotali({
            is_pregresso: false, righe: [{ importo_imponibile: 100, aliquota_iva: '10,5' }], ritenuta: null,
            riepiloghi: [{ aliquota_iva: 10.5, natura: null, imponibile: 100, imposta: 10.51 }],
        });
        expect(totali.iva_cents).toBe(1051);
    });
});
