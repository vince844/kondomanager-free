// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «La mia posizione» nella forma P4 (tappa 14, decisioni 1497, 1521 e 1525): `resources/js/pages/portale/posizione/Posizione.vue`.
 *
 * Props di `PaginaPosizione` (con `conteggi`). Layout `PortaleLayout` con `conteggi` e `nomePalazzo`. Le righe:
 * 1. `[data-riga="intestazione"]`: `IntestazionePortale` con il titolo, il sottotitolo (palazzo e giorno del server), «Stampa l'estratto
 *    conto» (`a[data-azione="stampa-estratto"]`) dove c'è e «Guida»; con più palazzi, prima, il menu del palazzo come nella Casa
 *    (`MenuDelPalazzo`, decisione 1533: le schede dei palazzi non ci sono più).
 * 2. (Tolta con la decisione 1533: la visione d'insieme con una scheda per palazzo.)
 * 3. Il dettaglio: `[data-riga="cifre"]` (tre `[data-cifra]`: da-pagare, credito, versato; lo scaduto sta sotto «Resta da pagare»),
 *    `[data-riga="da-fare-e-pagare"]` («Da pagare adesso» largo due colonne su tre, «Come pagare»), `[data-riga="scadenze"]` (la linea del
 *    tempo della Casa con la sua legenda), `[data-riga="rate"]` (`RateDellUnita`), `[data-riga="versamenti"]`.
 * 4. La finestra della rata di oggi, `EventDetailsDialog`: una sola per pagina. Qui è un finto con il suo nome e le sue props.
 *
 * Il telaio, la guida e Chart.js sono finti: hanno le loro prove.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { paginaDelCaso, palazzoDiProva, promemoriaDiProva } from '@/lib/portale/casiDiProva';
import { RATA_1, RATA_R3, bonificoDeiLavoriAParte, bonificoDiRossi, conIBonifici, daPagareAdessoDiRossi, rataDelBonifico } from '@/lib/portale/bonificoDiProva';
import type { PaginaPosizione } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch', 'method', 'as'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Anna Bianchi', email: 'anna@example.it', roles: ['utente'], permissions: [] } } }, url: '/user/posizione' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/GuidaDellaPosizione.vue', () => ({
    default: { name: 'GuidaDellaPosizione', props: ['open', 'piuPalazzi'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('@/components/eventi/EventDetailsDialog.vue', () => ({
    default: { name: 'EventDetailsDialog', props: ['isOpen', 'evento'], emits: ['close'], template: '<div data-finestra-rata />' },
}));
vi.mock('@/components/portale/FinestraDelBonifico.vue', () => ({
    default: { name: 'FinestraDelBonifico', props: ['open', 'bonifico', 'condominio', 'promemoria'], emits: ['update:open'], template: '<div data-finestra-bonifico />' },
}));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = (nome: string) => defineComponent({ name: nome, props: ['data', 'options'], setup: () => () => h('canvas') });

    return { Bar: finto('BarFinto'), Line: finto('LineFinto') };
});

const rotta = vi.fn((nome?: string, parametri?: Record<string, unknown>) =>
    nome === undefined ? { has: () => true, current: () => false } : `/${nome}${parametri && 'condominio' in parametri ? `?condominio=${parametri.condominio}` : ''}`);
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Posizione = (await import('./Posizione.vue')).default;

const monta = (props: PaginaPosizione) => mount(Posizione, { props: props as never, global: { mocks: { route: rotta } } });
const riga = (w: ReturnType<typeof monta>, nome: string) => w.find(`[data-riga="${nome}"]`);
const cifra = (w: ReturnType<typeof monta>, nome: string) => w.find(`[data-riga="cifre"] [data-cifra="${nome}"]`);
const precede = (a: Element, b: Element) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);
const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ').split(String.fromCharCode(8239)).join(' ');
const finestre = (w: ReturnType<typeof monta>) => w.findAllComponents({ name: 'EventDetailsDialog' });
const aperte = (w: ReturnType<typeof monta>) => finestre(w).filter((f) => f.props('isOpen') === true);
const finestreDelBonifico = (w: ReturnType<typeof monta>) => w.findAllComponents({ name: 'FinestraDelBonifico' });
const delBonificoAperte = (w: ReturnType<typeof monta>) => finestreDelBonifico(w).filter((f) => f.props('open') === true);
const VIOLA = /\b(?:[a-z0-9]+:)*(?:bg|text|border|ring|fill|stroke|divide)-(?:violet|indigo|purple|fuchsia)-\d/;

beforeEach(() => {
    rotta.mockClear();
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.mocked(router.get).mockClear();
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('Posizione — il telaio e l\'intestazione', () => {
    test('il telaio del portale riceve i numeri del menu e il nome del palazzo aperto', () => {
        const telaio = monta(paginaDelCaso('con_assemblea')).findComponent({ name: 'PortaleLayout' });

        expect(telaio.props('conteggi')).toEqual({ assemblee: 1, documenti: 4 });
        expect(telaio.props('nomePalazzo')).toBe('Condominio Via Roma 12');
        expect(monta(paginaDelCaso('due_palazzi')).findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio dei Tigli');
    });

    test('il titolo, e il sottotitolo con il palazzo e il giorno del server', () => {
        const w = monta(paginaDelCaso('con_assemblea'));
        const intestazione = riga(w, 'intestazione');

        expect(intestazione.find('h1').text()).toContain('portale.posizione.titolo');
        expect(intestazione.text()).toContain('portale.posizione.sottotitolo');
        expect(intestazione.text()).toContain('Condominio Via Roma 12');
        expect(intestazione.text()).toContain('22/11/2026');
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.posizione.titolo');
    });

    test('«Guida» apre la guida di «La mia posizione»; con più palazzi la guida lo sa', async () => {
        for (const [caso, piu] of [['con_assemblea', false], ['due_palazzi', true]] as const) {
            const w = monta(paginaDelCaso(caso));
            const guida = () => w.findComponent({ name: 'GuidaDellaPosizione' });
            expect(guida().props('open'), caso).toBeFalsy();

            await w.find('[data-riga="intestazione"] [data-azione="guida"]').trigger('click');

            expect(guida().props('open'), caso).toBe(true);
            expect(guida().props('piuPalazzi'), caso).toBe(piu);
        }
    });

    test('«Stampa l\'estratto conto» apre il PDF del server in una scheda nuova; senza estratto il pulsante non c\'è', () => {
        const stampa = riga(monta(paginaDelCaso('con_assemblea')), 'intestazione').find('a[data-azione="stampa-estratto"]');

        expect(stampa.attributes('href')).toBe('/user/estratto-conto/990996.pdf');
        expect(stampa.attributes('target')).toBe('_blank');
        expect(stampa.text()).toContain('portale.posizione.stampa');
        expect(monta(paginaDelCaso('senza_conto')).find('a[data-azione="stampa-estratto"]').exists()).toBe(false);
    });

    test('nessuna tendina dei palazzi nell\'intestazione: con più palazzi si sceglie dalle schede', () => {
        for (const caso of ['con_assemblea', 'due_palazzi', 'tutti']) {
            const w = monta(paginaDelCaso(caso));

            expect(riga(w, 'intestazione').findAll('select, [role="combobox"]'), caso).toHaveLength(0);
        }
    });
});

describe('Posizione — più palazzi (decisioni 1497 e 1533)', () => {
    test('il menu del palazzo nella riga in alto, poi subito il dettaglio del palazzo scelto: niente schede né titolo del dettaglio', () => {
        const w = monta(paginaDelCaso('due_palazzi', 2));

        expect(riga(w, 'intestazione').findComponent({ name: 'MenuDelPalazzo' }).props('scelto')).toBe(2);
        expect(riga(w, 'piu-palazzi').exists()).toBe(false);
        expect(riga(w, 'titolo-del-dettaglio').exists()).toBe(false);
        expect(precede(riga(w, 'intestazione').element, riga(w, 'cifre').element)).toBe(true);
    });

    test('un palazzo solo: niente menu', () => {
        expect(riga(monta(paginaDelCaso('con_assemblea')), 'intestazione').findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
    });

    test('un palazzo scelto senza cifre: il menu resta, sotto il motivo', () => {
        const w = monta(paginaDelCaso('tutti', 3));

        expect(riga(w, 'intestazione').findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(true);
        expect(riga(w, 'non-disponibile').find('[data-stato-pagina="spenta"]').exists()).toBe(true);
        expect(riga(w, 'cifre').exists()).toBe(false);
    });
});

describe('Posizione — le tre cifre', () => {
    test('le righe del dettaglio, in quest\'ordine', () => {
        const w = monta(paginaDelCaso('con_assemblea'));
        const ordine = ['intestazione', 'cifre', 'da-fare-e-pagare', 'scadenze', 'rate', 'versamenti'].map((n) => riga(w, n));

        for (const r of ordine) {
            expect(r.exists()).toBe(true);
        }
        for (let i = 1; i < ordine.length; i++) {
            expect(precede(ordine[i - 1].element, ordine[i].element)).toBe(true);
        }
    });

    test('tre cifre: due affiancate al telefono, il versato sulla riga intera; tre in fila al computer; la casella «Scaduto» non c\'è più', () => {
        const w = monta(paginaDelCaso('con_assemblea'));

        expect(w.findAll('[data-riga="cifre"] [data-cifra]').map((c) => c.attributes('data-cifra'))).toEqual(['da-pagare', 'credito', 'versato']);
        expect(riga(w, 'cifre').classes()).toEqual(expect.arrayContaining(['grid', 'gap-4', 'grid-cols-2', 'md:grid-cols-3']));
        expect(cifra(w, 'versato').classes()).toEqual(expect.arrayContaining(['col-span-2', 'md:col-span-1']));
    });

    test('le cifre di Mario, quelle del server, con la riga sotto', () => {
        const w = monta(paginaDelCaso('con_assemblea'));

        expect(piano(cifra(w, 'da-pagare').text())).toContain('€ 312,00');
        expect(cifra(w, 'da-pagare').text()).toContain('portale.posizione.cifre.da_pagare_nota');
        expect(cifra(w, 'da-pagare').text()).toContain('31/12/2026');
        expect(piano(cifra(w, 'credito').text())).toContain('€ 0,00');
        expect(cifra(w, 'credito').text()).toContain('portale.posizione.cifre.credito_niente');
        expect(piano(cifra(w, 'versato').text())).toContain('€ 1.386,00');
        expect(cifra(w, 'versato').text()).toContain('"anno":"2026"');
        expect(cifra(w, 'versato').text()).toContain('portale.posizione.cifre.versato_nota#4');
        expect(cifra(w, 'versato').text()).toContain('30/09/2026');
    });

    test('«Resta da pagare» dice «di cui € … scaduto, da N giorni» in rosso, con i giorni del server', () => {
        const pagina = paginaDelCaso('scaduto');
        const w = monta(pagina);
        const scaduto = cifra(w, 'da-pagare').find('[data-campo="scaduto"]');

        expect(piano(cifra(w, 'da-pagare').text())).toContain('€ 970,00');
        expect(cifra(w, 'da-pagare').text()).toContain('portale.posizione.cifre.scaduto_di_cui');
        expect(piano(scaduto.text())).toBe('portale.posizione.cifre.scaduto_importo {"importo":"€ 670,00"}');
        expect(scaduto.classes()).toContain('text-rose-700');
        expect(cifra(w, 'da-pagare').text()).toContain('portale.posizione.cifre.scaduto_da_giorni#60');
        expect(cifra(w, 'da-pagare').text()).not.toContain('portale.posizione.cifre.da_pagare_nota');

        pagina.posizione!.palazzo.riepilogo!.giorni_ritardo = 99;
        expect(cifra(monta(pagina), 'da-pagare').text()).toContain('portale.posizione.cifre.scaduto_da_giorni#99');
    });

    test('uno scaduto senza i giorni di ritardo (un pregresso) non inventa i giorni', () => {
        const pagina = paginaDelCaso('scaduto');
        pagina.posizione!.palazzo.riepilogo!.giorni_ritardo = null;
        const daPagare = cifra(monta(pagina), 'da-pagare');

        expect(daPagare.find('[data-campo="scaduto"]').exists()).toBe(true);
        expect(daPagare.text()).not.toContain('portale.posizione.cifre.scaduto_da_giorni');
    });

    test('il credito che copre lo scaduto: «€ … a tuo favore, al netto dello scaduto», con la cifra del server, in verde (D6)', () => {
        const pagina = paginaDelCaso('scaduto');
        const r = pagina.posizione!.palazzo.riepilogo!;
        r.credito = 100000;
        r.credito_netto = 33000;
        const credito = cifra(monta(pagina), 'credito');

        expect(piano(credito.text())).toContain('€ 1.000,00');
        expect(credito.find('[data-riga-credito]').attributes('data-riga-credito')).toBe('netto');
        expect(piano(credito.find('[data-campo="credito-netto"]').text())).toBe('portale.posizione.cifre.credito_netto {"importo":"€ 330,00"}');
        expect(credito.find('[data-campo="credito-netto"]').classes()).toContain('text-emerald-700');
        expect(credito.text()).toContain('portale.posizione.cifre.credito_netto_nota');

        // La cifra è quella del server, non una sottrazione nel browser.
        r.credito_netto = 12345;
        expect(piano(cifra(monta(pagina), 'credito').find('[data-campo="credito-netto"]').text())).toContain('€ 123,45');
    });

    test('decisione 1554 (4): il netto gestione per gestione; se una gestione ha uno scaduto che il suo credito non copre, la riga dice «di ogni gestione»', () => {
        // Anna: € 500,00 sull'ordinaria, € 300,00 scaduti sui lavori. Il netto del server è € 500,00, non € 200,00.
        const pagina = paginaDelCaso('scaduto');
        const r = pagina.posizione!.palazzo.riepilogo!;
        r.credito = 50000;
        r.scaduto = 30000;
        r.credito_netto = 50000;
        let credito = cifra(monta(pagina), 'credito');

        expect(credito.find('[data-riga-credito]').attributes('data-riga-credito')).toBe('netto');
        expect(piano(credito.find('[data-campo="credito-netto"]').text())).toBe('portale.posizione.cifre.credito_netto {"importo":"€ 500,00"}');
        expect(credito.text()).toContain('portale.posizione.cifre.credito_netto_nota_gestioni');

        // € 500,00 sull'ordinaria e € 800,00 scaduti sui lavori: prima «copre solo una parte dei € 800,00 scaduti», che non era vero.
        r.scaduto = 80000;
        credito = cifra(monta(pagina), 'credito');
        expect(credito.find('[data-riga-credito]').attributes('data-riga-credito')).toBe('netto');
        expect(credito.text()).toContain('portale.posizione.cifre.credito_netto_nota_gestioni');

        // Ogni gestione copre il suo scaduto: la riga di prima, «al netto dello scaduto».
        r.scaduto = 30000;
        r.credito_netto = 20000;
        credito = cifra(monta(pagina), 'credito');
        expect(piano(credito.find('[data-campo="credito-netto"]').text())).toContain('€ 200,00');
        expect(credito.text()).toContain('portale.posizione.cifre.credito_netto_nota');
        expect(credito.text()).not.toContain('credito_netto_nota_gestioni');
    });

    test('il credito che copre una parte dello scaduto lo dice, senza un netto', () => {
        const pagina = paginaDelCaso('scaduto');
        pagina.posizione!.palazzo.riepilogo!.credito = 10000;
        pagina.posizione!.palazzo.riepilogo!.credito_netto = 0;
        const credito = cifra(monta(pagina), 'credito');

        expect(credito.find('[data-riga-credito]').attributes('data-riga-credito')).toBe('in_parte');
        expect(piano(credito.text())).toContain('portale.posizione.cifre.credito_in_parte {"importo":"€ 670,00"}');
        expect(credito.find('[data-campo="credito-netto"]').exists()).toBe(false);
    });

    test('il credito senza scaduto si compensa con le prossime rate', () => {
        const credito = cifra(monta(paginaDelCaso('in_regola')), 'credito');

        expect(piano(credito.text())).toContain('€ 60,00');
        expect(credito.text()).toContain('portale.posizione.cifre.credito_da_usare');
    });

    test('uno zero è grigio', () => {
        const w = monta(paginaDelCaso('con_assemblea'));
        const classiDellaCifra = (nome: string) => cifra(w, nome).find('.text-xl').classes();

        expect(classiDellaCifra('credito')).toContain('text-muted-foreground');
        expect(classiDellaCifra('da-pagare')).not.toContain('text-muted-foreground');
    });

    test('«Resta da pagare» non annuncia una rata che lo studio non ha ancora chiesto', () => {
        const daPagare = cifra(monta(paginaDelCaso('niente_da_fare')), 'da-pagare');

        expect(daPagare.text()).not.toContain('portale.posizione.cifre.da_pagare_nota');
        expect(daPagare.text()).not.toContain('28/02/2027');
        expect(daPagare.text()).toContain('portale.riepilogo.nessuna_rata');
    });

    test('D3: con la prossima rata già scaduta «Resta da pagare» dice «scaduta dal», non «entro il»', () => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.palazzo.riepilogo!.prossima_rata = { ...pagina.posizione!.palazzo.riepilogo!.prossima_rata!, scaduta: true };
        const daPagare = cifra(monta(pagina), 'da-pagare');

        expect(daPagare.text()).toContain('portale.posizione.cifre.da_pagare_scaduta');
        expect(daPagare.text()).not.toContain('portale.posizione.cifre.da_pagare_nota');
    });

    test('D1: da pagare solo un conguaglio del passaggio, senza una rata: sotto la cifra niente «Nessuna rata da pagare»', () => {
        const pagina = paginaDelCaso('niente_da_fare');
        pagina.posizione!.palazzo.riepilogo!.prossima_rata = null;
        pagina.posizione!.palazzo.riepilogo!.da_pagare = 42486;
        const daPagare = cifra(monta(pagina), 'da-pagare');

        expect(piano(daPagare.text())).toContain('€ 424,86');
        expect(daPagare.text()).not.toContain('portale.riepilogo.nessuna_rata');
    });

    test('le cifre sono quelle del server, non una somma delle righe', () => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.versato_anno = 777;
        pagina.posizione!.palazzo.riepilogo!.da_pagare = 888;
        const w = monta(pagina);

        expect(piano(cifra(w, 'versato').text())).toContain('€ 7,77');
        expect(piano(cifra(w, 'da-pagare').text())).toContain('€ 8,88');
    });
});

describe('Posizione — «Da pagare adesso» e le scadenze dell\'anno', () => {
    test('«Da pagare adesso» prende tutta la riga, con l\'elenco, il credito, il conto e il giorno del server; «Come pagare» accanto non c\'è più (decisione 1630)', () => {
        const pagina = paginaDelCaso('scaduto');
        const w = monta(pagina);
        const daPagare = w.findComponent({ name: 'DaPagareAdesso' });

        expect(riga(w, 'da-fare-e-pagare').classes()).toEqual(expect.arrayContaining(['flex', 'flex-col', 'gap-4']));
        expect(riga(w, 'da-fare-e-pagare').classes()).not.toContain('md:grid-cols-3');
        expect(daPagare.props('elenco')).toEqual(pagina.posizione!.da_pagare_adesso);
        expect(daPagare.props('credito')).toBe(0);
        expect(daPagare.props('comePagare')).toEqual(pagina.posizione!.come_pagare);
        expect(daPagare.props('oggi')).toBe(pagina.posizione!.palazzo.riepilogo!.alla);
        expect(w.find('[data-riquadro="come-pagare"]').exists()).toBe(false);
        expect(w.findAll('[data-riquadro="da-pagare-adesso"] [data-da-pagare]').map((r) => r.attributes('data-scaduta'))).toEqual(['si', 'si', 'si', 'no']);
    });

    test('lo scaduto lo dice la casella in alto; il riquadro non ha più il badge delle scadute', () => {
        const w = monta(paginaDelCaso('scaduto'));

        expect(w.find('[data-riquadro="da-pagare-adesso"] [data-badge="scadute"]').exists()).toBe(false);
        expect(piano(cifra(w, 'da-pagare').find('[data-campo="scaduto"]').text())).toContain('€ 670,00');
    });

    test('con i dati di prima (senza la cifra) l\'IBAN del condominio resta, in una riga', () => {
        const iban = riga(monta(paginaDelCaso('con_assemblea')), 'da-fare-e-pagare').find('[data-campo="riga-dell-iban"] [data-campo="iban"]');

        expect(iban.text()).toBe('IT75 K030 6909 6061 0000 0012 345');
    });

    test('decisione 1611 (3): con una rata di una gestione a parte nella linea il sottotitolo lo dice; senza, resta «tutte le gestioni insieme»', () => {
        const pagina = paginaDelCaso('con_assemblea');
        const sottotitolo = (w: ReturnType<typeof monta>) => riga(w, 'scadenze').find('[data-riquadro="scadenze"] p').text();

        expect(sottotitolo(monta(pagina))).toBe('portale.posizione.scadenze.descrizione');

        pagina.posizione!.rate_grafico = [{
            etichetta: '30/11', importo: 12000, stato: 'scaduta', versato: 0, pagata_il: null, passata: true, giorno: '2026-11-30', a_parte: false,
            parti: [
                { id: 'rata-1', titolo: 'Rata 1', unita: 'Interno 2', piano: 'Ordinaria 2026', importo: 12000, versato: 0, residuo: 12000, stato: 'scaduta', pagata_il: null, giorni_ritardo: 21, a_parte: false },
                { id: 'rata-2', titolo: 'Rata T1', unita: 'Interno 2', piano: 'Rate del tetto', importo: 8000, versato: 0, residuo: 8000, stato: 'scaduta', pagata_il: null, giorni_ritardo: 21, a_parte: true },
            ],
        }] as never;

        expect(sottotitolo(monta(pagina))).toBe('portale.posizione.scadenze.descrizione_a_parte');
    });

    test('«Le scadenze dell\'anno»: la linea del tempo della Casa con le rate del server e la sua legenda, il badge dell\'anno', () => {
        const pagina = paginaDelCaso('con_assemblea');
        const w = monta(pagina);
        const scadenze = riga(w, 'scadenze').find('[data-riquadro="scadenze"]');
        const linea = w.findComponent({ name: 'LineaDelleRate' });

        expect(scadenze.text()).toContain('portale.posizione.scadenze.titolo');
        expect(scadenze.text()).toContain('portale.posizione.scadenze.descrizione');
        expect(scadenze.find('[data-badge="anno"]').text()).toBe('2026');
        expect(scadenze.find('[data-badge="anno"]').classes()).toContain('rounded-md');
        expect(linea.props('rate')).toEqual(pagina.posizione!.rate_grafico);
        expect(linea.props('oggi')).toBe('2026-11-22');
        expect(w.findComponent({ name: 'LegendaDelleRate' }).props('rate')).toEqual(pagina.posizione!.rate_grafico);
        expect(scadenze.find('[data-legenda="rate"]').exists()).toBe(true);
    });

    test('senza rate nella linea lo dice, senza legenda', () => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.rate_grafico = [];
        const scadenze = monta(pagina).find('[data-riquadro="scadenze"]');

        expect(scadenze.find('[data-vuoto="scadenze"]').text()).toBe('portale.posizione.scadenze.nessuna');
        expect(scadenze.find('[data-legenda="rate"]').exists()).toBe(false);
    });

    test('il grafico «Le rate dell\'anno» non c\'è più (decisione 1525 (3))', () => {
        const w = monta(paginaDelCaso('con_assemblea'));

        expect(w.find('[data-riquadro="rate-dell-anno"]').exists()).toBe(false);
        expect(w.find('[data-grafico="rate-anno"]').exists()).toBe(false);
        expect(w.text()).not.toContain('portale.rate_anno.titolo');
    });
});

describe('Posizione — tutte le rate e i versamenti', () => {
    test('le quote che condividono un promemoria hanno una sola riga e una sola azione di bonifico', () => {
        const w = monta(paginaDelCaso('in_regola'));
        const rate = riga(w, 'rate');
        const quarta = rate.find('[data-rata="4-11"]');

        expect(rate.findAll('[data-unita]')).toHaveLength(1);
        expect(rate.find('[data-rata="4-12"]').exists()).toBe(false);
        expect(piano(quarta.find('[data-campo="dovuto"]').text())).toBe('€ 245,00');
        expect(quarta.findAll('[data-azione="ho-fatto-il-bonifico"]')).toHaveLength(1);
    });

    test('le richieste distinte mantengono le tabelle per unità; la riga della differenza va sotto l\'ultima', () => {
        const pagina = paginaDelCaso('in_regola');
        const posizione = pagina.posizione!;
        posizione.unita = posizione.unita.map((scheda, indice) => ({
            ...scheda,
            rate: scheda.rate.map((rata) => ({ ...rata, insieme: undefined, promemoria: rata.promemoria && { ...rata.promemoria, id: rata.promemoria.id + indice * 10000 } })),
        }));
        posizione.differenza_versato = { differenza: 1080, verso: 'anno', rate_non_emesse: 1 };
        const componenti = monta(pagina).findAllComponents({ name: 'RateDellUnita' });

        expect(componenti.map((c) => c.props('unita').id)).toEqual([11, 12]);
        expect(componenti.map((c) => c.props('differenza'))).toEqual([null, posizione.differenza_versato]);
        expect(componenti.every((c) => c.props('anno') === '2026/2027' && c.props('sola') === false)).toBe(true);
    });

    test('una sola unità: «Tutte le rate», con la differenza e l\'anno', () => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.differenza_versato = { differenza: 500, verso: 'rate', rate_non_emesse: 0 };
        const rate = monta(pagina).findComponent({ name: 'RateDellUnita' });

        expect(rate.props('sola') || rate.props('accorpata')).toBe(true);
        expect(rate.props('differenza')).toEqual({ differenza: 500, verso: 'rate', rate_non_emesse: 0 });
        expect(rate.props('anno')).toBe('2026');
    });

    test('i versamenti, dal più recente, con la ricevuta dove c\'è; accanto «Mese per mese»', () => {
        const w = monta(paginaDelCaso('con_assemblea'));
        const versamenti = w.find('[data-riga="versamenti"] [data-riquadro="versamenti"]');
        const righe = versamenti.findAll('[data-versamento]');

        expect(riga(w, 'versamenti').classes()).toEqual(expect.arrayContaining(['grid', 'gap-4', 'md:grid-cols-2']));
        expect(righe.map((r) => r.attributes('data-versamento'))).toEqual(['v-6-4', 'v-6-3', 'v-6-2', 'v-6-1']);
        expect(righe[0].text()).toContain('30/09/2026');
        expect(righe[0].find('a[data-azione="ricevuta"]').attributes('href')).toBe('/user/ricevute/990964');
        expect(righe[3].find('a[data-azione="ricevuta"]').exists()).toBe(false);
        expect(w.find('[data-riga="versamenti"] [data-riquadro="mese-per-mese"] [data-grafico="mesi"]').exists()).toBe(true);
    });

    test('senza versamenti lo dice', () => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.versamenti = [];
        const versamenti = monta(pagina).find('[data-riquadro="versamenti"]');

        expect(versamenti.findAll('[data-versamento]')).toHaveLength(0);
        expect(versamenti.text()).toContain('portale.versamenti.nessuno');
    });

    test('8.8: la descrizione di un versamento va a capo, non si taglia', () => {
        const descrizione = monta(paginaDelCaso('con_assemblea')).find('[data-versamento]').findAll('span')[1];

        expect(descrizione.classes()).toContain('break-words');
        expect(descrizione.classes()).not.toContain('truncate');
    });
});

describe('Posizione — le strade senza cifre', () => {
    test.each(['spenta', 'senza_piano'])('il caso «%s» dice perché, senza importi e senza le altre righe', (motivo) => {
        const w = monta(paginaDelCaso(motivo));

        expect(riga(w, 'non-disponibile').find(`[data-stato-pagina="${motivo}"]`).text()).toContain(`portale.non_disponibile.${motivo}`);
        // Il vuoto comune del portale, con il titolo e la frase (decisione 1673).
        const vuoto = riga(w, 'non-disponibile').findComponent({ name: 'VuotoNellaScheda' });
        expect(vuoto.props('titolo')).toBe(`portale.non_disponibile.titoli.${motivo}`);
        expect(vuoto.props('testo')).toBe(`portale.non_disponibile.${motivo}`);
        expect(riga(w, 'cifre').exists()).toBe(false);
        expect(riga(w, 'rate').exists()).toBe(false);
        expect(w.text()).not.toContain('€');
    });

    test('un palazzo scelto senza dettaglio e senza un motivo dice che non ci sono rate', () => {
        const w = monta({ palazzi: [palazzoDiProva(1)], scelto: 1, posizione: null, conteggi: { assemblee: 0, documenti: 0 } });

        expect(riga(w, 'non-disponibile').find('[data-stato-pagina="senza_piano"]').exists()).toBe(true);
    });

    test('senza palazzi lo dice, e non si rompe', () => {
        const w = monta({ palazzi: [], scelto: null, posizione: null, conteggi: { assemblee: 0, documenti: 0 } });

        expect(riga(w, 'nessun-palazzo').text()).toContain('portale.posizione.nessun_palazzo');
        expect(riga(w, 'non-disponibile').exists()).toBe(false);
        expect(riga(w, 'piu-palazzi').exists()).toBe(false);
    });
});

describe('Posizione — la finestra della rata (i dati di prima, senza `bonifici`)', () => {
    const nelleRate = (w: ReturnType<typeof monta>, rata: string, azione: string) => w.find(`[data-riga="rate"] [data-rata="${rata}"] [data-azione="${azione}"]`);

    test('finché non si preme nessuna finestra è aperta', () => {
        expect(aperte(monta(paginaDelCaso('con_assemblea')))).toHaveLength(0);
        expect(delBonificoAperte(monta(paginaDelCaso('con_assemblea')))).toHaveLength(0);
    });

    test('«Ho fatto il bonifico» da «Tutte le rate», se la rata non è in nessun bonifico, apre il dettaglio di sempre; la finestra resta una sola', async () => {
        const w = monta(paginaDelCaso('scaduto'));

        await nelleRate(w, '4-21', 'ho-fatto-il-bonifico').trigger('click');
        expect(aperte(w)[0].props('evento')).toEqual(promemoriaDiProva(2, '4-21'));
        await nelleRate(w, '2-21', 'dettaglio').trigger('click');

        expect(finestre(w)).toHaveLength(1);
        expect(aperte(w)).toHaveLength(1);
        expect(aperte(w)[0].props('evento')).toEqual(promemoriaDiProva(2, '2-21'));
        expect(delBonificoAperte(w)).toHaveLength(0);
    });

    test('quando la finestra chiede di chiudersi, si chiude', async () => {
        const w = monta(paginaDelCaso('con_assemblea'));
        await nelleRate(w, 'o4-61', 'ho-fatto-il-bonifico').trigger('click');
        aperte(w)[0].vm.$emit('close');
        await w.vm.$nextTick();

        expect(aperte(w)).toHaveLength(0);
    });

    test('la pagina non manda niente al server: la segnalazione la manda la finestra', async () => {
        const w = monta(paginaDelCaso('con_assemblea'));

        await nelleRate(w, 'o4-61', 'ho-fatto-il-bonifico').trigger('click');
        aperte(w)[0].vm.$emit('close');
        await w.vm.$nextTick();

        expect(router.post).not.toHaveBeenCalled();
        expect(router.get).not.toHaveBeenCalled();
    });
});

/**
 * La cifra unica (1.13.0-beta.6, Coda 1054): Mario Rossi, int. 8 e box 12, il 20/01/2027. «Ho fatto il bonifico» sulla cifra apre la finestra del bonifico del
 * palazzo; sulla riga di una rata la apre con quella rata sola; il server può chiedere di aprirla (`apri_bonifico`), una volta sola; le gestioni a parte hanno
 * la loro scheda e la loro finestra.
 */
describe('Posizione — la finestra del bonifico', () => {
    const base = () => paginaDelCaso('con_assemblea');
    const conRossi = (campi: Partial<NonNullable<PaginaPosizione['posizione']>> = {}, bonifici = [bonificoDiRossi()]) => {
        const pagina = base();
        pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();

        return conIBonifici(pagina, bonifici, campi);
    };
    const daPagare = (w: ReturnType<typeof monta>) => w.find('[data-riquadro="da-pagare-adesso"] [data-campo="cifra"] [data-azione="ho-fatto-il-bonifico"]');

    test('«Ho fatto il bonifico» sotto la cifra apre la finestra del bonifico del palazzo, con il palazzo scelto, senza una rata spuntata', async () => {
        const w = monta(conRossi());

        await daPagare(w).trigger('click');

        expect(delBonificoAperte(w)).toHaveLength(1);
        expect(delBonificoAperte(w)[0].props('bonifico').chiave).toBe('palazzo');
        expect(delBonificoAperte(w)[0].props('condominio')).toBe(base().scelto);
        expect(delBonificoAperte(w)[0].props('promemoria')).toBeNull();
        expect(aperte(w)).toHaveLength(0);
    });

    test('«Poi, entro il 15/02…»: la pagina passa a «Da pagare adesso» le rate che si possono aggiungere', () => {
        const w = monta(conRossi());

        expect(w.findComponent({ name: 'DaPagareAdesso' }).props('poi').map((r: { chiave: number }) => r.chiave)).toEqual([1003]);
    });

    test('il bollettino del palazzo ha la cifra di serie, l\'IBAN e la causale da copiare, e chi paga', () => {
        const pagina = conRossi();
        const w = monta(pagina);
        const bollettino = w.find('[data-riquadro="da-pagare-adesso"] [data-modulo]');

        expect(w.findComponent({ name: 'DaPagareAdesso' }).props('bonifico').chiave).toBe('palazzo');
        expect(bollettino.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s200,00$/);
        expect(bollettino.find('[data-valore="importo"]').text()).toMatch(/^€\s200,00$/);
        expect(bollettino.find('[data-azione="copia-importo"]').exists()).toBe(true);
        expect(bollettino.find('[data-valore="iban"]').text()).toBe(pagina.posizione!.come_pagare!.iban);
        expect(bollettino.find('[data-valore="causale"]').text()).toBe(pagina.posizione!.come_pagare!.causale);
        expect(bollettino.find('[data-campo="nome"]').text()).toBe('Mario Rossi');
    });

    test('la riga di una rata in «Tutte le rate»: la finestra del suo bonifico con quella rata sola (`promemoria`)', async () => {
        const pagina = conRossi({}, [bonificoDiRossi({ rate: [rataDelBonifico({ ...RATA_1, chiave: 990604 }), RATA_R3] })]);
        const w = monta(pagina);

        await w.find('[data-riga="rate"] [data-rata="o4-61"] [data-azione="ho-fatto-il-bonifico"]').trigger('click');

        expect(delBonificoAperte(w)).toHaveLength(1);
        expect(delBonificoAperte(w)[0].props('promemoria')).toBe(990604);
        expect(aperte(w)).toHaveLength(0);
    });

    test('`apri_bonifico` del server: la finestra si apre da sola, una volta; chiusa, una ricarica con gli stessi dati non la riapre', async () => {
        const w = monta(conRossi({ apri_bonifico: { chiave: 'palazzo', promemoria: 1002 } }));

        expect(delBonificoAperte(w)).toHaveLength(1);
        expect(delBonificoAperte(w)[0].props('promemoria')).toBe(1002);

        delBonificoAperte(w)[0].vm.$emit('update:open', false);
        await w.vm.$nextTick();
        expect(delBonificoAperte(w)).toHaveLength(0);

        await w.setProps(conRossi({ apri_bonifico: { chiave: 'palazzo', promemoria: 1002 } }) as never);
        expect(delBonificoAperte(w)).toHaveLength(0);
    });

    test('`apri_bonifico` con una chiave che la pagina non ha: niente finestra', () => {
        expect(delBonificoAperte(monta(conRossi({ apri_bonifico: { chiave: 'gestione-99', promemoria: null } })))).toHaveLength(0);
    });

    test('senza `apri_bonifico` nessuna finestra si apre da sola', () => {
        expect(delBonificoAperte(monta(conRossi()))).toHaveLength(0);
    });

    test('una gestione a parte ha la sua scheda e il suo pulsante, che apre la finestra con le sole sue rate; la cifra comune non la conta', async () => {
        const w = monta(conRossi({}, [bonificoDiRossi(), bonificoDeiLavoriAParte()]));
        const schede = w.findAllComponents({ name: 'GestioneAParte' });

        expect(schede).toHaveLength(1);
        expect(w.find('[data-riga="a-parte"] [data-riquadro="a-parte-gestione-12"] [data-badge="a-parte"]').exists()).toBe(true);
        // Il secondo bollettino sta sotto quello del palazzo (decisione 1630, scena 7), e quello del palazzo lo dice nel titolo.
        expect(w.find('[data-riga="a-parte"]').classes()).toEqual(expect.arrayContaining(['flex', 'flex-col']));
        expect(w.findComponent({ name: 'DaPagareAdesso' }).props('conAParte')).toBe(true);
        expect(w.find('[data-riquadro="da-pagare-adesso"] [data-valore="importo"]').text()).toMatch(/^€\s200,00$/);
        expect(schede[0].props('oggi')).toBe(base().posizione!.palazzo.riepilogo!.alla);

        await w.find('[data-riquadro="a-parte-gestione-12"] [data-azione="ho-fatto-il-bonifico"]').trigger('click');

        expect(delBonificoAperte(w)).toHaveLength(1);
        expect(delBonificoAperte(w)[0].props('bonifico').chiave).toBe('gestione-12');
    });

    test('con tutte le gestioni a parte non c\'è una cifra comune: «Da pagare adesso» dice che le rate si pagano a parte, e le schede ci sono', () => {
        const pagina = conRossi({}, [bonificoDeiLavoriAParte()]);
        pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi({ rate: [], cifra: 0, numero_rate: 0, entro: null, totale: 0 });
        const w = monta(pagina);

        expect(w.find('[data-riquadro="da-pagare-adesso"] [data-modulo]').exists()).toBe(false);
        expect(w.find('[data-riquadro="da-pagare-adesso"] [data-campo="solo-a-parte"]').text()).toBe('portale.come_pagare.solo_a_parte');
        expect(w.find('[data-riquadro="da-pagare-adesso"] [data-campo="titolo"]').exists()).toBe(false);
        expect(w.findAllComponents({ name: 'GestioneAParte' })).toHaveLength(1);
    });

    test('senza gestioni a parte nessuna sezione «a parte»', () => {
        expect(monta(conRossi()).find('[data-riga="a-parte"]').exists()).toBe(false);
    });
});

describe('Posizione — la compensazione fra i versamenti (Coda 1147)', () => {
    const conCompensazione = (avviso: string | null) => {
        const pagina = paginaDelCaso('con_assemblea');
        pagina.posizione!.versamenti = [
            { id: 'c-1', giorno: '2026-12-20', importo: 30000, descrizione: 'Compensazione · rate A3, A4 e A5', ricevuta_url: null, tipo: 'compensazione', avviso_url: avviso },
            ...pagina.posizione!.versamenti,
        ];

        return pagina;
    };

    test('«Compensazione · rate A3, A4 e A5», con la frase che dice che non è un versamento nuovo e il pulsante «Avviso» col PDF', () => {
        const riga = monta(conCompensazione('/user/avvisi-compensazione/5')).find('[data-versamento="c-1"]');

        expect(riga.text()).toContain('Compensazione · rate A3, A4 e A5');
        expect(riga.find('[data-campo="compensazione-aiuto"]').text()).toBe('portale.versamenti.compensazione_aiuto');
        expect(riga.find('a[data-azione="avviso"]').attributes('href')).toBe('/user/avvisi-compensazione/5');
        expect(riga.find('a[data-azione="avviso"]').text()).toBe('portale.versamenti.avviso');
        expect(riga.find('[data-azione="ricevuta"]').exists()).toBe(false);
    });

    test('se lo studio non ha ancora emesso l\'avviso il pulsante non c\'è; un versamento vero non ha né frase né «Avviso»', () => {
        const w = monta(conCompensazione(null));

        expect(w.find('[data-versamento="c-1"] [data-azione="avviso"]').exists()).toBe(false);
        expect(w.find('[data-versamento="v-6-4"] [data-azione="avviso"]').exists()).toBe(false);
        expect(w.find('[data-versamento="v-6-4"] [data-campo="compensazione-aiuto"]').exists()).toBe(false);
        expect(w.find('[data-versamento="v-6-4"] [data-azione="ricevuta"]').exists()).toBe(true);
    });
});

describe('Posizione — senza viola (decisione 1515)', () => {
    test.each(['in_regola', 'scaduto', 'due_palazzi', 'tutti', 'con_assemblea', 'niente_da_fare', 'spenta'])('il caso «%s»', (caso) => {
        expect(monta(paginaDelCaso(caso)).html()).not.toMatch(VIOLA);
    });
});
