// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «N saldi: scegli l'unità» nella schermata di conferma dell'importazione, come la bozza approvata
 * docs/design/beta16_saldo_ambiguo_A_solo_indicato.jpg: il menu di ogni saldo parte vuoto, la consigliata è scritta sotto, «Usa i consigli (K)»
 * c'è solo se K > 0, «Importa» resta spento finché ogni saldo non ha la sua unità. Le props sono come le manda
 * `ImportController::anteprima()`; nomi e cifre inventati.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const put = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/importa-dati/u-1/anteprima', props: { flash: {} } }),
    router: { post: vi.fn(), put: (...a: unknown[]) => put(...a), delete: vi.fn() },
}));
// Il menu finto: mostra il valore scelto e il segnaposto, e al clic sceglie la seconda unità.
vi.mock('@/components/MenuFiltroSelect.vue', async () => ({ default: (await import('./datiDiProva')).MenuFinto }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Anteprima = (await import('./ImportAnteprima.vue')).default;

const STUBS = { AppLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, ImportGuide: { template: '<div />' } };
const MOCKS = { route: (nome: string) => `/${nome}` };

const CANDIDATE = [
    { chiave: '1-A-1', descrizione: 'Palazzina 1 · gruppo A · n. 1', persone: ['ROSSI ELSA'] },
    { chiave: '1-B-1', descrizione: 'Palazzina 1 · gruppo B · n. 1', persone: ['VERDI ANNA'] },
];

function saldo(altro: Record<string, unknown>) {
    return {
        chiave: 'saldi:unita:aaaa', persona: 'VERDI ANNA', unita_del_riparto: '01', importo: '€ 120,00', verso: 'debito',
        candidate: CANDIDATE, consigliata: '1-B-1', compare_in: 1, scelta: null, ...altro,
    };
}

const DUE_SALDI = [
    saldo({}),
    saldo({ chiave: 'saldi:unita:bbbb', persona: 'NERI LUCA', importo: '€ 40,00', verso: 'credito', consigliata: null, compare_in: 0 }),
];

function anteprima(saldi: unknown[], altro: Record<string, unknown> = {}) {
    return {
        lotto: { uuid: 'u-1', stato: 'in_corso' },
        anteprima: {
            condominio: { nome: 'Condominio Esempio', codice_fiscale: null, indirizzo: 'Via Roma 12', esercizio: { etichetta: '2026', dal: '01/01/2026', al: '31/12/2026', solare: true } },
            collisioni: { totale: 0, voci: [] },
            titolarita: { totale: 2, unita_coinvolte: 2, unita_senza_titolare: [], elenco: [] },
            persone: { totale: 2, senza_codice_fiscale: 0, da_dividere: [] },
            unita: { totale: 2, elenco: [] },
            tabelle: [],
            saldi: {
                righe: 2, totale_riferimento: '€ 80,00', somma_righe: '€ 80,00', arrotondamenti: '€ 0,00', scarto: '€ 0,00', quadra: true,
                fonte: 'riparto consuntivo', verificabile: true, da_titolari_cessati: 0, importo_cessati: '€ 0,00',
            },
            totale_record: 14,
        },
        decisioni: {},
        confermabile: false,
        senza_saldi: {
            possibile: true,
            motivi: [{ codice: 'saldi.unita_da_scegliere', motivo: 'Resta da scegliere l\'unità di 2 saldi.', strada: 'Scegli l\'unità di ogni saldo nella schermata di conferma.' }],
            non_entra: [{ cosa: 'Saldi di apertura', dettaglio: '2 posizioni dal riparto consuntivo' }],
        },
        esercizi_aperti: null,
        saldi_da_assegnare: saldi,
        ...altro,
    };
}

let pagina: VueWrapper | null = null;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    put.mockReset();
});

const pulsante = (w: VueWrapper, testo: string) => w.findAll('button').find((b) => b.text().trim().startsWith(testo));
const importa = (w: VueWrapper) => w.find('[data-azione="importa"]');
const monta = (props: unknown) => mount(Anteprima, { props: props as never, global: { stubs: STUBS, mocks: MOCKS } });
/** La pagina con il cassetto dei saldi aperto. */
const montaAperta = async (props: unknown) => {
    const w = monta(props);
    await w.find('[data-gruppo="saldi-da-assegnare"] button[aria-controls]').trigger('click');

    return w;
};

describe('il riquadro dei saldi da assegnare', () => {
    test('i menu partono vuoti, la consigliata è scritta sotto, e «Importa» è spento', async () => {
        pagina = await montaAperta(anteprima(DUE_SALDI));

        const riquadro = pagina.find('[data-gruppo="saldi-da-assegnare"]');
        expect(riquadro.text()).toContain('2 saldi: scegli l\'unità');
        expect(riquadro.text()).toContain('Il riparto porta solo il numero dell\'unità, e con quel numero ce ne sono più d\'una. Dove la persona del saldo compare in una sola, te la consiglio.');
        expect(pagina.findAll('.menu-finto').map((m) => m.attributes('data-valore'))).toEqual(['', '']);
        expect(pagina.findAll('.menu-finto')[0].text()).toContain('Scegli l\'unità…');
        expect(pagina.findAll('.menu-finto')[0].text()).toContain('Palazzina 1 · gruppo A · n. 1, ROSSI ELSA');

        const righe = pagina.findAll('[data-saldo]');
        expect(righe[0].text()).toContain('€ 120,00 a debito · unità 1 del riparto');
        expect(righe[0].find('[data-consiglio] .rounded-md').text()).toBe('consigliata');
        expect(righe[0].find('[data-consiglio]').text()).toContain('Palazzina 1 · gruppo B · n. 1: è l\'unica in cui compare VERDI ANNA.');
        expect(righe[1].text()).toContain('€ 40,00 a credito');
        expect(righe[1].find('[data-consiglio]').text()).toBe('Nessun consiglio: NERI LUCA non compare in nessuna delle due.');

        expect(importa(pagina).attributes('disabled')).toBeDefined();
        expect(pulsante(pagina, 'Importa senza i saldi')?.attributes('disabled')).toBeUndefined();
        expect(pagina.find('[data-titolo-barra]').text()).toBe('Restano 2 cose da decidere.');
        expect(pagina.find('[data-piede]').text()).toContain('Sono solo saldi: puoi anche importare il resto senza.');
        // La scelta non è un file da correggere: niente riquadro rosso, niente «Ricarica i file».
        expect(pagina.find('[data-saldi-motivo]').exists()).toBe(false);
        expect(pagina.findAll('a').map((a) => a.text())).not.toContain('Ricarica i file');
    });

    test('«Usa i consigli (K)» conta i consigli dei saldi senza unità e li chiede al server in una volta', async () => {
        pagina = await montaAperta(anteprima(DUE_SALDI));

        const usa = pulsante(pagina, 'Usa i consigli');
        expect(usa?.text()).toBe('Usa i consigli (1)');
        await usa!.trigger('click');
        expect(put).toHaveBeenCalledWith('/import.decisione', { chiave: 'saldi:consigli', scelta: 'usa' }, expect.anything());
    });

    test('senza consigli da usare il pulsante non c\'è', async () => {
        pagina = await montaAperta(anteprima([DUE_SALDI[1], saldo({ chiave: 'saldi:unita:cccc', scelta: '1-B-1' })]));

        expect(pulsante(pagina, 'Usa i consigli')).toBeUndefined();
    });

    test('la scelta dal menu va al server con la chiave del saldo e l\'unità', async () => {
        pagina = await montaAperta(anteprima(DUE_SALDI));

        await pagina.findAll('.menu-finto')[1].trigger('click');
        expect(put).toHaveBeenCalledWith('/import.decisione', { chiave: 'saldi:unita:bbbb', scelta: '1-B-1' }, expect.anything());
    });

    test('con l\'unità di ogni saldo scelta, «Importa» si accende', async () => {
        pagina = await montaAperta(anteprima(
            [saldo({ scelta: '1-B-1' }), saldo({ chiave: 'saldi:unita:bbbb', persona: null, consigliata: null, compare_in: 0, scelta: '1-A-1' })],
            { confermabile: true, senza_saldi: { possibile: false, motivi: [], non_entra: [] } },
        ));

        expect(pagina.findAll('.menu-finto').map((m) => m.attributes('data-valore'))).toEqual(['1-B-1', '1-A-1']);
        expect(pagina.findAll('[data-saldo]')[1].find('[data-consiglio]').text()).toBe('Nessun consiglio: il saldo non è intestato a una persona.');
        expect(importa(pagina).attributes('disabled')).toBeUndefined();
    });

    test('un saldo solo: «1 saldo: scegli l\'unità»; tre candidate: «nessuna delle tre»', async () => {
        const tre = [...CANDIDATE, { chiave: '2-0-1', descrizione: 'Palazzina 2 · n. 1', persone: [] }];
        pagina = await montaAperta(anteprima([saldo({ persona: 'NERI LUCA', consigliata: null, compare_in: 0, candidate: tre })]));

        expect(pagina.find('[data-gruppo="saldi-da-assegnare"]').text()).toContain('1 saldo: scegli l\'unità');
        expect(pagina.find('[data-consiglio]').text()).toBe('Nessun consiglio: NERI LUCA non compare in nessuna delle tre.');
        expect(pagina.find('.menu-finto').text()).toContain('Palazzina 2 · n. 1, nessuna persona');
    });

    test('il saldo di un titolare cessato dice «Titolare cessato» e la riga del riparto, per ritrovarlo', async () => {
        pagina = await montaAperta(anteprima([saldo({ persona: null, cessato: true, riga: 14, consigliata: null, compare_in: 0 })]));

        expect(pagina.find('[data-saldo]').text()).toContain('Titolare cessato');
        expect(pagina.find('[data-saldo]').text()).toContain('unità 1 del riparto, riga 14');
        expect(pagina.find('[data-consiglio]').text()).toContain('titolare cessato');
    });

    test('senza saldi da assegnare il riquadro non c\'è', () => {
        pagina = monta(anteprima([], { confermabile: true, senza_saldi: { possibile: false, motivi: [], non_entra: [] } }));

        expect(pagina.find('[data-gruppo="saldi-da-assegnare"]').exists()).toBe(false);
    });
});
