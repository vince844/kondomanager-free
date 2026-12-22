// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro «Credito disponibile» dell'estratto conto dice il netto della persona, e il rimborso a chi ha da versare chiede una conferma.
 *
 * Bice ha € 980,00 da versare sulle rate emesse e € 120,00 di credito sulle sue quote, anche di rate in bozza: il riquadro dice «€ 980,00 da
 * versare» e, sotto in piccolo, il credito lordo; non dice «Credito disponibile € 120,00» come cifra grande. Il rimborso a chi ha da versare
 * chiede «Bice ha € 980,00 da versare. Rimborsi lo stesso?» prima di partire: decide l'amministratore. Senza niente da versare parte subito.
 *
 * Con credito e debito su gestioni diverse il riquadro dice una riga per gestione (il credito di una gestione non toglie dal debito di un'altra).
 *
 * Le cifre del server le provano `CreditoDisponibileNettoTest.php` e `EstrattoContoCreditoPerGestioneTest.php`. Si monta la pagina con `shallowMount`, come in `EstrattoContoCreditoInSaldi.test.ts`.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

const inviato = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        Head: { template: '<span />' },
        usePage: () => ({ url: '/admin/gestionale/28/anagrafiche/7/estratto-conto', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
        useForm: (dati: Record<string, unknown>) => {
            const form = vero.useForm(dati);
            form.post = inviato as never;
            return form;
        },
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;

const QUOTA = { id: 11, rata: 1, piano: 'Preventivo 2026', gestione: 'Ordinaria', immobile: 'Box D', origine: 'saldi', conto: 'crediti_condomini', a_giornale: true,
    credito_cents: 1000, credito_formattato: '€ 10,00', credito_euro: '10,00' };

function monta(credito: Record<string, unknown>) {
    return shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 5, nome: 'Esercizio 2026' } as never,
            anagrafica: { id: 7, nome: 'Bice', codice_fiscale: null, immobili: [] } as never, timeline: [],
            stats: { totale_addebiti: '€ 1.000,00', totale_versamenti: '€ 0,00', saldo_finale: '€ 980,00', saldo_raw: 98000, saldo_iniziale: '€ 0,00', saldo_iniziale_raw: 0,
                credito_disponibile: '€ 0,00', credito_disponibile_raw: 0, credito_per_gestione: [], compensabile: '€ 0,00', compensabile_raw: 0, compensabile_frase: '',
                compensabile_rata_id: null, ...credito },
            rimborso: { quote: [QUOTA], casse: [{ id: 3, nome: 'Banca', tipo: 'banca', saldo_cents: 100000, saldo_formattato: '€ 1.000,00' }], credito_in_saldi: 0, rate_da_pagare: 98000 },
            addebiti: [] as never,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` } },
    });
}
const testo = (w: ReturnType<typeof monta>) => w.text().replace(/\s+/g, ' ');
const BICE = { credito_da_versare: '€ 980,00', credito_da_versare_raw: 98000, credito_lordo: '€ 120,00', credito_lordo_raw: 12000 };
const conferma = (w: ReturnType<typeof monta>) => w.findAllComponents({ name: 'ConfirmDialog' }).find((c) => c.props('title') === 'Rimborsi lo stesso?')!;

describe('il riquadro del credito dice il netto della persona', () => {
    test('il credito già scontato sulle rate non emesse si legge sulla scheda, non nella «i» (decisione 870)', () => {
        const w = monta({ ...BICE, credito_scontato: '€ 600,00', credito_scontato_raw: 60000 });

        expect(w.get('[data-testid="credito-scontato"]').text()).toBe('€ 600,00 già scontati sulle rate non emesse.');
        expect(w.find('[data-testid="note-del-credito"] [data-testid="credito-scontato"]').exists()).toBe(false);
        expect(monta(BICE).find('[data-testid="credito-scontato"]').exists()).toBe(false);
    });

    test('con € 980,00 da versare la cifra grande è «€ 980,00 da versare», e il credito lordo sta sotto in piccolo', () => {
        const w = monta(BICE);

        expect(w.get('[data-testid="credito-da-versare"]').text().replace(/\s+/g, ' ')).toBe('€ 980,00 da versare');
        expect(w.get('[data-testid="credito-lordo"]').text().replace(/\s+/g, ' ')).toBe('€ 120,00 di credito sulle sue quote. Quello già nei conti è tolto dal debito della stessa gestione.');
        expect(w.get('[data-testid="note-del-credito"]').classes()).toContain('text-xs');
        expect(testo(w)).not.toContain('Nessun credito attivo');
    });

    test('con un credito netto la cifra grande è il credito, e non c\'è niente da versare', () => {
        const w = monta({ credito_disponibile: '€ 20,00', credito_disponibile_raw: 2000, credito_da_versare: '€ 0,00', credito_da_versare_raw: 0, credito_lordo: '€ 120,00', credito_lordo_raw: 12000 });

        expect(w.find('[data-testid="credito-da-versare"]').exists()).toBe(false);
        expect(testo(w)).toContain('€ 20,00');
        expect(w.find('[data-testid="credito-lordo"]').exists()).toBe(true);
    });

    test('senza credito il riquadro dice «Nessun credito attivo», come prima', () => {
        const w = monta({ credito_da_versare: '€ 980,00', credito_da_versare_raw: 98000, credito_lordo: '€ 0,00', credito_lordo_raw: 0 });

        expect(testo(w)).toContain('Nessun credito attivo');
        expect(w.get('[data-testid="note-del-credito"]').text()).toContain('Nessun credito attivo');
        expect(w.find('[data-testid="credito-da-versare"]').exists()).toBe(false);
    });
});

describe('con credito e debito su gestioni diverse il riquadro li dice separati', () => {
    test('Bice: € 120,00 di credito sull\'ordinaria e € 200,00 da versare sui lavori, una riga per gestione e non «€ 80,00 da versare»', async () => {
        const w = monta({ credito_disponibile: '€ 120,00', credito_disponibile_raw: 12000, credito_da_versare: '€ 200,00', credito_da_versare_raw: 20000,
            credito_lordo: '€ 120,00', credito_lordo_raw: 12000, credito_per_gestione: [
                { gestione_id: 2, gestione_nome: 'Lavori straordinari', importo_cents: 0, importo_formatted: '€ 0,00', credito_cents: 0, da_versare_cents: 20000, frase: '€ 200,00 da versare' },
                { gestione_id: 1, gestione_nome: 'Gestione ordinaria', importo_cents: 12000, importo_formatted: '€ 120,00', credito_cents: 12000, da_versare_cents: 0, frase: '€ 120,00 di credito' },
            ] });

        // Le gestioni stanno nella fascia sotto le schede (1232 (1)), chiusa di partenza: si apre con «Per gestione».
        expect(w.find('[data-testid="credito-per-gestione"]').exists()).toBe(false);
        await w.get('[data-testid="per-gestione"]').trigger('click');
        const righe = w.get('[data-testid="credito-per-gestione"]');
        expect(righe.findAll('[data-testid="riga-per-gestione"]').map((r) => r.findAll('span').map((x) => x.text()))).toEqual([
            ['Lavori straordinari', '€ 200,00 da versare'], ['Gestione ordinaria', '€ 120,00 di credito']]);
        expect(w.get('[data-testid="note-del-credito"] p').text()).toBe('Il credito di una gestione copre le rate della stessa gestione.');
        expect(righe.findAll('.text-xs')).not.toHaveLength(0);
        expect(w.find('[data-testid="credito-da-versare"]').exists()).toBe(false);
        expect(testo(w)).not.toContain('€ 80,00');
    });

    test('la scheda resta bassa: una riga breve con la «i», le note lunghe in un blocco solo nella «i», poi «Compensa» e «Rimborsa» come pulsanti', async () => {
        const w = monta({ credito_disponibile: '€ 120,00', credito_disponibile_raw: 12000, credito_da_versare: '€ 200,00', credito_da_versare_raw: 20000,
            credito_lordo: '€ 150,00', credito_lordo_raw: 15000, compensabile_frase: 'Puoi compensare € 120,00 sulle rate da pagare.', compensabile_rata_id: 9, compensabile_rate: 3, credito_per_gestione: [
                { gestione_id: 2, gestione_nome: 'Lavori straordinari', importo_cents: 0, importo_formatted: '€ 0,00', credito_cents: 0, da_versare_cents: 20000, frase: '€ 200,00 da versare' },
                { gestione_id: 1, gestione_nome: 'Gestione ordinaria', importo_cents: 12000, importo_formatted: '€ 120,00', credito_cents: 12000, da_versare_cents: 0, frase: '€ 120,00 di credito' },
            ] });

        // La cifra di una gestione resta su una riga: a capo, se serve, va il nome della gestione.
        await w.get('[data-testid="per-gestione"]').trigger('click');
        for (const riga of w.get('[data-testid="credito-per-gestione"]').findAll('[data-testid="riga-per-gestione"]')) {
            expect(riga.findAll('span')[1].classes()).toEqual(expect.arrayContaining(['shrink-0', 'whitespace-nowrap']));
            expect(riga.findAll('span')[0].classes()).toContain('min-w-0');
        }
        expect(w.get('[data-testid="riga-del-credito"] span').text()).toBe('€ 150,00 sulle quote · copre 3 rate');
        expect(w.find('[data-testid="spiegazione-del-credito"]').exists()).toBe(true);
        const note = w.get('[data-testid="note-del-credito"]');
        expect(note.classes()).toEqual(expect.arrayContaining(['text-xs', 'space-y-1']));
        expect(note.findAll('p').map((p) => p.text().replace(/\s+/g, ' '))).toEqual([
            'Il credito di una gestione copre le rate della stessa gestione.',
            '€ 150,00 di credito sulle sue quote. Quello già nei conti è tolto dal debito della stessa gestione.',
            'Puoi compensare € 120,00 sulle rate da pagare.',
        ]);
        // Nessuna nota ha una grandezza sua: è quella del blocco.
        for (const p of note.findAll('p')) {
            expect(p.classes().filter((c) => /^text-(\[|xs|sm|base)/.test(c))).toEqual([]);
        }
        const azioni = w.get('[data-testid="azioni-del-credito"]');
        expect(azioni.get('[data-testid="compensa"]').text()).toBe('Compensa');
        expect(azioni.get('[data-testid="compensa"]').attributes('href')).toContain('prefill_rata_id=9');
        expect(azioni.get('[data-testid="rimborsa"]').text()).toBe('Rimborsa');
        expect(azioni.element.previousElementSibling!.getAttribute('data-testid')).toBe('per-gestione');
        // «Compensa» e «Rimborsa» fanno il loro lavoro: il clic non chiude la fascia.
        await azioni.get('[data-testid="rimborsa"]').trigger('click');
        expect(w.find('[data-testid="credito-per-gestione"]').exists()).toBe(true);
    });

    test('la F della 1232: il conguaglio di una vendita in sei gestioni, la scheda alta come le altre, la fascia che si apre e si richiude', async () => {
        const gestioni = ['Contabilità generale', 'Rifacimento facciata', 'Riscaldamento (a)', 'Riscaldamento (b)', 'Riscaldamento (c)', 'Riscaldamento 2025/2026'];
        const importi = [52603, 360000, 8877, 17753, 1836, 70000];
        const w = monta({ credito_disponibile: '€ 0,00', credito_disponibile_raw: 0, credito_da_versare: '€ 5.110,69', credito_da_versare_raw: 511069,
            credito_lordo_raw: 0, credito_conguaglio: '+ € 5.110,69', credito_conguaglio_raw: 511069,
            credito_conguaglio_origine: { frase: 'Conguaglio della vendita del 15/06/2025', nei_saldi: 'del 2025' },
            credito_per_gestione: gestioni.map((g, i) => ({ gestione_id: i + 1, gestione_nome: g, importo_cents: 0, importo_formatted: '€ 0,00', credito_cents: 0, da_versare_cents: importi[i], frase: 'da versare' })) });

        expect(w.get('[data-testid="titolo-del-credito"]').text()).toBe('Conguaglio da versare');
        expect(w.get('[data-testid="riga-del-credito"] span').text()).toBe('Conguaglio della vendita del 15/06/2025, in 6 gestioni. Nessun credito sulle quote.');
        expect(w.find('[data-testid="credito-conguaglio"]').exists()).toBe(false);
        expect(w.find('[data-testid="credito-per-gestione"]').exists()).toBe(false);

        const scheda = w.get('[data-testid="card-credito"]');
        await scheda.trigger('click');
        const fascia = w.get('[data-testid="credito-per-gestione"]');
        expect(fascia.get('p').text().replace(/\s+/g, ' ')).toBe('Conguaglio della vendita del 15/06/2025, per gestione · € 5.110,69 da versare, nei saldi del 2025');
        expect(fascia.findAll('[data-testid="riga-per-gestione"]')).toHaveLength(6);
        expect(fascia.findAll('[data-testid="riga-per-gestione"]')[1].text().replace(/\u00a0/g, ' ')).toContain('Rifacimento facciata');
        expect(fascia.findAll('[data-testid="riga-per-gestione"]')[1].text()).not.toContain('da versare');
        expect(scheda.classes()).toContain('border-slate-900');

        await scheda.trigger('click');
        expect(w.find('[data-testid="credito-per-gestione"]').exists()).toBe(false);
    });

    test('con un conguaglio di un passaggio la scheda ha una riga in più, e non dice «Nessun credito attivo» accanto al credito del conguaglio', () => {
        const w = monta({ credito_disponibile: '€ 30,14', credito_disponibile_raw: 3014, credito_da_versare_raw: 0, credito_lordo_raw: 0, credito_lordo: '€ 0,00',
            credito_conguaglio: '− € 90,14', credito_conguaglio_raw: -9014, compensabile_rate: 0 });

        expect(w.get('[data-testid="credito-conguaglio"]').text()).toBe('compreso il conguaglio del passaggio: − € 90,14');
        expect(w.get('[data-testid="riga-del-credito"] span').text()).toBe('nessun credito sulle quote');
        expect(testo(w)).not.toContain('Nessun credito attivo');
    });

    test('il riporto di «Approva il 2026» non ancora in un piano (Coda 903): Conti ha € 564,02 da versare, € 308,40 dal 2026 e la rata di € 255,62; niente parole sui passaggi', () => {
        const w = monta({ credito_da_versare: '€ 564,02', credito_da_versare_raw: 56402, credito_lordo: '€ 0,00', credito_lordo_raw: 0, credito_conguaglio: '+ € 308,40', credito_conguaglio_raw: 30840,
            credito_conguaglio_origine: { frase: 'Saldo del 2026', nei_saldi: 'del 2027' }, credito_conguaglio_dei_passaggi: false, compensabile_rate: 0 });

        expect(w.get('[data-testid="titolo-del-credito"]').text()).toBe('Da versare');
        expect(w.get('[data-testid="credito-da-versare"]').text()).toBe('€ 564,02');
        expect(testo(w)).toContain('Saldo del 2026: + € 308,40. Nessun credito sulle quote.');
        expect(w.find('[data-testid="saldi-non-nel-piano"]').exists()).toBe(true);
        expect(testo(w)).not.toContain('passaggio');
    });

    test('gli stessi soldi da un passaggio: le parole restano «Conguaglio da versare»', () => {
        const w = monta({ credito_da_versare: '€ 308,40', credito_da_versare_raw: 30840, credito_lordo: '€ 0,00', credito_lordo_raw: 0, credito_conguaglio: '+ € 308,40', credito_conguaglio_raw: 30840,
            credito_conguaglio_origine: { frase: 'Conguaglio del passaggio del 15/11/2026', nei_saldi: 'del 2026' }, credito_conguaglio_dei_passaggi: true, compensabile_rate: 0 });

        expect(w.get('[data-testid="titolo-del-credito"]').text()).toBe('Conguaglio da versare');
        expect(w.get('[data-testid="credito-da-versare"]').text()).toBe('€ 308,40 da versare');
        expect(testo(w)).toContain('Conguaglio del passaggio del 15/11/2026. Nessun credito sulle quote.');
        expect(w.find('[data-testid="saldi-non-nel-piano"]').exists()).toBe(false);
    });

    test('una rata coperta: «copre 1 rata»', () => {
        const w = monta({ credito_disponibile: '€ 20,00', credito_disponibile_raw: 2000, credito_da_versare_raw: 0, credito_lordo_raw: 2000, credito_lordo: '€ 20,00', compensabile_rate: 1 });

        expect(w.get('[data-testid="riga-del-credito"] span').text()).toBe('€ 20,00 sulle quote · copre 1 rata');
    });

    test('il versato su una rata non ancora emessa sta sotto il saldo finale', () => {
        const w = monta({ versato_su_bozze_raw: 4000, versato_su_bozze_frase: 'di cui € 40,00 versati su una rata non ancora emessa' });

        expect(w.get('[data-testid="versato-su-bozze"]').text()).toBe('di cui € 40,00 versati su una rata non ancora emessa');
        expect(w.get('[data-testid="versato-su-bozze"]').classes()).toContain('text-xs');
    });

    test('con una gestione sola non ci sono righe per gestione', () => {
        const w = monta({ ...BICE, credito_per_gestione: [{ gestione_id: 1, gestione_nome: 'Gestione ordinaria', importo_cents: 0, importo_formatted: '€ 0,00', credito_cents: 0, da_versare_cents: 98000, frase: '€ 980,00 da versare' }] });

        expect(w.find('[data-testid="credito-per-gestione"]').exists()).toBe(false);
    });
});

describe('il rimborso a chi ha da versare chiede una conferma', () => {
    test('con € 980,00 da versare il modulo non parte: si apre «Bice ha € 980,00 da versare. Rimborsi lo stesso?», e parte con «Rimborsa»', async () => {
        inviato.mockClear();
        const w = monta(BICE);

        await w.get('form').trigger('submit');

        expect(inviato).not.toHaveBeenCalled();
        expect(conferma(w).props('modelValue')).toBe(true);
        expect(w.get('[data-testid="conferma-rimborso"]').text().replace(/\s+/g, ' ')).toBe('Bice ha € 980,00 da versare. Rimborsi lo stesso?');

        conferma(w).vm.$emit('confirm');
        await w.vm.$nextTick();

        expect(inviato).toHaveBeenCalledTimes(1);
        expect(conferma(w).props('modelValue')).toBe(false);
    });

    test('senza niente da versare il rimborso parte subito, senza la domanda', async () => {
        inviato.mockClear();
        const w = monta({ credito_disponibile: '€ 20,00', credito_disponibile_raw: 2000, credito_da_versare_raw: 0, credito_lordo_raw: 2000, credito_lordo: '€ 20,00' });

        await w.get('form').trigger('submit');

        expect(inviato).toHaveBeenCalledTimes(1);
        expect(conferma(w).props('modelValue')).toBe(false);
    });
});
