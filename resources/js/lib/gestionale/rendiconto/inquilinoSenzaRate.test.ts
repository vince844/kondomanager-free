// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { allInquilino, cambiaGliAnniDopo, conguaglioDiChiHaLeRate, erroreDellImporto, fraseDellaScelta, propostaCheCambia, SCELTE_SENZA_RATE, type SenzaRate } from './inquilinoSenzaRate';

// Il caso della scheda: Nora senza rate, la sua parte € 190,55; Bianchi senza quella parte −€ 130,55.
const nora = { base_a_chi: -13055, parte: 19055 };

describe('l\'inquilino senza rate', () => {
    it('quattro scelte, con le etichette corte su una riga', () => {
        expect(SCELTE_SENZA_RATE.map((s) => s.etichetta)).toEqual(['Rimborsa', 'Al condominio', 'Non rimborsa', 'Due importi']);
    });

    it('il piede: Bianchi € 60,00 con «Rimborsa» e «Non rimborsa», −€ 130,55 con «Al condominio», −€ 40,00 con € 100,00 all\'inquilino', () => {
        expect(conguaglioDiChiHaLeRate(nora, 'proprietario_rimborsa', 0)).toBe(6000);
        expect(conguaglioDiChiHaLeRate(nora, 'fra_loro', 0)).toBe(6000);
        expect(conguaglioDiChiHaLeRate(nora, 'inquilino', 0)).toBe(-13055);
        expect(conguaglioDiChiHaLeRate(nora, 'due_importi', 10000)).toBe(-4000);
        expect(allInquilino('due_importi', 19055, 50000)).toBe(19055);
        expect(conguaglioDiChiHaLeRate({ base_a_chi: null, parte: 1 }, 'inquilino', 0)).toBeNull();
    });

    it('la frase sotto la barra', () => {
        expect(fraseDellaScelta('proprietario_rimborsa', 'Nora', 'Bianchi')).toBe('Li chiede il condominio a Bianchi; Nora glieli rimborsa.');
        expect(fraseDellaScelta('inquilino', 'Nora', 'Bianchi')).toBe('Li chiede il condominio a Nora; niente rimborso.');
    });

    it('la frase con la parte a credito parla del credito, non di una spesa (Coda 865)', () => {
        expect(fraseDellaScelta('proprietario_rimborsa', 'Nora', 'Bianchi', -19055)).toBe('Il credito va a Bianchi, che lo dà a Nora.');
        expect(fraseDellaScelta('inquilino', 'Nora', 'Bianchi', -19055)).toBe('Il credito va a Nora; niente rimborso.');
        expect(fraseDellaScelta('fra_loro', 'Nora', 'Bianchi', -19055)).toBe('Il credito va a Bianchi; niente rimborso, fra loro.');
        expect(fraseDellaScelta('due_importi', 'Nora', 'Bianchi', -19055)).toBe('Scrivi quanto del credito va a Nora; il resto a Bianchi, che glielo dà.');
        // A debito le frasi di sempre, con o senza la cifra.
        expect(fraseDellaScelta('proprietario_rimborsa', 'Nora', 'Bianchi', 19055)).toBe('Li chiede il condominio a Bianchi; Nora glieli rimborsa.');
    });

    it('«Due importi» con la parte a credito: il segno della parte, anche scritto senza il meno, mai oltre', () => {
        expect(allInquilino('due_importi', -19055, -10000)).toBe(-10000);
        expect(allInquilino('due_importi', -19055, 10000)).toBe(-10000);
        expect(allInquilino('due_importi', -19055, -50000)).toBe(-19055);
        expect(allInquilino('due_importi', -19055, 0)).toBe(0);
        expect(allInquilino('due_importi', 19055, -10000)).toBe(0);
        // Bianchi senza quella parte € 100,00; con € -100,00 a Nora il resto, € -90,55, va a lui: € 9,45.
        expect(conguaglioDiChiHaLeRate({ base_a_chi: 10000, parte: -19055 }, 'due_importi', -10000)).toBe(945);
    });

    it('le altre righe non salvate che cambiano proposta: «Due importi» propone «Rimborsa»; salvare la riga com\'è non cambia niente', () => {
        const x = { scelta: 'proprietario_rimborsa', salvata: false, parte: 19055, importo_salvato: null, nota: null, chiuso: false,
            altre_non_salvate: [{ nome: 'Luca', scelta: 'proprietario_rimborsa' }, { nome: 'Luca', scelta: 'proprietario_rimborsa' }, { nome: 'Mara', scelta: 'proprietario_rimborsa' }] } as unknown as SenzaRate;
        expect(propostaCheCambia(x, 'inquilino', 0, '')).toEqual(['Luca', 'Mara']);
        expect(propostaCheCambia(x, 'fra_loro', 0, '')).toEqual(['Luca', 'Mara']);
        expect(propostaCheCambia(x, 'proprietario_rimborsa', 0, '')).toEqual([]);
        expect(propostaCheCambia(x, 'due_importi', 10000, '')).toEqual([]);
        expect(propostaCheCambia({ ...x, chiuso: true }, 'inquilino', 0, '')).toEqual([]);

        const salvata = { ...x, scelta: 'inquilino', salvata: true, nota: 'contratto' } as SenzaRate;
        expect(propostaCheCambia(salvata, 'inquilino', 0, 'contratto ')).toEqual([]);
        expect(propostaCheCambia(salvata, 'inquilino', 0, 'contratto nuovo')).toEqual(['Luca', 'Mara']);
        const due = { ...salvata, scelta: 'due_importi', importo_salvato: 10000,
            altre_non_salvate: [{ nome: 'Luca', scelta: 'fra_loro' }] } as SenzaRate;
        expect(propostaCheCambia(due, 'due_importi', 10000, 'contratto')).toEqual([]);
        expect(propostaCheCambia(due, 'due_importi', 9000, 'contratto')).toEqual(['Luca']);
    });
});

describe('prima di salvare', () => {
    const x = { scelta: 'proprietario_rimborsa', salvata: false, parte: 19055, importo_salvato: null, nota: null, chiuso: false, anni_dopo: true, altre_non_salvate: [] } as unknown as SenzaRate;

    it('un importo negativo con la parte a debito si dice subito, come fa il server', () => {
        expect(erroreDellImporto('due_importi', 19055, -10000)).toBe('Da € 0,00 a € 190,55, la sua parte.');
        expect(erroreDellImporto('due_importi', 19055, 10000)).toBeNull();
        expect(erroreDellImporto('due_importi', -19055, 10000)).toBeNull();
        expect(erroreDellImporto('inquilino', 19055, -10000)).toBeNull();
    });

    it('con esercizi dopo aperti, cambiando la scelta cambia anche la loro proposta', () => {
        expect(cambiaGliAnniDopo(x, 'inquilino', 0, '')).toBe(true);
        expect(cambiaGliAnniDopo(x, 'proprietario_rimborsa', 0, '')).toBe(false);
        expect(cambiaGliAnniDopo({ ...x, anni_dopo: false }, 'inquilino', 0, '')).toBe(false);
        expect(cambiaGliAnniDopo({ ...x, chiuso: true }, 'inquilino', 0, '')).toBe(false);
    });
});
