// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo incasso rate» aperto da «Registra l'incasso» di una segnalazione di più rate dal portale (1.13.0-beta.6, Coda 1054, bozza della cifra
 * unica, pannello E). Il collegamento porta tutte le rate segnate dal condòmino (`prefill_rate_ids`, le rate padre nell'ordine della scadenza) e la
 * prima in `prefill_rata_id`.
 *
 * Il caso: Mario Rossi, int. 8 e box 12, il 20/01/2027 segnala un bonifico di € 200,00 per la rata 1 dell'ordinaria (int. 8 € 100,00 e box 12
 * € 20,00, una riga sola nel modulo, come la manda il server) e la R3 del riscaldamento (€ 80,00). Ha anche la rata 2 dei lavori (€ 250,00, entro il
 * 15/02), che non ha segnato. Prima il modulo copriva una rata sola e metteva il resto nella parte in più; ora copre proprio le rate scelte, anche se
 * ce n'è una più vecchia che Rossi ha tolto. Con una rata sola nel collegamento la pagina fa come prima.
 *
 * Il denaro qui è in EURO decimali, come lo manda il server al modulo.
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const server = vi.hoisted(() => ({ rate: [] as any[] }));

vi.mock('axios', () => ({
    default: { get: vi.fn(async () => ({ data: { rate: server.rate } })) },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({
        props: { auth: { user: { roles: ['amministratore'], permissions: [] } } },
    }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;

const mocks = { route: (name: string) => `/${name}` };

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const ROSSI = 5;
const ORDINARIA = { id: 4, nome: 'Ordinaria 2027', tipo: 'ordinaria' };
const RISCALDAMENTO = { id: 5, nome: 'Riscaldamento 2026-2027', tipo: 'ordinaria' };
const LAVORI = { id: 6, nome: 'Lavori facciata 2026', tipo: 'straordinaria' };

/** Una riga del modulo come la manda il server: una per rata, con le quote della persona in `dettaglio_quote`. */
function riga(id: number, rataPadre: number, descrizione: string, scadenza: string, scaduta: boolean, gestione: { id: number; nome: string },
    quote: Array<{ unita: string; residuo: number }>) {
    const residuo = quote.reduce((s, q) => s + q.residuo, 0);

    return {
        id,
        rata_padre_id: rataPadre,
        descrizione,
        residuo,
        importo_totale: Math.max(0, residuo),
        scadenza_human: scadenza,
        scaduta,
        pregresso: false,
        gestione_id: gestione.id,
        gestione: gestione.nome,
        intestatario: 'Rossi Mario',
        intestatari_full: 'Rossi Mario',
        unita: quote.map(q => q.unita).join(', '),
        tipologia: 'Aggregato',
        is_credito: residuo < 0,
        is_emitted: true,
        is_published: true,
        dettaglio_quote: quote.map(q => ({
            unita: q.unita,
            anagrafica: 'Rossi Mario',
            anagrafica_id: ROSSI,
            ruolo: 'P',
            residuo: q.residuo,
            residuo_originale: q.residuo,
            is_credito: q.residuo < 0,
            componente_saldo: q.residuo < 0 ? q.residuo : 0,
            componente_spesa: q.residuo > 0 ? q.residuo : 0,
        })),
    };
}

// La rata 0 dell'ordinaria, scaduta e più vecchia di tutte: Rossi non l'ha segnata.
const RATA_0 = riga(700, 80, 'Rata n.0', '31/12/2026', true, ORDINARIA, [{ unita: 'Int. 8', residuo: 30 }]);
const RATA_1 = riga(701, 81, 'Rata n.1', '31/01/2027', false, ORDINARIA, [{ unita: 'Int. 8', residuo: 100 }, { unita: 'Box 12', residuo: 20 }]);
const RATA_R3 = riga(702, 82, 'Rata n.3', '31/01/2027', false, RISCALDAMENTO, [{ unita: 'Int. 8', residuo: 80 }]);
const RATA_F2 = riga(703, 83, 'Rata n.2', '15/02/2027', false, LAVORI, [{ unita: 'Int. 8', residuo: 250 }]);
// € 50,00 a credito sull'ordinaria (uno strapagamento della gestione) e € 40,00 sui lavori.
const CREDITO_ORDINARIA = riga(704, 79, 'Rata n.0', '01/01/2027', false, ORDINARIA, [{ unita: 'Int. 8', residuo: -50 }]);
const CREDITO_LAVORI = riga(705, 78, 'Rata n.1', '15/12/2026', false, LAVORI, [{ unita: 'Int. 8', residuo: -40 }]);

async function apri(rate: any[], query: string) {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo${query}`);

    const wrapper = mount(IncassoRateNew, {
        props: {
            condominio: { id: 28, nome: 'Via Roma 12' },
            risorse: [{ id: 2, nome: 'Intesa Sanpaolo', tipo: 'banca' }],
            condomini: [{ id: ROSSI, nome: 'Rossi Mario' }],
            immobili: [{ id: 1, interno: '8', descrizione: 'Interno 8' }],
            gestioni: [ORDINARIA, RISCALDAMENTO, LAVORI],
        },
        global: { stubs, mocks },
    });

    await flushPromises();
    await flushPromises();

    return wrapper;
}

/** Quanto il modulo manda per ogni riga, in centesimi interi: le righe a zero non partono. */
function righeMandate(wrapper: any): Record<number, number> {
    return Object.fromEntries((wrapper.vm as any).form.dettaglio_pagamenti.map((p: any) => [p.rata_id, Math.round(p.importo * 100)]));
}

const eccedenza = (wrapper: any) => Math.round(Number((wrapper.vm as any).form.eccedenza) * 100);

const LINK_DUE_RATE = `?prefill_anagrafica_id=${ROSSI}&related_task_id=77&prefill_rata_id=81&prefill_rate_ids=81,82`;

describe('la segnalazione di più rate dal portale apre il modulo con le rate scelte', () => {
    test('€ 200,00 per la rata 1 e la R3: le due righe sono coperte, i lavori restano a zero, niente parte in più', async () => {
        const wrapper = await apri([RATA_1, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=200`);

        expect(righeMandate(wrapper)).toEqual({ 701: 12000, 702: 8000 });
        expect(eccedenza(wrapper)).toBe(0);
    });

    test('la rata 0 più vecchia che Rossi non ha segnato resta a zero', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=200`);

        expect(righeMandate(wrapper)).toEqual({ 701: 12000, 702: 8000 });
        expect(eccedenza(wrapper)).toBe(0);
    });

    test('se arrivano più soldi delle rate scelte, il resto è parte in più e non va sui lavori né sulla rata 0', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=230`);

        expect(righeMandate(wrapper)).toEqual({ 701: 12000, 702: 8000 });
        expect(eccedenza(wrapper)).toBe(3000);
    });

    test('se lo studio registra € 150,00, la rata 1 (la prima della lista) è coperta e la R3 per il resto; la rata 0 resta a zero', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=150`);

        expect(righeMandate(wrapper)).toEqual({ 701: 12000, 702: 3000 });
        expect(eccedenza(wrapper)).toBe(0);
    });

    test('con € 50,00 di credito sull\'ordinaria chiesto dal condòmino e € 150,00 in banca: il credito dell\'ordinaria entra, quello dei lavori no', async () => {
        const wrapper = await apri([CREDITO_LAVORI, CREDITO_ORDINARIA, RATA_1, RATA_R3, RATA_F2],
            `${LINK_DUE_RATE}&prefill_importo=150&intent_usa_credito=true`);

        expect(righeMandate(wrapper)).toEqual({ 704: -5000, 701: 12000, 702: 8000 });
        expect(eccedenza(wrapper)).toBe(0);
    });

    test('la rata 1 pagata nel frattempo: il modulo copre la sola R3, e «indicata da chi ha versato» vale perché una delle rate segnalate riceve denaro', async () => {
        const wrapper = await apri([RATA_0, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=80`);

        expect(righeMandate(wrapper)).toEqual({ 702: 8000 });
        expect((wrapper.vm as any).form.imputazione_scelta).toBe('indicata_dal_versante');
    });

    test('cambiare persona spegne tutte le rate del collegamento', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `${LINK_DUE_RATE}&prefill_importo=200`);

        (wrapper.vm as any).form.pagante_id = 6;
        await flushPromises();
        (wrapper.vm as any).form.pagante_id = ROSSI;
        await flushPromises();
        await flushPromises();

        const vm = wrapper.vm as any;
        expect(vm.priorityRataId).toBeNull();
        expect(vm.priorityRataIds).toEqual([]);
    });
});

describe('con una rata sola nel collegamento il modulo fa come prima', () => {
    test('senza credito, `prefill_rata_id` da solo: i soldi coprono dalla rata più vecchia, come sempre', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `?prefill_anagrafica_id=${ROSSI}&related_task_id=77&prefill_rata_id=81&prefill_importo=120`);

        expect(righeMandate(wrapper)).toEqual({ 700: 3000, 701: 9000 });
    });

    test('`prefill_rate_ids` con un id solo è lo stesso di `prefill_rata_id`', async () => {
        const wrapper = await apri([RATA_0, RATA_1, RATA_R3, RATA_F2], `?prefill_anagrafica_id=${ROSSI}&related_task_id=77&prefill_rata_id=81&prefill_rate_ids=81&prefill_importo=120`);

        expect(righeMandate(wrapper)).toEqual({ 700: 3000, 701: 9000 });
    });

    test('con il credito della sua gestione si copre la sola rata del collegamento e il resto è parte in più', async () => {
        const wrapper = await apri([CREDITO_ORDINARIA, RATA_1, RATA_R3, RATA_F2],
            `?prefill_anagrafica_id=${ROSSI}&related_task_id=77&prefill_rata_id=81&prefill_importo=150&intent_usa_credito=true`);

        expect(righeMandate(wrapper)).toEqual({ 704: -5000, 701: 12000 });
        expect(eccedenza(wrapper)).toBe(8000);
    });
});
