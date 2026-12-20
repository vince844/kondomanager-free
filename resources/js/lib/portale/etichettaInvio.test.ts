// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test, vi } from 'vitest';
import { dettaglioSenzaDataIniziale, etichettaInvio } from '@/lib/portale/casa';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

describe('etichettaInvio e dettaglio segnalazioni', () => {
    test('formatta oggi, ieri, giorni fa e data assoluta con mittente nominato', () => {
        expect(etichettaInvio('Studio Rossi', '2026-11-22', '2026-11-22')).toBe(
            'portale.casa.invio.da_oggi {"nome":"Studio Rossi"}',
        );
        expect(etichettaInvio('Studio Rossi', '2026-11-21', '2026-11-22')).toBe(
            'portale.casa.invio.da_ieri {"nome":"Studio Rossi"}',
        );
        expect(etichettaInvio('Studio Rossi', '2026-11-17', '2026-11-22')).toBe(
            'portale.casa.invio.da_giorni_fa#5 {"nome":"Studio Rossi","count":5}',
        );
        expect(etichettaInvio('Studio Rossi', '2026-11-15', '2026-11-22')).toBe(
            'portale.casa.invio.da_il {"nome":"Studio Rossi","giorno":"15/11"}',
        );
        expect(etichettaInvio('Anna Bianchi', '2025-12-28', '2026-11-22')).toBe(
            'portale.casa.invio.da_il {"nome":"Anna Bianchi","giorno":"28/12/2025"}',
        );
    });

    test('usa la forma dallo studio quando il mittente manca', () => {
        expect(etichettaInvio(null, '2026-11-21', '2026-11-22')).toBe('portale.casa.invio.studio_ieri');
        expect(etichettaInvio('', '2026-11-18', '2026-11-22')).toBe('portale.casa.invio.studio_giorni_fa#4 {"count":4}');
        expect(etichettaInvio(undefined, '2026-11-10', '2026-11-22')).toBe(
            'portale.casa.invio.studio_il {"giorno":"10/11"}',
        );
        expect(etichettaInvio(null, null, '2026-11-22')).toBe('portale.casa.bacheca.dallo_studio');
    });

    test('pulisce il prefisso Dal GG/MM dal dettaglio di stato della segnalazione', () => {
        expect(dettaglioSenzaDataIniziale('Dal 10/11 · presa in carico dallo studio')).toBe(
            'Presa in carico dallo studio',
        );
        expect(dettaglioSenzaDataIniziale('Dal 22/11 · lo studio l\'ha ricevuta')).toBe(
            'Lo studio l\'ha ricevuta',
        );
        expect(dettaglioSenzaDataIniziale('Intervento il 28/11')).toBe('Intervento il 28/11');
        expect(dettaglioSenzaDataIniziale(null)).toBeNull();
    });
});
