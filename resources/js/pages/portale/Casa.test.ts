// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La Casa, la prima pagina del condòmino (compito 1, fase 3): `resources/js/pages/portale/Casa.vue`.
 *
 * Props di `PaginaCasa`. Layout `PortaleLayout` con `conteggi` e `nomePalazzo` (il nome del palazzo scelto); `Head` con
 * `portale.casa.titolo`. Le righe, dall'alto e in quest'ordine:
 * 1. `[data-riga="da-fare"]`. In cima `[data-riga="intestazione"]` (decisione 1526, forma R1), come la barra della dashboard
 *    dello studio: un h1 nascosto a video; senza titolo a video (1534): `[data-testa-da-fare]` è `sr-only`, con
 *    `portale.casa.da_fare.titolo` e, se ci sono cose, `[data-campo="quante"]`; a destra, con più palazzi `MenuDelPalazzo`
 *    (il nome del palazzo scelto nel pulsante; scegliere è `router.get(route('user.dashboard'), { condominio: id },
 *    { preserveScroll: true })`, la prova è `resources/js/components/portale/casa/MenuDelPalazzo.test.ts`) e «Guida». Sotto,
 *    il biglietto (`CoseDaFare`, decisione 1658, la prova è `CoseDaFare.test.ts`): il primo bonifico nella parte scura, le altre cose in righe; con
 *    più di tre, «Mostra le altre N» (`[data-azione="mostra-tutte"]`, 1534) le apre lì senza ricaricare; senza niente,
 *    `[data-campo="niente-da-fare"]` (`NienteDaFare`): la spunta verde, `portale.casa.da_fare.niente_adesso` e la frase.
 * 3. `[data-riga="situazione"]` (`grid gap-4 md:grid-cols-5`): `[data-riquadro="situazione"]` (`md:col-span-3`, o
 *    `md:col-span-5` senza assemblea) e `[data-riquadro="prossima-assemblea"]` (`md:col-span-2`), solo se l'assemblea c'è.
 *    In «La tua situazione», come nella bozza (decisione del 22/11/2026): la descrizione con il nome del palazzo, «Resta da
 *    pagare per l'esercizio <anno>» (o «Niente da pagare»), la legenda «pagata»/«da pagare», le righe «Prossima rata»,
 *    «Ultimo versamento» (`[data-campo="ultimo-versamento"]`, solo se c'è) e «Credito a tuo favore», la frase su come pagare.
 *    «Prossima rata» è `[data-campo="prossima-rata"]`: una rata non ancora richiesta dice «non ancora richiesta» in grigio.
 * 4. `[data-riga="linguette"]` (tappa 14, decisione 1521, Casa G): una card sola, `LinguetteDellaCasa`, con «Bacheca ·
 *    Segnalazioni · Agenda · Documenti» (`[data-linguetta]`, `role="tab"`), ognuna con il suo numero (`linguette`, dal server),
 *    e sotto i pannelli (`[data-pannello]`, `role="tabpanel"`), tutti nella stessa cella di una griglia perché la scheda non cambi
 *    altezza, visibile solo quello aperto (1531): la bacheca (al massimo cinque righe), le tue segnalazioni aperte o in lavorazione
 *    (cinque, D3), le date in arrivo (quattro) e i documenti nuovi (quattro), una `RigaDellaScheda` per voce come le «Attività
 *    recenti» dello studio (1529). I pulsanti della linguetta aperta sono in alto a destra (`[data-azioni-linguetta]`, 1531); vuoto,
 *    `[data-vuoto]` è `VuotoNellaScheda` con l'icona della linguetta, `portale.casa.linguette.vuoti.<linguetta>.titolo` e `.testo`.
 *    Si apre la prima linguetta con un numero, con tutte a zero «Bacheca» (D2), e tornando indietro quella di prima (`useRemember`);
 *    senza permesso la linguetta non c'è (1493). Il numero della bacheca, se più di zero, è nell'azzurro di «Da leggere»; gli altri
 *    e lo zero sono grigi.
 *
 * La finestra della rata: un'azione con `promemoria` apre la finestra di oggi, `@/components/eventi/EventDetailsDialog.vue`,
 * una sola per pagina, con il promemoria così com'è; la pagina tiene l'id e il promemoria lo ricava dalle props, così dopo un
 * ricarico la finestra dice lo stato di adesso. Qui la finestra è un finto con il suo nome e le sue props; la prova con la
 * finestra vera è `resources/js/components/portale/casa/CasaConLaFinestraVera.test.ts`.
 *
 * Il telaio, la guida e Chart.js sono finti: hanno le loro prove.
 *
 * Compito 9, la Casa rivista (decisione 724, bozza `portale_casa_rivista_bozza.html`):
 * - «Da fare per te»: il titolo e il conteggio sono nella riga in alto (sopra, punto 1); «Mostra tutte», poi «Mostra meno»,
 *   è a destra nella stessa riga. Sotto la griglia non c'è più niente.
 * - «La tua situazione»: al posto del grafico e della legenda, `LineaDelleRate` con `rate_grafico` e `oggi`; i tre dati in
 *   `[data-fatti]` (a capo quando non ci stanno, tre colonne sul computer; Coda 1212), ognuno un blocco `[data-campo]` con l'etichetta sopra e il valore
 *   sotto; nessun valore spinto a destra nella card.
 * - «La prossima assemblea»: l'ordine del giorno e la delega in `[data-fatti]` (`grid grid-cols-2`), `[data-fatto="punti"]` e
 *   `[data-fatto="delega"]`, il secondo con `sm:border-l`; nessun valore spinto a destra.
 * - Il palazzo, l'agenda e i documenti: dalla tappa 14 sono le linguette della riga 4 (le card, le righe vuote e la card scura
 *   delle segnalazioni non ci sono più).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { casaDelCaso, promemoriaDiProva } from '@/lib/portale/casiDiProva';
import { cronologia } from '@/test/cronologiaFinta';
import type { PaginaCasa } from '@/types/portale';

const disegni = vi.hoisted(() => ({ ultimi: [] as Array<{ data: any; options: any }> }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch', 'method', 'as'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } } }, url: '/user/dashboard' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/eventi/EventDetailsDialog.vue', () => ({
    default: { name: 'EventDetailsDialog', props: ['isOpen', 'evento'], emits: ['close'], template: '<div data-finestra-rata />' },
}));
vi.mock('@/components/portale/casa/LineaDelleRate.vue', () => ({
    default: { name: 'LineaDelleRate', props: ['rate', 'oggi'], template: '<div data-linea-finta />' },
}));
vi.mock('@/components/portale/casa/GuidaDellaCasa.vue', () => ({
    default: { name: 'GuidaDellaCasa', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = (nome: string) => defineComponent({
        name: nome,
        props: ['data', 'options'],
        setup(props) {
            disegni.ultimi.push(props as any);

            return () => h('canvas');
        },
    });

    return { Bar: finto('BarFinto'), Line: finto('LineFinto') };
});
vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'filterable', 'placeholder', 'getOptionLabel', 'appendToBody'],
        emits: ['update:modelValue', 'option:selected', 'search'],
        methods: {
            scegli(indice: number) {
                const opzione = (this as any).options[indice];
                (this as any).$emit('option:selected', opzione);
                (this as any).$emit('update:modelValue', (this as any).reduce ? (this as any).reduce(opzione) : opzione);
            },
        },
        template: '<div class="v-select-finto" />',
    },
}));

const rotta = vi.fn((nome?: string, parametri?: Record<string, unknown>) =>
    nome === undefined ? { has: () => true, current: () => false } : `/${nome}${parametri && 'condominio' in parametri ? `?condominio=${parametri.condominio}` : ''}`);
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Casa = (await import('./Casa.vue')).default;
const { classiDelBadge, classiDelNumero, tonoDellaComunicazione, tonoDellaSegnalazione } = await import('@/lib/portale/casa');

// Ogni `monta` è una visita nuova, con la cronologia vuota; `tornaIndietro` rimonta la pagina come il tasto «Indietro» del browser,
// con lo stato che `useRemember` ha tenuto.
const tornaIndietro = (props: PaginaCasa) => mount(Casa, { props: props as never, global: { mocks: { route: rotta } } });
const monta = (props: PaginaCasa) => {
    cronologia.clear();

    return tornaIndietro(props);
};
const riga = (w: ReturnType<typeof monta>, nome: string) => w.find(`[data-riga="${nome}"]`);
const riquadro = (w: ReturnType<typeof monta>, nome: string) => w.find(`[data-riquadro="${nome}"]`);
const precede = (a: Element, b: Element) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);
const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ');
const finestre = (w: ReturnType<typeof monta>) => w.findAllComponents({ name: 'EventDetailsDialog' });
const aperte = (w: ReturnType<typeof monta>) => finestre(w).filter((f) => f.props('isOpen') === true);
const hrefDi = (e: { element: Element; find: (s: string) => any }) => (e.element.tagName === 'A' ? e.element.getAttribute('href') : e.find('a').attributes('href'));
const conClassi = (radice: Element, testo: string, classi: string) =>
    [...radice.querySelectorAll('*')].filter((e) => e.textContent?.trim() === testo).some((e) => classi.split(/\s+/).filter(Boolean).every((c) => e.classList.contains(c)));
const linguette = (w: ReturnType<typeof monta>) => w.findAll('[data-linguetta]');
const aperta = (w: ReturnType<typeof monta>) => w.find('[role="tab"][aria-selected="true"]').attributes('data-linguetta');
const pannello = (w: ReturnType<typeof monta>, chiave: string) => w.find(`[role="tabpanel"][data-pannello="${chiave}"]`);
// I quattro pannelli stanno nella stessa cella (la scheda non cambia altezza): quello aperto è il solo visibile e non inerte.
const pannelliVisibili = (w: ReturnType<typeof monta>) =>
    w.findAll('[role="tabpanel"]').filter((p) => p.attributes('inert') === undefined && !p.classes().includes('invisible'));
const azioni = (w: ReturnType<typeof monta>) => w.find('[data-azioni-linguetta]');
const conLinguetta = async (props: PaginaCasa, chiave: string) => {
    const w = monta(props);
    await w.find(`[data-linguetta="${chiave}"]`).trigger('click');

    return w;
};

beforeEach(() => {
    rotta.mockClear();
    disegni.ultimi = [];
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.mocked(router.get).mockClear();
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    vi.spyOn(router, 'prefetch').mockImplementation(() => undefined as never);
    vi.mocked(router.prefetch).mockClear();
    vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
    vi.mocked(router.reload).mockClear();
    vi.spyOn(router, 'flushAll').mockImplementation(() => undefined as never);
    vi.mocked(router.flushAll).mockClear();
});

describe('Casa — la pagina e il telaio', () => {
    test('le righe, dall\'alto, in quest\'ordine; la riga in alto è in cima a «Da fare per te»', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const ordine = ['da-fare', 'situazione', 'linguette'].map((n) => riga(w, n));

        for (const r of ordine) {
            expect(r.exists()).toBe(true);
        }
        for (let i = 1; i < ordine.length; i++) {
            expect(precede(ordine[i - 1].element, ordine[i].element)).toBe(true);
        }
        expect(riga(w, 'da-fare').element.firstElementChild!.tagName).toBe('H1');
        expect(riga(w, 'da-fare').find('[data-riga="intestazione"]').exists()).toBe(true);
    });

    test('il telaio del portale riceve i numeri del menu e il nome del palazzo scelto', () => {
        const telaio = monta(casaDelCaso('con_assemblea')).findComponent({ name: 'PortaleLayout' });

        expect(telaio.exists()).toBe(true);
        expect(telaio.props('conteggi')).toEqual({ assemblee: 1, documenti: 4 });
        expect(telaio.props('nomePalazzo')).toBe('Condominio Via Roma 12');
        expect(monta(casaDelCaso('due_palazzi', 2)).findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio delle Magnolie');
    });

    test('il titolo della scheda del browser', () => {
        expect(monta(casaDelCaso('con_assemblea')).find('[data-head]').attributes('data-titolo')).toBe('portale.casa.titolo');
    });
});

describe('Casa — l\'intestazione', () => {
    test('con un palazzo solo niente scelta del palazzo; in testa c\'è «Guida»', () => {
        const w = monta(casaDelCaso('con_assemblea'));

        expect(riga(w, 'intestazione').find('[data-azione="guida"]').exists()).toBe(true);
        expect(riga(w, 'scelta-palazzo').exists()).toBe(false);
        expect(w.findComponent({ name: 'VSelect' }).exists()).toBe(false);
    });

    test('con un palazzo solo la riga in alto ha solo «Guida», a destra; il titolo resta per chi non vede lo schermo (1534)', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const testa = riga(w, 'intestazione');

        expect(testa.find('[data-testa-da-fare] h2').text()).toBe('portale.casa.da_fare.titolo');
        expect(testa.find('[data-testa-da-fare]').classes()).toContain('sr-only');
        expect(testa.classes()).toContain('justify-end');
        expect(testa.find('[data-azione="scegli-palazzo"]').exists()).toBe(false);
        expect(w.findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
        expect(testa.text()).not.toContain('Proprietario');
        expect(testa.text()).not.toContain('Condominio Via Roma 12');
    });

    test('con più palazzi a destra c\'è il menu del palazzo, col nome di quello scelto; sul telefono prende tutta la riga (R1)', () => {
        const due = monta(casaDelCaso('due_palazzi'));
        const menu = due.findComponent({ name: 'MenuDelPalazzo' });

        expect(menu.exists()).toBe(true);
        expect(menu.props('scelto')).toBe(due.props('scelto'));
        expect(menu.props('palazzi')).toHaveLength(2);
        expect(riga(due, 'intestazione').find('[data-azione="scegli-palazzo"] [data-campo="nome-palazzo"]').text()).toBe(
            (due.props('palazzi') as Array<{ id: number; nome: string }>).find((p) => p.id === due.props('scelto'))?.nome ?? '',
        );
        const posto = riga(due, 'intestazione').find('[data-azione="scegli-palazzo"]').element.closest('.order-first');
        expect(posto).not.toBeNull();
        expect([...posto!.classList]).toEqual(expect.arrayContaining(['order-first', 'w-full', 'sm:w-auto']));
        expect(riga(due, 'scelta-palazzo').exists()).toBe(false);
        expect(due.findComponent({ name: 'VSelect' }).exists()).toBe(false);
        expect(monta(casaDelCaso('tutti')).findComponent({ name: 'MenuDelPalazzo' }).props('palazzi')).toHaveLength(5);
    });

    test('scegliere un palazzo dal menu è una visita della Casa con quel palazzo, che tiene la pagina dov\'è', async () => {
        const w = monta(casaDelCaso('due_palazzi'));

        w.findComponent({ name: 'MenuDelPalazzo' }).vm.$emit('scelto', 2);
        await w.vm.$nextTick();

        expect(router.get).toHaveBeenCalledTimes(1);
        expect(rotta).toHaveBeenCalledWith('user.dashboard');
        expect(vi.mocked(router.get).mock.calls[0][0]).toBe('/user.dashboard');
        expect(vi.mocked(router.get).mock.calls[0][1]).toEqual({ condominio: 2 });
        expect(vi.mocked(router.get).mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    test('il mouse su un altro palazzo del menu lo precarica con Inertia, con gli stessi parametri del clic, per trenta secondi', async () => {
        const w = monta(casaDelCaso('due_palazzi'));

        w.findComponent({ name: 'MenuDelPalazzo' }).vm.$emit('prepara', 2);
        await w.vm.$nextTick();

        expect(router.get).not.toHaveBeenCalled();
        expect(router.prefetch).toHaveBeenCalledTimes(1);
        const [indirizzo, opzioni, durata] = vi.mocked(router.prefetch).mock.calls[0];
        expect(indirizzo).toBe('/user.dashboard');
        expect(opzioni).toEqual({ method: 'get', data: { condominio: 2 }, preserveScroll: true });
        expect(durata).toEqual({ cacheFor: '30s' });

        // Il clic dopo: stessi indirizzo, dati e opzioni, così Inertia usa la risposta già pronta.
        w.findComponent({ name: 'MenuDelPalazzo' }).vm.$emit('scelto', 2);
        await w.vm.$nextTick();
        expect(vi.mocked(router.get).mock.calls[0]).toEqual(['/user.dashboard', { condominio: 2 }, { preserveScroll: true, onSuccess: expect.any(Function) }]);
    });

    test('dopo un clic servito dal precaricamento la Casa fa ricordare il palazzo al server e butta i precaricamenti dell\'altro', async () => {
        const w = monta(casaDelCaso('due_palazzi'));
        const menu = w.findComponent({ name: 'MenuDelPalazzo' });

        menu.vm.$emit('prepara', 2);
        menu.vm.$emit('scelto', 2);
        await w.vm.$nextTick();
        (vi.mocked(router.get).mock.calls[0][2] as { onSuccess: () => void }).onSuccess();

        // Il clic preso dal precaricamento non arriva al server, che non ricorda il palazzo di un precaricamento: una ricarica
        // parziale e asincrona lo fa ricordare (`TelaioDelPortale::scegliDallIndirizzo`).
        expect(router.flushAll).toHaveBeenCalledTimes(1);
        expect(router.reload).toHaveBeenCalledWith({ only: ['scelto'], async: true });

        // Senza precaricamento il clic arriva al server: niente ricarica.
        vi.mocked(router.get).mockClear();
        vi.mocked(router.reload).mockClear();
        const altra = monta(casaDelCaso('due_palazzi'));
        altra.findComponent({ name: 'MenuDelPalazzo' }).vm.$emit('scelto', 2);
        await altra.vm.$nextTick();
        (vi.mocked(router.get).mock.calls[0][2] as { onSuccess: () => void }).onSuccess();
        expect(router.reload).not.toHaveBeenCalled();
    });

    test('i collegamenti della Casa alle pagine del portale precaricano al passaggio del mouse; quelli dell\'assemblea no (tappa 15)', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        // Solo i collegamenti della pagina: quelli di «Da fare per te» sono di `AzioniDaFare`.
        const collegamenti = w.findAllComponents({ name: 'Link' }).filter((l) => !l.element.closest('[data-da-fare]'));
        const dellAssemblea = collegamenti.filter((l) => l.element.closest('[data-riquadro="prossima-assemblea"]'));

        expect(collegamenti.length).toBeGreaterThan(3);
        expect(dellAssemblea.length).toBeGreaterThan(0);
        // Le righe della bacheca no: la scheda della comunicazione registra l'apertura, ma non da un precaricamento, e il clic servito
        // dal precaricamento non arriverebbe al server (`LettureComunicazione`).
        const dellaBacheca = collegamenti.filter((l) => l.element.closest('[data-comunicazione]'));
        expect(dellaBacheca.length).toBeGreaterThan(0);
        for (const l of collegamenti) {
            const atteso = dellAssemblea.includes(l) || dellaBacheca.includes(l) ? undefined : '';
            expect(l.props('prefetch'), String(l.props('href'))).toBe(atteso);
        }
        // Anche i pulsanti in alto della linguetta aperta, con il pannello vuoto.
        const pulsanti = (await conLinguetta(casaDelCaso('in_regola'), 'segnalazioni')).findAllComponents({ name: 'Link' }).filter((l) => l.element.closest('[data-azioni-linguetta]'));
        expect(pulsanti.map((l) => l.props('prefetch'))).toEqual(['', '']);
    });

    test('«Guida» apre la guida della Casa', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const guida = () => w.findComponent({ name: 'GuidaDellaCasa' });
        expect(guida().exists() ? guida().props('open') : false).toBeFalsy();

        await w.find('[data-riga="intestazione"] [data-azione="guida"]').trigger('click');

        expect(guida().exists()).toBe(true);
        expect(guida().props('open')).toBe(true);
    });

    test('la Casa ha un h1 nascosto a video con il titolo della pagina', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const h1 = w.find('h1');

        expect(h1.exists()).toBe(true);
        expect(h1.classes()).toContain('sr-only');
        expect(h1.text()).toBe('portale.casa.titolo');
    });
});

describe('Casa — «Da fare per te»', () => {
    test('quante sono; il bonifico nella parte scura e le altre due in righe, nell\'ordine del server (1658)', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const card = riga(w, 'da-fare').findAll('[data-da-fare]');

        expect(riga(w, 'da-fare').text()).toContain('portale.casa.da_fare.quante#3');
        expect(card.map((c) => c.attributes('data-da-fare'))).toEqual(['rata-990604', 'delega-990801', 'conferma-991001']);
        expect(card.map((c) => c.attributes('data-parte') === 'bonifico')).toEqual([true, false, false]);
        expect(riga(w, 'da-fare').findAll('[data-biglietto]')).toHaveLength(1);
        expect(w.find('[data-azione="mostra-tutte"]').exists()).toBe(false);
        expect(w.find('[data-campo="niente-da-fare"]').exists()).toBe(false);
    });

    test('con più di tre: le prime tre, e in fondo al biglietto «Mostra le altre 2», che le apre lì senza ricaricare (1534)', async () => {
        const w = monta(casaDelCaso('scaduto'));
        const card = () => riga(w, 'da-fare').findAll('[data-da-fare]');
        const testa = riga(w, 'da-fare').find('[data-testa-da-fare]');
        const mostra = () => riga(w, 'da-fare').find('[data-azione="mostra-tutte"]');

        expect(testa.find('[data-campo="quante"]').text()).toBe('portale.casa.da_fare.quante#5');
        expect(testa.find('h2').text()).toBe('portale.casa.da_fare.titolo');
        expect(card().map((c) => c.attributes('data-da-fare'))).toEqual(['rata-990200', 'rata-990203', 'rata-990204']);
        expect(mostra().element.tagName).toBe('BUTTON');
        expect(mostra().attributes('type')).toBe('button');
        expect(mostra().text()).toBe('portale.casa.da_fare.altre#2');
        expect(mostra().attributes('aria-expanded')).toBe('false');
        expect(riga(w, 'intestazione').find('[data-azione="mostra-tutte"]').exists()).toBe(false);
        expect(mostra().element.closest('[data-biglietto]')!.contains(card()[0].element)).toBe(true);
        expect(riga(w, 'da-fare').findAll('[data-azione="mostra-tutte"]')).toHaveLength(1);

        await mostra().trigger('click');

        expect(card().map((c) => c.attributes('data-da-fare'))).toEqual(['rata-990200', 'rata-990203', 'rata-990204', 'conferma-991012', 'verbale-990803']);
        expect(mostra().element.previousElementSibling!.getAttribute('data-parte')).toBe('altre');
        expect(mostra().text()).toBe('portale.casa.da_fare.mostra_meno');
        expect(mostra().attributes('aria-expanded')).toBe('true');
        await mostra().trigger('click');
        expect(card()).toHaveLength(3);
        expect(router.get).not.toHaveBeenCalled();
        expect(router.post).not.toHaveBeenCalled();
    });

    test('il conteggio non si vede più, lo sente chi non vede lo schermo; con più palazzi conta tutto (1534, al posto del badge della 1532)', () => {
        const testa = riga(monta(casaDelCaso('due_palazzi')), 'da-fare').find('[data-testa-da-fare]');
        const quante = testa.find('[data-campo="quante"]');

        expect(testa.classes()).toContain('sr-only');
        expect(quante.text()).toBe('portale.casa.da_fare.quante#6');
        expect(testa.find('[data-campo="numero"]').exists()).toBe(false);
        expect(testa.find('[data-campo="nei-palazzi"]').exists()).toBe(false);
    });

    test('niente da fare: una riga bassa con la spunta verde, il titolo e la frase (1658); il titolo nascosto resta (R1, 1534)', () => {
        const w = monta(casaDelCaso('niente_da_fare'));
        const niente = w.find('[data-riga="da-fare"] [data-campo="niente-da-fare"]');

        expect(niente.find('svg').element.parentElement!.className).toContain('emerald');
        expect(niente.find('[data-campo="titolo"]').text()).toBe('portale.casa.da_fare.niente_adesso');
        expect(niente.find('[data-campo="testo"]').text()).toBe('portale.casa.da_fare.niente_testo');
        expect(niente.find('.border-dashed').exists()).toBe(false);
        expect(riga(w, 'intestazione').find('h2').text()).toBe('portale.casa.da_fare.titolo');
        expect(riga(w, 'intestazione').find('[data-campo="quante"]').exists()).toBe(false);
        expect(w.findAll('[data-da-fare]')).toHaveLength(0);
        expect(w.find('[data-azione="mostra-tutte"]').exists()).toBe(false);
    });

    test('con più palazzi ogni cosa dice il suo palazzo', () => {
        const w = monta(casaDelCaso('due_palazzi'));

        expect(w.find('[data-da-fare="rata-990104"] [data-campo="palazzo"]').text()).toBe('Condominio dei Tigli');
        expect(w.find('[data-da-fare="rata-990200"] [data-campo="palazzo"]').text()).toBe('Condominio delle Magnolie');
    });

    test('un\'azione che porta a una pagina è un collegamento a quella pagina', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const delega = w.find('[data-da-fare="delega-990801"] a[data-azione-da-fare][href="/user/assemblee/990801?delega=1"]');

        expect(delega.text()).toContain('portale.casa.azioni.dai_la_delega');
    });
});

describe('Casa — la tua situazione', () => {
    test('accanto alla prossima assemblea: tre colonne su cinque, e due all\'assemblea', () => {
        const w = monta(casaDelCaso('con_assemblea'));

        expect(riga(w, 'situazione').classes()).toEqual(expect.arrayContaining(['grid', 'gap-4', 'md:grid-cols-5']));
        expect(riquadro(w, 'situazione').classes()).toContain('md:col-span-3');
        expect(riquadro(w, 'prossima-assemblea').classes()).toContain('md:col-span-2');
    });

    test('senza assemblea la situazione prende tutta la riga', () => {
        const w = monta(casaDelCaso('niente_da_fare'));

        expect(riquadro(w, 'prossima-assemblea').exists()).toBe(false);
        expect(riquadro(w, 'situazione').classes()).toContain('md:col-span-5');
    });

    test('il titolo, la riga che spiega con il nome del palazzo, e «Da pagare»: a Mario resta la rata del 31/12 (la bozza, scena 1)', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione');

        expect(r.text()).toContain('portale.casa.situazione.titolo');
        expect(r.text()).toContain('portale.casa.situazione.descrizione');
        expect(r.text()).toContain('"palazzo":"Condominio Via Roma 12"');
        // Giro di correzioni 1: il badge dice se resta qualcosa da pagare, non solo se c'è un ritardo.
        expect(conClassi(r.element, 'portale.stati.da_pagare', `rounded-md ${classiDelBadge('attenzione')}`)).toBe(true);
        expect(r.text()).not.toContain('portale.riepilogo.in_regola');
    });

    test('«Sei in regola», verde, solo quando non resta niente da pagare (la bozza, scena 4)', () => {
        const r = riquadro(monta(casaDelCaso('niente_da_fare')), 'situazione');

        expect(conClassi(r.element, 'portale.riepilogo.in_regola', `rounded-md ${classiDelBadge('positivo')}`)).toBe(true);
        expect(r.text()).not.toContain('portale.stati.da_pagare');
    });

    test('chi non è in regola ha il badge «Da pagare»', () => {
        const r = riquadro(monta(casaDelCaso('scaduto')), 'situazione');

        expect(conClassi(r.element, 'portale.stati.da_pagare', 'rounded-md')).toBe(true);
        expect(r.text()).not.toContain('portale.riepilogo.in_regola');
    });

    test('la cifra grande è quanto resta da pagare, del server, per l\'esercizio; a destra la prossima rata, l\'ultimo versamento e il credito', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione');
        const html = r.html();

        expect(piano(r.find('[data-campo="da-pagare"]').text())).toBe('€ 312,00');
        expect(r.text()).toContain('portale.casa.situazione.da_pagare {"anno":"2026"}');
        expect(r.find('[data-campo="prossima-rata"]').text()).toContain('portale.casa.situazione.prossima_rata');
        expect(r.find('[data-campo="prossima-rata"]').text()).toContain('31/12');
        expect(piano(r.find('[data-campo="prossima-rata"]').text())).toContain('€ 312,00');
        expect(r.text()).toContain('portale.casa.situazione.credito');
        expect(piano(r.text())).toContain('€ 0,00');
        expect(html.indexOf('portale.casa.situazione.prossima_rata')).toBeLessThan(html.indexOf('portale.casa.situazione.ultimo_versamento'));
        expect(html.indexOf('portale.casa.situazione.ultimo_versamento')).toBeLessThan(html.indexOf('portale.casa.situazione.credito'));
    });

    test('la riga «Ultimo versamento»: il giorno e la cifra del server; senza un versamento la riga non c\'è', () => {
        const riga = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione').find('[data-campo="ultimo-versamento"]');
        const senza = casaDelCaso('con_assemblea');
        senza.ultimo_versamento = null;

        expect(riga.text()).toContain('portale.casa.situazione.ultimo_versamento');
        expect(riga.text()).toContain('30/09');
        expect(piano(riga.text())).toContain('€ 312,00');
        expect(riquadro(monta(senza), 'situazione').find('[data-campo="ultimo-versamento"]').exists()).toBe(false);
        expect(piano(riquadro(monta(casaDelCaso('in_regola')), 'situazione').find('[data-campo="ultimo-versamento"]').text())).toContain('€ 245,00');
    });

    test('con niente da pagare, come nella bozza (scena 4): la cifra grigia, «Niente da pagare», il badge «Sei in regola»', () => {
        const r = riquadro(monta(casaDelCaso('niente_da_fare')), 'situazione');

        expect(piano(r.find('[data-campo="da-pagare"]').text())).toBe('€ 0,00');
        expect(r.find('[data-campo="da-pagare"]').html()).toMatch(/\btext-(muted-foreground|slate-400|slate-500)\b/);
        expect(r.text()).toContain('portale.casa.situazione.niente_da_pagare');
        expect(r.text()).not.toContain('portale.casa.situazione.da_pagare {');
        expect(conClassi(r.element, 'portale.riepilogo.in_regola', 'rounded-md')).toBe(true);
    });

    test('una prossima rata non ancora richiesta dice «non ancora richiesta», in grigio, senza giorno né cifra (scena 4)', () => {
        const prossima = riquadro(monta(casaDelCaso('niente_da_fare')), 'situazione').find('[data-campo="prossima-rata"]');
        const scritta = prossima.findAll('*').filter((e) => e.text() === 'portale.riepilogo.non_ancora_richiesta');

        expect(prossima.text()).toContain('portale.casa.situazione.prossima_rata');
        expect(scritta.length).toBeGreaterThan(0);
        expect(scritta.some((e) => e.classes().some((c) => /^text-(muted-foreground|slate-400|slate-500)$/.test(c)))).toBe(true);
        expect(prossima.text()).not.toContain('28/02');
        expect(prossima.text()).not.toContain('€');
    });

    test('in fondo la legenda della linea del tempo, e il collegamento a «La mia posizione»', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione');
        const html = r.html();

        expect(r.find('[data-legenda="rate"]').exists()).toBe(true);
        expect(html.indexOf('data-legenda="rate"')).toBeLessThan(html.indexOf('data-azione="apri-posizione"'));
    });

    test('un credito si vede con la sua cifra', () => {
        expect(piano(riquadro(monta(casaDelCaso('in_regola')), 'situazione').text())).toContain('€ 60,00');
    });

    test('uno zero è grigio', () => {
        const zero = riquadro(monta(casaDelCaso('niente_da_fare')), 'situazione').find('[data-campo="da-pagare"]');
        const non = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione').find('[data-campo="da-pagare"]');
        const grigio = /\btext-(muted-foreground|slate-400|slate-500)\b/;

        expect(piano(zero.text())).toBe('€ 0,00');
        expect(zero.html()).toMatch(grigio);
        expect(non.html()).not.toMatch(grigio);
    });

    test('la linea del tempo delle rate al posto del grafico, con la sua legenda (compito 9)', () => {
        const casa = casaDelCaso('con_assemblea');
        const r = riquadro(monta(casa), 'situazione');
        const linea = r.findComponent({ name: 'LineaDelleRate' });

        expect(linea.props('rate')).toEqual(casa.rate_grafico);
        expect(linea.props('oggi')).toBe('2026-11-22');
        expect(r.find('[data-grafico]').exists()).toBe(false);
        expect(r.find('[data-legenda="rate"]').exists()).toBe(true);
        expect(r.text()).toContain('portale.casa.situazione.legenda_pagata');
        expect(r.text()).not.toContain('portale.riepilogo.rate_pagate');
        expect(disegni.ultimi).toHaveLength(0);
    });

    test('i tre dati con l\'etichetta sopra e il valore sotto, nessuno spinto a destra (compito 9)', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione');
        const fatti = r.find('[data-fatti]');
        const voci = fatti.findAll(':scope > [data-campo]');

        // Sotto il computer vanno a capo quando non ci stanno, e il filetto del primo di ogni riga resta fuori dal bordo (Coda 1212).
        expect(fatti.classes()).toEqual(expect.arrayContaining(['flex', 'flex-wrap', '-ml-[17px]', 'lg:grid', 'lg:grid-cols-[auto_auto_auto]']));
        expect(fatti.element.parentElement!.classList.contains('overflow-hidden')).toBe(true);
        expect(voci.map((v) => v.attributes('data-campo'))).toEqual(['prossima-rata', 'ultimo-versamento', 'credito']);
        for (const voce of voci) {
            expect(voce.element.children, voce.attributes('data-campo')).toHaveLength(2);
        }
        expect(voci[0].element.firstElementChild!.textContent!.trim()).toBe('portale.casa.situazione.prossima_rata');
        expect(r.find('.text-right').exists()).toBe(false);
        expect(r.findAll('*').some((e) => e.classes().includes('justify-between') && e.text().includes('portale.casa.situazione.credito') && e.findAll('*').length < 6)).toBe(false);
    });

    test('porta a «La mia posizione»', () => {
        const apri = riquadro(monta(casaDelCaso('con_assemblea')), 'situazione').find('a[data-azione="apri-posizione"]');

        expect(apri.attributes('href')).toMatch(/^\/user\.posizione/);
        expect(apri.text()).toContain('portale.casa.situazione.apri');
        // Dentro la scheda: 28 px sul computer, come i pulsanti delle schede (decisione 1547 (5)); 32 al telefono.
        expect(apri.classes()).toEqual(expect.arrayContaining(['h-8', 'sm:h-7', 'border-neutral-300']));
        expect(apri.classes()).not.toContain('sm:h-[30px]');
    });

    test('un palazzo senza cifre dice perché, senza importi', () => {
        const r = riquadro(monta(casaDelCaso('spenta')), 'situazione');

        expect(r.text()).toContain('portale.non_disponibile.spenta');
        // Il vuoto delle altre schede, con il titolo e la frase (decisione 1673).
        expect(r.findComponent({ name: 'VuotoNellaScheda' }).props('titolo')).toBe('portale.non_disponibile.titoli.spenta');
        expect(r.html()).not.toContain('rounded-full border border-border bg-muted');
        expect(r.text()).not.toContain('€');
        expect(r.find('[data-campo="da-pagare"]').exists()).toBe(false);
    });
});

describe('Casa — la prossima assemblea', () => {
    test('il titolo, la convocazione e il badge «Convocata», nell\'azzurro di «Da leggere» (decisione 1515)', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'prossima-assemblea');

        expect(r.text()).toContain('portale.casa.assemblea.titolo');
        expect(r.text()).toContain('Convocazione per PEC del 20/11');
        expect(conClassi(r.element, 'portale.casa.assemblea.convocata', classiDelBadge('assemblea'))).toBe(true);
    });

    test('la convocazione sta su una riga con i pulsanti: il testo non va a capo dal tablet in su (decisione 1543)', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'prossima-assemblea');
        const riga = r.find('[data-riga="convocazione"]');

        expect(riga.classes()).toEqual(expect.arrayContaining(['sm:flex-row', 'sm:flex-wrap', 'sm:items-center']));
        expect(riga.find('[data-campo="convocazione"]').classes()).toContain('sm:whitespace-nowrap');
    });

    test('«+ altri N punti» è un pulsante che apre il cassetto con tutto l\'ordine del giorno (decisione 1543)', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const r = riquadro(w, 'prossima-assemblea');

        expect(r.findAll('[data-anteprima-odg] li')).toHaveLength(3);
        const altri = r.find('[data-azione="apri-ordine-del-giorno"]');
        expect(altri.element.tagName).toBe('BUTTON');
        expect(altri.text()).toContain('portale.casa.assemblea.altri_punti#2');
        const cassetto = w.findComponent({ name: 'CassettoDellOrdineDelGiorno' });
        expect(cassetto.props('open')).toBe(false);
        expect(cassetto.props('punti')).toHaveLength(5);
        expect(cassetto.props('quando')).toBe('martedì 15/12');
        expect(cassetto.props('href')).toBe('/user/assemblee/990801');

        await altri.trigger('click');
        expect(w.findComponent({ name: 'CassettoDellOrdineDelGiorno' }).props('open')).toBe(true);
    });

    test('la data come in un calendario, accanto il tipo e il dettaglio', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'prossima-assemblea');

        expect(r.find('[data-data]').text().replace(/\s+/g, '')).toBe('15dicmar');
        expect(r.text()).toContain('Assemblea ordinaria');
        expect(r.text()).toContain('Seconda convocazione alle 18:30');
        expect(r.text()).toContain('Sala condominiale, Via Roma 12');
    });

    test('l\'ordine del giorno e la delega, poi «Dai la delega» e «Apri», nero', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'prossima-assemblea');
        const apri = r.find('a[href="/user/assemblee/990801"]');

        expect(r.text()).toContain('portale.casa.assemblea.punti');
        expect(r.text()).toContain('8 punti, 3 con documenti');
        expect(r.text()).toContain('portale.casa.assemblea.la_tua_delega');
        expect(r.text()).toContain('portale.casa.assemblea.delega_non_data');
        expect(r.find('a[href="/user/assemblee/990801?delega=1"]').text()).toContain('portale.casa.assemblea.dai_la_delega');
        expect(apri.text()).toContain('portale.casa.assemblea.apri');
        expect(apri.html()).toMatch(/\bbg-(primary|slate-900|black|foreground)\b/);
    });

    test('l\'ordine del giorno e la delega con l\'etichetta sopra e il valore sotto, nessuno spinto a destra (compito 9)', () => {
        const r = riquadro(monta(casaDelCaso('con_assemblea')), 'prossima-assemblea');
        const fatti = r.find('[data-fatti]');
        const voci = fatti.findAll('[data-fatto]');

        expect(fatti.classes()).toEqual(expect.arrayContaining(['grid', 'grid-cols-2']));
        expect(voci.map((v) => v.attributes('data-fatto'))).toEqual(['punti', 'delega']);
        expect(voci.map((v) => v.element.children.length)).toEqual([2, 2]);
        expect(voci[0].element.firstElementChild!.textContent!.trim()).toBe('portale.casa.assemblea.punti');
        expect(voci[0].element.lastElementChild!.textContent!.trim()).toBe('8 punti, 3 con documenti');
        expect(voci[1].classes()).toContain('sm:border-l');
        expect(r.find('.text-right').exists()).toBe(false);
        expect(riquadro(monta(casaDelCaso('senza_conto')), 'prossima-assemblea').findAll('[data-fatto]').map((v) => v.attributes('data-fatto'))).toEqual(['punti']);
    });

    test('una delega non accettata lo dice', () => {
        expect(riquadro(monta(casaDelCaso('scaduto')), 'prossima-assemblea').text()).toContain('portale.casa.assemblea.delega_non_accettata');
    });

    test('senza delega e senza la pagina dell\'assemblea: né la riga della delega né i pulsanti', () => {
        const r = riquadro(monta(casaDelCaso('senza_conto')), 'prossima-assemblea');

        expect(r.exists()).toBe(true);
        expect(r.text()).not.toContain('portale.casa.assemblea.la_tua_delega');
        expect(r.text()).not.toContain('portale.casa.assemblea.dai_la_delega');
        expect(r.text()).not.toContain('portale.casa.assemblea.apri');
    });
});

describe('Casa — la scheda con le quattro linguette (tappa 14, Casa G)', () => {
    test('al posto delle card del palazzo, dell\'agenda e dei documenti c\'è una card sola, sotto «La tua situazione»', () => {
        const w = monta(casaDelCaso('con_assemblea'));

        expect(riga(w, 'linguette').find('[data-linguette]').exists()).toBe(true);
        expect(precede(riga(w, 'situazione').element, riga(w, 'linguette').element)).toBe(true);
        for (const vecchia of ['palazzo', 'agenda', 'documenti', 'vuoti']) {
            expect(riga(w, vecchia).exists(), vecchia).toBe(false);
        }
        expect(w.find('[data-riquadro="segnalazioni"]').exists()).toBe(false);
        expect(w.find('.bg-slate-900').exists()).toBe(false);
    });

    test('quattro linguette in quest\'ordine, ognuna con l\'icona, il nome e il numero che manda il server', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const voci = linguette(w);

        expect(voci.map((v) => v.attributes('data-linguetta'))).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
        expect(voci.map((v) => v.attributes('role'))).toEqual(['tab', 'tab', 'tab', 'tab']);
        expect(voci.map((v) => v.find('[data-numero]').text())).toEqual(['3', '3', '6', '4']);
        expect(voci[0].text()).toContain('portale.casa.linguette.bacheca');
        expect(voci[3].text()).toContain('portale.casa.linguette.documenti');
        for (const voce of voci) {
            expect(voce.find('svg').classes()).toContain('size-4');
        }
        // L'agenda ne mostra quattro, il numero dice sei (scelta D5): viene dal server, non dalle righe.
        expect(w.find('[role="tablist"]').exists()).toBe(true);
    });

    test('si apre la prima linguetta con un numero; con tutte a zero «Bacheca» (i cinque stati delle bozze e la scelta D2)', () => {
        const stati: Array<[PaginaCasa['linguette'], string]> = [
            [{ bacheca: 4, segnalazioni: 2, agenda: 3, documenti: 1 }, 'bacheca'],
            [{ bacheca: 4, segnalazioni: 0, agenda: 3, documenti: 1 }, 'bacheca'],
            [{ bacheca: 0, segnalazioni: 2, agenda: 3, documenti: 1 }, 'segnalazioni'],
            [{ bacheca: 3, segnalazioni: 2, agenda: 3, documenti: 1 }, 'bacheca'],
            [{ bacheca: 0, segnalazioni: 0, agenda: 3, documenti: 0 }, 'agenda'],
            [{ bacheca: 0, segnalazioni: 0, agenda: 0, documenti: 0 }, 'bacheca'],
        ];

        for (const [numeri, attesa] of stati) {
            const w = monta({ ...casaDelCaso('con_assemblea'), linguette: numeri });

            expect(aperta(w), JSON.stringify(numeri)).toBe(attesa);
            expect(pannelliVisibili(w).map((p) => p.attributes('data-pannello'))).toEqual([attesa]);
        }
        expect(aperta(monta(casaDelCaso('niente_da_fare')))).toBe('agenda');
        expect(aperta(monta(casaDelCaso('in_regola')))).toBe('bacheca');
    });

    test('ogni numero è nel badge nero del menu, lo zero in grigio chiaro (decisione 1543)', () => {
        const voci = linguette(monta({ ...casaDelCaso('con_assemblea'), linguette: { bacheca: 2, segnalazioni: 3, agenda: 0, documenti: 1 } }));
        const numero = (i: number) => voci[i].find('[data-numero]');

        for (const i of [0, 1, 3]) {
            expect(numero(i).classes()).toEqual(expect.arrayContaining(['rounded-md', ...classiDelNumero(1).split(' ')]));
        }
        expect(numero(2).classes()).toEqual(expect.arrayContaining(['rounded-md', ...classiDelNumero(0).split(' ')]));
        expect(voci.some((v) => v.find('[data-numero]').classes().some((c) => c.includes('sky-')))).toBe(false);
    });

    test('una linguetta senza il permesso non c\'è (decisione 1493); senza nessuna, la card non c\'è', () => {
        expect(linguette(monta(casaDelCaso('spenta'))).map((v) => v.attributes('data-linguetta'))).toEqual(['bacheca', 'documenti']);
        const senzaPiano = monta(casaDelCaso('senza_piano'));
        expect(linguette(senzaPiano).map((v) => v.attributes('data-linguetta'))).toEqual(['segnalazioni', 'agenda']);
        expect(aperta(senzaPiano)).toBe('agenda');

        const nessuna = monta({
            ...casaDelCaso('con_assemblea'),
            bacheca: null,
            segnalazioni: null,
            agenda: null,
            documenti: null,
            linguette: { bacheca: null, segnalazioni: null, agenda: null, documenti: null },
        });
        expect(riga(nessuna, 'linguette').exists()).toBe(false);
    });

    test('un tocco su una linguetta mostra il suo pannello, senza ricaricare la pagina', async () => {
        const w = monta(casaDelCaso('con_assemblea'));

        await w.find('[data-linguetta="segnalazioni"]').trigger('click');

        expect(aperta(w)).toBe('segnalazioni');
        expect(pannelliVisibili(w).map((p) => p.attributes('data-pannello'))).toEqual(['segnalazioni']);
        expect(pannello(w, 'bacheca').attributes('inert')).toBeDefined();
        expect(pannello(w, 'bacheca').attributes('aria-hidden')).toBe('true');
        expect(router.get).not.toHaveBeenCalled();
    });

    test('la scheda non cambia altezza: i quattro pannelli nella stessa cella della griglia, i chiusi invisibili (decisione 1531)', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const pannelli = w.findAll('[role="tabpanel"]');

        expect(pannelli.map((p) => p.attributes('data-pannello'))).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
        expect([...pannelli[0].element.parentElement!.classList]).toEqual(['grid']);
        for (const p of pannelli) {
            expect(p.classes()).toContain('[grid-area:1/1]');
        }
        expect(pannelli.filter((p) => p.classes().includes('invisible'))).toHaveLength(3);
    });

    test('tornando indietro si ritrova la linguetta di prima (`useRemember`); con un altro palazzo si riparte dalla prima', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        await w.find('[data-linguetta="documenti"]').trigger('click');
        w.unmount();

        expect(aperta(tornaIndietro(casaDelCaso('con_assemblea')))).toBe('documenti');
        expect(aperta(tornaIndietro({ ...casaDelCaso('con_assemblea'), scelto: 999 } as PaginaCasa))).toBe('bacheca');
    });

    test('un altro condominio è un\'altra Casa: la scheda riparte dalla prima linguetta con un numero', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        await w.find('[data-linguetta="documenti"]').trigger('click');
        expect(aperta(w)).toBe('documenti');

        await w.setProps({ scelto: 7, linguette: casaDelCaso('niente_da_fare').linguette } as never);

        expect(aperta(w)).toBe('agenda');
    });

    test('nessun viola, indaco, porpora o fucsia nella pagina, in nessun caso (decisione 1515)', () => {
        for (const caso of ['con_assemblea', 'scaduto', 'in_regola', 'spenta', 'senza_piano', 'senza_conto', 'niente_da_fare']) {
            expect(monta(casaDelCaso(caso)).html(), caso).not.toMatch(/\b(?:violet|indigo|purple|fuchsia)-/);
        }
    });
});

describe('Casa — i pannelli delle linguette', () => {
    // Le righe sono `RigaDellaScheda`, come le «Attività recenti» dello studio (decisione 1528): l'icona nel quadrato grigio, il titolo
    // `[data-campo="titolo"]` col badge `[data-campo="badge"]` accanto, sotto `[data-campo="dettagli"]` divisi dal punto, la freccia.
    const riga = (w: ReturnType<typeof monta>, selettore: string) => w.find(selettore);
    const campo = (r: { find: (s: string) => any }, nome: string) => r.find(`[data-campo="${nome}"]`);

    test('la bacheca: una riga per comunicazione come nello studio, che porta alla comunicazione; in alto a destra «Vedi tutte le comunicazioni»', () => {
        const w = monta(casaDelCaso('con_assemblea'));
        const p = pannello(w, 'bacheca');
        const righe = p.findAll('[data-comunicazione]');

        expect(righe.map((x) => Number(x.attributes('data-comunicazione')))).toEqual([991001, 991002, 991003]);
        expect(hrefDi(righe[0])).toBe('/user/comunicazioni/991001');
        expect(campo(righe[0], 'titolo').text()).toBe('Lavori al tetto: il ponteggio dal 1° dicembre');
        expect(campo(righe[0], 'dettagli').text()).toBe('portale.casa.bacheca.dallo_studio · portale.bacheca.allegati#2');
        expect(campo(righe[1], 'dettagli').text()).toBe('portale.casa.bacheca.dallo_studio');
        expect(righe[0].find('svg').exists()).toBe(true);
        expect(azioni(w).find('a[href="/user.comunicazioni.index"]').text()).toBe('portale.casa.linguette.tutte_le_comunicazioni');
        expect(azioni(w).find('a[href="/user.comunicazioni.index"] svg').exists()).toBe(true);
        expect(azioni(w).element.closest('[data-testa-linguette]')).not.toBeNull();
        expect(w.find('[data-piede]').exists()).toBe(false);
        expect(riga(w, '[data-comunicazione="991001"]').findComponent({ name: 'Link' }).exists() || riga(w, '[data-comunicazione="991001"]').element.tagName === 'A').toBe(true);
    });

    test('ciò che hai mandato e aspetta lo studio dice «Da approvare», mai «Letta»; approvato torna il suo stato', () => {
        const casa = casaDelCaso('con_assemblea');
        casa.bacheca = [{ ...casa.bacheca![0], stato: 'letta', non_uscita: 'da_approvare' }, { ...casa.bacheca![1], stato: 'letta', non_uscita: null }];
        const righe = pannello(monta(casa), 'bacheca').findAll('[data-comunicazione]');
        expect(righe[0].text()).toContain('portale.elenco.da_approvare');
        expect(righe[0].text()).not.toContain('portale.casa.bacheca.letta');
        expect(righe[1].text()).toContain('portale.casa.bacheca.letta');
    });

    test('la bacheca: gli allegati vengono dal campo numerico (presenti sì, zero o assente no anche con il testo nel dettaglio)', () => {
        const casa = casaDelCaso('con_assemblea');
        const senzaCampo = { ...casa.bacheca![0], dettaglio: '20/11 · 2 allegati' };
        delete senzaCampo.allegati;
        casa.bacheca = [
            { ...casa.bacheca![0], allegati: 0 },
            { ...casa.bacheca![1], allegati: 1 },
            senzaCampo,
        ];
        const righe = pannello(monta(casa), 'bacheca').findAll('[data-comunicazione]');

        expect(campo(righe[0], 'dettagli').text()).toBe('portale.casa.bacheca.dallo_studio');
        expect(campo(righe[1], 'dettagli').text()).toBe('portale.casa.bacheca.dallo_studio · portale.bacheca.allegati#1');
        expect(campo(righe[2], 'dettagli').text()).toBe('portale.casa.bacheca.dallo_studio');
    });

    test('la riga come nello studio: px-5 py-3, il quadrato dell\'icona, il titolo a 13 pixel come nello studio, il badge col colore del suo stato; al massimo cinque righe', () => {
        const r = pannello(monta(casaDelCaso('con_assemblea')), 'bacheca').find('[data-comunicazione="991001"]');
        const badge = campo(r, 'badge');

        expect(r.classes()).toEqual(expect.arrayContaining(['flex', 'items-start', 'px-5', 'py-3', 'hover:bg-muted/40']));
        expect(r.find('.size-8.rounded-lg.bg-muted\\/50').exists()).toBe(true);
        expect(campo(r, 'titolo').classes()).toEqual(expect.arrayContaining(['text-[13px]', 'font-semibold', 'truncate']));
        expect(badge.text()).toBe('portale.casa.bacheca.da_confermare');
        expect(badge.classes()).toEqual(expect.arrayContaining(['rounded-md', 'text-xs', ...classiDelBadge(tonoDellaComunicazione('da_confermare')).split(' ')]));
        expect(campo(r, 'dettagli').classes()).toEqual(expect.arrayContaining(['text-xs', 'text-muted-foreground', 'truncate']));
        expect(r.element.parentElement!.classList.contains('divide-y')).toBe(true);
        const righe = pannello(monta(casaDelCaso('scaduto')), 'bacheca').findAll('[data-comunicazione]');
        expect(righe.map((x) => Number(x.attributes('data-comunicazione')))).toEqual([991012, 991013, 991014, 991015, 991016]);
    });

    test('le segnalazioni: le tue aperte o in lavorazione, con «presa in carico dallo studio» nei dettagli (D3, D4), «Vedi tutte» e «Nuova segnalazione»', async () => {
        const w = await conLinguetta(casaDelCaso('con_assemblea'), 'segnalazioni');
        const p = pannello(w, 'segnalazioni');
        const righe = p.findAll('[data-segnalazione]');
        const nuova = azioni(w).find('a[href="/user.segnalazioni.create"]');

        expect(righe.map((x) => Number(x.attributes('data-segnalazione')))).toEqual([990937, 990935, 990933]);
        expect(hrefDi(righe[0])).toBe('/user/segnalazioni/990937');
        expect(campo(righe[1], 'dettagli').text()).toContain('Dal 18/11 · presa in carico dallo studio');
        expect(campo(righe[0], 'badge').text()).toBe('portale.casa.segnalazioni.aperta');
        expect(campo(righe[1], 'badge').text()).toBe('portale.casa.segnalazioni.in_lavorazione');
        expect(campo(righe[1], 'badge').classes()).toEqual(expect.arrayContaining(classiDelBadge(tonoDellaSegnalazione('in_lavorazione')).split(' ')));
        expect(p.text()).not.toContain('portale.casa.segnalazioni.chiusa');
        expect(azioni(w).find('a[href="/user.segnalazioni.index"]').text()).toBe('portale.casa.linguette.vedi_tutte');
        expect(nuova.text()).toBe('portale.casa.segnalazioni.nuova_segnalazione');
        expect(nuova.find('svg').exists()).toBe(true);
        // I pulsanti della testa della scheda sono alti 28 px, come dentro le schede degli elenchi (decisione 1547 (5)); quello chiaro ha il bordo dello studio.
        expect(nuova.classes()).toEqual(expect.arrayContaining(['h-7', 'rounded-md', 'bg-neutral-950', 'text-white']));
        expect(azioni(w).find('a[href="/user.segnalazioni.index"]').classes()).toEqual(expect.arrayContaining(['h-7', 'border-neutral-300', 'dark:bg-neutral-800']));
        expect(nuova.classes()).not.toContain('h-[30px]');
    });

    test('l\'agenda: quattro date, una per riga come nello studio, con la data intera nel badge grigio e l\'orario sotto; in alto «Apri l\'agenda»', async () => {
        const w = await conLinguetta(casaDelCaso('con_assemblea'), 'agenda');
        const p = pannello(w, 'agenda');
        const date = p.findAll('[data-data-agenda]');

        expect(date.map((d) => d.attributes('data-data-agenda'))).toEqual(['ev-990961', 'ev-990962', 'ev-990963', 'ev-990964']);
        expect(campo(date[0], 'badge').text()).toBe('04/12/2026');
        expect(campo(date[0], 'badge').classes()).toEqual(expect.arrayContaining(['border-border', 'bg-muted/60']));
        expect(campo(date[0], 'dettagli').text()).toBe('dalle 9 alle 13');
        expect(campo(date[2], 'titolo').text()).toContain('Rata di dicembre');
        expect(campo(date[2], 'dettagli').text()).toBe('€ 312,00 · da pagare');
        // Il server oggi manda `href` nullo (`AgendaDelPortale::perLaCasa`): la riga è ferma, senza freccia né colore al passaggio del mouse.
        const casa = casaDelCaso('con_assemblea');
        casa.agenda = casa.agenda!.map((voce) => ({ ...voce, href: null }));
        const ferma = pannello(await conLinguetta(casa, 'agenda'), 'agenda').find('[data-data-agenda="ev-990961"]');
        expect(ferma.element.tagName).toBe('DIV');
        expect(ferma.classes()).not.toContain('hover:bg-muted/40');
        expect(ferma.findAll('svg')).toHaveLength(1);
        expect(azioni(w).find('a[href="/user.eventi.index"]').text()).toBe('portale.casa.vuoti.apri_agenda');
        expect(pannello(await conLinguetta(casaDelCaso('scaduto'), 'agenda'), 'agenda').findAll('[data-data-agenda]')).toHaveLength(4);
    });

    test('i documenti nuovi: quattro, uno per riga come nello studio, con «PDF · 240 KB» nel badge e la cartella col giorno sotto; la riga scarica', async () => {
        const w = await conLinguetta(casaDelCaso('con_assemblea'), 'documenti');
        const p = pannello(w, 'documenti');
        const documenti = p.findAll('[data-documento]');

        expect(documenti.map((d) => Number(d.attributes('data-documento')))).toEqual([990957, 990958, 990959, 990960]);
        expect(campo(documenti[0], 'titolo').text()).toBe('Regolamento di condominio');
        expect(campo(documenti[0], 'badge').text()).toBe('portale.documenti.tipi.pdf · 240 KB');
        expect(campo(documenti[0], 'dettagli').text()).toBe('Regolamenti · 20/11/2026');
        expect(documenti[0].element.tagName).toBe('A');
        expect(hrefDi(documenti[0])).toBe('/user/documenti/990957/download');
        expect(azioni(w).find('a[href="/user.categorie-documenti.index"]').text()).toBe('portale.casa.documenti.tutti');
        expect(pannello(await conLinguetta(casaDelCaso('scaduto'), 'documenti'), 'documenti').findAll('[data-documento]')).toHaveLength(4);
    });

    test('un tuo documento che aspetta lo studio dice «Da approvare» nel badge, uno approvato e non pubblicato «Bozza»; la riga scarica lo stesso (19/12/2026)', async () => {
        const casa = casaDelCaso('con_assemblea');
        const [primo, secondo, ...resto] = casa.documenti ?? [];
        casa.documenti = [{ ...primo, stato: 'da_approvare' }, { ...secondo, stato: 'bozza' }, ...resto];
        const documenti = pannello(await conLinguetta(casa, 'documenti'), 'documenti').findAll('[data-documento]');

        expect(campo(documenti[0], 'badge').text()).toBe('portale.documenti.in_attesa');
        expect(campo(documenti[1], 'badge').text()).toBe('portale.documenti.in_attesa');
        expect(campo(documenti[2], 'badge').text()).not.toContain('portale.documenti.in_attesa');
        expect(hrefDi(documenti[0])).toBe('/user/documenti/990957/download');
    });

    test('un documento senza tipo e cartella (un server di prima) mostra il dettaglio di sempre, senza badge', async () => {
        const casa = casaDelCaso('con_assemblea');
        casa.documenti = [{ id: 1, nome: 'Verbale', dettaglio: 'Assemblee · 15/11', href: '/scarica/1' }];
        const r = pannello(await conLinguetta(casa, 'documenti'), 'documenti').find('[data-documento="1"]');

        expect(campo(r, 'badge').exists()).toBe(false);
        expect(campo(r, 'dettagli').text()).toBe('Assemblee · 15/11');
    });

    test('un pannello vuoto è come i vuoti delle schede dello studio: icona, titolo e frase; i pulsanti restano in alto (decisione 1531)', async () => {
        const attesi = [
            ['bacheca', ['/user.comunicazioni.index']],
            ['segnalazioni', ['/user.segnalazioni.index', '/user.segnalazioni.create']],
            ['agenda', ['/user.eventi.index']],
            ['documenti', ['/user.categorie-documenti.index']],
        ] as const;

        for (const [chiave, indirizzi] of attesi) {
            const w = await conLinguetta(casaDelCaso('in_regola'), chiave);
            const p = pannello(w, chiave);
            const vuoto = p.find(`[data-vuoto="${chiave}"]`);

            expect(vuoto.exists(), chiave).toBe(true);
            expect(p.findComponent({ name: 'VuotoNellaScheda' }).exists(), chiave).toBe(true);
            expect(vuoto.find('.border-dashed').exists(), chiave).toBe(true);
            expect(vuoto.find('svg').exists(), chiave).toBe(true);
            expect(vuoto.find('[data-campo="titolo"]').text(), chiave).toBe(`portale.casa.linguette.vuoti.${chiave}.titolo`);
            expect(vuoto.find('[data-campo="testo"]').text(), chiave).toBe(`portale.casa.linguette.vuoti.${chiave}.testo`);
            expect(vuoto.find('a').exists(), chiave).toBe(false);
            expect(azioni(w).findAll('a').map((a) => a.attributes('href')), chiave).toEqual([...indirizzi]);
            expect(w.find('[data-piede]').exists(), chiave).toBe(false);
        }
        // «Nuova segnalazione» resta il pulsante nero.
        const w = await conLinguetta(casaDelCaso('senza_conto'), 'segnalazioni');
        expect(azioni(w).find('a[href="/user.segnalazioni.create"]').classes()).toContain('bg-neutral-950');
    });
});

describe('Casa — «Ho fatto il bonifico» apre la finestra della rata di oggi', () => {
    const pulsante = (w: ReturnType<typeof monta>, id: string) => w.find(`[data-da-fare="${id}"] button[data-azione-da-fare]`);

    test('finché non si preme nessuna finestra è aperta', () => {
        expect(aperte(monta(casaDelCaso('con_assemblea')))).toHaveLength(0);
    });

    test('si apre la finestra di oggi con il promemoria della rata, così com\'è', async () => {
        const w = monta(casaDelCaso('con_assemblea'));

        expect(pulsante(w, 'rata-990604').text()).toContain('portale.rate.segnala');
        expect(pulsante(w, 'rata-990604').attributes('type')).toBe('button');
        await pulsante(w, 'rata-990604').trigger('click');

        expect(aperte(w)).toHaveLength(1);
        expect(aperte(w)[0].props('evento')).toEqual(promemoriaDiProva(6, 'o4-61'));
    });

    test('la finestra è una sola: un\'altra rata cambia il promemoria', async () => {
        const w = monta(casaDelCaso('scaduto'));

        await pulsante(w, 'rata-990200').trigger('click');
        await pulsante(w, 'rata-990204').trigger('click');

        expect(aperte(w)).toHaveLength(1);
        expect(aperte(w)[0].props('evento').id).toBe(990204);
    });

    test('quando la finestra chiede di chiudersi, si chiude; la stessa rata si riapre', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        await pulsante(w, 'rata-990604').trigger('click');

        aperte(w)[0].vm.$emit('close');
        await w.vm.$nextTick();
        expect(aperte(w)).toHaveLength(0);

        await pulsante(w, 'rata-990604').trigger('click');
        expect(aperte(w)[0].props('evento').id).toBe(990604);
    });

    test('quando la pagina si ricarica, la finestra aperta mostra il promemoria di adesso', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        await pulsante(w, 'rata-990604').trigger('click');

        const dopo = casaDelCaso('con_assemblea');
        dopo.da_fare[0].azioni.find((a) => a.promemoria !== null)!.promemoria!.meta.status = 'reported';
        await w.setProps({ da_fare: dopo.da_fare } as never);

        expect(aperte(w)).toHaveLength(1);
        expect(aperte(w)[0].props('evento').meta.status).toBe('reported');
    });

    test('se al ricarico la rata non è più da fare, nessuna finestra resta aperta e la pagina non si rompe', async () => {
        const w = monta(casaDelCaso('con_assemblea'));
        await pulsante(w, 'rata-990604').trigger('click');

        await w.setProps({ da_fare: casaDelCaso('con_assemblea').da_fare.slice(1) } as never);

        expect(aperte(w)).toHaveLength(0);
        expect(w.findAll('[data-da-fare]')).toHaveLength(2);
    });

    test('la pagina non manda niente al server: la segnalazione la manda la finestra', async () => {
        const w = monta(casaDelCaso('con_assemblea'));

        await pulsante(w, 'rata-990604').trigger('click');
        aperte(w)[0].vm.$emit('close');
        await w.vm.$nextTick();

        expect(router.post).not.toHaveBeenCalled();
        expect(router.get).not.toHaveBeenCalled();
    });
});

describe('Casa — giro di correzioni 1', () => {
    test('i documenti si scaricano con un collegamento normale: un Link di Inertia aspetterebbe una pagina e il file non partirebbe', async () => {
        const w = await conLinguetta(casaDelCaso('con_assemblea'), 'documenti');
        const documenti = w.findAll('[data-documento]');
        const indirizziDeiLink = w.findAllComponents({ name: 'Link' }).map((l) => l.props('href'));

        expect(documenti.length).toBeGreaterThan(0);
        for (const documento of documenti) {
            expect(documento.element.tagName).toBe('A');
            expect(documento.attributes('href')).toBeTruthy();
            expect(indirizziDeiLink).not.toContain(documento.attributes('href'));
        }
    });

    test('con più palazzi «Vai alla mia posizione» porta alla posizione del palazzo scelto, non alla visione d\'insieme', () => {
        const pagina = casaDelCaso('due_palazzi');
        const apri = riquadro(monta(pagina), 'situazione').find('a[data-azione="apri-posizione"]');

        expect(pagina.scelto).not.toBeNull();
        expect(apri.attributes('href')).toBe(`/user.posizione?condominio=${pagina.scelto}`);
    });

    test('senza cifre il piede di «La tua situazione» non c\'è: niente «Per pagare…» e niente collegamento a una pagina vuota', () => {
        for (const caso of ['spenta', 'senza_piano']) {
            const r = riquadro(monta(casaDelCaso(caso)), 'situazione');

            expect(r.text(), caso).not.toContain('portale.casa.situazione.come_pagare_nota');
            expect(r.find('a[data-azione="apri-posizione"]').exists(), caso).toBe(false);
        }
    });

    test('in «Da fare per te» il pulsante principale è l\'ultimo (a destra al computer) e, al telefono, nelle righe sta in cima: qualunque sia l\'ordine dei dati', () => {
        const pagina = casaDelCaso('due_palazzi');
        const w = monta(pagina);
        let conDue = 0;
        for (const cosa of w.findAll('[data-da-fare]')) {
            const id = cosa.attributes('data-da-fare');
            const azioni = cosa.findAll('[data-azione-da-fare]');
            if (azioni.length < 2) {
                continue;
            }
            conDue++;
            const principale = pagina.da_fare.find((c) => c.id === id)!.azioni.find((a) => a.principale)!;

            expect(azioni.at(-1)!.text(), id).toBe(principale.etichetta);
            if (cosa.attributes('data-parte') === 'bonifico') {
                expect(azioni.map((a) => a.classes().includes('bg-white')), id).toEqual([false, true]);
            } else {
                expect(azioni[0].element.parentElement!.className, id).toContain('flex-col-reverse gap-2 sm:flex-row');
            }
        }
        // Nei dati la terza ha il pulsante principale per primo: è la prova che conta.
        expect(conDue).toBeGreaterThanOrEqual(3);
    });
});

describe('Casa — l\'interruttore spento e la prossima rata scaduta (D3, D4)', () => {
    test('D4: con l\'interruttore spento e niente da fare la Casa non parla delle rate', () => {
        const props = casaDelCaso('spenta');
        props.da_fare = [];
        const niente = monta(props).find('[data-riga="da-fare"] [data-campo="niente-da-fare"]');

        expect(niente.text()).toContain('portale.casa.da_fare.niente_testo_spenta');
        expect(niente.text()).not.toContain('portale.casa.da_fare.niente_testo_spenta_assemblea');
    });

    test('D4: spento, con un\'assemblea in arrivo, la frase senza le assemblee e senza le rate', () => {
        const props = casaDelCaso('spenta');
        props.da_fare = [];
        props.prossima_assemblea = casaDelCaso('con_assemblea').prossima_assemblea;
        const niente = monta(props).find('[data-riga="da-fare"] [data-campo="niente-da-fare"]');

        expect(props.prossima_assemblea).not.toBeNull();
        expect(niente.text()).toContain('portale.casa.da_fare.niente_testo_spenta_assemblea');
    });

    test('D4: acceso, la frase di sempre', () => {
        const niente = monta(casaDelCaso('niente_da_fare')).find('[data-riga="da-fare"] [data-campo="niente-da-fare"]');

        expect(niente.text()).toContain('portale.casa.da_fare.niente_testo');
        expect(niente.text()).not.toContain('niente_testo_spenta');
    });

    test('D3: la prossima rata già scaduta dice «Scaduta dal», non il giorno da solo', () => {
        const props = casaDelCaso('con_assemblea');
        props.situazione!.riepilogo!.prossima_rata = { ...props.situazione!.riepilogo!.prossima_rata!, scaduta: true };
        const cella = riquadro(monta(props), 'situazione').find('[data-campo="prossima-rata"]');

        expect(cella.text()).toContain('portale.riepilogo.scaduta_dal {"giorno":"31/12"}');
        expect(piano(cella.text())).toContain('€ 312,00');
    });
});
