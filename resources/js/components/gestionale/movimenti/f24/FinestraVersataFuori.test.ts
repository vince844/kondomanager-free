// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Versata fuori dal programma»: le ritenute da spuntare, l'uscita dalla banca, il riepilogo, e la data in un esercizio chiuso che
 * lascia solo «È già nel programma».
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { motivoUscitaNonRegistrabile, ritenuteDellaDelega } from '@/lib/gestionale/f24/versataFuori';

const inviate: { url: string; dati: Record<string, unknown> }[] = [];

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        usePage: () => ({ url: '/admin/gestionale/1/f24/7', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
        useForm: (dati: Record<string, unknown>) => {
            const form: any = reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn() });
            let trasforma = (d: any) => d;
            form.transform = (f: any) => { trasforma = f; return form; };
            form.post = (url: string) => {
                const { errors, processing, clearErrors, transform, post, ...campi } = form;
                inviate.push({ url, dati: trasforma(JSON.parse(JSON.stringify(campi))) });
            };
            return form;
        },
    };
});

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Finestra = (await import('./FinestraVersataFuori.vue')).default;

const passa = { template: '<div><slot /></div>' };
const delega = {
    id: 7,
    data_scadenza: '2026-05-18',
    righe: [
        { codice_tributo: '1020', rateazione_mese_rif: '0003', anno_riferimento: '2026',
            pagamenti: [{ id: 11, data_pagamento: '2026-03-12', fornitore: { ragione_sociale: 'Mario Rossi Impianti s.r.l' }, pivot: { importo: 32000 } }] },
        { codice_tributo: '1020', rateazione_mese_rif: '0004', anno_riferimento: '2026',
            pagamenti: [{ id: 12, data_pagamento: '2026-04-08', fornitore: { ragione_sociale: 'Mario Rossi Impianti s.r.l' }, pivot: { importo: 24000 } }] },
    ],
};
const esercizi = [
    { nome: 'Esercizio 2025', aperto: false, stato: 'bloccato', dal: '2025-01-01', al: '2025-12-31' },
    { nome: 'Esercizio 2026', aperto: true, dal: '2026-01-01', al: '2026-12-31' },
];

function monta() {
    return mount(Finestra, {
        props: { open: true, condominioId: 1, delega, banche: [{ id: 5, cassa_id: 9, nome: 'Conto corrente condominiale', tipo: 'banca' }], esercizi },
        global: {
            stubs: { Dialog: passa, DialogContent: passa, DialogHeader: passa, DialogTitle: passa, DialogDescription: passa, 'v-select': true, CampoGiorno: true },
            mocks: { route: (nome: string) => `/${nome}` },
        },
    });
}

const testo = (w: ReturnType<typeof monta>) => w.text().replace(/\s+/g, ' ');

describe('le ritenute e l\'esercizio della data', () => {
    test('una ritenuta per pagamento, con codice, mese e giorno del pagamento', () => {
        expect(ritenuteDellaDelega(delega)).toEqual([
            { pagamentoId: 11, fornitore: 'Mario Rossi Impianti s.r.l', dettaglio: 'Codice 1020 · 03/2026 · pagato il 12/03/2026', importo: 32000 },
            { pagamentoId: 12, fornitore: 'Mario Rossi Impianti s.r.l', dettaglio: 'Codice 1020 · 04/2026 · pagato il 08/04/2026', importo: 24000 },
        ]);
    });

    test('la data in un esercizio aperto si registra; in uno chiuso o fuori da ogni esercizio no, e si dice perché', () => {
        expect(motivoUscitaNonRegistrabile(esercizi, '2026-04-16')).toBeNull();
        expect(motivoUscitaNonRegistrabile(esercizi, '2025-12-16')).toBe(
            'Il 16/12/2025 è nell\'esercizio «Esercizio 2025», bloccato: l\'uscita dalla banca non si registra più. Scegli «È già nel programma».');
        expect(motivoUscitaNonRegistrabile(esercizi, '2024-07-16')).toBe(
            'Il 16/07/2024 non cade in nessun esercizio del condominio: l\'uscita dalla banca non si registra. Scegli «È già nel programma».');
    });
});

describe('FinestraVersataFuori', () => {
    test('le parole della bozza approvata, e «Segna come versata» spento finché non si spunta una ritenuta', async () => {
        const w = monta();
        const pagina = testo(w);

        expect(pagina).toContain('Versata fuori dal programma');
        expect(pagina).toContain('Per le ritenute che hai già versato con un altro F24.');
        expect(pagina).toContain('Quelle non spuntate restano da versare, in questa delega.');
        expect(pagina).toContain('Riferimento dell\'F24 (facoltativo)');
        expect(w.find('[data-testid="segna-versata"]').attributes('disabled')).toBeDefined();
        // Senza spunte niente cifre a zero, e la data parte vuota.
        expect(testo(w)).not.toContain('€ 0,00');
        expect((w.vm as any).$.setupState.form.data_versamento).toBe('');

        await w.find('[data-testid="ritenuta-11"]').trigger('click');
        expect(w.find('[data-testid="segna-versata"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="riepilogo-fuori"]').text().replace(/\s+/g, ' ')).toBe('Scrivi la data del versamento di € 320,00.');
        (w.vm as any).$.setupState.form.data_versamento = '2026-05-18';
        await nextTick();
        expect(w.find('[data-testid="segna-versata"]').attributes('disabled')).toBeUndefined();
        expect(testo(w)).toContain('Si chiude il debito verso l\'Erario e il conto scende di € 320,00 alla data del versamento.');
        expect(w.find('[data-testid="riepilogo-fuori"]').text().replace(/\s+/g, ' ')).toBe('€ 320,00 versati il 18/05/2026, uscita dal conto');
    });

    test('«È già nel programma»: la frase con la cifra, il riepilogo senza registrazioni, e l\'invio senza il conto', async () => {
        const w = monta();
        (w.vm as any).$.setupState.form.data_versamento = '2026-05-18';
        await w.find('[data-testid="ritenuta-11"]').trigger('click');
        await w.find('[data-testid="uscita-gia-nel-programma"]').trigger('click');

        expect(w.find('[data-testid="frase-gia-nel-programma"]').text().replace(/\s+/g, ' ')).toBe(
            'Il programma non scrive niente. Il debito verso l\'Erario resta di € 320,00 finché non lo chiude la registrazione che avevi fatto.');
        expect(w.find('[data-testid="riepilogo-fuori"]').text().replace(/\s+/g, ' ')).toBe('€ 320,00 versati il 18/05/2026, senza registrazioni');

        inviate.length = 0;
        await w.find('[data-testid="segna-versata"]').trigger('click');
        expect(inviate).toHaveLength(1);
        expect(inviate[0].url).toBe('/admin.gestionale.f24.versata-fuori');
        expect(inviate[0].dati).toMatchObject({ pagamenti: [11], data_versamento: '2026-05-18', protocollo: null, uscita: 'gia_nel_programma', conto_corrente_id: null });
        expect(String(inviate[0].dati.idempotency_key)).toMatch(/^[0-9a-f-]{36}$/);
    });

    test('con la data in un esercizio chiuso resta solo «È già nel programma», e la finestra dice perché', async () => {
        const w = monta();
        await w.find('[data-testid="ritenuta-11"]').trigger('click');
        (w.vm as any).$.setupState.form.data_versamento = '2025-12-16';
        await nextTick();
        await nextTick();

        expect(w.find('[data-testid="uscita-da-registrare"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="uscita-bloccata"]').text()).toContain('è nell\'esercizio «Esercizio 2025», bloccato');
        expect(w.find('[data-testid="frase-gia-nel-programma"]').exists()).toBe(true);
    });
});
