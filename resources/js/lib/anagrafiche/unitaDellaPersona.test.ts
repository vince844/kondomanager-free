// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole del cassetto «Unità della persona» (decisione 1544): le unità per condominio, in ordine; la riga che riassume; ruolo, quota e
 * periodo scritti come nella card «Unità immobiliari» della scheda.
 */

import { describe, expect, test } from 'vitest';
import type { UnitaDellaPersona } from '@/types/anagrafiche';
import {
    formattaQuota,
    gruppiPerCondominio,
    periodoDellUnita,
    quanteUnita,
    riassuntoDelleUnita,
    ruoloDellUnita,
} from './unitaDellaPersona';

const unita = (id: number, etichetta: string, condominio: [number, string] | null, altro: Partial<UnitaDellaPersona> = {}): UnitaDellaPersona => ({
    id,
    etichetta,
    condominio_id: condominio?.[0] ?? null,
    condominio: condominio?.[1] ?? null,
    tipologia: 'proprietario',
    quota: '100.00',
    attivo: true,
    in_corso: true,
    data_inizio: '2026-01-01',
    data_fine: null,
    ...altro,
});

const VIA_ROMA: [number, string] = [16, 'Via roma'];
const TEST: [number, string] = [3, 'Condominio test'];

describe('gruppiPerCondominio', () => {
    test('i condomìni in ordine di nome, quello senza nome in fondo', () => {
        const gruppi = gruppiPerCondominio([unita(1, 'Int. 1', VIA_ROMA), unita(2, 'Box', null), unita(3, 'Int. 4', TEST)]);

        expect(gruppi.map((g) => g.condominio)).toEqual(['Condominio test', 'Via roma', null]);
    });

    test('in ogni condominio prima le unità in corso, poi le altre; ciascuna parte in ordine di etichetta, «Int. 2» prima di «Int. 10»', () => {
        const [gruppo] = gruppiPerCondominio([
            unita(1, 'Int. 10', VIA_ROMA),
            unita(2, 'Int. 1', VIA_ROMA, { attivo: false, in_corso: false }),
            unita(3, 'Int. 2', VIA_ROMA),
            unita(4, 'Int. 3', VIA_ROMA, { in_corso: false, data_fine: '2025-12-31' }),
        ]);

        expect(gruppo.unita.map((u) => u.etichetta)).toEqual(['Int. 2', 'Int. 10', 'Int. 1', 'Int. 3']);
    });

    test('senza unità nessun gruppo', () => {
        expect(gruppiPerCondominio([])).toEqual([]);
    });
});

describe('le parole', () => {
    test('«1 unità», «3 unità»', () => {
        expect(quanteUnita(1)).toBe('1 unità');
        expect(quanteUnita(3)).toBe('3 unità');
    });

    test('«3 unità in 2 condomini», «2 unità in un condominio», senza condominio solo il numero', () => {
        expect(riassuntoDelleUnita([unita(1, 'A', VIA_ROMA), unita(2, 'B', VIA_ROMA), unita(3, 'C', TEST)])).toBe('3 unità in 2 condomini');
        expect(riassuntoDelleUnita([unita(1, 'A', VIA_ROMA), unita(2, 'B', VIA_ROMA)])).toBe('2 unità in un condominio');
        expect(riassuntoDelleUnita([unita(1, 'A', null)])).toBe('1 unità');
        expect(riassuntoDelleUnita([])).toBe('0 unità');
    });

    test('il ruolo con la maiuscola, anche quello scritto con il trattino basso', () => {
        expect(ruoloDellUnita('proprietario')).toBe('Proprietario');
        expect(ruoloDellUnita('nuda_proprietario')).toBe('Nudo proprietario');
        expect(ruoloDellUnita('usufruttuario')).toBe('Usufruttuario');
        expect(ruoloDellUnita(null)).toBe('—');
    });

    test('la quota all\'italiana, senza zeri in fondo', () => {
        expect(formattaQuota('100.00')).toBe('100');
        expect(formattaQuota('33.3333')).toBe('33,3333');
        expect(formattaQuota(50)).toBe('50');
        expect(formattaQuota(null)).toBeNull();
        expect(formattaQuota('')).toBeNull();
    });

    test('il periodo: «Periodo» con la fine, «Dal» senza, niente senza l\'inizio', () => {
        expect(periodoDellUnita({ data_inizio: '2024-01-01', data_fine: '2025-12-31' })).toEqual({ etichetta: 'Periodo', valore: '01/01/2024 – 31/12/2025' });
        expect(periodoDellUnita({ data_inizio: '2026-01-01', data_fine: null })).toEqual({ etichetta: 'Dal', valore: '01/01/2026' });
        expect(periodoDellUnita({ data_inizio: null, data_fine: '2025-12-31' })).toBeNull();
    });
});
