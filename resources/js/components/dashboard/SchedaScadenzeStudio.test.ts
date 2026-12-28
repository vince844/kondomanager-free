// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { cronologia } from '@/test/cronologiaFinta';
import type { DatiScadenzeStudio } from '@/lib/dashboard/scadenzeMonitoraggio';

const visite = vi.hoisted(() => ({ url: null as string | null }));

vi.mock('@inertiajs/vue3', async () => ({
    router: {
        visit: (url: string) => {
            visite.url = url;
        },
    },
    useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
}));

const SchedaScadenzeStudio = (await import('./SchedaScadenzeStudio.vue')).default;

const datiScadenze: DatiScadenzeStudio = {
    oggi: '2026-11-27',
    riepilogo: {
        scadute_count: 1,
        scadute_cents: 145000,
        prossimi_7gg_count: 1,
        prossimi_30gg_count: 2,
        uscite_previste_cents: 209000,
        uscite_previste_count: 2,
    },
    voci: [
        {
            id: 'f-1',
            data: '2026-11-24',
            orizzonte: 'scadute',
            giorni_delta: -3,
            tipo: 'fornitori',
            titolo: 'Fattura ascensore',
            dettaglio: 'Da saldare',
            condominio_id: 1,
            condominio: 'Condominio Acacie',
            importo_cents: 145000,
            uscita: true,
            azione_label: 'Fattura',
            url: '/admin/gestionale/1/fatture/1',
        },
        {
            id: 'r-1',
            data: '2026-12-02',
            orizzonte: '7gg',
            giorni_delta: 5,
            tipo: 'rate',
            titolo: '4ª rata ordinaria',
            dettaglio: 'Incasso atteso',
            condominio_id: 2,
            condominio: 'Condominio Magnolie',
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
            condominio_id: 1,
            condominio: 'Condominio Acacie',
            importo_cents: 64000,
            uscita: true,
            azione_label: 'Ritenute e F24',
            url: '/admin/gestionale/1/f24/1',
        },
    ],
};

beforeEach(() => {
    visite.url = null;
    cronologia.clear();
});

describe('SchedaScadenzeStudio', () => {
    test('mostra lo stato di caricamento finché la prop differita non arriva', () => {
        const w = mount(SchedaScadenzeStudio);
        expect(w.find('[data-caricamento-scadenze]').exists()).toBe(true);
        // L'icona degli elenchi, non i riquadri grigi (decisione 1446).
        expect(w.find('.animate-pulse').exists()).toBe(false);
        expect(w.findComponent({ name: 'AttesaDellaScheda' }).props('frase')).toBe('Carico le scadenze…');
    });

    test('la barra è bianca e la scheda scelta ha il fondo grigio, una sola per volta, come nel menu in alto', async () => {
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } });
        const orizzonte_scad = () => w.findAll('[data-orizzonte-scad]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-orizzonte-scad'));
        expect(w.get('[data-orizzonte-scad]').element.parentElement!.classList).toContain('bg-card');
        expect(orizzonte_scad()).toEqual(['tutte']);
        await w.get('[data-orizzonte-scad="scadute"]').trigger('click');
        expect(orizzonte_scad()).toEqual(['scadute']);
        const categoria_scad = () => w.findAll('[data-categoria-scad]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-categoria-scad'));
        expect(w.get('[data-categoria-scad]').element.parentElement!.classList).toContain('bg-card');
        expect(categoria_scad()).toEqual(['tutte']);
        await w.get('[data-categoria-scad="f24"]').trigger('click');
        expect(categoria_scad()).toEqual(['f24']);
    });

    test('mostra i 4 KPI, filtra per orizzonte e categoria e apre il modulo esatto al clic', async () => {
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } });

        expect(w.get('[data-kpi-scad="scadute"]').text()).toContain('€ 1.450,00');
        expect(w.get('[data-kpi-scad="uscite"]').text()).toContain('€ 2.090,00');
        expect(w.findAll('[data-voce-scadenza]')).toHaveLength(3);

        await w.get('[data-orizzonte-scad="scadute"]').trigger('click');
        expect(w.findAll('[data-voce-scadenza]')).toHaveLength(1);

        await w.get('[data-orizzonte-scad="tutte"]').trigger('click');
        await w.get('[data-categoria-scad="f24"]').trigger('click');
        expect(w.findAll('[data-voce-scadenza="f24"]')).toHaveLength(1);

        await w.get('[data-voce-scadenza="f24"] button').trigger('click');
        expect(visite.url).toBe('/admin/gestionale/1/f24/1');
    });
});

describe('SchedaScadenzeStudio — lo stato vuoto, come nelle altre pagine (decisione 1054)', () => {
    test('nessuna scadenza con i filtri: il riquadro tratteggiato della dashboard, compatto, con la strada per uscirne', async () => {
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } });
        expect(w.find('[data-stato-vuoto-scadenze]').exists()).toBe(false);

        await w.get('[data-orizzonte-scad="scadute"]').trigger('click');
        await w.get('[data-categoria-scad="rate"]').trigger('click');

        const vuoto = w.get('[data-stato-vuoto-scadenze]');
        expect(vuoto.text()).toContain('Nessuna scadenza con questi filtri');
        expect(vuoto.text()).toContain('Prova un altro periodo o un\'altra categoria qui sopra, oppure torna a «Tutte».');
        const riquadro = vuoto.get('.border-dashed');
        expect(riquadro.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'bg-muted/20', 'py-10']));
        // Compatto: non si allunga a riempire, lo spazio tenuto sta sotto la card.
        expect(vuoto.classes()).not.toContain('flex-1');
        expect(riquadro.classes()).not.toContain('flex-1');
        expect(vuoto.get('.size-11').find('svg').exists()).toBe(true);
        expect(w.text()).not.toContain('Nessuna scadenza per i filtri selezionati');
        expect(w.findAll('[data-voce-scadenza]')).toHaveLength(0);
    });

    test('nessuna scadenza del tutto: lo dice, e dice che cosa ci arriverà', () => {
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: { ...datiScadenze, voci: [] } } });
        const vuoto = w.get('[data-stato-vuoto-scadenze]');

        expect(vuoto.text()).toContain('Nessuna scadenza in programma');
        expect(vuoto.text()).toContain('fatture, degli F24, dei piani rate, delle assemblee e dell\'agenda');
        expect(vuoto.text()).not.toContain('filtri');
    });
});

describe('SchedaScadenzeStudio — il pallino dice il tempo, per ogni tipo (decisione 1054)', () => {
    test('rosso se è scaduta, arancione se arriva: anche le rate, le assemblee e l\'agenda, non più grigie', () => {
        const voci = [
            ...datiScadenze.voci,
            { ...datiScadenze.voci[1], id: 'a-1', titolo: 'Assemblea ordinaria', tipo: 'assemblee' as const, orizzonte: '30gg' as const, giorni_delta: 9 },
            { ...datiScadenze.voci[1], id: 'g-1', titolo: 'Pulizia delle scale', tipo: 'agenda' as const, orizzonte: '7gg' as const, giorni_delta: 1 },
            { ...datiScadenze.voci[1], id: 'g-2', titolo: 'Verifica estintori', tipo: 'agenda' as const, orizzonte: 'scadute' as const, giorni_delta: -2 },
        ];
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: { ...datiScadenze, voci } } });
        const pallini = w.findAll('[data-voce-scadenza]').map((r) => [r.attributes('data-voce-scadenza'), r.get('[data-pallino-scadenza]').classes()] as const);

        expect(pallini).toHaveLength(6);
        for (const [, classi] of pallini) expect(classi).not.toContain('bg-slate-400');
        const coloreDi = (indice: number) => pallini[indice][1].find((c) => c.startsWith('bg-'));
        const ordine = w.findAll('[data-voce-scadenza]').map((r) => r.text());
        const riga = (pezzo: string) => ordine.findIndex((t) => t.includes(pezzo));
        expect(coloreDi(riga('Fattura ascensore'))).toBe('bg-rose-500');
        expect(coloreDi(riga('4ª rata ordinaria'))).toBe('bg-amber-500');
        expect(coloreDi(riga('Delega F24'))).toBe('bg-amber-500');
        expect(w.findAll('[data-voce-scadenza="assemblee"] [data-pallino-scadenza]').map((p) => p.classes())).toEqual([expect.arrayContaining(['bg-amber-500'])]);
        expect(w.findAll('[data-voce-scadenza="agenda"] [data-pallino-scadenza]').map((p) => p.classes().find((c) => c.startsWith('bg-'))).sort()).toEqual(['bg-amber-500', 'bg-rose-500']);
    });
});

describe('SchedaScadenzeStudio — un filtro che accorcia l\'elenco non fa risalire la pagina (decisione 1054)', () => {
    let altezzaPagina = 0;
    let letture: number[] = [];
    const scrollTo = vi.fn();

    beforeEach(() => {
        scrollTo.mockReset();
        vi.spyOn(window, 'scrollTo').mockImplementation(scrollTo);
        // Lo scorrimento letto prima del filtro, poi quello dopo (il browser che fa risalire la pagina, se la si accorcia).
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

    for (const [nome, selettore] of [
        ['una categoria', '[data-categoria-scad="f24"]'],
        ['un periodo in alto', '[data-orizzonte-scad="scadute"]'],
        ['una card che filtra', '[data-kpi-scad="scadute"]'],
    ] as const) {
        test(`${nome}: sotto la card resta lo spazio che manca e lo scorrimento torna dov'era`, async () => {
            const w = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } });
            // Il caso visto a video: scorrimento 556, la pagina scende a 904 pixel, il browser la porta a 137.
            letture = [556, 137];
            altezzaPagina = 904;

            await w.get(selettore).trigger('click');
            await flushPromises();

            expect(scheda(w).style.paddingBottom).toBe(`${556 + 767 - 904}px`);
            expect(scrollTo).toHaveBeenCalledWith({ top: 556, behavior: 'instant' });
        });
    }

    test('la pagina basta: niente spazio, niente scorrimento toccato; il filtro dopo toglie lo spazio di prima', async () => {
        const w = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } });
        letture = [556, 137];
        altezzaPagina = 904;
        await w.get('[data-categoria-scad="f24"]').trigger('click');
        await flushPromises();
        expect(scheda(w).style.paddingBottom).not.toBe('');

        scrollTo.mockReset();
        letture = [556];
        altezzaPagina = 3000;
        await w.get('[data-categoria-scad="tutte"]').trigger('click');
        await flushPromises();

        expect(scheda(w).style.paddingBottom).toBe('');
        expect(scrollTo).not.toHaveBeenCalled();
    });
});

describe('SchedaScadenzeStudio — «Tutte» in due gruppi, le scadute e quelle in arrivo (decisione 1055)', () => {
    const base = datiScadenze.voci[0];
    const arriva = datiScadenze.voci[1];
    const scadute = (n: number) =>
        Array.from({ length: n }, (_, i) => ({ ...base, id: `s-${i}`, data: `2026-11-${String(10 + i).padStart(2, '0')}`, titolo: `Fattura ${i + 1}` }));
    const inArrivo = (n: number, tipo: 'agenda' | 'assemblee' | 'rate' = 'agenda') =>
        Array.from({ length: n }, (_, i) => ({ ...arriva, id: `a-${tipo}-${i}`, tipo, orizzonte: '30gg' as const, data: `2026-12-${String(10 + (i % 18)).padStart(2, '0')}`, titolo: `${tipo} ${i + 1}` }));
    const monta = (voci: typeof datiScadenze.voci) => mount(SchedaScadenzeStudio, { props: { scadenze: { ...datiScadenze, voci } } });
    const titoli = (w: ReturnType<typeof mount>) => w.findAll('[data-voce-scadenza]').map((r) => r.attributes('data-voce-scadenza'));

    test('il caso di F: 34 scadute non coprono più l\'agenda e l\'assemblea, che si vedono subito', () => {
        const w = monta([...scadute(34), ...inArrivo(10, 'agenda'), ...inArrivo(1, 'assemblee')]);

        expect(w.findAll('[data-gruppo-scadenze]').map((g) => g.attributes('data-gruppo-scadenze'))).toEqual(['scadute', 'in_arrivo']);
        expect(w.get('[data-gruppo-scadenze="scadute"]').text()).toContain('Scadute');
        expect(w.get('[data-gruppo-scadenze="scadute"]').text()).toContain('34');
        expect(w.get('[data-gruppo-scadenze="in_arrivo"]').text()).toContain('In arrivo nei prossimi 30 giorni');
        expect(w.get('[data-gruppo-scadenze="in_arrivo"]').text()).toContain('11');
        // Le prime tre scadute, poi tutte le undici in arrivo: l'agenda e l'assemblea ci sono.
        expect(titoli(w)).toHaveLength(3 + 11);
        expect(titoli(w).slice(0, 3)).toEqual(['fornitori', 'fornitori', 'fornitori']);
        expect(titoli(w)).toContain('agenda');
        expect(titoli(w)).toContain('assemblee');
        expect(w.get('[data-altre-scadute]').text()).toContain('e altre 31 scadute');
        expect(w.text()).not.toContain('Mostra altre scadenze');
    });

    test('il titolo del gruppo ha il pallino del suo colore, come le righe', () => {
        const w = monta([...scadute(2), ...inArrivo(2)]);

        expect(w.get('[data-gruppo-scadenze="scadute"] .rounded-full').classes()).toContain('bg-rose-500');
        expect(w.get('[data-gruppo-scadenze="in_arrivo"] .rounded-full').classes()).toContain('bg-amber-500');
    });

    test('«Vedi le scadute» apre il periodo «Scadute»: un elenco solo, senza gruppi, con tutte', async () => {
        const w = monta([...scadute(5), ...inArrivo(2)]);
        const pulsante = w.get('[data-azione="vedi-le-scadute"]');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800']));

        await pulsante.trigger('click');

        expect(w.find('[data-gruppo-scadenze]').exists()).toBe(false);
        expect(titoli(w)).toEqual(['fornitori', 'fornitori', 'fornitori', 'fornitori', 'fornitori']);
        expect(w.get('[data-orizzonte-scad="scadute"]').classes()).toContain('bg-secondary');
    });

    test('una scaduta in più si dice al singolare; tre o meno, niente riga', () => {
        expect(monta([...scadute(4), ...inArrivo(1)]).get('[data-altre-scadute]').text()).toContain('e un\'altra scaduta');
        expect(monta([...scadute(3), ...inArrivo(1)]).find('[data-altre-scadute]').exists()).toBe(false);
    });

    test('«Mostra altre» conta e aggiunge solo quelle in arrivo', async () => {
        const w = monta([...scadute(20), ...inArrivo(18)]);
        expect(titoli(w)).toHaveLength(3 + 15);
        expect(w.text()).toContain('Mostra altre scadenze (3 rimanenti)');
        // Alto 30 pixel, con il bordo che si vede, come «Vedi le scadute» (decisione 1056).
        const mostraAltre = w.get('[data-azione="mostra-altre-scadenze"]');
        expect(mostraAltre.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800']));
        expect(mostraAltre.classes()).not.toContain('h-7');

        await mostraAltre.trigger('click');

        expect(titoli(w)).toHaveLength(3 + 18);
        expect(w.text()).not.toContain('Mostra altre scadenze');
    });

    test('senza scadute, solo il gruppo in arrivo; con un periodo scelto, nessun gruppo', async () => {
        const w = monta(inArrivo(3));
        expect(w.findAll('[data-gruppo-scadenze]').map((g) => g.attributes('data-gruppo-scadenze'))).toEqual(['in_arrivo']);

        await w.get('[data-orizzonte-scad="30gg"]').trigger('click');
        expect(w.find('[data-gruppo-scadenze]').exists()).toBe(false);
        expect(titoli(w)).toHaveLength(3);
    });

    test('con una categoria scelta i gruppi restano, dentro la categoria', async () => {
        const w = monta([...scadute(5), ...inArrivo(2, 'agenda'), ...inArrivo(1, 'assemblee')]);
        await w.get('[data-categoria-scad="agenda"]').trigger('click');

        expect(w.findAll('[data-gruppo-scadenze]').map((g) => g.attributes('data-gruppo-scadenze'))).toEqual(['in_arrivo']);
        expect(titoli(w)).toEqual(['agenda', 'agenda']);
    });
});

describe('SchedaScadenzeStudio — tornando indietro si ritrova com\'era (useRemember di Inertia)', () => {
    const base = datiScadenze.voci[0];
    const scadute = (n: number) =>
        Array.from({ length: n }, (_, i) => ({ ...base, id: `s-${i}`, data: `2026-11-${String(10 + i).padStart(2, '0')}`, titolo: `Fattura ${i + 1}` }));
    const monta = () => mount(SchedaScadenzeStudio, { props: { scadenze: { ...datiScadenze, voci: scadute(20) } } });
    const righe = (w: ReturnType<typeof mount>) => w.findAll('[data-voce-scadenza]').length;

    test('il periodo scelto e «Mostra altre» restano: la scheda montata di nuovo è quella lasciata', async () => {
        const prima = monta();
        await prima.get('[data-azione="vedi-le-scadute"]').trigger('click');
        await flushPromises();
        await prima.get('[data-azione="mostra-altre-scadenze"]').trigger('click');
        expect(righe(prima)).toBe(20);
        prima.unmount();

        const dopo = monta();
        expect(dopo.find('[data-gruppo-scadenze]').exists()).toBe(false);
        expect(righe(dopo)).toBe(20);
        expect(dopo.find('[data-azione="mostra-altre-scadenze"]').exists()).toBe(false);
    });

    test('una pagina nuova, senza niente da ritrovare, parte da «Tutte» con i due gruppi', () => {
        const w = monta();

        expect(w.findAll('[data-gruppo-scadenze]').map((g) => g.attributes('data-gruppo-scadenze'))).toEqual(['scadute']);
        expect(righe(w)).toBe(3);
    });

    test('lo spazio tenuto sotto la card torna anche lui: la pagina è alta come quando la si è lasciata', () => {
        cronologia.set('dashboard:scadenze', { orizzonte: 'scadute', categoria: 'tutte', limiteVisibili: 15, spazio: 300 });

        expect(monta().get('[data-spazio-tenuto]').attributes('style')).toContain('padding-bottom: 300px');
    });
});

describe('SchedaScadenzeStudio — le card in alto arrivano ai bordi anche in Safari (Coda 1369)', () => {
    /** Safari dà ai pulsanti `align-items: flex-start`, Chrome no: senza `items-…` l'icona stava accanto al titolo e la striscia in fondo era corta. */
    test('ogni card che è un pulsante a colonna dice il suo allineamento', () => {
        const colonne = mount(SchedaScadenzeStudio, { props: { scadenze: datiScadenze } }).findAll('button').filter((b) => b.classes('flex-col'));

        expect(colonne.map((b) => b.attributes('data-kpi-scad'))).toEqual(['scadute', '7gg', '30gg']);
        expect(colonne.filter((b) => !b.classes('items-stretch')).map((b) => b.attributes('data-kpi-scad'))).toEqual([]);
    });
});
