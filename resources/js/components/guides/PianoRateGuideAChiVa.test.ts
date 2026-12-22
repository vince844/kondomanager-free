// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida del nuovo piano rate: la scheda «A chi va» (la spesa di un'unità con la data fuori dal periodo del piano, il menu del carrello) e i tre modi
 * di distribuire il pregresso, a schema, senza la frase di prima («il condòmino non distingue più il vecchio dal nuovo»: un debito di prima resta
 * riconoscibile). E «Come scelgo?» che la apre sulla scheda giusta.
 *
 * Si monta la guida con i segnaposto del foglio e delle schede, e si legge il testo con gli spazi normalizzati.
 * Cosa resta scoperto: il disegno, a video.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PianoRateGuide from './PianoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
    Tabs: { props: ['modelValue'], template: '<div :data-scheda="modelValue"><slot /></div>' }, TabsList: passa, TabsTrigger: passa, TabsContent: passa,
};
const monta = (props: Record<string, unknown> = { open: true }) => mount(PianoRateGuide as never, { props, global: { stubs } });
const testo = (w: ReturnType<typeof monta>, sel?: string) => (sel ? w.find(sel).text() : w.text()).replace(/\s+/g, ' ');

describe('la guida del piano rate', () => {
    test('la scheda «A chi va»: quando compare, le tre scelte, le cifre, che cosa resta scritto', () => {
        const t = testo(monta(), '[data-testid="guida-a-chi-va"]');

        expect(t).toContain('Quando la fattura è di prima dell\'inizio dell\'esercizio, o di dopo la sua fine, e l\'unità ha cambiato titolare in mezzo.');
        expect(t).toContain('Non su una pregressa: la sua spesa sta sulle tabelle, non su un\'unità.');
        expect(t).toContain('Sui giorni di quest\'anno (già scelta)');
        expect(t).toContain('A chi era titolare il giorno della fattura: la paga tutta lui.');
        expect(t).toContain('Una fattura di dopo la fine dell\'esercizio, registrata in questo, conta nel consuntivo di questo esercizio.');
        expect(t).toContain('Sul piano già creato non si cambia: elimina il piano in bozza e ricrealo dal carrello per scegliere di nuovo (con le rate emesse, prima annulla le emissioni).');
        expect(t).toContain('Se modifichi la fattura, la scelta resta sulla riga che non cambia unità, voce e importo; se la riga cambia, la spesa torna sui giorni del piano e il registro del piano lo dice.');
        expect(t).toContain('Se la persona indicata non è più titolare dell\'unità (un passaggio annullato), «Ricalcola» si ferma e dice quale fattura; il consuntivo intanto divide la spesa sui giorni del piano.');
        // Sul piano creato non c'è il menu: la guida non dice di cambiarla «in bozza».
        expect(t).not.toContain('Si cambia solo con il piano in bozza');
    });

    test('i due menu del pregresso, a schema: il debito di prima resta riconoscibile', () => {
        const t = testo(monta(), '[data-testid="guida-tre-modi"]');

        // PR 86 (Coda 782): due menu, uno per i debiti e uno per i crediti, con il caso delle tre rate da € 300,00.
        expect(t).toContain('Due menu: «Debiti pregressi» e «Crediti pregressi». Le scelte sono le stesse; i crediti hanno in più «A esaurimento».');
        expect(t).toContain('Prima rata: il debito si aggiunge alla rata 1; il credito la riduce, anche sotto zero.');
        expect(t).toContain('Il caso, con tre rate da € 300,00: € 150,00 di debito in «Prima rata» danno € 450,00 · € 300,00 · € 300,00.');
        expect(t).toContain('Un debito di prima resta riconoscibile: un versamento parziale lo paga per primo, e gli elenchi gli danno l\'età della sua origine.');
        expect(t).toContain('Un credito di prima riduce la rata e non si vede più a parte.');
        expect(t).not.toContain('il condòmino non distingue più il vecchio dal nuovo');
    });

    test('i saldi solidali: quando le quote dell\'unità non fanno 100', () => {
        expect(testo(monta())).toContain('Se le quote dell\'unità non fanno 100, un riquadro ambra dice a chi va il pregresso: correggi le quote o scegli «Divido a mano».');
    });

    test('si apre sulla scheda chiesta, «Tipo» senza', async () => {
        const w = monta({ open: false, scheda: 'a-chi-va' });
        await w.setProps({ open: true, scheda: 'a-chi-va' });
        expect(w.find('[data-scheda]').attributes('data-scheda')).toBe('a-chi-va');

        await w.setProps({ open: false, scheda: undefined });
        await w.setProps({ open: true, scheda: undefined });
        expect(w.find('[data-scheda]').attributes('data-scheda')).toBe('tipo');
    });
});
