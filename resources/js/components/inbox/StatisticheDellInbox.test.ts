// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il cassetto «Statistiche» dell'Action inbox, montato con Chart.js finto: i segnaposto finché i numeri non arrivano (o sono ancora dell'altro periodo), le
 * tessere e le legende con i numeri, le date e il condominio, le linguette del periodo che chiedono alla pagina l'altro periodo, i tre grafici, «I numeri»,
 * le righe per tipo e le colonne della tabella per condominio (al telefono «Chiusi» e «Per chiudere» escono).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import type { StatisticheDellInbox } from '@/lib/inbox/statisticheDellInbox';

const disegni = vi.hoisted(() => ({ grafici: [] as Array<{ tipo: string; data: any; options: any }> }));
const finto = (tipo: string) => defineComponent({
    name: `${tipo}Finto`,
    props: ['data', 'options', 'plugins'],
    setup(props) {
        disegni.grafici.push({ tipo, data: props.data, options: props.options });

        return () => h('canvas', { 'data-grafico': tipo });
    },
});
vi.mock('vue-chartjs', () => ({ Bar: finto('Bar'), Line: finto('Line') }));
vi.mock('chart.js', () => ({ Chart: { register: vi.fn() }, BarController: {}, BarElement: {}, LineController: {}, LineElement: {}, PointElement: {},
    CategoryScale: {}, LinearScale: {}, Filler: {}, Tooltip: {} }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Cassetto = (await import('./StatisticheDellInbox.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
    disegni.grafici.length = 0;
});

const colonna = (etichetta: string, da: string, a: string, n: Record<string, number> = {}) => ({
    etichetta, da, a, arrivati: 0, chiusi: 0, inTempo: 0, inRitardo: 0, arretrato: 0, ...n,
});

function statistiche(periodo: '3m' | '12m' = '3m'): StatisticheDellInbox {
    return {
        periodo, oggi: '04/12/2026', aperti: 138, scaduti: 111, da: '07/09/2026', a: '04/12/2026',
        arrivati: 106, chiusi: 17, conScadenza: 14, inTempo: 11, mediana: 0,
        colonne: [
            colonna('16 nov', '16/11/2026', '22/11/2026', { arrivati: 24, chiusi: 3, inTempo: 2, inRitardo: 1, arretrato: 130 }),
            colonna('23 nov', '23/11/2026', '29/11/2026', { arrivati: 70, chiusi: 14, inTempo: 9, inRitardo: 2, arretrato: 126 }),
            colonna('30 nov', '30/11/2026', '04/12/2026', { arrivati: 12, arretrato: 138 }),
        ],
        tipi: [
            { tipo: 'controllo_incassi', nome: 'Verifica incassi', chiusi: 1, mediana: 5 },
            { tipo: 'da_moderare', nome: 'Da moderare', chiusi: 3, mediana: 0 },
        ],
        condomini: [
            { id: 3, nome: 'Condominio Via dei Tigli 51', aperti: 24, scaduti: 23, chiusi: 0, mediana: null },
            { id: 7, nome: 'Via roma', aperti: 16, scaduti: 0, chiusi: 15, mediana: 0 },
            { id: null, nome: 'Generale', aperti: 1, scaduti: 0, chiusi: 2, mediana: 2.5 },
        ],
    };
}

async function apri(props: Record<string, unknown>) {
    w = mount(Cassetto, { attachTo: document.body, props: { open: true, periodo: '3m', condominio: null, ...props } as any });
    await flushPromises();
}
const tutti = (selettore: string) => [...document.body.querySelectorAll(selettore)] as HTMLElement[];
const uno = (selettore: string) => document.body.querySelector(selettore) as HTMLElement | null;
const testo = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();
/** Il testo dei figli, uno dopo l'altro: le celle di una riga, le righe di una tessera. */
const pezzi = (el: Element) => [...el.children].map(testo).filter(Boolean).join(' ');

describe('il cassetto «Statistiche»', () => {
    test('senza i numeri: i segnaposto grigi, nessuna tessera, nessun grafico; il titolo e le linguette ci sono già', async () => {
        await apri({ statistiche: null });
        expect(uno('[data-testid="cassetto-statistiche"]')).not.toBeNull();
        expect(testo(uno('[data-testid="cassetto-statistiche"]'))).toContain('Statistiche');
        expect(tutti('[data-testid="tessera-segnaposto"]')).toHaveLength(4);
        expect(tutti('[data-testid="riquadro-segnaposto"]')).toHaveLength(5);
        expect(tutti('[data-tessera]')).toHaveLength(0);
        expect(tutti('canvas')).toHaveLength(0);
        expect(uno('[data-testid="date-statistiche"]')).toBeNull();
        expect(tutti('[data-periodo]').map(testo)).toEqual(['Ultimi 3 mesi', 'Ultimi 12 mesi']);
        // Senza la prop è lo stesso.
        w!.unmount();
        document.body.innerHTML = '';
        await apri({});
        expect(tutti('[data-testid="tessera-segnaposto"]')).toHaveLength(4);
    });

    test('i numeri di un altro periodo, mentre arrivano quelli nuovi, non si mostrano sotto la linguetta sbagliata', async () => {
        await apri({ statistiche: statistiche('3m'), periodo: '12m' });
        expect(tutti('[data-testid="tessera-segnaposto"]')).toHaveLength(4);
        expect(uno('[data-periodo="12m"]')!.getAttribute('aria-pressed')).toBe('true');
    });

    test('le quattro tessere con i numeri, le date con il condominio, le legende con i totali', async () => {
        await apri({ statistiche: statistiche(), condominio: 'Via roma' });
        expect(tutti('[data-tessera]').map(pezzi)).toEqual([
            'Arrivati 106 compiti nuovi',
            'Chiusi 17 compiti chiusi',
            'Chiusi in tempo 79% 11 su 14 con una scadenza',
            'Per chiudere 0 giorni la metà dei compiti',
        ]);
        expect(testo(uno('[data-testid="date-statistiche"]'))).toBe('Dal 07/09/2026 al 04/12/2026 · Via roma');
        expect(tutti('[data-testid="legenda"]').map(testo)).toEqual(['Arrivati 106 Chiusi 17', 'In tempo 11 In ritardo 3']);
        expect(testo(uno('[data-riquadro="arretrato"]'))).toContain('I compiti aperti alla fine di ogni settimana; oggi 138, 111 scaduti.');
        expect(tutti('[data-testid="tessera-segnaposto"]')).toHaveLength(0);
    });

    test('le linguette del periodo: un clic sull\'altra chiede l\'altro periodo, un clic su quella scelta non fa niente', async () => {
        await apri({ statistiche: statistiche() });
        expect(uno('[data-periodo="3m"]')!.getAttribute('aria-pressed')).toBe('true');
        uno('[data-periodo="12m"]')!.click();
        uno('[data-periodo="3m"]')!.click();
        await flushPromises();
        expect(w!.emitted('periodo')).toEqual([['12m']]);
    });

    test('«Chiudi» chiude il cassetto', async () => {
        await apri({ statistiche: statistiche() });
        uno('[data-testid="chiudi-statistiche"]')!.click();
        await flushPromises();
        expect(w!.emitted('update:open')).toEqual([[false]]);
    });

    test('i tre grafici: le barre affiancate, la linea dell\'arretrato e le barre impilate, con le colonne del periodo', async () => {
        await apri({ statistiche: statistiche() });
        expect(disegni.grafici.map((g) => g.tipo)).toEqual(['Bar', 'Line', 'Bar']);
        const [arrivati, arretrato, inTempo] = disegni.grafici;
        expect(arrivati.data.labels).toEqual(['16 nov', '23 nov', '30 nov']);
        expect(arrivati.data.datasets.map((d: { data: number[] }) => d.data)).toEqual([[24, 70, 12], [3, 14, 0]]);
        expect(arretrato.data.datasets[0].data).toEqual([130, 126, 138]);
        expect(inTempo.options.scales.x.stacked).toBe(true);
        expect(inTempo.data.datasets.slice(0, 2).map((d: { data: number[] }) => d.data)).toEqual([[2, 9, 0], [1, 2, 0]]);
        expect(uno('[data-riquadro="arretrato"] [role="img"]')!.getAttribute('aria-label')).toBe("L'arretrato alla fine di ogni settimana: 16 nov 130, 23 nov 126, 30 nov 138.");
    });

    test('«I numeri» sotto i due grafici a barre: una riga per colonna, con le sue date', async () => {
        await apri({ statistiche: statistiche() });
        const righe = (r: string) => tutti(`[data-numeri="${r}"] tr`).map(pezzi);
        expect(tutti('details').map((d) => d.dataset.numeri)).toEqual(['arrivatiEChiusi', 'inTempo']);
        expect(righe('arrivatiEChiusi')).toEqual(['settimana Arrivati Chiusi', 'dal 16/11 al 22/11 24 3', 'dal 23/11 al 29/11 70 14', 'dal 30/11 al 04/12 12 0']);
        expect(righe('inTempo')[1]).toBe('dal 16/11 al 22/11 2 1');
    });

    test('per tipo: il nome con quanti, la barra e i giorni; nessun chiuso, una frase', async () => {
        await apri({ statistiche: statistiche() });
        const righe = tutti('[data-testid="per-tipo"] li');
        expect(righe.map(pezzi)).toEqual(['Verifica incassi · 1 5 giorni', 'Da moderare · 3 in giornata']);
        expect(righe[0].getAttribute('title')).toBe('Verifica incassi: 1 chiuso, la metà entro 5 giorni');
        w!.unmount();
        document.body.innerHTML = '';
        await apri({ statistiche: { ...statistiche(), tipi: [] } });
        expect(testo(uno('[data-riquadro="perTipo"]'))).toContain('Nessun compito chiuso nel periodo.');
    });

    test('per condominio: le cinque colonne fisse, gli scaduti in rosso; al telefono «Chiusi» e «Per chiudere» escono', async () => {
        await apri({ statistiche: statistiche() });
        const intestazioni = tutti('[data-testid="per-condominio"] th');
        expect(intestazioni.map(testo)).toEqual(['Condominio', 'Aperti', 'Scaduti', 'Chiusi', 'Per chiudere']);
        expect(intestazioni.map((th) => th.classList.contains('hidden') && th.classList.contains('sm:table-cell'))).toEqual([false, false, false, true, true]);
        const righe = tutti('[data-testid="per-condominio"] tbody tr');
        expect(righe.map(pezzi)).toEqual(['Condominio Via dei Tigli 51 24 23 0 —', 'Via roma 16 0 15 in giornata', 'Generale 1 0 2 2,5 giorni']);
        expect(righe.map((r) => [...r.children].map((td) => td.classList.contains('hidden')))).toEqual(Array(3).fill([false, false, false, true, true]));
        expect(righe[0].children[2].className).toContain('text-red-600');
        expect(righe[1].children[2].className).toContain('text-muted-foreground');
    });

    test('nessun carattere sotto i 12 pixel', async () => {
        await apri({ statistiche: statistiche() });
        const html = uno('[data-testid="cassetto-statistiche"]')!.outerHTML;
        expect(html).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });
});
