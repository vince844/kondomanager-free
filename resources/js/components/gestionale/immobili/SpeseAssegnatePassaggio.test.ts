// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro «Spese che hai assegnato tu a chi vende»: la spesa del citofono, € 300,00, data a Bianchi nel piano; Bianchi vende a Neri dal 01/10.
 * Le quattro strade con le cifre del server, «Resta» già scelta e consigliata, i due importi a mano, la nota, l'errore della somma, la riga della riserva.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import SpeseAssegnatePassaggio from './SpeseAssegnatePassaggio.vue';
import type { SpesaAssegnata } from '@/types/gestionale/passaggi';

const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

const cifre = (u: number, e: number, extra: Record<string, number> = {}) => ({ uscente: u, entrante: e,
    uscente_formattato: `€ ${(u / 100).toFixed(2).replace('.', ',')}`, entrante_formattato: `€ ${(e / 100).toFixed(2).replace('.', ',')}`, ...extra });

function spesa(altro: Partial<SpesaAssegnata> = {}): SpesaAssegnata {
    return {
        riga_fattura_id: 41, descrizione: 'Riparazione citofono', importo: 30000, importo_formattato: '€ 300,00', parte: 30000, parte_formattata: '€ 300,00',
        fattura_del: '15/11/2025', piano: 'Spese Interno 5', uscente: 'Bianchi', entrante: 'Neri', riserva: false, consigliata: 'resta',
        scelte: { resta: cifre(30000, 0), giorni: cifre(20980, 9020, { giorni_uscente: 214, giorni_entrante: 92 }), passa: cifre(0, 30000) },
        scelta: 'resta', nota: null, nella_coppia: 0, nella_coppia_formattato: '€ 0,00', frasi: [], ...altro,
    };
}

describe('il riquadro delle spese assegnate nel passaggio', () => {
    test('le quattro strade con le cifre del server, «Resta» già scelta e consigliata', () => {
        w = mount(SpeseAssegnatePassaggio, { attachTo: document.body, props: { spese: [spesa()], modelValue: {}, vendita: true } });
        expect(pulito(w.find('[data-testid="spese-assegnate"]').text())).toContain('Spese che hai assegnato tu a chi vende');
        expect(pulito(w.text())).toContain('Nel piano rate hai dato a Bianchi una spesa di una sola unità. Scegli come va dopo la vendita.');
        expect(pulito(w.text())).toContain('Riparazione citofono · € 300,00');
        expect(pulito(w.text())).toContain('fattura del 15/11/2025 · piano «Spese Interno 5»');
        const strade = ['resta', 'giorni', 'passa', 'a_mano'].map((v) => w!.find(`[data-testid="strada-${v}"]`));
        expect(strade.map((s) => pulito(s.find('[data-testid="cifre"]').text()))).toEqual([
            'Bianchi € 300,00 · Neri € 0,00',
            'Bianchi € 209,80 (214 giorni) · Neri € 90,20 (92 giorni)',
            'Bianchi € 0,00 · Neri € 300,00',
            'La somma deve fare € 300,00.',
        ]);
        expect(strade.map((s) => s.text().includes('Consigliata'))).toEqual([true, false, false, false]);
        expect((strade[0].find('input[type="radio"]').element as HTMLInputElement).checked).toBe(true);
        expect(pulito(w.text())).toContain('Resta scritta nel passaggio e nel registro delle modifiche, con chi l\'ha scritta e quando.');
        expect(w.find('[data-testid="nota-riserva"]').exists()).toBe(false);
    });

    test('scegliere una strada, scrivere i due importi e la nota manda la scelta', async () => {
        w = mount(SpeseAssegnatePassaggio, { attachTo: document.body, props: { spese: [spesa()], modelValue: {}, vendita: true } });
        await w.find('[data-testid="strada-giorni"] input[type="radio"]').setValue(true);
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual([{ 41: { scelta: 'giorni', importo_uscente: '', importo_entrante: '', nota: '' } }]);

        await w.setProps({ modelValue: { 41: { scelta: 'a_mano', importo_uscente: '', importo_entrante: '', nota: '' } } });
        await w.find('[data-testid="importo-uscente"]').setValue('250,00');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual([{ 41: { scelta: 'a_mano', importo_uscente: '250,00', importo_entrante: '', nota: '' } }]);
        await w.find('[data-testid="nota-spesa"]').setValue('Accordo nel rogito');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual([{ 41: { scelta: 'a_mano', importo_uscente: '', importo_entrante: '', nota: 'Accordo nel rogito' } }]);
    });

    test('l\'errore della somma sotto la spesa, e nella riserva la riga sull\'ordinaria', () => {
        w = mount(SpeseAssegnatePassaggio, { attachTo: document.body, props: { spese: [spesa({ riserva: true })], modelValue: {}, vendita: true,
            errori: { 'spese_assegnate.41': 'La somma dei due importi della spesa «Riparazione citofono» deve fare € 300,00: hai scritto € 250,00 e € 40,00.' } } });
        expect(pulito(w.text())).toContain('deve fare € 300,00: hai scritto € 250,00 e € 40,00.');
        expect(pulito(w.find('[data-testid="nota-riserva"]').text())).toBe('Con la riserva d\'usufrutto l\'ordinaria spetta per legge all\'usufruttuario (art. 1004 c.c.), e verso il '
            + 'condominio i due rispondono insieme (art. 67 disp. att. c.c.). Fra loro possono decidere diversamente: il programma consiglia «Resta».');
    });

    test('nell\'usufrutto «a chi esce» e «dopo l\'atto»; senza spese niente', async () => {
        w = mount(SpeseAssegnatePassaggio, { attachTo: document.body, props: { spese: [spesa()], modelValue: {}, vendita: false } });
        expect(pulito(w.text())).toContain('Spese che hai assegnato tu a chi esce');
        expect(pulito(w.text())).toContain('Scegli come va dopo l\'atto.');
        await w.setProps({ spese: [] });
        expect(w.find('[data-testid="spese-assegnate"]').exists()).toBe(false);
    });
});
