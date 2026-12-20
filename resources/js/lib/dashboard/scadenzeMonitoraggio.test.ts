// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import {
    calcolaAnelloSalute,
    checkupAreeSingoloCondominio,
    etichettaDeltaScadenza,
    filtraCondominiMonitoraggio,
    filtraVociScadenze,
    formatGiornoMese,
    type CondominioMonitoraggio,
    type VoceScadenzaStudio,
} from './scadenzeMonitoraggio';

const vociDiProva: VoceScadenzaStudio[] = [
    {
        id: 'f1',
        data: '2026-11-19',
        orizzonte: 'scadute',
        giorni_delta: -8,
        tipo: 'fornitori',
        titolo: 'Fattura pulizia',
        dettaglio: 'Da saldare',
        condominio_id: 1,
        condominio: 'Belvedere',
        importo_cents: 89000,
        uscita: true,
        azione_label: 'Fattura',
        url: '/admin/gestionale/1/fatture/1',
    },
    {
        id: 'r1',
        data: '2026-12-02',
        orizzonte: '7gg',
        giorni_delta: 5,
        tipo: 'rate',
        titolo: '4ª rata ordinaria',
        dettaglio: 'Incasso atteso',
        condominio_id: 2,
        condominio: 'Magnolie',
        importo_cents: 620000,
        uscita: false,
        azione_label: 'Piano rate',
        url: '/admin/gestionale/2/esercizi/1/piani-rate',
    },
    {
        id: 'f24-1',
        data: '2026-12-16',
        orizzonte: '30gg',
        giorni_delta: 19,
        tipo: 'f24',
        titolo: 'Delega F24',
        dettaglio: 'Aperta',
        condominio_id: 2,
        condominio: 'Magnolie',
        importo_cents: 64000,
        uscita: true,
        azione_label: 'Ritenute e F24',
        url: '/admin/gestionale/2/f24/1',
    },
];

const condominiDiProva: CondominioMonitoraggio[] = [
    {
        id: 1,
        nome: 'Via delle Acacie 12',
        unita: 24,
        riscossione: 24,
        emesso_cents: 1630000,
        insoluto_cents: 1240000,
        liquidita_cents: -320000,
        stato: 'critico',
        anomalie: [
            { area: 'liquidita', label: 'Liquidità', testo: 'Saldo negativo', gravita: 'critico', url: '/casse' },
            { area: 'morosita', label: 'Morosità', testo: '24% riscosso', gravita: 'critico', url: '/rate' },
        ],
        azione_principale: { label: 'Conti', url: '/casse' },
        gestionale_url: '/admin/gestionale/1',
    },
    {
        id: 2,
        nome: 'Magnolie',
        unita: 18,
        riscossione: 88,
        emesso_cents: 1000000,
        insoluto_cents: 120000,
        liquidita_cents: 800000,
        stato: 'attenzione',
        anomalie: [
            { area: 'f24', label: 'Fisco e F24', testo: '1 delega aperta', gravita: 'attenzione', url: '/f24' },
        ],
        azione_principale: { label: 'Ritenute e F24', url: '/f24' },
        gestionale_url: '/admin/gestionale/2',
    },
    {
        id: 3,
        nome: 'San Marco',
        unita: 20,
        riscossione: 96,
        emesso_cents: 1000000,
        insoluto_cents: 40000,
        liquidita_cents: 1500000,
        stato: 'regolare',
        anomalie: [],
        azione_principale: { label: 'Gestionale', url: '/admin/gestionale/3' },
        gestionale_url: '/admin/gestionale/3',
    },
];

describe('scadenzeMonitoraggio', () => {
    test('formatta giorno/mese e delta scadenza in italiano', () => {
        expect(formatGiornoMese('2026-12-16')).toEqual({ giorno: '16', mese: 'dic' });
        expect(etichettaDeltaScadenza(-3)).toBe('Scaduta 3 gg fa');
        expect(etichettaDeltaScadenza(0)).toBe('Scade oggi');
        expect(etichettaDeltaScadenza(1)).toBe('Domani');
        expect(etichettaDeltaScadenza(5)).toBe('tra 5 gg');
    });

    test('filtra scadenze per orizzonte e categoria', () => {
        expect(filtraVociScadenze(vociDiProva, 'scadute', 'tutte')).toHaveLength(1);
        expect(filtraVociScadenze(vociDiProva, '7gg', 'tutte')).toHaveLength(1);
        expect(filtraVociScadenze(vociDiProva, '30gg', 'tutte')).toHaveLength(2);
        expect(filtraVociScadenze(vociDiProva, 'tutte', 'f24')).toHaveLength(1);
    });

    test('calcola la stessa geometria ad anello sia per lo studio sia per le 5 aree del singolo condominio', () => {
        const studio = calcolaAnelloSalute(21, 5, 3);
        expect(studio.percRegolari).toBe(72);
        expect(studio.lReg).toBeGreaterThan(studio.lAtt);
        expect(studio.lAtt).toBeGreaterThan(studio.lCrit);

        const checkup = checkupAreeSingoloCondominio(condominiDiProva[0]);
        expect(checkup).toHaveLength(5);
        expect(checkup.filter((a) => a.statoArea === 'ok')).toHaveLength(3);
        expect(checkup.filter((a) => a.statoArea === 'critico')).toHaveLength(2);

        const anelloSingolo = calcolaAnelloSalute(3, 0, 2);
        expect(anelloSingolo.percRegolari).toBe(60);
        expect(anelloSingolo.lAtt).toBe(0);
    });

    test('filtra i condomini monitorati per stato e area, mantenendo visibile il condominio singolo anche se regolare', () => {
        expect(filtraCondominiMonitoraggio(condominiDiProva, 'attenzionati', null, false)).toHaveLength(2);
        expect(filtraCondominiMonitoraggio(condominiDiProva, 'critico', null, false)).toHaveLength(1);
        expect(filtraCondominiMonitoraggio(condominiDiProva, 'attenzionati', 'f24', false).map((c) => c.id)).toEqual([2]);
        expect(filtraCondominiMonitoraggio([condominiDiProva[2]], 'attenzionati', null, true)).toHaveLength(1);
    });
});
