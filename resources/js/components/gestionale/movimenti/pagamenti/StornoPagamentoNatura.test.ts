// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Lo storno del pagamento al fornitore chiede perché (decisione 1099; 1.13.0-beta.2). Il caso: il bonifico di € 1.220,00 a Idraulica
 * Rossi Srl del 10/11/2026. Nessuna delle due scelte è già presa e «Conferma storno» resta spento finché non se ne sceglie una e non c'è il motivo; con
 * «Il pagamento c'era ed è tornato indietro» la richiesta porta `natura: versamento_tornato`. La stessa finestra si apre dall'elenco e dal dettaglio.
 *
 * Che cosa non copre: la data e l'esercizio dello storno, che sceglie il server (`EsercizioDellaData::perLoStorno`, provato in `Beta2_113VariantiTerminatoTest.php`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const inviati = vi.hoisted(() => [] as Array<{ url: string; dati: Record<string, unknown> }>);

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');

    return {
        router: { post: vi.fn(), visit: vi.fn() },
        useForm: (iniziale: Record<string, unknown>) => {
            const modulo: Record<string, any> = reactive({
                ...iniziale,
                errors: {},
                processing: false,
                reset() { Object.assign(modulo, iniziale); },
                clearErrors() { modulo.errors = {}; },
                post(url: string) { inviati.push({ url, dati: { motivo: modulo.motivo, natura: modulo.natura } }); },
            });

            return modulo;
        },
    };
});
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const StornoPagamentoDialog = (await import('./StornoPagamentoDialog.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; inviati.length = 0; });
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const conferma = () => document.body.querySelector('[data-testid="conferma-storno-pagamento"]') as HTMLButtonElement;
const scelta = (valore: string) => document.body.querySelector(`input[name="natura_storno_pagamento"][value="${valore}"]`) as HTMLInputElement;
const motivo = () => document.body.querySelector('#motivo-storno') as HTMLTextAreaElement;

const PAGAMENTO = { id: 41, data_pagamento: '2026-11-10', fornitore: { ragione_sociale: 'Idraulica Rossi Srl' } };

async function apri() {
    w = mount(StornoPagamentoDialog, {
        attachTo: document.body,
        props: { open: true, pagamento: PAGAMENTO, condominioId: 3 },
        global: { stubs: { RifiutoEsercizioDaAprire: true } },
    });
    await flushPromises();
}

async function scrivi(el: HTMLInputElement | HTMLTextAreaElement, valore?: string) {
    if (valore !== undefined) {
        el.value = valore;
        el.dispatchEvent(new Event('input'));
    } else {
        el.checked = true;
        el.dispatchEvent(new Event('change'));
    }
    await flushPromises();
}

describe('lo storno del pagamento chiede perché', () => {
    test('le due scelte, nessuna già presa; «Conferma storno» spento senza la scelta anche con il motivo', async () => {
        await apri();
        expect(testo()).toContain('Perché lo storni?');
        expect(testo()).toContain('Registrazione sbagliata: il pagamento non c\'è mai stato');
        expect(testo()).toContain('Vale dal giorno del pagamento.');
        expect(testo()).toContain('Il pagamento c\'era ed è tornato indietro (bonifico respinto o richiamato, assegno non incassato)');
        expect(testo()).toContain('Vale da oggi.');
        expect(scelta('errore_registrazione').checked).toBe(false);
        expect(scelta('versamento_tornato').checked).toBe(false);

        await scrivi(motivo(), 'Bonifico respinto dalla banca del fornitore');
        expect(conferma().disabled).toBe(true);
    });

    test('con la scelta e il motivo si conferma, e la richiesta porta la natura', async () => {
        await apri();
        await scrivi(scelta('versamento_tornato'));
        expect(conferma().disabled).toBe(true);
        await scrivi(motivo(), 'Bonifico respinto dalla banca del fornitore');
        expect(conferma().disabled).toBe(false);

        conferma().click();
        await flushPromises();
        expect(inviati).toEqual([{ url: '/gestionale.pagamenti-fornitori.storno', dati: { motivo: 'Bonifico respinto dalla banca del fornitore', natura: 'versamento_tornato' } }]);
    });

    test('la stessa finestra dall\'elenco e dal dettaglio; nel dettaglio solo per il pagamento confermato che non è uno storno', () => {
        const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8').replace(/\s+/g, ' ');
        const elenco = leggi('resources/js/components/gestionale/movimenti/pagamenti/DataTableRowActions.vue');
        const dettaglio = leggi('resources/js/pages/gestionale/movimenti/pagamenti/PagamentoShow.vue');

        expect(elenco).toContain('<StornoPagamentoDialog v-model:open="isStornoModalOpen" :pagamento="pagamento" :condominio-id="condominioId" />');
        expect(elenco).not.toContain('useForm');
        expect(dettaglio).toContain('<StornoPagamentoDialog v-if="stornabile" v-model:open="stornoAperto" :pagamento="pagamento" :condominio-id="condominio.id" />');
        expect(dettaglio).toContain('data-testid="storna-pagamento"');
        expect(dettaglio).toContain('const stornabile = computed(() => props.pagamento.stato === \'confermato\' && !props.pagamento.is_storno);');
    });
});
