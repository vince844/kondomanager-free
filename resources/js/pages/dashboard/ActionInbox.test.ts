// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'Action inbox, montata con Chart.js finto e le richieste dei sei mesi finte.
 *
 * Nella grafica nuova (la 976 del registro delle decisioni):
 * - La prima riga: le linguette «Tutti / Scaduti / In arrivo» con il numero e «Le mie»; «‹ Dashboard» a sinistra, «Statistiche» e «Guida» (ultima), alte uguali; il titolo
 *   solo per il lettore dello schermo. «Statistiche» apre il suo cassetto e chiede al server solo i suoi numeri (`only`), senza cambiare l'indirizzo.
 * - Le quattro card filtro: un clic filtra l'elenco (i parametri nell'indirizzo), un altro clic toglie il filtro; accanto a «Segnalazioni» quante sono urgenti.
 *   Gli scaduti sono nella linguetta, i sei mesi nel loro riquadro.
 * - La ricerca, il condominio con la ricerca, l'ordine (un `vSelect`), il numero dei compiti; sotto, i filtri accesi.
 * - L'elenco a due terzi: con «Tutti» ogni gruppo nella sua card, gli scaduti senza il titolo a video, e «E altri N», che apre la scheda; nelle schede «Mostra
 *   altri 15» e «Mostrati N di M». Le righe con la prossima azione del tipo; «Segna come fatto» apre la risposta «Fatto» del menu «⋯», che resta.
 * - La colonna di destra: «Sei mesi per agire» per primo, senza icone né richiamo alla legge (ogni riga è un collegamento intero; il cassetto è chiuso di
 *   serie e si apre con «Apri l'elenco»), i due grafici (caricati a parte, con la descrizione; un clic su una barra filtra), «Dove si accumulano» (un clic
 *   sceglie il condominio). Quando il primo gruppo ha il titolo, la colonna scende della sua altezza.
 * - La casella si legge con «Visualizza scadenze in agenda»; le risposte chiedono «Modifica scadenza in agenda»: senza, né il menu né «Segna come fatto».
 * - Con Inertia: una risposta toglie subito il compito (e il server lo rimette se rifiuta); passando su una linguetta, una card o «E altri N» la scheda si
 *   precarica; i tre riquadri arrivano con la pagina (un segnaposto se mancassero); le card, le linguette e «Le mie» si rileggono da sole ogni minuto, e un
 *   filtro annulla la lettura del minuto ancora in viaggio; il cassetto annulla la lettura del periodo di prima; una risposta rifiutata rilegge l'elenco.
 * - Le email ferme (dalla 1.12.0): il gruppo «Da decidere» per primo; «Scegli quali mandare» e il titolo aprono la finestra con l'elenco, invece di un
 *   indirizzo, e la apre anche l'indirizzo con `email_ferme`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, nextTick } from 'vue';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));
const inertia = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), patch: vi.fn(), altri: vi.fn(), visit: vi.fn(), prefetch: vi.fn(), poll: vi.fn(), reload: vi.fn() }));
const disegni = vi.hoisted(() => ({ ultimi: [] as Array<{ data: any; options: any }> }));
const seiMesi = vi.hoisted(() => ({ risposte: {} as Record<number, unknown>, chieste: [] as number[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    InfiniteScroll: { template: '<div><slot /><slot name="next" :fetch="fetch" :has-more="true" :loading="false" /></div>', setup: () => ({ fetch: inertia.altri }) },
    usePoll: inertia.poll,
    // I sei mesi passano da `useHttp` di Inertia: qui vanno al finto axios della prova; fermare la fila ferma la richiesta.
    useHttp: () => ({
        get: async (url: string, o?: { onCancelToken?: (g: { cancel: () => void }) => void }) => {
            const ferma = new AbortController();
            o?.onCancelToken?.({ cancel: () => ferma.abort() });

            return (await (await import('axios')).default.get(url, { signal: ferma.signal })).data;
        },
    }),
    router: { patch: inertia.patch, get: inertia.get, post: inertia.post, visit: inertia.visit, prefetch: inertia.prefetch, reload: inertia.reload, on: () => () => undefined },
    usePage: () => ({
        url: '/admin/inbox',
        props: { flash: {}, auth: { user: { roles: [], get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('axios', () => ({
    default: {
        get: vi.fn(async (url: string) => {
            const id = Number(new URL(url, 'http://x').searchParams.get('condominio'));
            seiMesi.chieste.push(id);

            return { data: seiMesi.risposte[id] };
        }),
    },
}));
vi.mock('vue-chartjs', () => ({
    Bar: defineComponent({
        name: 'BarFinto',
        props: ['data', 'options'],
        setup(props) {
            disegni.ultimi.push({ data: props.data, options: props.options });

            return () => h('canvas', { 'data-testid': 'canvas' });
        },
    }),
    Line: defineComponent({ name: 'LineFinta', setup: () => () => h('canvas') }),
}));
vi.mock('chart.js', () => ({ Chart: { register: vi.fn() }, BarController: {}, BarElement: {}, CategoryScale: {}, LinearScale: {}, Tooltip: {}, LineController: {},
    LineElement: {}, PointElement: {}, Filler: {} }));
// La finestra delle email ferme ha le sue prove (`components/coda/EmailFermeDialog.test.ts`): qui conta chi la apre e con quale elenco.
vi.mock('@/components/coda/EmailFermeDialog.vue', () => ({
    default: defineComponent({
        name: 'FinestraFermeFinta',
        props: ['open', 'richiesta'],
        emits: ['update:open', 'deciso'],
        setup(props) {
            return () => h('div', { 'data-testid': 'finestra-ferme-finta', 'data-aperta': String(!!props.open), 'data-condominio': String(props.richiesta?.condominio ?? 'studio') });
        },
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string, p?: Record<string, unknown> | number) =>
    (typeof p === 'object' ? `/${nome}?${new URLSearchParams(p as Record<string, string>).toString()}` : p === undefined ? `/${nome}` : `/${nome}/${p}`);
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
(Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = () => undefined;

const ActionInbox = (await import('./ActionInbox.vue')).default;

const passa = { template: '<div><slot /></div>' };

const riga = (id: number, altro: Record<string, unknown>) => ({
    id, title: `Compito ${id}`, titolo: `Compito ${id}`, sotto: '', description: '', date: '2026-01-01T09:00:00Z', giorno: '2026-01-01', giorni: -10, fascia: 'ultimi_30',
    gruppo: 'scaduti', condominio: 'Via dei Tigli 51', condominio_id: 1, type: 'emissione_rata', azione: { testo: 'Emetti la rata', url: '/admin/gestionale/1/piani/3' },
    context: { anagrafica_nome: null, action_url: '/admin/gestionale/1/piani/3', related_id: null }, risposta: null, promemoria_a_parte: false, scadenza: null, fatto_spento: null,
    ...altro,
});

const compiti = [
    riga(11, { title: 'Emettere rata 1 - Via dei Tigli 51', titolo: 'Emettere rata 1', sotto: 'Rata 1 · € 100,01', giorno: '2025-12-29', giorni: -322, fascia: 'oltre_90' }),
    riga(12, { title: 'Verifica incassi - Rata 1 (Prova subentro B3a)', titolo: 'Verifica incassi - Rata 1', sotto: 'Rata 1 · € 115,00', condominio: 'Prova subentro B3a',
        type: 'controllo_incassi', azione: { testo: 'Registra gli incassi', url: '/admin/gestionale/2/movimenti-rate/create' }, giorno: '2026-01-09', giorni: -311 }),
    riga(13, { title: 'F24 Ritenuta — Studio Bianchi (Generale)', titolo: 'F24 Ritenuta — Studio Bianchi', sotto: 'F24 delle ritenute · € 20,00', condominio: 'Generale',
        condominio_id: null, type: 'versamento_ritenuta', azione: { testo: 'Segna come fatto', url: null }, giorno: '2026-08-29', giorni: -79,
        risposta: { tornato: 'Il promemoria nell\'agenda è stato tolto: il compito è tornato.', registro: [{ tipo: 'ricordamelo', quando: '20/10/2026 10:00', utente: 'Vincenzo', nota: '' }] } }),
    riga(14, { titolo: 'Emettere rata 12', sotto: 'Rata 12 · € 115,00', gruppo: 'avanti', fascia: 'fra_8_e_30', giorno: '2026-11-28', giorni: 12 }),
];

const props = (altro: Record<string, unknown> = {}) => ({
    tasks: { data: compiti, total: 113 },
    counts: { all: 113, scaduti: 107, settimana: 0, entro_30: 6, bonifici: 0, segnalazioni: 0, segnalazioni_urgenti: 0, da_moderare: 0, piu_vecchio: '2025-12-29' },
    schede: { tutti: 113, scaduti: 107, in_arrivo: 6 },
    modo: 'anteprima',
    anteprima: [{ gruppo: 'scaduti', numero: 107, righe: compiti.slice(0, 3) }, { gruppo: 'avanti', numero: 6, righe: compiti.slice(3) }],
    grafici: {
        eta: [
            { chiave: 'oltre_90', etichetta: 'oltre 90 giorni fa', valore: 52, scaduti: true },
            { chiave: 'da_31_a_90', etichetta: 'da 31 a 90 giorni', valore: 47, scaduti: true },
            { chiave: 'ultimi_30', etichetta: 'ultimi 30 giorni', valore: 8, scaduti: true },
            { chiave: 'prossimi_7', etichetta: 'prossimi 7 giorni', valore: 0, scaduti: false },
            { chiave: 'fra_8_e_30', etichetta: 'fra 8 e 30 giorni', valore: 6, scaduti: false },
        ],
        tipi: [{ tipo: 'controllo_incassi', etichetta: 'Verifica incassi', valore: 51 }, { tipo: 'emissione_rata', etichetta: 'Emissione rate', valore: 33 }],
        fuori: { segnalazioni: 0, bonifici: 0, da_moderare: 0, oltre_30: 0 },
    },
    dove: [{ condominio_id: null, nome: 'Generale', valore: 24 }, { condominio_id: 1, nome: 'Via dei Tigli 51', valore: 24 }, { condominio_id: 2, nome: 'Prova subentro B3a', valore: 20 }],
    gruppi: { scaduti: 107, segnalazioni: 0, bonifici: 0, da_moderare: 0, avanti: 6 },
    filtri: { quando: null, tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'tutti' },
    condomini: [{ id: 1, nome: 'Via dei Tigli 51' }, { id: 2, nome: 'Prova subentro B3a' }],
    seiMesiCondomini: [{ id: 1, nome: 'Via dei Tigli 51' }, { id: 2, nome: 'Prova subentro B3a' }],
    oggi: '2026-11-16',
    ...altro,
});

const rigaSeiMesi = (eid: number, data: string, giorni: number, colore: string) => ({
    chiave: `sei-mesi-${eid}`, esercizio: { id: eid, nome: 'Esercizio 2026' }, data, giorni, colore, quante: 2, cifra: 125000,
    persone: [{ anagrafica_id: eid * 10, nome: 'Rossi', cifra: 62500 }, { anagrafica_id: eid * 10 + 1, nome: 'Bianchi', cifra: 62500 }],
    chiuse: { agito: 0, dispensa: 0 }, compito: giorni <= 60, compito_tornato: null, risposta: null,
});
const rendiconto = { chiave: 'rendiconto-7', esercizio: { id: 7, nome: 'Esercizio 2024/2025' }, data: '2026-04-29', giorni: -200, colore: 'passata', stato: 'bozza',
    breve: 'Bozza', frase: 'Bozza.', passo: 'apri', url: '/sintesi/7', compito: true, risposta: null };

let w: VueWrapper | null = null;
function monta(altro: Record<string, unknown> = {}) {
    w = mount(ActionInbox, {
        attachTo: document.body,
        props: props(altro) as never,
        global: {
            mocks: { route: (globalThis as Record<string, unknown>).route },
            stubs: {
                AppLayout: passa,
                DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuItem: passa, DropdownMenuSeparator: passa,
            },
        },
    });

    return w;
}
async function caricata() {
    await vi.dynamicImportSettled();
    await flushPromises();
}
const testo = (x: { text: () => string }) => x.text().replace(/\s+/g, ' ');
const corpo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');

beforeEach(() => {
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda', 'Modifica scadenza in agenda'];
    inertia.get.mockClear();
    inertia.post.mockClear();
    inertia.altri.mockClear();
    inertia.visit.mockClear();
    inertia.prefetch.mockClear();
    inertia.poll.mockClear();
    disegni.ultimi = [];
    seiMesi.chieste = [];
    seiMesi.risposte = {
        1: { condominio: { id: 1, nome: 'Via dei Tigli 51' }, oggi: '2026-11-16', troppe: null, righe: [rigaSeiMesi(31, '2027-06-30', 226, 'lontana')], rendiconti: [rendiconto] },
        2: { condominio: { id: 2, nome: 'Prova subentro B3a' }, oggi: '2026-11-16', troppe: null, righe: [rigaSeiMesi(41, '2027-06-30', 226, 'lontana')], rendiconti: [] },
    };
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la prima riga', () => {
    test('il titolo solo per il lettore dello schermo; «‹ Dashboard» a sinistra, poi «Statistiche» e «Guida» (ultima, nera), alte uguali; il condominio nella riga della ricerca', async () => {
        const p = monta();
        await caricata();

        expect(p.get('h1').text()).toBe('Da fare');
        expect(p.get('h1').classes()).toContain('sr-only');
        expect(testo(p)).not.toContain('Centro operativo');
        const azioni = [...document.body.querySelectorAll('[data-testid="apri-statistiche"], [data-testid="torna-dashboard"], [data-testid="pulsante-guida"]')];
        expect(azioni.map((a) => a.getAttribute('data-testid'))).toEqual(['torna-dashboard', 'apri-statistiche', 'pulsante-guida']);
        expect(azioni.every((a) => a.classList.contains('h-[30px]'))).toBe(true);
        expect(azioni[2].classList).toContain('bg-neutral-950');
        expect(p.get('[data-testid="torna-dashboard"]').attributes('href')).toBe('/admin.dashboard');
        expect(p.get('[data-testid="filtro-condominio"]').classes()).toContain('h-8');
        expect(p.get('[data-testid="filtro-condominio"]').text()).toContain('Tutti i condomini');
    });

    test('«Statistiche» apre il suo cassetto e chiede solo i suoi numeri, per il periodo, senza cambiare l\'indirizzo; passando sul pulsante li precarica', async () => {
        const p = monta();
        const pulsante = p.get('[data-testid="apri-statistiche"]');
        expect(pulsante.attributes('aria-expanded')).toBe('false');
        const richiesta = (periodo: string) => ({ method: 'get', data: { periodo }, only: ['statistiche'], preserveUrl: true });

        await pulsante.trigger('mouseenter');
        expect(inertia.prefetch).toHaveBeenCalledWith(expect.any(String), richiesta('3m'), { cacheFor: '30s', cacheTags: ['action-inbox'] });
        expect(inertia.visit).not.toHaveBeenCalled();

        await pulsante.trigger('click');
        await caricata();
        expect(inertia.visit).toHaveBeenCalledWith(expect.any(String), expect.objectContaining({ ...richiesta('3m'), preserveState: true, preserveScroll: true }));
        // Aperto il cassetto, l'altro periodo si precarica.
        expect(inertia.prefetch).toHaveBeenLastCalledWith(expect.any(String), richiesta('12m'), { cacheFor: '30s', cacheTags: ['action-inbox'] });
        expect(pulsante.attributes('aria-expanded')).toBe('true');
        expect(document.body.querySelector('[data-testid="cassetto-statistiche"]')).not.toBeNull();

        // La linguetta dell'altro periodo chiede i suoi numeri, e annulla la lettura del periodo di prima, se è ancora in viaggio (la 983 del registro delle
        // decisioni): altrimenti, arrivata per ultima, lascerebbe il cassetto ad aspettare.
        const prima = { cancel: vi.fn() };
        inertia.visit.mock.calls.at(-1)![1].onCancelToken(prima);
        (document.body.querySelector('[data-periodo="12m"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(inertia.visit).toHaveBeenLastCalledWith(expect.any(String), expect.objectContaining(richiesta('12m')));
        expect(prima.cancel).toHaveBeenCalledTimes(1);
        // La lettura dei 12 mesi è in viaggio; la fine di quella annullata non la dimentica: tornando a 3 mesi si annulla.
        const dodici = { cancel: vi.fn() };
        inertia.visit.mock.calls.at(-1)![1].onCancelToken(dodici);
        inertia.visit.mock.calls.at(-2)![1].onFinish();
        (document.body.querySelector('[data-periodo="3m"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(dodici.cancel).toHaveBeenCalledTimes(1);
    });

    test('«Guida» apre la guida nel cassetto', async () => {
        const p = monta();
        expect(document.body.querySelector('[data-testid="guida-action-inbox"]')).toBeNull();
        await p.get('[data-testid="pulsante-guida"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="guida-action-inbox"]')).not.toBeNull();
    });

    test('il selettore dei condomini con la ricerca: la scelta rilegge la pagina con quel condominio e tiene i filtri', async () => {
        const p = monta({ filtri: { quando: 'scaduti', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'scaduti' } });
        await p.get('[data-testid="filtro-condominio"]').trigger('click');
        await flushPromises();
        const voci = [...document.body.querySelectorAll('[data-testid="scelta-condominio"] [role="option"]')];
        expect(voci.map((v) => (v.textContent ?? '').trim())).toEqual(['Tutti i condomini', 'Via dei Tigli 51', 'Prova subentro B3a']);
        expect(document.body.querySelector('[data-testid="scelta-condominio"] input')).not.toBeNull();
        (voci[2] as HTMLElement).click();
        await flushPromises();
        expect(inertia.get).toHaveBeenCalledWith('/admin.inbox', { quando: 'scaduti', condominio_id: 2 }, expect.objectContaining({ preserveState: true, preserveScroll: true }));
        // Un altro condominio cambia tutta la pagina (le card, i grafici, i sei mesi): niente «only».
        expect(inertia.get.mock.calls.at(-1)![2].only).toBeUndefined();
    });
});

describe('le quattro card', () => {
    test('le etichette e i numeri; gli scaduti nella linguetta e i sei mesi nel loro riquadro; accanto a «Segnalazioni» quante sono urgenti, in rosso', async () => {
        const p = monta();
        await caricata();
        const card = p.findAll('[data-card-filtro]');

        expect(card.map((c) => c.attributes('data-card-filtro'))).toEqual(['settimana', 'segnalazioni', 'bonifici', 'da_moderare']);
        expect(card.map((c) => testo(c.get('.truncate')))).toEqual(['Prossimi 7 giorni', 'Segnalazioni', 'Bonifici segnalati', 'Da moderare']);
        expect(p.find('[data-nota-card]').exists()).toBe(false);
        p.unmount();
        const urgenti = monta({ counts: { ...props().counts, segnalazioni: 4, segnalazioni_urgenti: 2 } });
        const segnalazioni = urgenti.get('[data-card-filtro="segnalazioni"]');
        expect(testo(segnalazioni)).toContain('4');
        expect(segnalazioni.get('[data-nota-card]').text()).toBe('2 urgenti');
        expect(segnalazioni.get('[data-nota-card]').classes()).toContain('text-red-600');
    });

    test('un clic filtra l\'elenco con i parametri nell\'indirizzo; sulla card scelta toglie il filtro', async () => {
        const p = monta();
        await p.get('[data-card-filtro="settimana"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'prossimi_7' }, expect.objectContaining({ preserveState: true, preserveScroll: true }));
        await p.get('[data-card-filtro="bonifici"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'verifica_pagamento' }, expect.anything());
        await p.get('[data-card-filtro="segnalazioni"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'segnalazione_guasto' }, expect.anything());
        p.unmount();

        const scelta = monta({ filtri: { quando: 'prossimi_7', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: 1, scheda: 'in_arrivo' } });
        expect(scelta.get('[data-card-filtro="settimana"]').attributes('aria-pressed')).toBe('true');
        await scelta.get('[data-card-filtro="settimana"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { condominio_id: 1 }, expect.anything());
    });

    test('due filtri che non possono stare insieme: vince l\'ultimo clic, anche nel precaricamento; le combinazioni possibili restano sommate (la 985 del registro delle decisioni)', async () => {
        const filtri = (altro: Record<string, unknown>) => ({ filtri: { quando: null, tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'tutti', ...altro } });

        // «Prossimi 7 giorni» acceso: «Da moderare» lo spegne, e l'elenco torna su «Tutti».
        const settimana = monta(filtri({ quando: 'prossimi_7', scheda: 'in_arrivo' }));
        await settimana.get('[data-card-filtro="da_moderare"]').trigger('focusin');
        expect(inertia.prefetch.mock.calls.at(-1)![1].data).toEqual({ tipo: 'da_moderare' });
        await settimana.get('[data-card-filtro="da_moderare"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'da_moderare' }, expect.anything());
        settimana.unmount();

        // «Segnalazioni» acceso: la scheda «Scaduti» e la barra «oltre 90 giorni fa» lo spengono.
        const segnalazioni = monta(filtri({ tipo: 'segnalazione_guasto' }));
        await segnalazioni.get('[data-stato="scaduti"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'scaduti' }, expect.anything());
        await caricata();
        // I grafici dell'ultima pagina montata: quelli delle pagine smontate prima non rispondono più.
        const ultimo = (trova: (d: (typeof disegni.ultimi)[number]) => boolean) => [...disegni.ultimi].reverse().find(trova)!;
        ultimo((d) => Array.isArray(d.data.labels[0]) && d.data.labels[0][0] === 'oltre 90').options.onClick({}, [{ index: 0 }]);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'oltre_90' }, expect.anything());
        segnalazioni.unmount();

        // Un pezzo a righe acceso: un tipo con una scadenza lo spegne.
        const righe = monta(filtri({ quando: 'senza_scadenza_ultimi_30' }));
        await caricata();
        ultimo((d) => d.data.labels[0] === 'Verifica incassi').options.onClick({}, [{ index: 0 }]);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'controllo_incassi' }, expect.anything());
        righe.unmount();

        // Le combinazioni che possono trovare compiti restano: un tipo con una scadenza e la data, «Le mie» e la data.
        const incassi = monta(filtri({ tipo: 'controllo_incassi' }));
        await incassi.get('[data-card-filtro="settimana"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'prossimi_7', tipo: 'controllo_incassi' }, expect.anything());
        incassi.unmount();
        const mie = monta(filtri({ mie: true }));
        await mie.get('[data-stato="scaduti"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { mie: 1, quando: 'scaduti' }, expect.anything());
    });
});

describe('i due grafici, nella colonna di destra', () => {
    test('caricati a parte, con la descrizione e la chiave «scaduti / in arrivo»; un clic su una barra filtra l\'elenco', async () => {
        const p = monta();
        await caricata();

        expect(p.findAll('[data-testid="canvas"]')).toHaveLength(2);
        expect(p.get('[data-testid="grafico-eta"]').attributes('role')).toBe('img');
        expect(p.get('[data-testid="grafico-eta"]').attributes('aria-label')).toContain('52 scaduti da oltre 90 giorni');
        expect(p.get('[data-testid="grafico-tipi"]').attributes('aria-label')).toBe('Compiti per tipo: Verifica incassi 51, Emissione rate 33.');
        expect(testo(p.get('[data-testid="chiave-eta"]'))).toBe('scaduti in arrivo');
        // La chiave con la scala, su una riga (la 984 del registro delle decisioni): tre rossi per gli scaduti e due azzurri per ciò che arriva, nei colori
        // delle barre in chiaro e in scuro, dal più urgente.
        const chiave = p.get('[data-testid="chiave-eta"]');
        expect(chiave.classes()).toContain('whitespace-nowrap');
        const scaduti = chiave.findAll('[data-testid="quadratino-scaduti"]');
        const inArrivo = chiave.findAll('[data-testid="quadratino-in-arrivo"]');
        expect(scaduti).toHaveLength(3);
        expect(inArrivo).toHaveLength(2);
        expect(scaduti[0].attributes('style')).toContain('--chiaro: rgb(153, 27, 27)');
        expect(scaduti[0].attributes('style')).toContain('--scuro: rgb(252, 165, 165)');
        expect(inArrivo[0].attributes('style')).toContain('--chiaro: rgb(3, 105, 161)');
        expect(scaduti[0].classes()).toEqual(expect.arrayContaining(['bg-(--chiaro)', 'dark:bg-(--scuro)']));
        expect(chiave.find('[data-testid="quadratino-a-righe"]').exists()).toBe(false);
        // La descrizione su una riga sola, come quella di «Per tipo», con i puntini se non ci sta (la 979 del registro delle decisioni).
        const descrizione = p.get('[data-testid="descrizione-eta"]');
        expect(descrizione.text()).toBe('Un clic su una barra filtra.');
        expect(descrizione.classes()).toContain('truncate');

        // Le età su due righe, senza abbreviazioni.
        const eta = disegni.ultimi.find((d) => Array.isArray(d.data.labels[0]) && d.data.labels[0][0] === 'oltre 90')!;
        expect(eta.data.labels[1]).toEqual(['da 31 a 90', 'giorni fa']);
        eta.options.onClick({}, [{ index: 1 }]);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'da_31_a_90' }, expect.anything());
        const tipi = disegni.ultimi.find((d) => d.data.labels[0] === 'Verifica incassi')!;
        tipi.options.onClick({}, [{ index: 0 }]);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'controllo_incassi' }, expect.anything());
        // Senza compiti senza scadenza la chiave non ha le righe, e sotto il grafico non c'è niente da dire.
        expect(p.find('[data-testid="sotto-il-grafico"]').exists()).toBe(false);
    });

    test('i compiti senza scadenza a righe: la chiave lo dice, la riga sotto il grafico li conta su una riga sola con la stessa parola, un clic sulle righe li filtra (la 982 e la 984 del registro delle decisioni)', async () => {
        const base = props().grafici;
        const p = monta({ grafici: {
            ...base,
            eta: base.eta.map((b, i) => ({ ...b, senza_scadenza: [5, 3, 16, 0, 0][i] })),
            fuori: { segnalazioni: 13, bonifici: 0, da_moderare: 11, oltre_30: 0 },
        } });
        await caricata();

        expect(testo(p.get('[data-testid="chiave-eta"]'))).toBe('scaduti in arrivo senza scadenza');
        const righe = p.get('[data-testid="quadratino-a-righe"]');
        expect(righe.attributes('style')).toContain('repeating-linear-gradient(135deg, var(--riga) 0 1.5px, var(--fondo) 1.5px 3.5px)');
        expect(righe.attributes('style')).toContain('--riga-chiaro: rgb(100, 116, 139)');
        expect(righe.classes()).toEqual(expect.arrayContaining(['[--riga:var(--riga-chiaro)]', 'dark:[--riga:var(--riga-scuro)]']));
        const sotto = p.get('[data-testid="sotto-il-grafico"]');
        expect(sotto.text()).toBe('Senza scadenza: 13 segnalazioni e 11 da moderare.');
        expect(sotto.classes()).toContain('truncate');
        expect(p.get('[data-testid="grafico-eta"]').attributes('aria-label')).toContain('Senza scadenza: 5 arrivati oltre 90 giorni fa');

        const eta = disegni.ultimi.find((d) => Array.isArray(d.data.labels[0]) && d.data.labels[0][0] === 'oltre 90')!;
        eta.options.onClick({}, [{ index: 2, datasetIndex: 1 }]);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'senza_scadenza_ultimi_30' }, expect.anything());
    });
});

describe('l\'elenco', () => {
    test('le colonne fisse; con «Tutti» l\'anteprima dei gruppi con il numero del server; le righe con il titolo, la riga sotto, il condominio, la data e i giorni', async () => {
        const p = monta();
        await caricata();
        const intestazione = p.get('[data-testid="intestazione-elenco"]');

        expect(intestazione.classes()).toEqual(expect.arrayContaining(['whitespace-nowrap', 'xl:grid']));
        expect(intestazione.findAll('span').map((s) => s.text()).filter(Boolean)).toEqual(['Compito', 'Scadenza', 'Prossima azione']);
        // Al centro, come la scritta dei pulsanti sotto.
        expect(intestazione.get('[data-testid="colonna-azione"]').classes()).toContain('text-center');
        expect(p.findAll('[data-testid="gruppo"]').map((g) => g.attributes('data-gruppo'))).toEqual(['scaduti', 'avanti']);
        // Gli scaduti senza il titolo a video (lo dice la linguetta), ma per il lettore dello schermo sì; gli altri con il titolo e il numero del server.
        expect(p.findAll('[data-testid="titolo-gruppo"]').map((g) => testo(g))).toEqual(['Più avanti 6']);
        expect(p.get('[data-gruppo="scaduti"] h2').classes()).toContain('sr-only');
        expect(testo(p.get('[data-gruppo="scaduti"] h2'))).toBe('Scaduti 107');
        expect(testo(p.get('[data-testid="aperti-elenco"]'))).toBe('113 compiti');

        const prima = p.findAll('[data-testid="riga-compito"]')[0];
        expect(testo(prima)).toContain('Emettere rata 1');
        expect(testo(prima)).not.toContain('Emettere rata 1 - Via dei Tigli 51');
        expect(testo(prima)).toContain('Rata 1 · € 100,01');
        expect(testo(prima)).toContain('Via dei Tigli 51');
        expect(testo(prima)).toContain('29/12/2025');
        expect(testo(prima)).toContain('da 322 giorni');
        expect(prima.get('[data-testid="data"]').classes()).toContain('text-red-600');
        const avanti = p.findAll('[data-testid="riga-compito"]')[3];
        expect(testo(avanti)).toContain('fra 12 giorni');
        expect(avanti.get('[data-testid="data"]').classes()).not.toContain('text-red-600');
        expect(testo(p)).toContain('Il promemoria nell\'agenda è stato tolto: il compito è tornato.');
        expect(p.findAll('[data-testid="e-altri"]').map((e) => testo(e))).toEqual(['E altri 104 scaduti', 'E altri 5 più avanti']);
        expect(testo(p.get('[data-testid="mostrati"]'))).toBe('Mostrati 4 di 113');
        expect(p.find('[data-testid="mostra-altri"]').exists()).toBe(false);
    });

    test('la colonna di destra scende quanto il titolo del primo gruppo: con gli scaduti in cima no, con un altro gruppo sì', () => {
        const p = monta();
        expect(p.get('[data-testid="colonna-destra"]').classes()).not.toContain('lg:mt-[1.875rem]');
        p.unmount();

        const senzaScaduti = monta({ anteprima: [props().anteprima[1]] });
        expect(senzaScaduti.get('[data-testid="colonna-destra"]').classes()).toContain('lg:mt-[1.875rem]');
        senzaScaduti.unmount();

        const vuota = monta({ anteprima: [] });
        expect(vuota.get('[data-testid="colonna-destra"]').classes()).not.toContain('lg:mt-[1.875rem]');
        vuota.unmount();

        // Nelle schede lo scorrimento infinito mette davanti un elemento vuoto: sta in un suo contenitore, altrimenti dentro la sezione prende il
        // margine e la prima card scende di 20 pixel rispetto alla colonna di destra (visto a video nella scheda «In arrivo»).
        const scheda = monta({ modo: 'elenco', anteprima: [], filtri: { quando: 'in_arrivo', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'in_arrivo' },
            tasks: { data: compiti.slice(0, 3), total: 3 } });
        const sezione = scheda.get('[data-testid="sezione-elenco"]').element;
        // «Mostrati N di M» sta nella riga in fondo, dentro lo scorrimento infinito: due passi su c'è la radice dello scorrimento.
        const scorrimento = scheda.get('[data-testid="mostrati"]').element.parentElement?.parentElement as HTMLElement;
        expect(scorrimento.parentElement).not.toBe(sezione);
        expect(scorrimento.parentElement?.parentElement).toBe(sezione);
    });

    test('«E altri N» apre la scheda del gruppo; i bonifici da verificare, che non hanno una scheda, il loro tipo', async () => {
        const p = monta({ anteprima: [props().anteprima[0], { gruppo: 'bonifici', numero: 12, righe: [] }, props().anteprima[1]] });
        const altri = p.findAll('[data-testid="e-altri"]');

        await altri[0].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'scaduti' }, expect.anything());
        await altri[2].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'in_arrivo' }, expect.anything());
        await altri[1].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'verifica_pagamento' }, expect.anything());
    });

    test('«E altri N», arrivata la scheda, riporta la pagina all\'inizio dell\'elenco se si era più in basso; una linguetta no (scelta 1463)', async () => {
        const p = monta();
        const riga = p.get('[data-riga-linguette]').element as HTMLElement;
        const scorri = vi.fn();
        riga.scrollIntoView = scorri;
        // La pagina è più in basso dell'inizio dell'elenco: la riga delle linguette è sopra la finestra.
        riga.getBoundingClientRect = () => ({ top: -900, bottom: -862, left: 0, right: 1000, width: 1000, height: 38, x: 0, y: -900, toJSON: () => ({}) });
        const arriva = async () => {
            (inertia.get.mock.calls.at(-1)![2] as { onSuccess: () => void }).onSuccess();
            await nextTick();
            await nextTick();
        };

        await p.get('[data-stato="scaduti"]').trigger('click');
        await arriva();
        expect(scorri).not.toHaveBeenCalled();

        await p.findAll('[data-testid="e-altri"]')[0].trigger('click');
        expect(scorri).not.toHaveBeenCalled();
        await arriva();
        expect(scorri).toHaveBeenCalledTimes(1);
        expect(scorri).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });

        // Chi vede già l'inizio dell'elenco non si sente spostare.
        riga.getBoundingClientRect = () => ({ top: 120, bottom: 158, left: 0, right: 1000, width: 1000, height: 38, x: 0, y: 120, toJSON: () => ({}) });
        await p.findAll('[data-testid="e-altri"]')[0].trigger('click');
        await arriva();
        expect(scorri).toHaveBeenCalledTimes(1);
    });

    test('le linguette «Tutti / Scaduti / In arrivo» con il loro numero: la scelta è nell\'indirizzo; quella in uso è segnata; il numero degli scaduti è giallo', async () => {
        const p = monta();
        const schede = ['tutti', 'scaduti', 'in_arrivo'].map((k) => p.get(`[data-stato="${k}"]`));

        expect(schede.map((s) => s.findAll('span').map((x) => x.text()).join(' '))).toEqual(['Tutti 113', 'Scaduti 107', 'In arrivo 6']);
        expect(schede[0].attributes('aria-pressed')).toBe('true');
        expect(schede[1].findAll('span')[1].classes()).toContain('bg-amber-50');
        await schede[1].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'scaduti' }, expect.objectContaining({ preserveState: true }));
        await schede[2].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'in_arrivo' }, expect.anything());
        p.unmount();

        // Una barra dell'età dentro la scheda: la scheda «Scaduti» è segnata, e la barra si dice sopra l'elenco.
        const barra = monta({ filtri: { quando: 'da_31_a_90', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'scaduti' }, modo: 'elenco' });
        expect(barra.get('[data-stato="scaduti"]').attributes('aria-pressed')).toBe('true');
        expect(barra.findAll('[data-testid="filtro-attivo"]').map((f) => testo(f))).toEqual(['Da 31 a 90 giorni']);
        await barra.get('[data-stato="tutti"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', {}, expect.anything());
    });

    test('una linguetta rilegge solo l\'elenco, con la pagina dov\'è e senza la barra in cima; il segno di caricamento accanto al numero dei compiti; il condominio rilegge la pagina', async () => {
        const p = monta();
        await p.get('[data-stato="scaduti"]').trigger('click');
        const opzioni = inertia.get.mock.calls.at(-1)![2];
        // Solo le prop dell'elenco: le card, i grafici, «Dove si accumulano» e i sei mesi non si rifanno, e la colonna dei sei mesi non richiede i condomini.
        expect(opzioni.only).toEqual(['tasks', 'schede', 'gruppi', 'modo', 'anteprima', 'filtri']);
        expect(opzioni).toMatchObject({ reset: ['tasks'], preserveState: true, preserveScroll: true, showProgress: false });
        expect(p.find('[data-testid="elenco-in-caricamento"]').exists()).toBe(false);
        opzioni.onStart();
        await flushPromises();
        expect(p.find('[data-testid="elenco-in-caricamento"]').exists()).toBe(true);
        expect(p.get('[data-testid="sezione-elenco"]').attributes('aria-busy')).toBe('true');
        opzioni.onFinish();
        await flushPromises();
        expect(p.find('[data-testid="elenco-in-caricamento"]').exists()).toBe(false);
        // La ricerca e l'ordine come le schede; il condominio no: cambia tutta la pagina.
        await p.get('[data-testid="cerca"]').setValue('Rossi');
        await p.get('[data-testid="cerca"]').trigger('keydown.enter');
        expect(inertia.get.mock.calls.at(-1)![2].only).toEqual(['tasks', 'schede', 'gruppi', 'modo', 'anteprima', 'filtri']);
    });

    test('nelle schede l\'elenco 15 alla volta: «Mostra altri 15» chiede la pagina dopo, e in fondo «Mostrati N di M»', async () => {
        const p = monta({ modo: 'elenco', anteprima: [], filtri: { quando: 'scaduti', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'scaduti' },
            tasks: { data: compiti.slice(0, 3), total: 107 } });

        expect(p.findAll('[data-testid="gruppo"]').map((g) => g.attributes('data-gruppo'))).toEqual(['scaduti']);
        expect(p.find('[data-testid="titolo-gruppo"]').exists()).toBe(false);
        expect(p.findAll('[data-testid="riga-compito"]')).toHaveLength(3);
        expect(testo(p.get('[data-testid="mostrati"]'))).toBe('Mostrati 3 di 107');
        expect(testo(p.get('[data-testid="mostra-altri"]'))).toBe('Mostra altri 15');
        await p.get('[data-testid="mostra-altri"]').trigger('click');
        expect(inertia.altri).toHaveBeenCalledTimes(1);
        expect(p.find('[data-testid="e-altri"]').exists()).toBe(false);
    });

    test('la ricerca è nell\'indirizzo: con Invio subito, scrivendo dopo una pausa; vuota toglie il filtro', async () => {
        vi.useFakeTimers();
        const p = monta();
        const campo = p.get('[data-testid="cerca"]');

        // Il segnaposto corto non si tronca; il nome per chi non vede il campo dice dove cerca.
        expect(campo.attributes('placeholder')).toBe('Cerca fra i compiti');
        expect(campo.attributes('aria-label')).toBe('Cerca fra i compiti per titolo, condominio o persona');
        await campo.setValue('rossi');
        await campo.trigger('keydown', { key: 'Enter' });
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { cerca: 'rossi' }, expect.anything());
        inertia.get.mockClear();
        await campo.setValue('idraulica');
        await campo.trigger('input');
        expect(inertia.get).not.toHaveBeenCalled();
        vi.advanceTimersByTime(450);
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { cerca: 'idraulica' }, expect.anything());
        vi.useRealTimers();
        p.unmount();

        const cercata = monta({ filtri: { quando: null, tipo: null, cerca: 'rossi', ordine: 'vecchi', condominio_id: null, scheda: 'tutti' } });
        expect((cercata.get('[data-testid="cerca"]').element as HTMLInputElement).value).toBe('rossi');
        await cercata.get('[data-testid="cerca"]').setValue('');
        await cercata.get('[data-testid="cerca"]').trigger('keydown', { key: 'Enter' });
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', {}, expect.anything());
    });

    test('l\'ordine nel menu dei filtri: «I più vecchi prima» di serie, «I più recenti prima», «Per condominio»; la scelta è nell\'indirizzo', async () => {
        const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;
        const p = monta();
        const menu = p.getComponent(MenuFiltroSelect as never);

        expect((menu.props() as { options: Array<{ label: string }> }).options.map((o) => o.label)).toEqual(['I più vecchi prima', 'I più recenti prima', 'Per condominio']);
        expect(testo(p.get('[data-testid="ordine"]'))).toContain('I più vecchi prima');
        menu.vm.$emit('update:modelValue', 'recenti');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { ordine: 'recenti' }, expect.anything());
    });

    test('la prossima azione del tipo porta alla sua pagina; «Segna come fatto» apre la risposta «Fatto» del menu; il menu «⋯» resta', async () => {
        const p = monta();
        const righe = p.findAll('[data-testid="riga-compito"]');

        const emetti = righe[0].get('[data-testid="prossima-azione"]');
        expect(testo(emetti)).toBe('Emetti la rata');
        expect(emetti.attributes('href')).toBe('/admin/gestionale/1/piani/3');
        expect(righe[1].get('[data-testid="prossima-azione"]').attributes('href')).toBe('/admin/gestionale/2/movimenti-rate/create');
        expect(righe.every((r) => r.find('[data-testid="menu-del-compito"]').exists())).toBe(true);

        const fatto = righe[2].get('[data-testid="prossima-azione"]');
        expect(testo(fatto)).toBe('Segna come fatto');
        expect(fatto.element.tagName).toBe('BUTTON');
        await fatto.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="finestra-risposta"]')?.textContent).toContain('F24 Ritenuta — Studio Bianchi (Generale)');
        expect(corpo()).toContain('Una nota, se vuoi');
        (document.body.querySelector('[data-testid="conferma"]') as HTMLElement).click();
        expect(inertia.post).toHaveBeenCalledWith('/admin.inbox.risposta/13', { tipo: 'fatto', nota: '' }, expect.anything());
    });

    test('il compito delle email ferme: «Scegli quali mandare», e il titolo, aprono la finestra con l\'elenco del suo condominio, non l\'indirizzo', async () => {
        const ferme = riga(15, { titolo: '4 email ferme dal 30/11', type: 'email_ferme', condominio_id: 2, azione: { testo: 'Scegli quali mandare', url: '/admin/email-ferme?condominio=2' } });
        const p = monta({ anteprima: [{ gruppo: 'scaduti', numero: 1, righe: [ferme] }] });
        const r = p.get('[data-testid="riga-compito"]');
        const pulsante = r.get('[data-testid="prossima-azione"]');
        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.attributes('href')).toBeUndefined();
        expect(r.find('a[href="/admin/email-ferme?condominio=2"]').exists()).toBe(false);
        expect(p.get('[data-testid="finestra-ferme-finta"]').attributes('data-aperta')).toBe('false');
        await pulsante.trigger('click');
        expect(p.get('[data-testid="finestra-ferme-finta"]').attributes('data-aperta')).toBe('true');
        expect(p.get('[data-testid="finestra-ferme-finta"]').attributes('data-condominio')).toBe('2');
    });

    test('l\'indirizzo con `email_ferme` (da «decidi nell\'Action inbox») apre la finestra; chiusa, l\'indirizzo torna senza', async () => {
        window.history.replaceState(null, '', '/admin/inbox?condominio_id=2&email_ferme=2');
        const p = monta();
        await flushPromises();
        const finestra = p.getComponent({ name: 'FinestraFermeFinta' });
        expect(finestra.attributes('data-aperta')).toBe('true');
        expect(finestra.attributes('data-condominio')).toBe('2');
        finestra.vm.$emit('update:open', false);
        await flushPromises();
        expect(window.location.search).toBe('?condominio_id=2');
        window.history.replaceState(null, '', '/');
    });

    test('la segnalazione: il cartellino della priorità con la maiuscola, mai tutto maiuscolo; «aperta il …» con i giorni in grigio; il menu ha solo «Ricordamelo il…»', () => {
        const segnalazione = riga(21, { title: 'Gas', titolo: 'Gas', type: 'segnalazione_guasto', priorita: 'urgente', gruppo: 'segnalazioni', fascia: 'segnalazioni',
            giorno: '2026-02-22', giorni: -267, azione: { testo: 'Apri la segnalazione', url: '/admin/segnalazioni/4' } });
        const p = monta({ modo: 'elenco', anteprima: [], tasks: { data: [segnalazione], total: 1 }, gruppi: { scaduti: 0, segnalazioni: 1, bonifici: 0, avanti: 0 } });
        const r = p.get('[data-testid="riga-compito"]');

        expect(testo(p.get('[data-testid="titolo-gruppo"]'))).toBe('Segnalazioni aperte 1');
        expect(testo(r.get('[data-testid="priorita"]'))).toBe('Urgente');
        expect(r.get('[data-testid="priorita"]').classes()).toContain('rounded-md');
        expect(r.get('[data-testid="priorita"]').classes()).not.toContain('uppercase');
        expect(testo(r.get('[data-testid="data"]'))).toBe('aperta il 22/02/2026');
        expect(testo(r)).toContain('da 267 giorni');
        expect(r.get('[data-testid="data"]').classes()).not.toContain('text-red-600');
        expect(r.html()).not.toContain('text-red-600');
        expect(r.findAll('[data-testid^="voce-"]').map((v) => v.text())).toEqual(['Ricordamelo il…']);
    });

    test('con «Tutti» i gruppi nell\'ordine: «Scaduti», «Segnalazioni aperte», «Bonifici da verificare», «Più avanti»; «E altre N» delle segnalazioni filtra il loro tipo', async () => {
        const segnalazione = riga(31, { title: 'Ascensore', titolo: 'Ascensore', type: 'segnalazione_guasto', gruppo: 'segnalazioni', fascia: 'segnalazioni' });
        const bonifico = riga(32, { title: 'Bonifico', titolo: 'Bonifico', type: 'verifica_pagamento', gruppo: 'bonifici', fascia: 'bonifici' });
        const p = monta({ anteprima: [props().anteprima[0], { gruppo: 'segnalazioni', numero: 9, righe: [segnalazione] }, { gruppo: 'bonifici', numero: 1, righe: [bonifico] },
            props().anteprima[1]] });

        expect(p.findAll('[data-testid="gruppo"]').map((g) => g.attributes('data-gruppo'))).toEqual(['scaduti', 'segnalazioni', 'bonifici', 'avanti']);
        expect(p.findAll('[data-testid="titolo-gruppo"]').map((g) => testo(g))).toEqual(['Segnalazioni aperte 9', 'Bonifici da verificare 1', 'Più avanti 6']);
        const altre = p.findAll('[data-testid="e-altri"]').find((e) => testo(e).includes('segnalazioni'))!;
        expect(testo(altre)).toBe('E altre 8 segnalazioni aperte');
        await altre.trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'segnalazione_guasto' }, expect.anything());
    });

    test('il condominio non ha una colonna: è il riquadrino sotto il titolo, intero nel suggerimento; con un condominio scelto nel filtro non c\'è', () => {
        const lungo = riga(41, { condominio: 'Condominio Via dei Tigli 51 e Via dei Platani 3', sotto: 'Rata 1 · € 100,01' });
        const p = monta({ modo: 'elenco', anteprima: [], tasks: { data: [lungo], total: 1 } });
        const sotto = p.get('[data-testid="sotto"]');
        const c = sotto.get('[data-testid="condominio"]');

        // Il primo pezzo della riga sotto il titolo, poi la rata; gli spazi restano nel testo.
        expect(sotto.element.firstElementChild).toBe(c.element);
        expect(testo(sotto)).toBe('Condominio Via dei Tigli 51 e Via dei Platani 3 Rata 1 · € 100,01');
        expect(c.classes()).toEqual(expect.arrayContaining(['rounded-md', 'border', 'shrink-0', 'max-w-[195px]']));
        expect(c.get('span').classes()).toContain('truncate');
        expect(c.attributes('title')).toBe('Condominio Via dei Tigli 51 e Via dei Platani 3');
        p.unmount();

        const scelto = monta({ modo: 'elenco', anteprima: [], tasks: { data: [lungo], total: 1 },
            filtri: { quando: null, tipo: null, cerca: null, ordine: 'vecchi', condominio_id: 1, scheda: 'tutti' } });
        expect(scelto.find('[data-testid="condominio"]').exists()).toBe(false);
        expect(testo(scelto.get('[data-testid="sotto"]'))).toBe('Rata 1 · € 100,01');
    });

    test('con la sola consultazione si vedono i compiti e le loro pagine, senza il menu e con «Segna come fatto» spento', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda'];
        const p = monta();
        const righe = p.findAll('[data-testid="riga-compito"]');

        expect(righe).toHaveLength(4);
        expect(p.find('[data-testid="menu-del-compito"]').exists()).toBe(false);
        expect(testo(righe[0].get('[data-testid="prossima-azione"]'))).toBe('Emetti la rata');
        expect(righe[2].get('[data-testid="prossima-azione"]').attributes('disabled')).toBeDefined();
    });

    test('i filtri attivi si dicono sopra l\'elenco, e si tolgono uno alla volta (la barra lascia la sua scheda) o tutti', async () => {
        const p = monta({ filtri: { quando: 'da_31_a_90', tipo: 'emissione_rata', cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'scaduti' } });
        const filtri = p.findAll('[data-testid="filtro-attivo"]');

        expect(filtri.map((f) => testo(f))).toEqual(['Da 31 a 90 giorni', 'Emissione rate']);
        await filtri[1].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'da_31_a_90' }, expect.anything());
        await filtri[0].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { quando: 'scaduti', tipo: 'emissione_rata' }, expect.anything());
        await p.get('[data-testid="togli-filtri"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', {}, expect.anything());
    });
});

describe('«Sei mesi per agire» e il cassetto', () => {
    test('la colonna è il primo riquadro a destra, senza icone né richiamo alla legge; si completa mentre i condomini arrivano', async () => {
        const p = monta();
        await caricata();

        expect(seiMesi.chieste).toEqual([1, 2]);
        expect(p.get('[data-testid="colonna-destra"]').element.firstElementChild?.getAttribute('data-testid')).toBe('sei-mesi-colonna');
        const colonna = p.get('[data-testid="sei-mesi-colonna"]');
        expect(colonna.findAll('svg')).toHaveLength(0);
        expect(testo(colonna)).not.toMatch(/\bart\./i);
        expect(colonna.find('[role="img"]').exists()).toBe(false);
    });

    test('la colonna: il rendiconto è una riga intera verso il rendiconto, con l\'azione nel suggerimento; la riga «N condomini più avanti, il primo il …», «Apri l\'elenco»', async () => {
        const p = monta();
        await caricata();
        const colonna = p.get('[data-testid="sei-mesi-colonna"]');

        expect(testo(colonna)).toContain('Sei mesi per agire');
        expect(testo(colonna)).toContain('Nessuna rata da seguire entro 60 giorni.');
        expect(testo(colonna)).toContain('Rendiconto in assemblea');
        const rendiconto = colonna.get('[data-testid="azione-rendiconto"]');
        expect(rendiconto.attributes('href')).toBe('/sintesi/7');
        expect(rendiconto.attributes('title')).toBe('Apri il rendiconto');
        expect(rendiconto.attributes('aria-label')).toBe('Via dei Tigli 51: Apri il rendiconto');
        expect(testo(rendiconto)).toContain('Via dei Tigli 51');
        expect(testo(colonna)).toContain('2 condomini più avanti, il primo il 30/06/2027');
        expect(testo(colonna.get('[data-testid="apri-elenco"]'))).toBe('Apri l\'elenco');
    });

    test('il cassetto è chiuso di serie; «Apri l\'elenco» lo apre con le tre sezioni, ogni riga con «Apri le persone →»; «Chiudi» lo chiude', async () => {
        const p = monta();
        await caricata();
        expect(document.body.querySelector('[data-testid="cassetto-sei-mesi"]')).toBeNull();

        await p.get('[data-testid="apri-elenco"]').trigger('click');
        await flushPromises();
        const cassetto = document.body.querySelector('[data-testid="cassetto-sei-mesi"]')!;
        const t = (cassetto.textContent ?? '').replace(/\s+/g, ' ');
        expect(t).toContain('Sei mesi per agire · tutti i condomini');
        expect(t).toContain('Da seguire adesso');
        expect(t).toContain('Nessuna data passata o entro 60 giorni.');
        expect(t).toContain('Rendiconto in assemblea');
        expect(t).toContain('Più avanti · 2 condomini');
        const righe = [...cassetto.querySelectorAll('[data-testid="riga-studio"]')];
        expect(righe).toHaveLength(2);
        expect(righe.every((r) => (r.querySelector('[data-testid="azione-riga"]')?.textContent ?? '').includes('Apri le persone'))).toBe(true);
        expect(righe[0].querySelector('[data-testid="azione-riga"]')?.getAttribute('href')).toContain('#sei-mesi-');

        (cassetto.querySelector('[data-testid="chiudi-cassetto"]') as HTMLElement).click();
        await flushPromises();
        expect(document.body.querySelector('[data-testid="cassetto-sei-mesi"]')).toBeNull();
    });

    test('con un condominio scelto la colonna chiede solo quello', async () => {
        monta({ filtri: { quando: null, tipo: null, cerca: null, ordine: 'vecchi', condominio_id: 2, scheda: 'tutti' }, seiMesiCondomini: [{ id: 2, nome: 'Prova subentro B3a' }] });
        await caricata();

        expect(seiMesi.chieste).toEqual([2]);
    });
});

describe('«Dove si accumulano»', () => {
    test('i condomini con la barra e il numero; un clic sceglie il condominio; «Generale» non è un condominio', async () => {
        const p = monta();
        const voci = p.findAll('[data-testid="dove"]');

        expect(voci.map((v) => testo(v))).toEqual(['Generale 24', 'Via dei Tigli 51 24', 'Prova subentro B3a 20']);
        expect(voci[0].element.tagName).not.toBe('BUTTON');
        await voci[2].trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { condominio_id: 2 }, expect.anything());
    });
});

describe('le scritte della pagina', () => {
    const sorgenti = ['resources/js/pages/dashboard/ActionInbox.vue', 'resources/js/components/inbox/RigaDelCompito.vue', 'resources/js/components/inbox/GruppoDellInbox.vue',
        'resources/js/components/gestionale/seiMesi/SeiMesiColonna.vue', 'resources/js/components/gestionale/seiMesi/SeiMesiCassetto.vue',
        'resources/js/components/gestionale/seiMesi/RigaDelloStudio.vue', 'resources/js/components/guides/ActionInboxGuide.vue', 'resources/js/components/inbox/MenuDelCompito.vue']
        .map((f) => readFileSync(resolve(process.cwd(), f), 'utf8'));

    test('niente sotto gli 11 px; gli 11 px solo per le etichette maiuscole; nessuna pillola (i pallini sì)', () => {
        for (const s of sorgenti) {
            expect(s).not.toMatch(/text-\[(9|10)px\]/);
            for (const m of s.matchAll(/class="([^"]*text-\[11px\][^"]*)"/g)) {
                expect(m[1]).toContain('uppercase');
            }
            for (const m of s.matchAll(/class="([^"]*rounded-full[^"]*)"/g)) {
                expect(m[1]).toMatch(/w-1\.5 h-1\.5|h-1\.5 w-1\.5/);
            }
        }
    });

    test('a video «prossima azione», mai «passo»; nessun menu del browser', () => {
        for (const s of sorgenti) {
            expect(s).not.toMatch(/>[^<]*\b[Pp]ass[oi]\b[^<]*</);
            expect(s).not.toContain('<select');
        }
    });
});

describe('la card e il gruppo «Da moderare» (decisioni 445 e 449)', () => {
    const moderare = [
        riga(21, { title: '2 commenti in attesa', titolo: '2 commenti in attesa', sotto: 'Comunicazione «Prova commenti»', gruppo: 'da_moderare', fascia: 'da_moderare', type: 'da_moderare',
            giorno: '2026-11-17', giorni: 0, azione: { testo: 'Modera i commenti', url: '/admin/commenti?stato=in_attesa&tipo=comunicazioni&elemento=5' } }),
        riga(22, { title: '1 commento e 2 allegati in attesa', titolo: '1 commento e 2 allegati in attesa', sotto: 'Segnalazione «Ascensore fermo»', gruppo: 'da_moderare',
            fascia: 'da_moderare', type: 'da_moderare', giorno: '2026-11-16', giorni: -1, condominio: 'Condominio test', condominio_id: 3,
            azione: { testo: 'Modera i commenti', url: '/admin/commenti?stato=in_attesa&tipo=segnalazioni&elemento=9' } }),
    ];
    const conModerazione = (altro: Record<string, unknown> = {}) => ({
        counts: { ...props().counts, da_moderare: 3 },
        gruppi: { scaduti: 107, segnalazioni: 8, bonifici: 2, da_moderare: 3, avanti: 6 },
        anteprima: [
            props().anteprima[0],
            { gruppo: 'segnalazioni', numero: 8, righe: [] },
            { gruppo: 'bonifici', numero: 2, righe: [] },
            { gruppo: 'da_moderare', numero: 3, righe: moderare },
            props().anteprima[1],
        ],
        ...altro,
    });

    // Fase 1-bis della 1.12.0-beta.11: il numero conta anche le comunicazioni, i documenti e gli eventi da approvare (decisioni 445 e 449), quindi la frase
    // dice «da approvare» e non più «commenti e allegati in attesa».
    test('la card è l\'ultima delle quattro: «Da moderare» con il numero; lo zero è grigio', async () => {
        const p = monta(conModerazione());
        const card = p.get('[data-card-filtro="da_moderare"]');

        expect(p.findAll('[data-card-filtro]').at(-1)?.attributes('data-card-filtro')).toBe('da_moderare');
        expect(testo(card)).toContain('Da moderare');
        expect(card.findAll('span').at(-1)?.text()).toBe('3');
        expect(card.findAll('span').at(-1)?.classes()).toContain('text-foreground');
        expect(testo(card)).not.toContain('commenti e allegati');
        p.unmount();

        const zero = monta();
        expect(zero.get('[data-card-filtro="da_moderare"]').findAll('span').at(-1)?.classes()).toContain('text-muted-foreground');
    });

    test('un clic sulla card filtra l\'elenco sul gruppo (il tipo), e sulla card scelta toglie il filtro', async () => {
        const p = monta(conModerazione());
        await p.get('[data-card-filtro="da_moderare"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'da_moderare' }, expect.objectContaining({ preserveState: true, preserveScroll: true }));
        p.unmount();

        const scelta = monta(conModerazione({ filtri: { quando: null, tipo: 'da_moderare', cerca: null, ordine: 'vecchi', condominio_id: null, scheda: 'tutti', tipo_nome: 'Da moderare' } }));
        expect(scelta.get('[data-card-filtro="da_moderare"]').attributes('aria-pressed')).toBe('true');
        await scelta.get('[data-card-filtro="da_moderare"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', {}, expect.anything());
    });

    test('nell\'elenco il gruppo sta dopo le segnalazioni e i bonifici, prima degli altri', async () => {
        const p = monta(conModerazione());

        expect(p.findAll('[data-testid="gruppo"]').map((g) => g.attributes('data-gruppo'))).toEqual(['scaduti', 'segnalazioni', 'bonifici', 'da_moderare', 'avanti']);
        expect(p.findAll('[data-testid="titolo-gruppo"]').map((g) => testo(g))).toEqual(['Segnalazioni aperte 8', 'Bonifici da verificare 2', 'Da moderare 3', 'Più avanti 6']);
    });

    test('la riga: i numeri veri nel titolo, la riga sotto, la data «dal …» e «da N giorni» in grigio (mai rossa), la prossima azione verso la pagina filtrata', async () => {
        const p = monta(conModerazione());
        const righe = p.findAll('[data-testid="riga-compito"]').filter((r) => testo(r).includes('in attesa'));
        const seconda = righe[1];

        expect(testo(righe[0])).toContain('2 commenti in attesa');
        expect(testo(seconda)).toContain('1 commento e 2 allegati in attesa');
        expect(testo(seconda)).toContain('Segnalazione «Ascensore fermo»');
        expect(testo(seconda)).toContain('Condominio test');
        expect(seconda.get('[data-testid="data"]').text()).toBe('dal 16/11/2026');
        expect(seconda.get('[data-testid="data"]').classes()).not.toContain('text-red-600');
        expect(testo(seconda)).toContain('da ieri');
        const azione = seconda.get('[data-testid="prossima-azione"]');
        expect(azione.text()).toBe('Modera i commenti');
        expect(azione.attributes('href')).toBe('/admin/commenti?stato=in_attesa&tipo=segnalazioni&elemento=9');
    });

    test('«E altri N» del gruppo apre il suo tipo', async () => {
        const p = monta(conModerazione({ anteprima: [{ gruppo: 'da_moderare', numero: 12, righe: moderare }] }));

        expect(testo(p.get('[data-testid="e-altri"]'))).toBe('E altri 10 da moderare');
        await p.get('[data-testid="e-altri"]').trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'da_moderare' }, expect.anything());
    });
});

describe('con Inertia (la 976 del registro delle decisioni)', () => {
    const ELENCO = ['tasks', 'schede', 'gruppi', 'modo', 'anteprima', 'filtri'];

    test('una risposta toglie subito il compito dall\'elenco, con un numero in meno nel suo gruppo; i precaricamenti si svuotano', async () => {
        const p = monta();
        await p.findAll('[data-testid="riga-compito"]')[2].get('[data-testid="prossima-azione"]').trigger('click');
        await flushPromises();
        (document.body.querySelector('[data-testid="conferma"]') as HTMLElement).click();
        const opzioni = inertia.post.mock.calls.at(-1)![2];
        expect(opzioni.invalidateCacheTags).toEqual(['action-inbox']);
        // Inertia passa le prop della pagina e mette quelle che tornano, finché il server non risponde.
        const dopo = opzioni.optimistic(props());
        expect(dopo.anteprima.map((g: { gruppo: string; numero: number; righe: Array<{ id: number }> }) => [g.gruppo, g.numero, g.righe.map((r) => r.id)]))
            .toEqual([['scaduti', 106, [11, 12]], ['avanti', 6, [14]]]);
        expect(dopo.tasks.data.map((r: { id: number }) => r.id)).toEqual([11, 12, 14]);
        expect([dopo.tasks.total, dopo.gruppi.scaduti]).toEqual([112, 106]);
        await p.setProps(dopo);
        expect(p.findAll('[data-testid="riga-compito"]').map((r) => r.text())).not.toContain('F24 Ritenuta — Studio Bianchi');
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    test('se il server rifiuta la risposta, l\'elenco si rilegge da capo: il compito tolto subito torna anche se nel frattempo è arrivata un\'altra lettura (la 983 del registro delle decisioni)', async () => {
        inertia.reload.mockClear();
        const p = monta();
        await p.findAll('[data-testid="riga-compito"]')[2].get('[data-testid="prossima-azione"]').trigger('click');
        await flushPromises();
        (document.body.querySelector('[data-testid="conferma"]') as HTMLElement).click();
        const opzioni = inertia.post.mock.calls.at(-1)![2];
        expect(opzioni.optimistic).toBeTypeOf('function');
        opzioni.onError({ tipo: 'Il compito è già chiuso.' });
        expect(inertia.reload).toHaveBeenCalledWith({ only: ELENCO, reset: ['tasks'] });
    });

    test('passando su una linguetta, una card o «E altri N» la scheda si precarica, con la visita che farà il clic; la scheda in uso no', async () => {
        const p = monta();
        const cache = { cacheFor: '30s', cacheTags: ['action-inbox'] };
        await p.get('[data-stato="scaduti"] span').trigger('mouseover');
        expect(inertia.prefetch).toHaveBeenLastCalledWith('/admin.inbox', { method: 'get', data: { quando: 'scaduti' }, only: ELENCO, reset: ['tasks'] }, cache);
        // La stessa linguetta una volta sola; quella in uso mai.
        await p.get('[data-stato="scaduti"]').trigger('mouseover');
        await p.get('[data-stato="tutti"]').trigger('mouseover');
        expect(inertia.prefetch).toHaveBeenCalledTimes(1);
        await p.get('[data-card-filtro="bonifici"]').trigger('focusin');
        expect(inertia.prefetch.mock.calls.at(-1)![1].data).toEqual({ tipo: 'verifica_pagamento' });
        await p.get('[data-gruppo="avanti"] [data-testid="e-altri"]').trigger('mouseover');
        const precaricata = inertia.prefetch.mock.calls.at(-1)![1];
        expect(precaricata.data).toEqual({ quando: 'in_arrivo' });
        // Il clic fa la stessa visita: gli stessi dati e le stesse prop, e Inertia usa la risposta già arrivata.
        await p.get('[data-gruppo="avanti"] [data-testid="e-altri"]').trigger('click');
        const [, dati, visita] = inertia.get.mock.calls.at(-1)!;
        expect([dati, visita.only, visita.reset]).toEqual([precaricata.data, precaricata.only, precaricata.reset]);
    });

    test('i tre riquadri arrivano con la pagina (la 983 del registro delle decisioni); se mancassero, il titolo e un segnaposto della loro altezza', async () => {
        const p = monta({ grafici: undefined, dove: undefined });
        await caricata();
        expect(p.findAll('[data-testid="riquadro-in-arrivo"]')).toHaveLength(3);
        expect(p.find('[data-testid="grafico-eta"]').exists()).toBe(false);
        expect(p.findAll('[data-testid="dove"]')).toHaveLength(0);
        expect(corpo()).toContain('Da quanto aspettano');
        expect(corpo()).toContain('Dove si accumulano');
        await p.setProps(props());
        await caricata();
        expect(p.findAll('[data-testid="riquadro-in-arrivo"]')).toHaveLength(0);
        expect(p.find('[data-testid="grafico-eta"]').exists()).toBe(true);
        expect(p.findAll('[data-testid="dove"]')).toHaveLength(3);
    });

    test('le card, le linguette e «Le mie» si rileggono da sole ogni minuto, senza la barra in cima; l\'elenco no', () => {
        monta();
        const [intervallo, opzioni] = inertia.poll.mock.calls.at(-1)!;
        expect(intervallo).toBe(60_000);
        expect(opzioni()).toEqual(expect.objectContaining({ only: ['counts', 'schede', 'le_mie'], showProgress: false }));
    });

    test('un filtro annulla la lettura del minuto ancora in viaggio, che porterebbe i numeri delle linguette con i filtri di prima (la 983 del registro delle decisioni)', async () => {
        const p = monta();
        const opzioni = inertia.poll.mock.calls.at(-1)![1];
        const minuto = { cancel: vi.fn() };
        const giro = opzioni();
        giro.onCancelToken(minuto);
        await p.get('[data-stato="scaduti"]').trigger('click');
        expect(minuto.cancel).toHaveBeenCalledTimes(1);
        // Finita la lettura, un filtro non ha niente da annullare.
        const altro = { cancel: vi.fn() };
        const secondo = opzioni();
        secondo.onCancelToken(altro);
        secondo.onFinish();
        await p.get('[data-card-filtro="bonifici"]').trigger('click');
        expect(altro.cancel).not.toHaveBeenCalled();
    });
});

describe('il gruppo «Da decidere»: le email ferme', () => {
    const ferme = riga(41, { titolo: '4 email ferme dal 30/11', type: 'email_ferme', gruppo: 'da_decidere', fascia: 'da_decidere', giorno: '2026-11-16', giorni: -1,
        azione: { testo: 'Scegli quali mandare', url: '/admin/inbox?condominio_id=2&email_ferme=2' } });

    test('è il primo gruppo, con il suo titolo; la data è «dal …», mai rossa; «E altri N» apre il tipo', async () => {
        const p = monta({ gruppi: { da_decidere: 12, scaduti: 107, segnalazioni: 0, bonifici: 0, da_moderare: 0, avanti: 6 },
            anteprima: [{ gruppo: 'da_decidere', numero: 12, righe: [ferme] }, ...props().anteprima] });

        expect(p.findAll('[data-testid="gruppo"]').map((g) => g.attributes('data-gruppo'))).toEqual(['da_decidere', 'scaduti', 'avanti']);
        expect(p.findAll('[data-testid="titolo-gruppo"]').map((g) => testo(g))).toEqual(['Da decidere 12', 'Più avanti 6']);
        const data = p.findAll('[data-testid="riga-compito"]')[0].get('[data-testid="data"]');
        expect(data.text()).toBe('dal 16/11/2026');
        expect(data.classes()).not.toContain('text-red-600');
        const altri = p.get('[data-gruppo="da_decidere"] [data-testid="e-altri"]');
        expect(testo(altri)).toBe('E altri 11 da decidere');
        await altri.trigger('click');
        expect(inertia.get).toHaveBeenLastCalledWith('/admin.inbox', { tipo: 'email_ferme' }, expect.anything());
    });
});
