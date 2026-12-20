// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test, vi } from 'vitest';
import { documentiInOrdine, etichettaStatoDocumento, etichettaTipoDocumento, parametriDeiDocumenti, tonoTipoDocumento } from '@/lib/portale/documenti';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

describe('logica pura dei Documenti', () => {
    test('traduce il tipo in parole leggibili e assegna un tono coerente', () => {
        expect(etichettaTipoDocumento('pdf')).toBe('portale.documenti.tipi.pdf');
        expect(etichettaTipoDocumento('foglio')).toBe('portale.documenti.tipi.foglio');
        expect(tonoTipoDocumento('pdf')).toBe('critico');
        expect(tonoTipoDocumento('foglio')).toBe('positivo');
        expect(tonoTipoDocumento('immagine')).toBe('assemblea');
        expect(tonoTipoDocumento('testo')).toBe('informazione');
        expect(tonoTipoDocumento('altro')).toBe('neutro');
    });

    test('il segno di un tuo documento non ancora uscito: «Da approvare», «Bozza», niente per uno uscito (19/12/2026)', () => {
        expect(etichettaStatoDocumento('da_approvare')).toBe('portale.documenti.in_attesa');
        expect(etichettaStatoDocumento('bozza')).toBe('portale.documenti.in_attesa');
        expect(etichettaStatoDocumento(null)).toBeNull();
        expect(etichettaStatoDocumento(undefined)).toBeNull();
    });

    test('compone solo i query param valorizzati', () => {
        expect(parametriDeiDocumenti({ condominio: null, cerca: '   ' })).toEqual({});
        expect(parametriDeiDocumenti({ condominio: 6, cerca: ' regolamento ' })).toEqual({
            condominio: 6,
            cerca: 'regolamento',
        });
    });

    test('mette in ordine i documenti della cartella; a parità di giorno per nome, poi per numero, senza toccare l\'elenco ricevuto (1533)', () => {
        const ricevuti = [
            { id: 3, nome: 'verbale', caricato_il: '2026-05-01' },
            { id: 1, nome: 'Bilancio', caricato_il: '2026-05-01' },
            { id: 2, nome: 'Assicurazione', caricato_il: '2025-01-10' },
            { id: 4, nome: 'Bilancio', caricato_il: '2026-05-01' },
        ];
        const ids = (elenco: { id: number }[]) => elenco.map((d) => d.id);

        expect(ids(documentiInOrdine(ricevuti, 'recenti'))).toEqual([1, 4, 3, 2]);
        expect(ids(documentiInOrdine(ricevuti, 'vecchi'))).toEqual([2, 1, 4, 3]);
        expect(ids(documentiInOrdine(ricevuti, 'nome'))).toEqual([2, 1, 4, 3]);
        expect(ids(ricevuti)).toEqual([3, 1, 2, 4]);
    });
});
