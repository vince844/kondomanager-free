// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Mese per mese» (compito 1, fase 4): `resources/js/components/portale/GraficoDeiMesi.vue`.
 *
 * Riceve `mesi` (`VersatoNelMese[]`). Un `Bar` di `vue-chartjs` in `[data-grafico="mesi"]`, alto 220 px (`h-[220px]`), con
 * `role="img"` e `aria-label` `trans('portale.grafici.mesi')`; i dati di `datiDeiMesi` (una serie, senza legenda) e le
 * opzioni di `opzioniDelGrafico` né compatte né impilate (l'asse delle cifre si vede); i colori letti dal tema, e il grafico
 * ridisegnato quando il tema cambia.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';

const disegni = vi.hoisted(() => ({ montati: 0, ultimi: [] as Array<{ data: any; options: any }> }));
vi.mock('vue-chartjs', () => {
    const finto = (nome: string) => defineComponent({
        name: nome,
        props: ['data', 'options'],
        setup(props) {
            disegni.montati++;
            disegni.ultimi.push(props as any);

            return () => h('canvas', { 'data-canvas': nome });
        },
    });

    return { Bar: finto('BarFinto'), Line: finto('LineFinto') };
});
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const GraficoDeiMesi = (await import('./GraficoDeiMesi.vue')).default;

const ultimo = () => disegni.ultimi.at(-1)!;

afterEach(() => {
    document.documentElement.classList.remove('dark');
    disegni.montati = 0;
    disegni.ultimi = [];
});

describe('GraficoDeiMesi', () => {
    test('il contenitore: alto 220 px, un\'immagine con le parole per chi non la vede', () => {
        const w = mount(GraficoDeiMesi, { props: { mesi: posizioneDiProva(6)!.mesi } as never });
        const grafico = w.find('[data-grafico="mesi"]');

        expect(grafico.attributes('role')).toBe('img');
        expect(grafico.attributes('aria-label')).toBe('portale.grafici.mesi');
        expect(grafico.classes()).toContain('h-[220px]');
    });

    test('dodici barre, una serie sola, senza legenda e con l\'asse delle cifre', () => {
        mount(GraficoDeiMesi, { props: { mesi: posizioneDiProva(6)!.mesi } as never });

        expect(ultimo().data.labels).toEqual(['dic', 'gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov']);
        expect(ultimo().data.datasets).toHaveLength(1);
        expect(ultimo().data.datasets[0].data).toEqual([0, 0, 0, 312, 0, 0, 312, 450, 0, 312, 0, 0]);
        expect(ultimo().options.plugins.legend.display).toBe(false);
        expect(ultimo().options.scales.y.display).not.toBe(false);
        expect(Boolean(ultimo().options.scales.x.stacked)).toBe(false);
    });

    test('quando il tema passa a scuro il grafico si ridisegna', async () => {
        mount(GraficoDeiMesi, { props: { mesi: posizioneDiProva(1)!.mesi } as never, attachTo: document.body });
        const prima = disegni.montati;

        document.documentElement.classList.add('dark');
        await new Promise((r) => setTimeout(r, 0));
        await flushPromises();

        expect(disegni.montati).toBeGreaterThan(prima);
    });
});
