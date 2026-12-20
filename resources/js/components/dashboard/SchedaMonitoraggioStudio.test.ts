// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { cronologia } from '@/test/cronologiaFinta';
import type { DatiMonitoraggioStudio } from '@/lib/dashboard/scadenzeMonitoraggio';

const visite = vi.hoisted(() => ({ url: null as string | null }));

vi.mock('@inertiajs/vue3', async () => ({
    router: {
        visit: (url: string) => {
            visite.url = url;
        },
    },
    useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
}));

const SchedaMonitoraggioStudio = (await import('./SchedaMonitoraggioStudio.vue')).default;

const datiMonitoraggio: DatiMonitoraggioStudio = {
    riepilogo: {
        totale_condomini: 3,
        regolari: 1,
        attenzione: 1,
        critici: 1,
        verifiche_aperte: 3,
    },
    aree: [
        { key: 'liquidita', condomini_count: 1, critici_count: 1 },
        { key: 'morosita', condomini_count: 1, critici_count: 1 },
        { key: 'f24', condomini_count: 1, critici_count: 0 },
        { key: 'fornitori', condomini_count: 0, critici_count: 0 },
        { key: 'adempimenti', condomini_count: 0, critici_count: 0 },
    ],
    condomini: [
        {
            id: 1,
            nome: 'Condominio Via delle Acacie 12',
            unita: 24,
            riscossione: 24,
            emesso_cents: 1630000,
            insoluto_cents: 1240000,
            liquidita_cents: -320000,
            stato: 'critico',
            anomalie: [
                { area: 'liquidita', label: 'Liquidità', testo: 'Saldo negativo −€ 3.200,00', gravita: 'critico', url: '/admin/gestionale/1/casse' },
                { area: 'morosita', label: 'Morosità', testo: '24% riscosso', gravita: 'critico', url: '/admin/gestionale/1/rate-scadute' },
            ],
            azione_principale: { label: 'Conti', url: '/admin/gestionale/1/casse' },
            gestionale_url: '/admin/gestionale/1',
        },
        {
            id: 2,
            nome: 'Condominio delle Magnolie',
            unita: 18,
            riscossione: 88,
            emesso_cents: 1000000,
            insoluto_cents: 120000,
            liquidita_cents: 800000,
            stato: 'attenzione',
            anomalie: [
                { area: 'f24', label: 'Fisco e F24', testo: '1 delega aperta', gravita: 'attenzione', url: '/admin/gestionale/2/f24' },
            ],
            azione_principale: { label: 'Ritenute e F24', url: '/admin/gestionale/2/f24' },
            gestionale_url: '/admin/gestionale/2',
        },
        {
            id: 3,
            nome: 'Palazzo San Marco',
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
    ],
};

beforeEach(() => {
    visite.url = null;
    cronologia.clear();
});

describe('SchedaMonitoraggioStudio', () => {
    test('mostra il riepilogo dello studio, filtra per area e apre il modulo cliccando l’azione', async () => {
        const w = mount(SchedaMonitoraggioStudio, {
            props: { monitoraggio: datiMonitoraggio, condominioScelto: null },
        });

        expect(w.find('[data-card-salute-studio]').exists()).toBe(true);
        expect(w.find('[data-card-salute-singolo]').exists()).toBe(false);
        expect(w.findAll('[data-riga-monitoraggio]')).toHaveLength(2);

        await w.get('[data-area-controllo="f24"]').trigger('click');
        expect(w.findAll('[data-riga-monitoraggio]')).toHaveLength(1);
        expect(w.get('[data-riga-monitoraggio="2"]').text()).toContain('Condominio delle Magnolie');

        await w.get('[data-azione-monitoraggio="2"]').trigger('click');
        expect(visite.url).toBe('/admin/gestionale/2/f24');
    });

    test('i criteri di classificazione: un livello per riga col suo pallino, un criterio per pastiglia che non va a capo (19/12)', () => {
        const w = mount(SchedaMonitoraggioStudio, {
            props: { monitoraggio: datiMonitoraggio, condominioScelto: null },
        });

        const critico = w.get('[data-criteri-livello="critico"]');
        expect(critico.find('.bg-rose-500').exists()).toBe(true);
        expect(critico.findAll('li').map((li) => li.text())).toEqual(['Cassa < € 0', 'risc. < 50%', 'F24 scaduti', 'fatture > 30 gg', 'rendiconto > 180 gg']);
        const attenzione = w.get('[data-criteri-livello="attenzione"]');
        expect(attenzione.find('.bg-amber-500').exists()).toBe(true);
        expect(attenzione.findAll('li').map((li) => li.text())).toContain('fatture ≤ 15 gg');
        for (const li of w.findAll('[data-criteri-monitoraggio] li')) {
            expect(li.classes()).toContain('whitespace-nowrap');
        }
    });

    test('la regola di ogni area è quella del server, con le sue soglie; senza, quella della pagina', () => {
        const criterio = 'Riscossione sotto il 50% o due persone oltre i sei mesi (critico); sotto il 75% o una persona oltre i sei mesi (attenzione)';
        const conIlServer = mount(SchedaMonitoraggioStudio, {
            props: {
                monitoraggio: { ...datiMonitoraggio, aree: datiMonitoraggio.aree.map((a) => (a.key === 'morosita' ? { ...a, criterio } : a)) },
                condominioScelto: null,
            },
        });
        expect(conIlServer.get('[data-area-controllo="morosita"]').text()).toContain(criterio);
        // Lunga com'è, con tutti i condomini va a capo: tagliata a metà non si leggerebbe.
        expect(conIlServer.get('[data-area-controllo="morosita"] [data-criterio-area]').classes()).not.toContain('truncate');

        const senza = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: datiMonitoraggio, condominioScelto: null } });
        expect(senza.get('[data-area-controllo="morosita"]').text()).toContain('Riscossione sotto il 75% o persone oltre i sei mesi');
        expect(senza.text()).not.toContain('esercizio scaduto');
    });

    test('la barra è bianca e la scheda scelta ha il fondo grigio, una sola per volta, come nel menu in alto', async () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: datiMonitoraggio, condominioScelto: null } });
        const filtro_monitoraggio = () => w.findAll('[data-filtro-monitoraggio]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-filtro-monitoraggio'));
        expect(w.get('[data-filtro-monitoraggio]').element.parentElement!.classList).toContain('bg-card');
        expect(filtro_monitoraggio()).toEqual(['attenzionati']);
        await w.get('[data-filtro-monitoraggio="critico"]').trigger('click');
        expect(filtro_monitoraggio()).toEqual(['critico']);
    });

    test('quando è filtrato un singolo condominio mostra la card dedicata con l’anello a 5 aree', () => {
        const w = mount(SchedaMonitoraggioStudio, {
            props: {
                monitoraggio: {
                    ...datiMonitoraggio,
                    condomini: [datiMonitoraggio.condomini[0]],
                },
                condominioScelto: 1,
            },
        });

        expect(w.find('[data-card-salute-singolo]').exists()).toBe(true);
        expect(w.find('[data-card-salute-studio]').exists()).toBe(false);
        expect(w.get('[data-card-salute-singolo]').text()).toContain('60%');
        expect(w.get('[data-card-salute-singolo]').text()).toContain('3 / 5 aree ok');
    });

    test('con un condominio solo la gravità minore si chiama «Attenzione», come nella legenda e nel filtro, mai «Avviso»', () => {
        const w = mount(SchedaMonitoraggioStudio, {
            props: { monitoraggio: { ...datiMonitoraggio, condomini: [datiMonitoraggio.condomini[1]] }, condominioScelto: 2 },
        });

        expect(w.text()).not.toContain('Avviso');
        expect(w.get('[data-area-controllo="f24"]').text()).toContain('Attenzione');
        expect(w.get('[data-card-salute-singolo]').text()).toContain('Attenzione →');
    });

    test('mentre la prop differita arriva: l\'icona degli elenchi con «Carico i controlli…», nessun riquadro grigio (decisione 1446)', () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { condominioScelto: null } as never });

        expect(w.find('[data-caricamento-monitoraggio]').exists()).toBe(true);
        expect(w.find('.animate-pulse').exists()).toBe(false);
        expect(w.findComponent({ name: 'AttesaDellaScheda' }).props('frase')).toBe('Carico i controlli…');
    });
});

describe('SchedaMonitoraggioStudio — lo stato vuoto, come nelle altre pagine (decisione 1054)', () => {
    const regolare = datiMonitoraggio.condomini[2];
    const vuoto = (w: ReturnType<typeof mount>) => w.get('[data-stato-vuoto-monitoraggio]');

    test('con «Da verificare» e niente da verificare lo dice come una buona notizia, e rimanda a «Tutti»', () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: { ...datiMonitoraggio, condomini: [regolare] }, condominioScelto: null } });

        expect(vuoto(w).text()).toContain('Nessun condominio da verificare');
        expect(vuoto(w).text()).toContain('l\'elenco completo è in «Tutti»');
        expect(vuoto(w).get('.border-dashed').classes()).toEqual(expect.arrayContaining(['rounded-xl', 'bg-muted/20', 'py-10']));
        expect(vuoto(w).classes()).not.toContain('flex-1');
        expect(w.text()).not.toContain('Nessun condominio corrisponde ai filtri selezionati');
    });

    test('con un condominio solo l\'elenco si svuota solo con un\'area: lo dice, e non rimanda a «Tutti», che lì non c\'è', async () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: { ...datiMonitoraggio, condomini: [regolare] }, condominioScelto: 3 } });
        expect(w.find('[data-filtro-monitoraggio="tutti"]').exists()).toBe(false);
        expect(w.find('[data-stato-vuoto-monitoraggio]').exists()).toBe(false);

        await w.get('[data-area-controllo="fornitori"]').trigger('click');

        expect(vuoto(w).text()).toContain('Niente da guardare in quest\'area');
        expect(vuoto(w).text()).toContain('togli l\'area qui sopra per rivederlo');
        expect(vuoto(w).text()).not.toContain('«Tutti»');
    });

    test('con un\'area o uno stato scelti: «Nessun condominio con questi filtri», con la strada per uscirne', async () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: datiMonitoraggio, condominioScelto: null } });
        await w.get('[data-area-controllo="fornitori"]').trigger('click');

        expect(vuoto(w).text()).toContain('Nessun condominio con questi filtri');
        expect(vuoto(w).text()).toContain('Prova un altro stato o un\'altra area qui sopra, oppure torna a «Tutti».');
    });

    test('senza nessun condominio: «Nessun condominio da controllare»', () => {
        const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: { ...datiMonitoraggio, condomini: [] }, condominioScelto: null } });

        expect(vuoto(w).text()).toContain('Nessun condominio da controllare');
        expect(vuoto(w).text()).not.toContain('filtri');
    });
});

describe('SchedaMonitoraggioStudio — un filtro che accorcia l\'elenco non fa risalire la pagina (decisione 1054)', () => {
    let altezzaPagina = 0;
    let letture: number[] = [];
    const scrollTo = vi.fn();

    beforeEach(() => {
        scrollTo.mockReset();
        vi.spyOn(window, 'scrollTo').mockImplementation(scrollTo);
        Object.defineProperty(window, 'scrollY', { configurable: true, get: () => (letture.length > 1 ? letture.shift()! : letture[0]) });
        Object.defineProperty(window, 'innerHeight', { configurable: true, value: 767 });
        Object.defineProperty(document.documentElement, 'scrollHeight', { configurable: true, get: () => altezzaPagina });
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete (window as { scrollY?: number }).scrollY;
        delete (document.documentElement as { scrollHeight?: number }).scrollHeight;
    });

    const scheda = (w: ReturnType<typeof mount>) => w.get<HTMLElement>('[data-spazio-tenuto]').element;

    for (const [nome, prima, selettore] of [
        ['uno stato della barra', null, '[data-filtro-monitoraggio="attenzione"]'],
        ['un\'area dei controlli', null, '[data-area-controllo="f24"]'],
        ['uno stato della legenda', null, '[data-legenda-monitoraggio="critico"]'],
        ['«Area: …» che toglie l\'area', '[data-area-controllo="f24"]', '[data-azione="azzera-area-monitoraggio"]'],
    ] as const) {
        test(`${nome}: sotto la card resta lo spazio che manca e lo scorrimento torna dov'era`, async () => {
            const w = mount(SchedaMonitoraggioStudio, { props: { monitoraggio: datiMonitoraggio, condominioScelto: null } });
            if (prima) {
                letture = [0];
                altezzaPagina = 5000;
                await w.get(prima).trigger('click');
                await flushPromises();
            }
            // Visto a video: con «Attenzione» la pagina scende da 4056 a 1295 pixel e il filtro scappa di 236.
            letture = [765, 529];
            altezzaPagina = 1295;

            await w.get(selettore).trigger('click');
            await flushPromises();

            expect(scheda(w).style.paddingBottom).toBe(`${765 + 767 - 1295}px`);
            expect(scrollTo).toHaveBeenCalledWith({ top: 765, behavior: 'instant' });
        });
    }
});

describe('SchedaMonitoraggioStudio — tornando indietro si ritrova com\'era (useRemember di Inertia)', () => {
    const monta = () => mount(SchedaMonitoraggioStudio, { props: { monitoraggio: datiMonitoraggio, condominioScelto: null } });

    test('l\'area scelta resta: la scheda montata di nuovo mostra lo stesso elenco', async () => {
        const prima = monta();
        await prima.get('[data-area-controllo="f24"]').trigger('click');
        await flushPromises();
        expect(prima.findAll('[data-riga-monitoraggio]')).toHaveLength(1);
        prima.unmount();

        const dopo = monta();
        expect(dopo.findAll('[data-riga-monitoraggio]')).toHaveLength(1);
        expect(dopo.get('[data-riga-monitoraggio="2"]').text()).toContain('Condominio delle Magnolie');
    });

    test('lo spazio tenuto sotto la card torna anche lui: la pagina è alta come quando la si è lasciata', () => {
        cronologia.set('dashboard:monitoraggio', { filtroStato: 'tutti', areaAttiva: null, spazio: 250 });

        expect(monta().get('[data-spazio-tenuto]').attributes('style')).toContain('padding-bottom: 250px');
    });

    test('una pagina nuova parte senza area, con lo spazio a zero', () => {
        const w = monta();

        expect(w.findAll('[data-riga-monitoraggio]')).toHaveLength(2);
        expect(w.get('[data-spazio-tenuto]').attributes('style') ?? '').not.toContain('padding-bottom');
    });
});

