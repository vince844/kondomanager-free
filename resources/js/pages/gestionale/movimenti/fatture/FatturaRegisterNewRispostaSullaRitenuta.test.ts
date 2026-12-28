// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuova fattura», la domanda sulla ritenuta di un fornitore su cui nessuno si è pronunciato: il motivo di un rifiuto sta anche sotto la domanda (Coda 1370).
 *
 * La pagina usava `InputError` senza importarlo: Vue scrive un avviso nella console e al suo posto non disegna niente. Il motivo si leggeva solo nel riquadro
 * in cima. Di serie il rifiuto non arriva, perché la domanda nasce con una risposta proposta e il modulo la manda.
 *
 * La risposta è di un fornitore solo (Coda 1372): passando a un altro su cui nessuno si è pronunciato, a mano o con il file dopo del lotto, la proposta si
 * riscrive. Prima restava quella del fornitore di prima, e un geometra dopo un'impresa si registrava senza la ritenuta. Dopo una registrazione la pagina
 * prende i fornitori aggiornati: la domanda già fatta non torna, e la ritenuta a video è quella che si salva.
 *
 * Un allegato in più non cambia la risposta: il PDF aggiunto dopo l'XML non dice niente del fornitore, e la proposta resta quella dell'XML.
 *
 * Cosa resta scoperto: il rifiuto del server e la risposta scritta sulla scheda (`PosizioneRitenutaMaiDecisaTest`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';

enableAutoUnmount(afterEach);

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })), post: vi.fn() } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import axios from 'axios';
import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const ROSSI = { id: 12, ragione_sociale: 'Rossi impianti', soggetto_ritenuta: false, regime_forfetario: false, posizione_ritenuta_mai_decisa: true, giorni_scadenza: 30 };
const MOTIVO = "Su Rossi impianti nessuno si è ancora pronunciato: dì se è soggetto a ritenuta d'acconto.";

const monta = (fornitori: unknown[] = [ROSSI]) => mount(FatturaRegisterNew, {
    props: {
        condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
        esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' },
        esercizi: [{ id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' }],
        gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
        fornitori, conti: [{ id: 55, nome: 'Manutenzioni', tipo: 'spesa', gestione_id: 35, residuo_budget: 1_000_000, is_capiente: true }], banche: [], immobili: [],
        debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
    } as any,
    global: {
        stubs: {
            GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div><slot /></div>' }, Link: { template: '<a><slot /></a>' },
            FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
        },
        mocks: { route: (n: string) => `/${n}` },
    },
});

describe('la domanda sulla ritenuta in «Nuova fattura»', () => {
    test('il motivo del rifiuto è nel riquadro in cima e sotto la domanda, e se ne va rispondendo', async () => {
        const w = monta();
        const vm = w.vm as any;
        vm.form.fornitore_id = ROSSI.id;
        await flushPromises();

        const scelta = (testo: string) => w.findAll('label').find((l) => l.text() === testo)!;
        const domanda = () => scelta('È soggetto a ritenuta').element.closest('.w-full') as HTMLElement;
        expect(domanda().textContent).not.toContain(MOTIVO);

        vm.form.setError('posizione_ritenuta.soggetto', MOTIVO);
        await flushPromises();

        expect(w.find('[role="alert"]').text()).toContain(MOTIVO);
        expect(domanda().textContent).toContain(MOTIVO);

        await scelta('È soggetto a ritenuta').find('input').setValue(true);
        await flushPromises();

        expect(w.text()).not.toContain(MOTIVO);
    });

    test('la pagina non usa componenti che non conosce', async () => {
        const avvisi = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
        const w = monta();
        (w.vm as any).form.fornitore_id = ROSSI.id;
        await flushPromises();

        expect(avvisi.mock.calls.map((c) => String(c[0])).filter((t) => t.includes('Failed to resolve component'))).toEqual([]);
        avvisi.mockRestore();
    });
});

const IMPRESA = { ...ROSSI, id: 21, ragione_sociale: 'Edilfacciate Srl' };
const AURORA = { ...ROSSI, id: 22, ragione_sociale: 'Pulizie Aurora' };
const GEOMETRA = { ...ROSSI, id: 23, ragione_sociale: 'Studio Bianchi' };
const NON_SOGGETTO = { soggetto: false, tipo: null };
const QUATTRO = { soggetto: true, tipo: 'appalto_4' };
const VENTI = { soggetto: true, tipo: 'lavoro_autonomo_20' };

/** Un documento letto da un file: una riga da € 1.000,00 senza IVA. `segnali` è ciò che il file dice di chi fattura. */
const documento = (fornitore: { id: number; ragione_sociale: string }, segnali: Record<string, boolean> = {}) => ({
    documento: { tipo_documento: 'fattura', numero_documento: `F${fornitore.id}`, data_documento: '2026-03-10', data_scadenza: null, iban_fornitore: null, modalita_pagamento: null },
    fornitore: { esito: 'trovato', letto_da_xml: { denominazione: fornitore.ragione_sociale, partita_iva: '01234567890', ...segnali }, candidati: [{ id: fornitore.id, ragione_sociale: fornitore.ragione_sociale }] },
    righe: [{ descrizione: 'Prestazione', importo_imponibile: 1000, aliquota_iva: 0 }],
    avvisi: {},
});

describe('la risposta sulla ritenuta è di un fornitore solo', () => {
    test('cambiando fornitore la risposta data per quello di prima non resta', async () => {
        const w = monta([IMPRESA, AURORA]);
        const vm = w.vm as any;
        vm.form.fornitore_id = IMPRESA.id;
        await flushPromises();
        vm.form.posizione_ritenuta = { ...QUATTRO };
        await flushPromises();

        vm.form.fornitore_id = AURORA.id;
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(NON_SOGGETTO);
    });

    test('nel lotto il geometra dopo l\'impresa ha la sua proposta, € 200,00 su € 1.000,00', async () => {
        const w = monta([IMPRESA, GEOMETRA]);
        const vm = w.vm as any;
        vm.precompilaDaXml(documento(IMPRESA));
        await flushPromises();
        expect(vm.form.posizione_ritenuta).toEqual(NON_SOGGETTO);

        // Come fa «passa al prossimo»: il modulo si azzera e il documento dopo si scrive nello stesso giro.
        vm.resettaFormPerNuovoDocumento();
        vm.precompilaDaXml(documento(GEOMETRA, { ha_cassa_previdenziale: true }));
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(VENTI);
        expect(vm.totali.ritenuta_cents).toBe(20_000);
    });

    test('e l\'impresa dopo il geometra non eredita il 20 %', async () => {
        const w = monta([IMPRESA, GEOMETRA]);
        const vm = w.vm as any;
        vm.precompilaDaXml(documento(GEOMETRA, { ha_cassa_previdenziale: true }));
        await flushPromises();
        expect(vm.form.posizione_ritenuta).toEqual(VENTI);

        vm.resettaFormPerNuovoDocumento();
        vm.precompilaDaXml(documento(IMPRESA));
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(NON_SOGGETTO);
        expect(vm.totali.ritenuta_cents).toBe(0);
    });

    test('un altro documento dello stesso fornitore: la proposta segue il file, la risposta data a mano resta', async () => {
        const w = monta([GEOMETRA]);
        const vm = w.vm as any;
        vm.precompilaDaXml(documento(GEOMETRA));
        await flushPromises();
        expect(vm.form.posizione_ritenuta).toEqual(NON_SOGGETTO);

        vm.precompilaDaXml(documento(GEOMETRA, { ha_cassa_previdenziale: true }));
        await flushPromises();
        expect(vm.form.posizione_ritenuta).toEqual(VENTI);

        vm.form.posizione_ritenuta = { ...QUATTRO };
        await flushPromises();
        vm.precompilaDaXml(documento(GEOMETRA));
        await flushPromises();
        expect(vm.form.posizione_ritenuta).toEqual(QUATTRO);
    });

    test('il PDF allegato dopo l\'XML non toglie la ritenuta: restano € 200,00, e la frase dice ancora del file letto', async () => {
        const w = monta([GEOMETRA]);
        const vm = w.vm as any;
        vm.provenienzaXml = 'geometra.xml';
        vm.precompilaDaXml(documento(GEOMETRA, { ha_cassa_previdenziale: true }));
        await flushPromises();
        expect(vm.totali.ritenuta_cents).toBe(20_000);

        await vm.gestisciFileSelezionato({ target: { files: [new File(['x'], 'copia.pdf', { type: 'application/pdf' })] } });
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(VENTI);
        expect(vm.totali.ritenuta_cents).toBe(20_000);
        expect(w.text()).toContain('contributo di cassa previdenziale');
        expect(w.text()).not.toContain('Il documento non dice niente sulla natura del fornitore');
    });

    test('rileggendo lo stesso XML da «Allega documento» il «Non è soggetto» dato a mano resta', async () => {
        const w = monta([GEOMETRA]);
        const vm = w.vm as any;
        vi.mocked(axios.post).mockImplementation(async () => {
            await new Promise((r) => setTimeout(r, 5));
            return { data: documento(GEOMETRA, { ha_cassa_previdenziale: true }) };
        });
        const allega = async () => {
            await vm.gestisciFileSelezionato({ target: { files: [new File(['<x/>'], 'geometra.xml', { type: 'text/xml' })] } });
            await flushPromises();
        };
        await allega();
        expect(vm.form.posizione_ritenuta).toEqual(VENTI);

        await w.findAll('label').find((l) => l.text() === 'Non è soggetto a ritenuta')!.find('input').setValue(true);
        await flushPromises();
        await allega();

        expect(vm.form.posizione_ritenuta).toEqual(NON_SOGGETTO);
        expect(vm.totali.ritenuta_cents).toBe(0);
    });

    test('scelta una delle due schede con la stessa partita IVA, la proposta resta quella del file', async () => {
        const w = monta([GEOMETRA, { ...GEOMETRA, id: 24 }]);
        const vm = w.vm as any;
        const letto = documento(GEOMETRA, { ha_cassa_previdenziale: true });
        vm.precompilaDaXml({ ...letto, fornitore: { ...letto.fornitore, esito: 'ambiguo', candidati: [{ id: 23, ragione_sociale: 'Studio Bianchi' }, { id: 24, ragione_sociale: 'Studio Bianchi' }] } });
        await flushPromises();

        vm.scegliFornitoreXml(24);
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(VENTI);
    });

    test('con un fornitore già deciso la risposta se ne va', async () => {
        const w = monta([IMPRESA, { ...AURORA, posizione_ritenuta_mai_decisa: false }]);
        const vm = w.vm as any;
        vm.form.fornitore_id = IMPRESA.id;
        await flushPromises();
        vm.form.posizione_ritenuta = { ...QUATTRO };
        vm.form.fornitore_id = AURORA.id;
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toBeNull();
    });
});

describe('i fornitori dopo una registrazione', () => {
    const DECISA = { ...IMPRESA, soggetto_ritenuta: true, tipo_ritenuta: 'appalto_4', posizione_ritenuta_mai_decisa: false };

    test('la domanda già fatta non torna, e la seconda fattura dice la ritenuta che si salva: € 40,00', async () => {
        const w = monta([IMPRESA]);
        const vm = w.vm as any;
        vm.precompilaDaXml(documento(IMPRESA));
        await flushPromises();
        vm.form.posizione_ritenuta = { ...QUATTRO };
        await flushPromises();

        await w.setProps({ fornitori: [DECISA] } as any);
        vm.resettaFormPerNuovoDocumento();
        vm.precompilaDaXml(documento(IMPRESA));
        await flushPromises();

        expect(w.text()).not.toContain('nessuno si è ancora pronunciato');
        expect(vm.form.posizione_ritenuta).toBeNull();
        expect(vm.totali.ritenuta_cents).toBe(4_000);
    });

    test('un rifiuto rimanda gli stessi fornitori: la risposta data resta', async () => {
        const w = monta([IMPRESA]);
        const vm = w.vm as any;
        vm.form.fornitore_id = IMPRESA.id;
        await flushPromises();
        vm.form.posizione_ritenuta = { ...QUATTRO };
        await flushPromises();

        await w.setProps({ fornitori: [{ ...IMPRESA }] } as any);
        await flushPromises();

        expect(vm.form.posizione_ritenuta).toEqual(QUATTRO);
    });

    test('un fornitore creato dalla pagina resta anche se il server non lo rimanda, e non si ripete se lo rimanda', async () => {
        const w = monta([IMPRESA]);
        const vm = w.vm as any;
        vm.gestisciFornitoreCreato({ id: 99, ragione_sociale: 'Nuovo Srl', soggetto_ritenuta: true, tipo_ritenuta: 'appalto_4' });
        await flushPromises();

        await w.setProps({ fornitori: [DECISA] } as any);
        expect(vm.fornitoriDisponibili.map((f: { id: number }) => f.id)).toEqual([21, 99]);
        expect(vm.selectedFornitore.ragione_sociale).toBe('Nuovo Srl');

        await w.setProps({ fornitori: [DECISA, { ...AURORA, id: 99, ragione_sociale: 'Nuovo Srl' }] } as any);
        expect(vm.fornitoriDisponibili.map((f: { id: number }) => f.id)).toEqual([21, 99]);
    });

    test('un geometra nuovo creato dalla pagina riceve la domanda, con la proposta del file: € 200,00 su € 1.000,00 (Coda 1379)', async () => {
        const w = monta([IMPRESA]);
        const vm = w.vm as any;
        const letto = documento(GEOMETRA, { ha_cassa_previdenziale: true });
        vm.precompilaDaXml({ ...letto, fornitore: { ...letto.fornitore, esito: 'non_trovato', candidati: [] } });
        await flushPromises();
        vm.gestisciFornitoreCreato({ id: 99, ragione_sociale: 'Geometra nuovo', soggetto_ritenuta: false, tipo_ritenuta: null, posizione_ritenuta_mai_decisa: true });
        await flushPromises();

        expect(vm.posizioneDaChiedere).toBe(true);
        expect(vm.form.posizione_ritenuta).toEqual(VENTI);
        expect(vm.totali.ritenuta_cents).toBe(20_000);
    });
});
