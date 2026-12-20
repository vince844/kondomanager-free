// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo fornitore» nella forma A della decisione 1461 (1): «Altri dati» chiuso, la frase dei pagamenti con «Cambia», tutti i campi nel modulo anche
 * chiusi. Un errore in un campo chiuso apre il suo riquadro prima di scorrere al primo errore: la PEC apre «Altri dati», la scadenza apre «Cambia».
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const invio = vi.hoisted(() => ({ errori: {} as Record<string, string>, corpo: null as Record<string, unknown> | null }));

// Il modulo finto: il salvataggio risponde con gli errori scelti dalla prova, come farebbe il server.
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { render: () => null },
        Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
        usePage: () => ({ url: '/admin/fornitori/create', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: ['Visualizza anagrafiche'] } } } }),
        useForm: (dati: Record<string, unknown>) => {
            const chiavi = Object.keys(dati);
            const form: Record<string, any> = reactive({
                ...dati, errors: {}, processing: false, hasErrors: false, isDirty: false, clearErrors: vi.fn(), reset: vi.fn(),
                data: () => Object.fromEntries(chiavi.map((k) => [k, form[k]])),
                post: vi.fn((_url: string, opzioni: { onError?: (e: Record<string, string>) => void }) => {
                    invio.corpo = Object.fromEntries(chiavi.map((k) => [k, form[k]]));
                    form.errors = { ...invio.errori };
                    opzioni.onError?.(invio.errori);
                }),
            });

            return form;
        },
    };
});
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/lib/scorrimentoAlPrimoErrore', () => ({ scorriAlPrimoErrore: vi.fn() }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const FornitoriNew = (await import('./FornitoriNew.vue')).default;
const { scorriAlPrimoErrore } = await import('@/lib/scorrimentoAlPrimoErrore');

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    vi.mocked(scorriAlPrimoErrore).mockClear();
});

function monta() {
    w = mount(FornitoriNew, {
        attachTo: document.body,
        props: { anagrafiche: [], ruoliRappresentante: [], categorie: [], tipiRitenuta: [], natureRecipiente: [] },
        global: {
            mocks: { route: (nome: string) => `/${nome}` },
            stubs: { AppLayout: { template: '<div><slot /></div>' }, GuidaFornitoriStudio: true, NuovaCategoriaFornitore: true, CercaAteco: true, CercaComune: true, AvvisoNonSalvato: true },
        },
    });

    return w;
}

const visibile = (selettore: string) => (w!.get(selettore).element as HTMLElement).style.display !== 'none';

describe('«Nuovo fornitore», forma A', () => {
    test('all\'apertura «Altri dati» è chiuso e i campi della modalità e della scadenza pure; i campi chiusi restano nel modulo', () => {
        monta();
        expect(visibile('#corpo-altri-dati')).toBe(false);
        expect(visibile('#campi-pagamento')).toBe(false);
        // Chiusi, i campi ci sono: si nascondono soltanto.
        for (const id of ['indirizzo', 'pec', 'cellulare', 'note', 'giorni_scadenza', 'iscrizione_cciaa', 'residente_fiscale']) {
            expect(w!.find(`#${id}`).exists(), id).toBe(true);
        }
        expect(w!.get('[data-azione="apri-altri-dati"]').attributes('aria-expanded')).toBe('false');
        expect(w!.get('[data-riga-pagamento]').text().replace(/\s+/g, ' ')).toBe('Si paga con bonifico bancario a 30 giorni dalla fattura. Cambia');
        // L'email e la PEC le controlla il server: una PEC sbagliata in «Altri dati» chiuso non può fermare il salvataggio senza dire niente.
        expect(w!.get('form').attributes('novalidate')).toBeDefined();
    });

    test('«Apri» apre «Altri dati» e diventa «Chiudi»; «Cambia» apre la modalità e la scadenza, che poi restano aperte', async () => {
        monta();
        await w!.get('[data-azione="apri-altri-dati"]').trigger('click');
        expect(visibile('#corpo-altri-dati')).toBe(true);
        expect(w!.get('[data-azione="apri-altri-dati"]').text()).toBe('Chiudi');
        expect(w!.get('[data-azione="apri-altri-dati"]').attributes('aria-expanded')).toBe('true');

        await w!.get('[data-azione="cambia-pagamento"]').trigger('click');
        expect(visibile('#campi-pagamento')).toBe(true);
        expect(w!.find('[data-azione="cambia-pagamento"]').exists()).toBe(false);
    });

    test('in «Altri dati» niente titoletti «Residenza fiscale e regime forfetario» e «Note»: restano gli interruttori, le frasi e «Note interne» (decisione 1473)', async () => {
        monta();
        await w!.get('[data-azione="apri-altri-dati"]').trigger('click');
        const corpo = w!.get('#corpo-altri-dati');
        expect(corpo.findAll('h3').map((h) => h.text())).toEqual(['Sede', 'Altri recapiti', 'Rappresentante', 'Dati societari']);
        expect(corpo.text()).not.toContain('Residenza fiscale e regime forfetario');
        const fisco = corpo.get('[data-parte-altri="fisco"]');
        const righe = (sel: string) => fisco.get(sel).findAll('span').map((r) => r.text().replace(/\s+/g, ' ').trim());
        expect(righe('label[for="residente_fiscale"]')).toEqual(['Residente in Italia', 'Fiscalmente residente in Italia.']);
        expect(righe('label[for="regime_forfetario"]')).toEqual(['Regime forfetario', "Per legge niente ritenuta d'acconto, qualunque cosa sia scelta sotto."]);
        expect(fisco.findAll('#residente_fiscale, #regime_forfetario')).toHaveLength(2);
        // Ogni interruttore con la sua riga sopra, come «Certificazione ISO»; nessuno spazio sotto l'ultimo.
        expect(fisco.findAll(':scope > div').map((d) => d.classes())).toEqual([expect.arrayContaining(['border-t']), expect.arrayContaining(['border-t'])]);
        expect(fisco.html()).not.toMatch(/\bpy-3\.5\b|\bpb-3\.5\b/);
        const note = corpo.get('[data-parte-altri="note"]');
        expect(note.find('h3').exists()).toBe(false);
        expect(note.get('label[for="note"]').text()).toBe('Note interne');
        expect(note.get('#note').attributes('placeholder')).toBe('Es. preferisce essere chiamato al mattino');
    });

    test('la frase dei pagamenti segue la scadenza scelta', async () => {
        monta();
        const vm = w!.vm as unknown as { $nextTick: () => Promise<void> };
        const form = (w!.vm as unknown as { $: { setupState: { form: Record<string, unknown> } } }).$.setupState.form;
        form.giorni_scadenza = 1;
        form.modalita_pagamento_default = 'ri.ba';
        await vm.$nextTick();
        expect(w!.get('[data-riga-pagamento] p').text().replace(/\s+/g, ' ')).toBe('Si paga con Ri.Ba. a 1 giorno dalla fattura.');
        form.giorni_scadenza = 0;
        await vm.$nextTick();
        expect(w!.get('[data-riga-pagamento] p').text().replace(/\s+/g, ' ')).toBe('Si paga con Ri.Ba. alla data della fattura.');
    });

    test('una PEC sbagliata apre «Altri dati» prima di scorrere al primo errore; la scadenza resta chiusa', async () => {
        invio.errori = { pec: 'La PEC non è un indirizzo valido.' };
        monta();
        await w!.get('form').trigger('submit');
        await flushPromises();
        expect(visibile('#corpo-altri-dati')).toBe(true);
        expect(visibile('#campi-pagamento')).toBe(false);
        expect(scorriAlPrimoErrore).toHaveBeenCalledWith(invio.errori);
        expect(w!.get('[data-errore="pec"]').text()).toContain('La PEC non è un indirizzo valido.');
    });

    test('una scadenza sbagliata apre «Cambia»; «Altri dati» resta chiuso', async () => {
        invio.errori = { giorni_scadenza: 'La scadenza deve essere un numero intero.' };
        monta();
        await w!.get('form').trigger('submit');
        await flushPromises();
        expect(visibile('#campi-pagamento')).toBe(true);
        expect(visibile('#corpo-altri-dati')).toBe(false);
        expect(scorriAlPrimoErrore).toHaveBeenCalledWith(invio.errori);
    });

    test('il corpo del salvataggio ha tutti i campi di prima, con la scadenza come numero', async () => {
        invio.errori = {};
        monta();
        await w!.get('form').trigger('submit');
        expect(Object.keys(invio.corpo ?? {})).toEqual(expect.arrayContaining(['ragione_sociale', 'pec', 'note', 'giorni_scadenza', 'modalita_pagamento_default', 'residente_fiscale']));
        expect(invio.corpo?.giorni_scadenza).toBe(30);
    });
});

describe('la guida di «Nuovo fornitore»', () => {
    test('racconta la forma A: «Cambia» nei pagamenti, «Altri dati» con che cosa contiene e l\'errore che lo apre; la guida della modifica resta com\'era', async () => {
        const GuidaFornitoriStudio = (await import('@/components/fornitori/GuidaFornitoriStudio.vue')).default;
        const guida = mount(GuidaFornitoriStudio, { attachTo: document.body, props: { open: true, variante: 'nuovo' } });
        await flushPromises();
        const sezioni = Array.from(document.querySelectorAll('[data-sezione-guida]')).map((s) => s.getAttribute('data-sezione-guida'));
        expect(sezioni).toEqual(['principali', 'pagamenti', 'fisco', 'altri']);
        const testo = document.body.textContent?.replace(/\s+/g, ' ') ?? '';
        expect(testo).toContain('«Cambia» li apre');
        expect(testo).toContain('sede, altri recapiti, rappresentante, dati societari, residenza fiscale e regime forfetario, note.');
        expect(testo).toContain('«Altri dati» si apre da solo');
        guida.unmount();

        const modifica = mount(GuidaFornitoriStudio, { attachTo: document.body, props: { open: true, variante: 'modifica' } });
        await flushPromises();
        expect(Array.from(document.querySelectorAll('[data-sezione-guida]')).map((s) => s.getAttribute('data-sezione-guida'))).toEqual(['principali', 'pagamenti', 'fisco']);
        expect(document.body.textContent).not.toContain('Altri dati');
        modifica.unmount();
    });
});
