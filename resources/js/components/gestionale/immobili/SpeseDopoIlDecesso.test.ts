// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Decisioni 1143 e 1146 (1.13.0-beta.2): la successione di Rossi, morto il 10/09/2026, registrata il 15/03/2027 con il 2026 approvato. Il riquadro
 * «Le spese del 2026 dopo il decesso» dice la cifra e le due scelte con le frasi del server; di serie «Restano a Rossi», e il clic sull'altra la manda su.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import SpeseDopoIlDecesso from './SpeseDopoIlDecesso.vue';
import type { SpeseDopoIlDecesso as Riquadro } from '@/types/gestionale/passaggi';

const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const riquadro: Riquadro = {
    scelta: 'restano', titolo: 'Le spese del 2026 dopo il decesso', importo: 41250, importo_formattato: '€ 412,50', dal: '2026-09-10', al: '2026-12-31',
    esercizi: [{ id: 1, nome: 'Esercizio 2026', stato: 'approvato' }], esercizio_in_corso: 'Esercizio 2027',
    per_erede: [{ anagrafica_id: 8, nome: 'Anna', importo: 20625, importo_formattato: '€ 206,25' }, { anagrafica_id: 9, nome: 'Marco', importo: 20625, importo_formattato: '€ 206,25' }],
    frase: '€ 412,50 dell\'unità «Interno 4», dal 10/09/2026 al 31/12/2026. Nel rendiconto approvato sono di Rossi.',
    etichetta_restano: 'Restano a Rossi',
    frase_restano: 'Il 2026 non cambia. Se non le ha pagate, vanno agli eredi con l\'arretrato, come scegli sotto.',
    etichetta_agli_eredi: 'Passano agli eredi nel 2027',
    frase_agli_eredi: 'Un conguaglio nei saldi del 2027: − € 412,50 a Rossi, + € 206,25 ad Anna e a Marco.',
    frase_cosa_cambia: 'Le spese del 2026 dopo il decesso, € 412,50, restano a Rossi: il 2026 non cambia.',
};

describe('il riquadro delle spese dopo il decesso nella successione registrata tardi', () => {
    test('le frasi sotto le due scelte sono a 12 px (`text-xs`), non sotto', () => {
        w = mount(SpeseDopoIlDecesso, { props: { riquadro, modelValue: 'restano' } });
        for (const scelta of ['scelta-restano', 'scelta-agli-eredi']) {
            const frase = w.findAll(`[data-testid="${scelta}"] span span`)[1];
            expect(frase.classes()).toContain('text-xs');
            expect(frase.classes().some((c) => /^text-\[\d+px\]$/.test(c))).toBe(false);
        }
    });

    test('il titolo, la frase e le due scelte con le frasi del server; di serie «Restano a Rossi»', () => {
        w = mount(SpeseDopoIlDecesso, { props: { riquadro, modelValue: 'restano' } });
        expect(pulito(w.get('[data-testid="titolo-spese-dopo-il-decesso"]').text())).toBe('Le spese del 2026 dopo il decesso');
        expect(pulito(w.get('[data-testid="frase-spese-dopo-il-decesso"]').text())).toBe(riquadro.frase);
        expect(w.findAll('[data-testid="scelta-restano"] span span').map((s) => pulito(s.text()))).toEqual(['Restano a Rossi', riquadro.frase_restano]);
        expect(w.findAll('[data-testid="scelta-agli-eredi"] span span').map((s) => pulito(s.text()))).toEqual(['Passano agli eredi nel 2027', riquadro.frase_agli_eredi]);
        expect((w.get('[data-testid="scelta-restano"] input').element as HTMLInputElement).checked).toBe(true);
        expect((w.get('[data-testid="scelta-agli-eredi"] input').element as HTMLInputElement).checked).toBe(false);
    });

    test('il clic su «Passano agli eredi nel 2027» manda su la scelta; con la scelta fatta il radio è quello', async () => {
        w = mount(SpeseDopoIlDecesso, { props: { riquadro, modelValue: 'restano' } });
        await w.get('[data-testid="scelta-agli-eredi"] input').trigger('change');
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['agli_eredi']);

        await w.setProps({ modelValue: 'agli_eredi' });
        expect((w.get('[data-testid="scelta-agli-eredi"] input').element as HTMLInputElement).checked).toBe(true);
        expect((w.get('[data-testid="scelta-restano"] input').element as HTMLInputElement).checked).toBe(false);
    });

    test('decisione 1407: senza un esercizio in corso «Passano agli eredi» è spenta, e la frase dice di aprirlo', () => {
        const frase = 'Si scrive nei saldi dell\'esercizio in corso, che non c\'è: prima apri il nuovo esercizio.';
        w = mount(SpeseDopoIlDecesso, { props: { riquadro: { ...riquadro, agli_eredi_possibile: false, frase_agli_eredi: frase }, modelValue: 'restano' } });
        expect((w.get('[data-testid="scelta-agli-eredi"] input').element as HTMLInputElement).disabled).toBe(true);
        expect(pulito(w.get('[data-testid="scelta-agli-eredi"]').text())).toContain(frase);
        expect((w.get('[data-testid="scelta-restano"] input').element as HTMLInputElement).disabled).toBe(false);
    });
});
