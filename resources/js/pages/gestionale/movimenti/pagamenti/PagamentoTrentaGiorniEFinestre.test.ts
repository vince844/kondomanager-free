// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le pagine del pagamento al fornitore:
 *
 * - l'avviso dei trenta giorni (art. 1130 n. 7 c.c.) conta dal pagamento verso oggi: una data di quaranta giorni fa lo accende, una data fra
 *   quaranta giorni no (prima `Math.abs` lo accendeva anche sulle date future);
 * - la finestra delle allocazioni dice il perché vero del rifiuto del server (una gestione sola per pagamento), quella dell'esercizio chiuso dice di
 *   ricaricare la pagina, quella del pagamento oltre il residuo non parla di anticipo;
 * - il dettaglio del pagamento mostra il motivo scritto confermando lo scoperto o il pagamento in più;
 * - il rifiuto «apri il 2027» (decisione 1125) compare una volta sola, nella finestra del rifiuto, nel riquadro comune con il pulsante e non fra i
 *   motivi.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } }, flash: {} } }),
}));
vi.mock('axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { pendenze: [], has_netting: false, totale_nc: 0, totale_ft: 0 } })) } }));

import PagamentoNew from './PagamentoNew.vue';
import PagamentoEdit from './PagamentoEdit.vue';

(globalThis as any).route = (nome: string) => `/${nome}`;
const mocks = { route: (nome: string) => `/${nome}` };
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const giorno = (scarto: number) => {
    const d = new Date();
    d.setDate(d.getDate() + scarto);

    return d.toISOString().slice(0, 10);
};

let pagina: VueWrapper | null = null;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

function apriNuovo() {
    pagina = mount(PagamentoNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo KM' },
            condomini: [{ id: 1, nome: 'Condominio Demo KM' }],
            esercizio: { id: 4, nome: '2026', stato: 'aperto' },
            esercizi: [{ id: 4, nome: '2026', stato: 'aperto' }],
            fornitori: [{ id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.', soggetto_ritenuta: false }],
            banche: [{ id: 11, cassa_id: 2, nome: 'Banca Intesa', tipo: 'banca', saldo_attuale: 900_000 }],
            gestioni: [{ id: 10, nome: 'Ordinaria', tipo: 'ordinaria' }],
            voci_commissione: [],
            voce_commissione_proposta: [],
        } as never,
        global: { stubs, mocks },
    });

    return pagina.vm as any;
}

function apriModifica() {
    pagina = mount(PagamentoEdit, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo KM' },
            condomini: [{ id: 1, nome: 'Condominio Demo KM' }],
            esercizio: { id: 4, nome: '2026', stato: 'aperto' },
            fornitori: [{ id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.' }],
            banche: [{ id: 11, cassa_id: 2, nome: 'Banca Intesa', tipo: 'banca', saldo_attuale: 900_000 }],
            pagamento: {
                id: 7, fornitore: { id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.' }, conto_corrente: { id: 11, nome: 'Banca Intesa', iban: null },
                data_pagamento: giorno(0), metodo_pagamento: 'bonifico', importo_commissione: 0, importo_lordo: 50_000, importo_ritenuta: 0, importo_netto: 50_000,
                bonifico_parlante: false, note_override: 'Bonifico autorizzato dal consigliere',
            },
        } as never,
        global: { stubs, mocks },
    });

    return pagina.vm as any;
}

describe.each([['registrazione', apriNuovo], ['modifica', apriModifica]])('l\'avviso dei trenta giorni nella %s', (_nome, apri) => {
    test('una data di quaranta giorni fa lo accende', async () => {
        const stato = apri();
        stato.form.data_pagamento = giorno(-40);
        await nextTick();
        expect(stato.isDataPagamentoVecchia).toBe(true);
        expect(document.body.textContent).toContain('Attenzione (Art. 1130 c.c.)');
    });

    test('una data fra quaranta giorni non lo accende', async () => {
        const stato = apri();
        stato.form.data_pagamento = giorno(40);
        await nextTick();
        expect(stato.isDataPagamentoVecchia).toBe(false);
        expect(document.body.textContent).not.toContain('Attenzione (Art. 1130 c.c.)');
    });
});

describe.each([['registrazione', apriNuovo], ['modifica', apriModifica]])('il rifiuto «apri il 2027» nella %s', (_nome, apri) => {
    // Il server manda sotto `esercizio_da_aprire` la sola frase, e i dati del pulsante nel flash (decisione 1125, scettico della tappa 2, B7):
    // la pagina la mostra nella finestra del rifiuto, una volta sola, nel riquadro comune con il pulsante «Apri…» e non fra i motivi.
    test('la frase compare una volta sola, nella finestra del rifiuto, con il pulsante', async () => {
        const stato = apri();
        const frase = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';
        const rifiuta = (_url: string, opzioni: { onError?: (errori: Record<string, string>) => void }) => opzioni.onError?.({ esercizio_da_aprire: frase });
        stato.form.transform = () => stato.form;
        stato.form.post = rifiuta;
        stato.form.put = rifiuta;
        stato.handleSubmit();
        await nextTick();

        expect(stato.rifiutoMotivi).toEqual([]);
        expect(stato.rifiutoDaAprire).toBe(frase);
        expect(stato.showRifiutoModal).toBe(true);
        expect(document.body.textContent!.split(frase).length - 1).toBe(1);
        const riquadro = document.body.querySelector('[data-testid="rifiuto-esercizio-da-aprire"]');
        expect(riquadro?.textContent).toContain(frase);
        expect(riquadro?.querySelector('[data-testid="apri-esercizio"]')?.textContent?.trim()).toBe('Apri il nuovo esercizio');
    });
});

test('la modifica parte con il motivo della conferma scritto prima', () => {
    const stato = apriModifica();
    expect(stato.form.note_override).toBe('Bonifico autorizzato dal consigliere');
});

describe('i testi delle finestre', () => {
    const sorgente = (file: string) => readFileSync(resolve(__dirname, file), 'utf8');

    test('le allocazioni rifiutate: il messaggio del server, e un perché vero per tutti e quattro i rifiuti (anche due gestioni ordinarie)', () => {
        const nuovo = sorgente('PagamentoNew.vue');
        expect(nuovo).toContain('{{ allocazioniInconsistentiMsg }}');
        expect(nuovo).toContain('Un pagamento copre fatture di un solo fornitore, quello del pagamento, e di una sola gestione: il messaggio qui sopra dice che cosa non torna.');
        expect(nuovo).toContain('Togli la spunta alle fatture che non tornano e registra il pagamento; le altre si pagano con un secondo pagamento.');
        expect(nuovo).not.toContain('separa le fatture della gestione ordinaria da quelle della straordinaria');
        expect(nuovo).not.toContain('fatture dell\'altra gestione');
        expect(nuovo).not.toContain('unico fornitore');
        expect(nuovo).not.toContain('riseleziona solo quelle dello stesso fornitore');
    });

    test('l\'esercizio chiuso: ricarica la pagina, non un campo «Esercizio» che la pagina non ha', () => {
        const nuovo = sorgente('PagamentoNew.vue');
        expect(nuovo).toContain('L\'esercizio di questa pagina è stato chiuso mentre la compilavi: ricarica la pagina, che prende l\'esercizio aperto.');
        expect(nuovo).not.toContain('nel campo "Esercizio"');
    });

    test.each(['PagamentoNew.vue', 'PagamentoEdit.vue'])('il pagamento oltre il residuo in %s: un pagamento in più da recuperare, non un anticipo', (file) => {
        const testo = sorgente(file);
        expect(testo).toContain('Il pagamento oltre il residuo è un pagamento in più, da recuperare dal fornitore');
        expect(testo).not.toContain('anticipo su lavori futuri');
    });

    test('il dettaglio mostra il motivo della conferma', () => {
        const dettaglio = sorgente('PagamentoShow.vue');
        expect(dettaglio).toContain('Motivo della conferma');
        expect(dettaglio).toContain('{{ pagamento.note_override }}');
    });
});

test('la guida del pagamento dice il pagamento in più, il duplicato dopo lo storno, la ritenuta già versata e le due date', () => {
    const guida = readFileSync(resolve(__dirname, '../../../../components/guides/PagamentoFornitoreGuide.vue'), 'utf8');
    expect(guida).toContain('è un pagamento in più da recuperare dal');
    expect(guida).toContain('Un pagamento stornato non conta:');
    expect(guida).toContain('riconosce la ritenuta versata: non entra in una delega nuova');
    expect(guida).toContain('Modificando la data del pagamento cambia la prima, non la seconda.');
});
