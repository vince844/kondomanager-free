// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { StatisticheStudio } from '@/lib/dashboard/statisticheStudio';

const visite = vi.hoisted(() => ({ url: null as string | null }));

vi.mock('@inertiajs/vue3', () => ({
    InfiniteScroll: { template: '<div data-infinite-scroll><slot /></div>' },
    router: {
        visit: (url: string) => {
            visite.url = url;
        },
    },
}));

const SchedaStatisticheStudio = (await import('./SchedaStatisticheStudio.vue')).default;

const datiDiProva: StatisticheStudio = {
    riepilogo: {
        emesso_cents: 200000,
        incassato_cents: 140000,
        tasso_riscossione: 70,
        insoluto_cents: 60000,
        posizioni_scadute: 3,
        scadute_oltre_6_mesi: 1,
        liquidita_cents: 230000,
        uscite_periodo_cents: 85000,
    },
    serie_mensile: Array.from({ length: 12 }, (_, i) => ({
        chiave: `2026-${String(i + 1).padStart(2, '0')}`,
        etichetta: ['Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'][i],
        incassi_cents: 25000,
        uscite_cents: 12000,
    })),
    condomini_salute: [
        {
            id: 1,
            nome: 'Condominio delle Magnolie',
            unita: 18,
            emesso_cents: 100000,
            incassato_cents: 90000,
            tasso_riscossione: 90,
            insoluto_cents: 10000,
            liquidita_cents: 180000,
            stato: 'in_linea',
            gestionale_url: '/admin/gestionale/1',
        },
        {
            id: 2,
            nome: 'Condominio dei Tigli',
            unita: 12,
            emesso_cents: 100000,
            incassato_cents: 50000,
            tasso_riscossione: 50,
            insoluto_cents: 50000,
            liquidita_cents: 50000,
            stato: 'critico',
            gestionale_url: '/admin/gestionale/2',
            rate_scadute_url: '/admin/gestionale/2/rate-scadute',
            casse_url: '/admin/gestionale/2/casse',
        },
    ],
    operativita: {
        f24_aperti_cents: 35000,
        f24_aperti_count: 1,
        fatture_scadenza_30gg_cents: 42000,
        fatture_scadenza_30gg_count: 2,
        segnalazioni_chiuse_30gg: 8,
        segnalazioni_totali_30gg: 10,
        assemblee_anno_tenute: 4,
        assemblee_anno_totali: 6,
        prossime_f24: [
            {
                id: 10,
                condominio: 'Condominio delle Magnolie',
                data_scadenza: '2026-12-16',
                saldo_cents: 35000,
                stato: 'confermata',
                gestionale_url: '/admin/gestionale/1',
            },
        ],
    },
};

beforeEach(() => {
    visite.url = null;
});

describe('SchedaStatisticheStudio', () => {
    test('mostra i quattro KPI reali formattati in euro e le righe della classifica condomini', () => {
        const w = mount(SchedaStatisticheStudio, {
            props: { statistiche: datiDiProva, condominioScelto: null },
        });

        expect(w.find('[data-kpi-stat="incassato"]').text()).toContain('€ 1.400,00');
        expect(w.find('[data-kpi-stat="insoluti"]').text()).toContain('€ 600,00');
        // Le persone con la data dei sei mesi già passata (`SeiMesiPerAgire`), non le rate.
        expect(w.find('[data-kpi-stat="insoluti"]').text()).toContain('1 persona oltre i sei mesi');
        expect(w.find('[data-kpi-stat="liquidita"]').text()).toContain('€ 2.300,00');
        expect(w.find('[data-kpi-stat="uscite"]').text()).toContain('€ 850,00');
    });

    test('cliccare su un condominio nella classifica o sul pulsante Gestionale apre il suo gestionale', async () => {
        const w = mount(SchedaStatisticheStudio, {
            props: { statistiche: datiDiProva, condominioScelto: null },
        });

        await w.find('[data-pulsante-gestionale="2"]').trigger('click');

        expect(visite.url).toBe('/admin/gestionale/2');

        await w.find('[data-link-insoluti="2"]').trigger('click');
        expect(visite.url).toBe('/admin/gestionale/2/rate-scadute');

        await w.find('[data-link-liquidita="2"]').trigger('click');
        expect(visite.url).toBe('/admin/gestionale/2/casse');
    });

    test('quando un condominio e filtrato mostra solo quello nella tabella salute economica', () => {
        const w = mount(SchedaStatisticheStudio, {
            props: { statistiche: datiDiProva, condominioScelto: 1 },
        });

        expect(w.find('[data-riga-condominio="1"]').exists()).toBe(true);
        expect(w.find('[data-riga-condominio="2"]').exists()).toBe(false);
    });

    test('la barra è bianca e la scheda scelta ha il fondo grigio, una sola per volta, come nel menu in alto', async () => {
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: datiDiProva, condominioScelto: null } });
        const periodo = () => w.findAll('[data-periodo]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-periodo'));
        expect(w.get('[data-periodo]').element.parentElement!.classList).toContain('bg-card');
        expect(periodo()).toEqual(['12m']);
        await w.get('[data-periodo="6m"]').trigger('click');
        expect(periodo()).toEqual(['6m']);
        const ordina = () => w.findAll('[data-ordina]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-ordina'));
        expect(w.get('[data-ordina]').element.parentElement!.classList).toContain('bg-card');
        expect(ordina()).toEqual(['insoluti']);
        await w.get('[data-ordina="liquidita"]').trigger('click');
        expect(ordina()).toEqual(['liquidita']);
    });

    test('i versamenti F24 contano anche le ritenute non ancora in una delega; assemblee e guasti solo a chi li vede', () => {
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: datiDiProva, condominioScelto: null } });
        expect(w.text()).toContain('1 versamento F24');
        expect(w.text()).not.toContain('delega aperta');
        expect(w.find('[data-riquadro-operativita="assemblee"]').exists()).toBe(true);
        expect(w.find('[data-riquadro-operativita="guasti"]').exists()).toBe(true);

        const senza = mount(SchedaStatisticheStudio, {
            props: {
                statistiche: { ...datiDiProva, operativita: { ...datiDiProva.operativita, assemblee_visibili: false, segnalazioni_visibili: false } },
                condominioScelto: null,
            },
        });
        expect(senza.find('[data-riquadro-operativita="assemblee"]').exists()).toBe(false);
        expect(senza.find('[data-riquadro-operativita="guasti"]').exists()).toBe(false);
        expect(senza.text()).not.toContain('Assemblee anno');
        expect(senza.text()).toContain('Versamenti F24');
    });

    test('«Insoluti da recuperare» ha la forma delle altre card: niente badge, una riga sotto la cifra con le persone in rosso (decisione 1450)', () => {
        const w = mount(SchedaStatisticheStudio, {
            props: {
                statistiche: { ...datiDiProva, riepilogo: { ...datiDiProva.riepilogo, posizioni_scadute: 311, scadute_oltre_6_mesi: 211 } },
                condominioScelto: null,
            },
        });
        const card = w.get('[data-kpi-stat="insoluti"]');
        const riga = card.get('[data-insoluti-riga]');

        expect(riga.text().replace(/\s+/g, ' ')).toBe('311 scadute · 211 persone oltre i sei mesi');
        expect(riga.get('[data-oltre-sei-mesi]').classes()).toContain('text-rose-700');
        // Se la card è stretta va a capo dopo il «·» e solo lì: le due parti non si spezzano, e fra loro c'è uno spazio vero.
        expect(riga.findAll('span.whitespace-nowrap')).toHaveLength(2);
        expect(riga.element.innerHTML).toMatch(/·<\/span> <span/);
        // Nessun riquadro con il bordo accanto alla cifra: la cifra è sola, come in «Liquidità conti e casse».
        expect(card.findAll('.rounded-md.border')).toHaveLength(0);
        expect(card.findAll('p')).toHaveLength(w.get('[data-kpi-stat="liquidita"]').findAll('p').length);

        const nessuno = mount(SchedaStatisticheStudio, {
            props: { statistiche: { ...datiDiProva, riepilogo: { ...datiDiProva.riepilogo, posizioni_scadute: 1, scadute_oltre_6_mesi: 0 } }, condominioScelto: null },
        });
        const rigaNessuno = nessuno.get('[data-insoluti-riga]');
        expect(rigaNessuno.text().replace(/\s+/g, ' ')).toBe('1 scaduta · nessuno oltre i sei mesi');
        expect(rigaNessuno.get('[data-oltre-sei-mesi]').classes()).toContain('text-emerald-700');
    });

    test('sotto «F24 da versare» la parte non ancora in una delega, solo se c\'è, con «Aggiorna scadenze» del suo condominio (decisione 1454 (1))', async () => {
        const con = (operativita: Partial<StatisticheStudio['operativita']>) =>
            mount(SchedaStatisticheStudio, {
                props: { statistiche: { ...datiDiProva, operativita: { ...datiDiProva.operativita, ...operativita } }, condominioScelto: null },
            });

        expect(con({}).find('[data-f24-fuori-delega]').exists()).toBe(false);
        expect(con({ f24_fuori_delega_cents: 0, f24_fuori_delega_condomini: 0, f24_fuori_delega_url: null }).find('[data-f24-fuori-delega]').exists()).toBe(false);

        const uno = con({ f24_aperti_cents: 656, f24_fuori_delega_cents: 317, f24_fuori_delega_condomini: 1, f24_fuori_delega_url: '/admin/gestionale/1/f24' });
        // La cifra resta la somma; la riga dice la parte.
        expect(uno.text()).toContain('€ 6,56');
        expect(uno.get('[data-f24-fuori-delega]').text().replace(/\s+/g, ' ')).toBe('di cui € 3,17 non ancora in una delega · Aggiorna scadenze');
        await uno.get('[data-f24-aggiorna-scadenze]').trigger('click');
        expect(visite.url).toBe('/admin/gestionale/1/f24');

        // In più condomini nessuna pagina sola: la riga dice in quanti, senza collegamento.
        const due = con({ f24_fuori_delega_cents: 634, f24_fuori_delega_condomini: 2, f24_fuori_delega_url: null });
        expect(due.get('[data-f24-fuori-delega]').text().replace(/\s+/g, ' ')).toBe('di cui € 6,34 non ancora in una delega, in 2 condomini');
        expect(due.find('[data-f24-aggiorna-scadenze]').exists()).toBe(false);
    });

    test('le fatture fornitori comprendono le scadute: l\'etichetta lo dice', () => {
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: datiDiProva, condominioScelto: null } });

        // Fra «30» e «gg» lo spazio che non va a capo: al telefono «gg» non resta solo sulla riga.
        expect(w.text()).toContain('Fatture fornitori scadute o entro 30\u00a0gg');
        expect(w.text()).not.toContain('Fatture fornitori (entro 30 gg)');
    });

    test('il selettore periodo alterna tra 12 mesi e 6 mesi', async () => {
        const w = mount(SchedaStatisticheStudio, {
            props: { statistiche: datiDiProva, condominioScelto: null },
        });

        expect(w.findAll('svg g.cursor-pointer')).toHaveLength(12);
        await w.find('[data-periodo="6m"]').trigger('click');
        expect(w.findAll('svg g.cursor-pointer')).toHaveLength(6);
    });
});

describe('SchedaStatisticheStudio — gli stati vuoti, come nelle altre pagine (decisione 1054)', () => {
    const riquadroDelModello = (vuoto: ReturnType<ReturnType<typeof mount>['get']>) => {
        const riquadro = vuoto.element.classList.contains('border-dashed') ? vuoto : vuoto.get('.border-dashed');
        expect(riquadro.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'bg-muted/20', 'py-10']));
        expect(riquadro.get('.size-11').find('svg').exists()).toBe(true);
        expect(riquadro.get('p.font-semibold').exists()).toBe(true);
    };

    test('nessun movimento nel periodo: il riquadro tratteggiato al posto del grafico, con le parole di prima', () => {
        const serie = datiDiProva.serie_mensile.map((p) => ({ ...p, incassi_cents: 0, uscite_cents: 0 }));
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: { ...datiDiProva, serie_mensile: serie }, condominioScelto: null } });
        const vuoto = w.get('[data-stato-vuoto-movimenti]');

        riquadroDelModello(vuoto);
        expect(vuoto.text()).toContain('Nessun movimento registrato nel periodo');
        expect(vuoto.text()).toContain('il grafico mensile si aggiorna in automatico');
        expect(w.find('svg[aria-label="Grafico mensile incassi e uscite"]').exists()).toBe(false);
    });

    test('nessun condominio: il riquadro tratteggiato al posto della tabella, con che cosa ci arriverà', () => {
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: { ...datiDiProva, condomini_salute: [] }, condominioScelto: null } });
        const vuoto = w.get('[data-stato-vuoto-condomini]');

        riquadroDelModello(vuoto);
        expect(vuoto.text()).toContain('Nessun condominio registrato');
        expect(vuoto.text()).toContain('la riscossione, gli insoluti e la liquidità');
        expect(w.text()).not.toContain('Nessun condominio registrato.');
    });

    test('con i dati, nessuno dei due', () => {
        const w = mount(SchedaStatisticheStudio, { props: { statistiche: datiDiProva, condominioScelto: null } });

        expect(w.find('[data-stato-vuoto-movimenti]').exists()).toBe(false);
        expect(w.find('[data-stato-vuoto-condomini]').exists()).toBe(false);
    });
});
