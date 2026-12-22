// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Che cosa mandano al server le cinque pagine dell'importazione: la rotta, i dati, la posizione della pagina conservata. Il disegno nuovo non le
 * cambia: i comandi si cercano per la parola scritta sopra, non per il posto in cui stanno. La conferma e «Importa senza i saldi» sono in
 * `confermaUnaVolta.test.ts` e `confermaChiusa.test.ts`.
 */
import { reactive } from 'vue';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils';
import { aMeta, collisione, conferma, controllo, DESTINAZIONE, esito, hub, riconoscimento, rigaEsito, rotta, SALDO, STUBS, unFile, verifica } from './datiDiProva';

const put = vi.fn();
const elimina = vi.fn();
/** I moduli di `useForm`, nell'ordine in cui la pagina li crea: finti, ma reattivi e con i metodi veri. */
let moduli: Record<string, any>[] = [];
const postDelModulo = vi.fn();
const eliminaDelModulo = vi.fn();

function moduloFinto(dati: Record<string, unknown>) {
    const m: Record<string, any> = reactive({
        ...dati, errors: {}, processing: false, progress: null,
        post: (...a: unknown[]) => postDelModulo(...a),
        delete: (...a: unknown[]) => eliminaDelModulo(...a),
        clearErrors: (...quali: string[]) => { m.errors = quali.length ? Object.fromEntries(Object.entries(m.errors).filter(([k]) => !quali.includes(k))) : {}; return m; },
        setError: (k: string | Record<string, string>, v?: string) => { m.errors = { ...m.errors, ...(typeof k === 'string' ? { [k]: v } : k) }; return m; },
        reset: () => { Object.assign(m, dati); return m; },
        transform: () => m,
    });
    moduli.push(m);

    return m;
}

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/importa-dati/u-1', props: { flash: {} } }),
    useForm: (dati: Record<string, unknown>) => moduloFinto(dati),
    router: { post: vi.fn(), put: (...a: unknown[]) => put(...a), delete: (...a: unknown[]) => elimina(...a), replace: vi.fn() },
}));
vi.mock('@/components/MenuFiltroSelect.vue', async () => ({ default: (await import('./datiDiProva')).MenuFinto }));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Hub = (await import('./ImportHub.vue')).default;
const Riconoscimento = (await import('./ImportRiconoscimento.vue')).default;
const Verifica = (await import('./ImportVerifica.vue')).default;
const Anteprima = (await import('./ImportAnteprima.vue')).default;
const Esito = (await import('./ImportEsito.vue')).default;

let pagina: VueWrapper | null = null;
const monta = (componente: unknown, props: unknown) => {
    pagina = mount(componente as never, { props: props as never, global: { stubs: STUBS, mocks: { route: rotta } } });

    return pagina;
};
beforeEach(() => { moduli = []; });
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    [put, elimina, postDelModulo, eliminaDelModulo].forEach((f) => f.mockReset());
});

const parola = (e: DOMWrapper<Element>) => e.text().replace(/\s+/g, ' ').trim();
const pulsanti = (w: VueWrapper, testo: string) => w.findAll('button').filter((b) => parola(b).startsWith(testo));
const pulsante = (w: VueWrapper, testo: string) => pulsanti(w, testo)[0];
const link = (w: VueWrapper, testo: string) => w.findAll('a').find((a) => parola(a).startsWith(testo));
const FERMA_LA_PAGINA = expect.objectContaining({ preserveScroll: true });

describe('I file', () => {
    const scegli = async (w: VueWrapper, file: File[]) => {
        const campo = w.find('input[type="file"]');
        Object.defineProperty(campo.element, 'files', { value: file, configurable: true });
        await campo.trigger('change');
    };

    test('il campo accetta più file e solo i formati che manda il server', () => {
        const campo = monta(Hub, hub()).find('input[type="file"]');
        expect(campo.attributes('multiple')).toBeDefined();
        expect(campo.attributes('accept')).toBe('.xls,.xlsx,.csv');
    });

    test('i file scelti in due volte si sommano, e «Carica 3 file» li manda tutti insieme come file', async () => {
        const w = monta(Hub, hub());
        await scegli(w, [new File(['a'], 'a.xls'), new File(['b'], 'b.xls')]);
        await scegli(w, [new File(['c'], 'c.csv')]);

        await pulsante(w, 'Carica 3 file')!.trigger('click');
        expect(postDelModulo).toHaveBeenCalledWith('/import.store', expect.objectContaining({ forceFormData: true }));
        expect(moduli.find((m) => 'file' in m)!.file.map((f: File) => f.name)).toEqual(['a.xls', 'b.xls', 'c.csv']);
    });

    test('trascinati nel riquadro entrano come quelli scelti', async () => {
        const w = monta(Hub, hub());
        const zona = w.find('.border-dashed');
        await zona.trigger('drop', { dataTransfer: { files: [new File(['a'], 'a.xls')] } });
        expect(w.text()).toContain('a.xls');
    });

    test('«Scarta» chiede prima conferma, e «Sì, scartala» scarta quella riga e non un\'altra', async () => {
        const w = monta(Hub, hub({ interrotte: [aMeta(), aMeta({ uuid: 'u-b', condominio: null, file_nomi: ['x.xls', 'y.xls', 'z.xls'], ha_scritto: false })] }));
        expect(w.text()).toContain('x.xls, y.xls e altri 1');
        expect(link(w, 'Riprendi')!.attributes('href')).toBe('/import/u-a/riconoscimento');

        await pulsanti(w, 'Scarta')[1].trigger('click');
        expect(eliminaDelModulo).not.toHaveBeenCalled();
        expect(w.text()).toContain('Niente è ancora entrato in archivio');
        expect(w.text()).not.toContain('Quello che è già entrato in archivio resta');

        await pulsante(w, 'Sì, scartala')!.trigger('click');
        expect(eliminaDelModulo).toHaveBeenCalledTimes(1);
        expect(eliminaDelModulo.mock.calls[0][0]).toBe('/import.scarta/u-b');
    });

    test('di un\'importazione che ha già scritto qualcosa la conferma lo dice; «Lascia stare» torna indietro', async () => {
        const w = monta(Hub, hub({ interrotte: [aMeta()] }));
        await pulsante(w, 'Scarta')!.trigger('click');
        expect(w.text().replace(/\s+/g, ' ')).toContain('Quello che è già entrato in archivio resta');
        await pulsante(w, 'Lascia stare')!.trigger('click');
        expect(pulsante(w, 'Sì, scartala')).toBeUndefined();
        expect(eliminaDelModulo).not.toHaveBeenCalled();
    });

    test('le altre due strade: il modello da scaricare e il condominio da creare', () => {
        const w = monta(Hub, hub());
        expect(link(w, 'Scarica il modello')!.attributes('href')).toBe('/import.modello');
        expect(link(w, 'Scarica il modello')!.attributes('download')).toBeDefined();
        expect(link(w, 'Crea un condominio')!.attributes('href')).toBe('/condomini.create');
    });
});

describe('Riconoscimento', () => {
    test('il tipo scelto dal menu va al server per quel file, e la pagina resta dov\'è', async () => {
        const w = monta(Riconoscimento, riconoscimento([unFile(), unFile({ id: 8, nome: 'b.xls', tipo: null, produce: null, importabile: false, confidenza: null, fiducia: 'nessuna' })]));
        await w.findAll('.menu-finto')[1].trigger('click');
        expect(put).toHaveBeenCalledWith('/import.file.tipo/u-1/8', { report_type: 'riparto_consuntivo' }, FERMA_LA_PAGINA);
    });

    test('«Escludi» toglie quel file, e la pagina resta dov\'è', async () => {
        const w = monta(Riconoscimento, riconoscimento([unFile(), unFile({ id: 8, nome: 'b.xls' })]));
        await pulsanti(w, 'Escludi')[1].trigger('click');
        expect(elimina).toHaveBeenCalledWith('/import.file.escludi/u-1/8', FERMA_LA_PAGINA);
    });

    test('il pulsante avanti apre la verifica e dice quanti file si usano', () => {
        const w = monta(Riconoscimento, riconoscimento([unFile(), unFile({ id: 8, tipo: 'elenco_attivita', importabile: false })]));
        expect(link(w, 'Verifica 1 file')!.attributes('href')).toBe('/import.verifica/u-1');
    });
});

describe('Verifica', () => {
    test('il condominio scelto va al server come numero, e la pagina resta dov\'è', async () => {
        const w = monta(Verifica, verifica({ destinazione: DESTINAZIONE, confermabile: false, senza_errori: false }));
        expect(pulsante(w, 'Usa questo condominio')!.attributes('disabled')).toBeDefined();
        await w.find('.menu-finto').trigger('click');
        expect(w.text().replace(/\s+/g, ' ')).toContain('Esercizio 2025/2026');
        await pulsante(w, 'Usa questo condominio')!.trigger('click');
        expect(put).toHaveBeenCalledWith('/import.destinazione/u-1', { condominio_id: 9 }, FERMA_LA_PAGINA);
    });

    test('un condominio senza esercizio aperto: la frase che dice perché non entra niente', async () => {
        const w = monta(Verifica, verifica({ destinazione: { ...DESTINAZIONE, esercizio_aperto: {} }, senza_errori: false }));
        await w.find('.menu-finto').trigger('click');
        expect(w.text().replace(/\s+/g, ' ')).toContain('non ha un esercizio aperto');
    });

    test('senza permesso, e senza condomìni in archivio, non c\'è niente da scegliere e si dice perché', () => {
        const senza = monta(Verifica, verifica({ destinazione: { ...DESTINAZIONE, condomini: [], senza_permesso: true }, senza_errori: false }));
        expect(senza.find('.menu-finto').exists()).toBe(false);
        expect(senza.text()).toContain('Modifica condomini');
        senza.unmount();
        const vuoto = monta(Verifica, verifica({ destinazione: { ...DESTINAZIONE, condomini: [] }, senza_errori: false }));
        expect(vuoto.find('.menu-finto').exists()).toBe(false);
        expect(vuoto.text().replace(/\s+/g, ' ')).toContain('Non hai ancora nessun condominio in archivio');
    });

    test('«Vedi cosa entrerà» è un collegamento senza errori, spento con gli errori; «Indietro» torna al riconoscimento', () => {
        const pronta = monta(Verifica, verifica());
        expect(link(pronta, 'Vedi cosa entrerà')!.attributes('href')).toBe('/import.anteprima/u-1');
        expect(link(pronta, 'Indietro')!.attributes('href')).toBe('/import.riconoscimento/u-1');
        pronta.unmount();
        const conErrori = monta(Verifica, verifica({ senza_errori: false, confermabile: false }));
        expect(link(conErrori, 'Vedi cosa entrerà')).toBeUndefined();
        expect(pulsante(conErrori, 'Vedi cosa entrerà')!.attributes('disabled')).toBeDefined();
    });
});

describe('Conferma', () => {
    const CODICE = collisione({ chiave_decisione: 'soggetti:BNC', nome: 'BIANCHI PAOLO', esistente: 'BIANCHI PAOLO', motivo: 'codice_fiscale' });
    const DOPPIO = { chiave: 'k1', nome: 'UGO / ELSA', pezzi: ['UGO', 'ELSA'] };
    const voci = (...v: unknown[]) => ({ collisioni: { totale: v.length, voci: v } });
    const nomi = (da_dividere: unknown[], divisi: unknown[] = []) => ({ persone: { totale: 2, senza_codice_fiscale: 0, da_dividere, divisi } });
    const apri = (w: VueWrapper, gruppo: string) => w.find(`[data-gruppo="${gruppo}"] button[aria-controls]`).trigger('click');
    const scelte = (w: VueWrapper) => w.findAll('[data-decisione] button').map((b) => [parola(b), b.attributes('aria-pressed')]);
    const importa = (w: VueWrapper) => w.find('[data-azione="importa"]');
    /** Il server ha risposto: la richiesta è finita. */
    const risponde = async (w: VueWrapper, quale = -1) => { put.mock.calls.at(quale)![2].onFinish(); await w.vm.$nextTick(); };
    /** Che cosa è partito per il server, una richiesta per riga. */
    const partite = () => put.mock.calls.map((c) => `${c[1].chiave}=${c[1].scelta}`);

    test('«Unisci» e «Lascia com\'è» mandano la scelta di quella voce; presa una, si cambia premendo l\'altra', async () => {
        const w = monta(Anteprima, conferma(voci(collisione())));
        await apri(w, 'esistenti');
        expect(scelte(w)).toEqual([['Unisci', 'false'], ['Lascia com\'è', 'false']]);
        await pulsante(w, 'Unisci')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'soggetti:rossi mario', scelta: 'unisci' }, FERMA_LA_PAGINA);
        w.unmount();

        const decisa = monta(Anteprima, conferma(voci(collisione()), { decisioni: { 'soggetti:rossi mario': 'unisci' } }));
        await apri(decisa, 'esistenti');
        expect(scelte(decisa)).toEqual([['Unisci', 'true'], ['Lascia com\'è', 'false']]);
        put.mockReset();
        await pulsante(decisa, 'Unisci')!.trigger('click');
        expect(put, 'la scelta già presa non si rimanda').not.toHaveBeenCalled();
        await pulsante(decisa, 'Lascia com\'è')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'soggetti:rossi mario', scelta: 'salta' }, FERMA_LA_PAGINA);
    });

    test('la scelta si vede subito, e le altre partono una alla volta: due richieste insieme ne perderebbero una', async () => {
        const w = monta(Anteprima, conferma(voci(collisione(), CODICE)));
        await apri(w, 'esistenti');
        await w.findAll('[data-decisa=""]')[0].find('button').trigger('click');
        await w.findAll('[data-decisa=""]')[0].find('button').trigger('click');
        expect(parola(w.find('[data-titolo-barra]')), 'decise tutte e due, prima della risposta').toBe('Tutto deciso: puoi importare.');
        expect(partite()).toEqual(['soggetti:rossi mario=unisci']);
        expect(importa(w).attributes('disabled'), 'aspetta che le scelte siano arrivate').toBeDefined();

        await w.setProps({ decisioni: { 'soggetti:rossi mario': 'unisci' } } as never);
        await risponde(w);
        expect(partite()).toEqual(['soggetti:rossi mario=unisci', 'soggetti:BNC=unisci']);
        expect(importa(w).attributes('disabled')).toBeDefined();

        await w.setProps({ decisioni: { 'soggetti:rossi mario': 'unisci', 'soggetti:BNC': 'unisci' } } as never);
        await risponde(w);
        expect(importa(w).attributes('disabled')).toBeUndefined();
        expect(put).toHaveBeenCalledTimes(2);
    });

    test('se il server non prende la scelta, la voce torna da decidere', async () => {
        const w = monta(Anteprima, conferma(voci(collisione())));
        await apri(w, 'esistenti');
        await pulsante(w, 'Unisci')!.trigger('click');
        await risponde(w);
        expect(scelte(w)).toEqual([['Unisci', 'false'], ['Lascia com\'è', 'false']]);
        expect(importa(w).attributes('disabled')).toBeDefined();
    });

    test('«Unisci i 2 con lo stesso codice fiscale» li chiede al server in una volta, e non conta chi ha solo lo stesso nome', async () => {
        const altro = { ...CODICE, chiave_decisione: 'soggetti:CNT', nome: 'CONTI STEFANO', esistente: 'CONTI STEFANO' };
        const w = monta(Anteprima, conferma(voci(collisione(), CODICE, altro)));
        await apri(w, 'esistenti');
        await pulsante(w, 'Unisci i 2 con lo stesso codice fiscale')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'tutti:stesso-codice-fiscale', scelta: 'unisci' }, FERMA_LA_PAGINA);
        w.unmount();

        // Con uno solo basta il suo «Unisci».
        const uno = monta(Anteprima, conferma(voci(collisione(), CODICE)));
        await apri(uno, 'esistenti');
        expect(pulsante(uno, 'Unisci i ')).toBeUndefined();
        uno.unmount();
        // Il condominio con lo stesso codice fiscale non si conta (decisione 1445 (3)): si decide sulla sua riga. Il pulsante tocca solo le
        // persone, e c'è anche con il filtro delle persone.
        const conCondominio = monta(Anteprima, conferma(voci({ ...CODICE, chiave_decisione: 'condominio:1', cosa: 'condominio' }, CODICE, altro)));
        await apri(conCondominio, 'esistenti');
        expect(pulsante(conCondominio, 'Unisci i 3')).toBeUndefined();
        expect(pulsante(conCondominio, 'Unisci i 2 con lo stesso codice fiscale')).toBeDefined();
        await conCondominio.find('[data-card-filtro="persone"]').trigger('click');
        expect(conCondominio.findAll('[data-decisione]')).toHaveLength(2);
        expect(pulsante(conCondominio, 'Unisci i 2 con lo stesso codice fiscale')).toBeDefined();
        conCondominio.unmount();
        // Il condominio e una persona sola: niente pulsante, il condominio resta sulla sua riga.
        const unaPersona = monta(Anteprima, conferma(voci({ ...CODICE, chiave_decisione: 'condominio:1', cosa: 'condominio' }, CODICE)));
        await apri(unaPersona, 'esistenti');
        expect(pulsante(unaPersona, 'Unisci i ')).toBeUndefined();
    });

    test('un esercizio che c\'è già dice «Usa quello che c\'è già», non «Lascia com\'è»', async () => {
        const w = monta(Anteprima, conferma(voci(collisione({ cosa: 'esercizio', motivo: 'periodo', scelte: ['salta'] }))));
        await apri(w, 'esistenti');
        expect(scelte(w)).toEqual([['Usa quello che c\'è già', 'false']]);
        expect(w.find('[data-decisione]').text()).toContain('con lo stesso periodo');
    });

    test('il nome doppio: «Dividi in due» o «Lascia com\'è», e anche quello già diviso si può rimettere insieme', async () => {
        const w = monta(Anteprima, conferma(nomi([DOPPIO])));
        await apri(w, 'doppi');
        expect(w.find('[data-decisione]').text()).toContain('Dividendo nascono UGO e ELSA.');
        expect(importa(w).attributes('disabled')).toBeDefined();
        await pulsante(w, 'Dividi in due')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'soggetto:k1', scelta: 'dividi' }, FERMA_LA_PAGINA);
        w.unmount();

        // Diviso, nel file non c'è più: il server lo rimanda in `divisi`.
        const diviso = monta(Anteprima, conferma(nomi([], [DOPPIO]), { decisioni: { 'soggetto:k1': 'dividi' } }));
        expect(importa(diviso).attributes('disabled')).toBeUndefined();
        await apri(diviso, 'doppi');
        expect(scelte(diviso)).toEqual([['Dividi in due', 'true'], ['Lascia com\'è', 'false']]);
        await pulsante(diviso, 'Lascia com\'è')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'soggetto:k1', scelta: 'lascia' }, FERMA_LA_PAGINA);
    });

    test('«Dividili tutti» li divide insieme; cambiando idea su uno la riga resta al suo posto', async () => {
        const altro = { chiave: 'k2', nome: 'ADA / IVO', pezzi: ['ADA', 'IVO'] };
        const w = monta(Anteprima, conferma(nomi([DOPPIO, altro])));
        await apri(w, 'doppi');
        await pulsante(w, 'Dividili tutti')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'tutti:nomi-doppi', scelta: 'dividi' }, FERMA_LA_PAGINA);
        w.unmount();

        const righe = (x: VueWrapper) => x.findAll('[data-decisione]').map((r) => r.find('.font-semibold').text());
        const divisi = monta(Anteprima, conferma(nomi([], [altro, DOPPIO]), { decisioni: { 'soggetto:k1': 'dividi', 'soggetto:k2': 'dividi' } }));
        await apri(divisi, 'doppi');
        expect(righe(divisi)).toEqual(['ADA / IVO', 'UGO / ELSA']);
        await divisi.setProps(conferma(nomi([altro], [DOPPIO]), { decisioni: { 'soggetto:k1': 'dividi', 'soggetto:k2': 'lascia' } }) as never);
        expect(righe(divisi)).toEqual(['ADA / IVO', 'UGO / ELSA']);
    });

    test('un saldo senza unità: il menu manda l\'unità, «Usa i consigli» li prende insieme, «Importa» aspetta', async () => {
        const w = monta(Anteprima, conferma({}, { saldi_da_assegnare: [SALDO] }));
        await apri(w, 'saldi-da-assegnare');
        await pulsante(w, 'Usa i consigli (1)')!.trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'saldi:consigli', scelta: 'usa' }, FERMA_LA_PAGINA);
        await risponde(w);
        expect(importa(w).attributes('disabled')).toBeDefined();
        await w.find('.menu-finto').trigger('click');
        expect(put).toHaveBeenLastCalledWith('/import.decisione/u-1', { chiave: 'saldi:unita:aaaa', scelta: '1-B-1' }, FERMA_LA_PAGINA);
    });
});

describe('Esito', () => {
    test('la barra: il condominio, i controlli, un\'altra importazione, il rapporto', () => {
        const w = monta(Esito, esito(undefined, { controlli: [controllo('soggetto.cf_mancante', ['«ROSSI» non ha il codice fiscale.']), controllo('tabella.parziale', ['«Scale» riguarda 4 unità su 8.'], { stato: 'nota' })] }));
        expect(link(w, 'Vai al condominio')!.attributes('href')).toBe('/c/1');
        expect(link(w, 'Da controllare (1)')!.attributes('href')).toBe('/c/1/controlli');
        expect(link(w, 'Importa un altro condominio')!.attributes('href')).toBe('/import.index');
        expect(link(w, 'Rapporto (PDF)')!.attributes('href')).toBe('/import/u-1/rapporto');
        expect(link(w, 'Riprendi')).toBeUndefined();
    });

    test('un\'importazione interrotta si riprende da qui, nella pagina che dice il server, come dalla prima pagina', () => {
        const w = monta(Esito, esito([rigaEsito('condominio', 'Condominio'), rigaEsito('unita', 'Unità immobiliari', { creati: 0, riuscito: false })], {}, { stato: 'parziale' }));
        expect(link(w, 'Riprendi')!.attributes('href')).toBe('/import/u-1/riconoscimento');
    });

    test('tornando indietro dopo averla annullata: dice che il condominio non c\'è più, e non propone di riprenderla', () => {
        const w = monta(Esito, esito(undefined, { annullamento: { possibile: false, motivo: 'Non ha ancora scritto niente.', aiuto: 'Si scarta.', impedimenti: {}, conteggi: {}, condominio: null } }, {
            stato: 'annullato', condominio: null, condominio_id: null, url_condominio: null, url_controlli: null, url_piano_conti: null, url_saldi: null,
        }));
        expect(w.find('[data-testid="esito"]').text()).toContain('Importazione annullata');
        expect(w.find('[data-testid="esito"]').text()).toContain('Il condominio non è più in archivio');
        expect(w.text()).toContain('Cosa era entrato');
        expect(link(w, 'Riprendi')).toBeUndefined();
        expect(pulsante(w, 'Annulla l\'importazione')).toBeUndefined();
        expect(w.find('[data-testid="non-si-annulla"]').exists()).toBe(false);
    });

    test('annullare chiede prima conferma in una finestra, con i numeri; «Lascia stare» non fa niente', async () => {
        const w = monta(Esito, esito());
        const finestra = () => document.body.querySelector('[role="alertdialog"]');
        const premi = async (testo: string) => {
            ([...finestra()!.querySelectorAll('button')].find((b) => b.textContent!.includes(testo)) as HTMLElement).click();
            await flushPromises();
        };
        expect(finestra()).toBeNull();
        await pulsante(w, 'Annulla l\'importazione')!.trigger('click');
        await flushPromises();
        const testo = finestra()!.textContent!.replace(/\s+/g, ' ');
        expect(testo).toContain('Sparisce «Condominio Esempio», con:');
        expect(testo).toContain('• 1 esercizio');
        expect(testo).toContain('• 31 persone');
        expect(testo).toContain('Non si torna indietro');
        await premi('Lascia stare');
        expect(eliminaDelModulo).not.toHaveBeenCalled();

        await pulsante(w, 'Annulla l\'importazione')!.trigger('click');
        await flushPromises();
        await premi('Annulla l\'importazione');
        expect(eliminaDelModulo).toHaveBeenCalledTimes(1);
        expect(eliminaDelModulo.mock.calls[0][0]).toBe('/import.annulla/u-1');
    });

    test('quando non si può annullare: una riga, e aprendola il motivo e che cosa lo impedisce, senza pulsante', async () => {
        const w = monta(Esito, esito(undefined, { annullamento: { possibile: false, motivo: 'Non si può più annullare.', aiuto: 'Qualcuno ci ha lavorato.', impedimenti: { casse: 2 }, conteggi: {}, condominio: 'C' } }));
        expect(pulsante(w, 'Annulla l\'importazione')).toBeUndefined();
        expect(w.text()).not.toContain('Qualcuno ci ha lavorato.');
        await pulsante(w, 'Non si può annullare: perché?')!.trigger('click');
        const testo = w.find('[data-testid="non-si-annulla"]').text().replace(/\s+/g, ' ');
        expect(testo).toContain('Non si può più annullare.');
        expect(testo).toContain('Qualcuno ci ha lavorato.');
        expect(testo).toContain('casse: 2');
    });

    test('i saldi lasciati fuori portano alla pagina dove si scrivono', async () => {
        const w = monta(Esito, esito([{
            ...rigaEsito('saldi', 'Saldi'), creati: 0, riuscito: false, saltato: true, per_scelta: true,
            prerequisiti_mancanti: [{ codice: 'saldi.non_importati_per_scelta', cosa_manca: 'I saldi di apertura non li ho importati.', rimedio: 'I saldi li scrivi tu.' }],
        }]));
        await pulsante(w, 'vedi perché')!.trigger('click');
        expect(link(w, 'Vai ai saldi')!.attributes('href')).toBe('/c/1/saldi');
    });

    test('ogni cosa da controllare porta dove si sistema', async () => {
        const w = monta(Esito, esito([rigaEsito('titolarita', 'Titolarità')], {
            controlli: [controllo('titolarita.unita_senza_titolare', ['5 unità sono rimaste senza un titolare di diritto reale.'], { rimaste: 5, destinazione: { etichetta: 'Assegna i titolari', url: '/c/1/immobili' } })],
        }));
        await pulsante(w, '1 da controllare')!.trigger('click');
        expect(link(w, 'Assegna i titolari')!.attributes('href')).toBe('/c/1/immobili');
    });
});
