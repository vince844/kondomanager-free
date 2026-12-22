// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'estratto conto per esercizi: il menu in alto a caselle («Esercizi da leggere e stampare», di serie quello di oggi, almeno uno spuntato), un blocco
 * per esercizio con il più recente in alto, «Mostra i movimenti» sull'esercizio nascosto nell'apertura e «Nascondi» su un blocco passato, la riga della
 * differenza fra due blocchi; l'esercizio chiuso in testa con la sua fascia e senza i pulsanti che modificano.
 *
 * Le cifre, il 404 e la stampa li prova il server (`Beta16EstrattoContoPerEserciziTest.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';
import { Checkbox } from '@/components/ui/checkbox';

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        Head: { template: '<span />' },
        usePage: () => ({ url: '/admin/gestionale/28/anagrafiche/7/estratto-conto', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
// Come Ziggy: i parametri che la rotta non ha vanno nella query.
const rotta = (name: string, params: Record<string, unknown> = {}) => `/${name}?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)]))}`;
(globalThis as unknown as { route: unknown }).route = rotta;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;
const ScrittaDelRiporto = (await import('@/components/gestionale/ScrittaDelRiporto.vue')).default;

const Intestazione = { name: 'PageHeaderGuide', props: ['esercizio'], template: '<div><slot name="esercizio" /><slot name="actions" /></div>' };
const ESERCIZI = [
    { id: 6, nome: 'Esercizio 2026', stato: 'aperto', anno: '2026' },
    { id: 5, nome: 'Esercizio 2025', stato: 'chiuso', anno: '2025' },
    { id: 4, nome: 'Esercizio 2024', stato: 'chiuso', anno: '2024' },
];
const RIGA = (id: number, data: string, protocollo: string) => ({ id, data, protocollo, descrizione: 'Emissione', gestione: null, dettagli: [], note: null, tipo_icona: 'bill',
    dare: 5000, avere: 0, saldo: 5000, breakdown: null, scrittura_id: id, tipo_movimento: 'emissione_rata', stato_scrittura: 'registrata', stornabile: false, storna_annullata: false });
const BLOCCO_2026 = {
    esercizio: { id: 6, nome: 'Esercizio 2026', anno: '2026', stato: 'aperto', inizio: '01/01/2026', fine: '31/12/2026' }, di_oggi: true,
    apertura_raw: 1000, apertura: '€ 10,00', dai_precedenti_raw: 1000, precedente: { id: 5, anno: '2025', mostrato: false },
    righe: [RIGA(1, '05/01/2026', 'SCR-2026-00001')], chiusura_raw: 0, chiusura: '€ 0,00', etichetta_chiusura: 'Saldo a oggi', differenza: null,
};
const BLOCCO_2025 = {
    esercizio: { id: 5, nome: 'Esercizio 2025', anno: '2025', stato: 'chiuso', inizio: '01/01/2025', fine: '31/12/2025' }, di_oggi: false,
    apertura_raw: 0, apertura: '€ 0,00', dai_precedenti_raw: 0, precedente: { id: 4, anno: '2024', mostrato: false },
    righe: [RIGA(2, '05/01/2025', 'SCR-2025-00001')], chiusura_raw: 1000, chiusura: '€ 10,00', etichetta_chiusura: 'Saldo al 31/12/2025, riportato nel 2026', differenza: null,
};
const STATS = { totale_addebiti: '€ 50,00', totale_versamenti: '€ 60,00', saldo_finale: '€ 0,00', saldo_raw: 0, saldo_iniziale: '€ 10,00', saldo_iniziale_raw: 1000,
    saldo_iniziale_precedenti: 'di cui € 10,00 dagli esercizi precedenti', credito_disponibile: '€ 30,00', credito_disponibile_raw: 3000, credito_lordo: '€ 30,00',
    credito_lordo_raw: 3000, credito_per_gestione: [], compensabile: '€ 30,00', compensabile_raw: 3000, compensabile_frase: 'Copre la rata 2', compensabile_rata_id: 9 };
const QUOTA = { id: 11, rata: 1, piano: 'Preventivo 2026', gestione: 'Ordinaria', immobile: 'Int. A', origine: 'eccedenza', conto: 'crediti_condomini', a_giornale: true,
    credito_cents: 3000, credito_formattato: '€ 30,00', credito_euro: '30,00' };

function monta(extra: Record<string, unknown> = {}) {
    return shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 6, nome: 'Esercizio 2026', stato: 'aperto' } as never,
            esercizi: ESERCIZI, esercizio_aperto_id: 6, esercizio_di_oggi_id: 6, esercizi_scelti: [6], blocchi: [BLOCCO_2026], fascia_chiuso: null, avviso_esercizio: null,
            anagrafica: { id: 7, nome: 'Ugo', codice_fiscale: null, immobili: [] } as never, timeline: BLOCCO_2026.righe,
            stats: STATS,
            rimborso: { quote: [QUOTA], casse: [], credito_in_saldi: 0, rate_da_pagare: 0, in_attesa_cents: 0, altro_esercizio: false },
            addebiti: [{ rata_id: 1 }] as never,
            ...extra,
        },
        global: { renderStubDefaultSlot: true, stubs: { PageHeaderGuide: Intestazione }, mocks: { route: rotta } },
    });
}
const caselle = (w: ReturnType<typeof monta>) => w.get('[data-testid="voci-esercizi"]').findAllComponents(Checkbox);
/** Il testo di un elemento come si legge: i pezzi dei suoi elementi separati da uno spazio. */
const parole = (el: Element) => {
    const pezzi: string[] = [];
    const giro = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    while (giro.nextNode()) pezzi.push(giro.currentNode.textContent ?? '');
    return pezzi.join(' ').replace(/\s+/g, ' ').replace(/ ([,.:])/g, '$1').trim();
};
const testo = (w: ReturnType<typeof monta>, sel: string) => parole(w.get(sel).element);

describe('il menu degli esercizi, in alto, a caselle', () => {
    test('un pulsante con gli anni scelti; dentro il titolo, una casella per esercizio con il suo stato; di serie spuntato solo quello di oggi, e non si toglie', () => {
        const w = monta();

        expect(testo(w, '[data-testid="esercizi-scelti"]')).toBe('2026');
        expect(testo(w, '[data-testid="voci-esercizi"]')).toContain('Esercizi da leggere e stampare');
        expect(testo(w, '[data-testid="voce-esercizio-6"]')).toBe('Esercizio 2026 aperto');
        expect(testo(w, '[data-testid="voce-esercizio-5"]')).toBe('Esercizio 2025 chiuso');
        expect(caselle(w).map(c => c.props('modelValue'))).toEqual([true, false, false]);
        // L'ultimo spuntato non si toglie.
        expect(caselle(w).map(c => c.props('disabled'))).toEqual([true, false, false]);
    });

    test('con il 2026 e il 2025 il pulsante dice «2026 + 2025»', () => {
        const w = monta({ esercizi_scelti: [6, 5], blocchi: [BLOCCO_2026, { ...BLOCCO_2025, precedente: { id: 4, anno: '2024', mostrato: false } }] });

        expect(testo(w, '[data-testid="esercizi-scelti"]')).toBe('2026 + 2025');
        expect(caselle(w).map(c => c.props('modelValue'))).toEqual([true, true, false]);
        expect(caselle(w).map(c => c.props('disabled'))).toEqual([false, false, false]);
    });

    test('spuntare il 2025 porta la pagina su «?esercizi=6,5»; togliere il 2025 torna a quella di serie, senza parametro', () => {
        const visita = vi.spyOn(router, 'visit').mockImplementation(() => undefined as never);

        caselle(monta()).at(1)!.vm.$emit('update:modelValue', true);
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7&esercizi=6%2C5', { preserveState: true, preserveScroll: true });

        caselle(monta({ esercizi_scelti: [6, 5], blocchi: [BLOCCO_2026, BLOCCO_2025] })).at(1)!.vm.$emit('update:modelValue', false);
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7', { preserveState: true, preserveScroll: true });

        // Il solo 2025: un altro esercizio, il parametro resta.
        caselle(monta({ esercizi_scelti: [6, 5], blocchi: [BLOCCO_2026, BLOCCO_2025] })).at(0)!.vm.$emit('update:modelValue', false);
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7&esercizi=5', { preserveState: true, preserveScroll: true });
        visita.mockRestore();
    });
});

describe('i blocchi', () => {
    test('di serie un blocco: il saldo iniziale riportato dal 2025 con «Mostra i movimenti», le righe, «Saldo a oggi»; la scheda dice quanto viene da prima', () => {
        const visita = vi.spyOn(router, 'visit').mockImplementation(() => undefined as never);
        const w = monta();

        expect(w.findAll('[data-testid^="blocco-"]').map(b => b.attributes('data-testid'))).toEqual(['blocco-6']);
        expect(testo(w, '[data-testid="riportato-da"]')).toBe('Riportato dall\'esercizio 2025 · Mostra i movimenti');
        expect(testo(w, '[data-testid="chiusura-blocco"]')).toBe('Saldo a oggi € 0,00');
        expect(testo(w, '[data-testid="saldo-iniziale-precedenti"]')).toBe('di cui € 10,00 dagli esercizi precedenti');
        // Il protocollo non va a capo.
        expect(w.get('[data-testid="protocollo"]').classes()).toContain('whitespace-nowrap');

        w.get('[data-testid="mostra-5"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7&esercizi=6%2C5', { preserveState: true, preserveScroll: true });
        visita.mockRestore();
    });

    test('con il 2025 mostrato: il più recente in alto, «qui sotto» nell\'apertura del 2026, «Nascondi» sul 2025 e non sul 2026', () => {
        const visita = vi.spyOn(router, 'visit').mockImplementation(() => undefined as never);
        const w = monta({ esercizi_scelti: [6, 5], blocchi: [{ ...BLOCCO_2026, precedente: { id: 5, anno: '2025', mostrato: true } }, BLOCCO_2025] });

        expect(w.findAll('[data-testid^="blocco-"]').map(b => b.attributes('data-testid'))).toEqual(['blocco-6', 'blocco-5']);
        expect(w.findAll('[data-testid="titolo-blocco"]').map(t => parole(t.element))).toEqual(['Esercizio 2026 · aperto', 'Esercizio 2025 · chiuso Nascondi']);
        expect(w.findAll('[data-testid="riportato-da"]').map(t => parole(t.element)))
            .toEqual(['Riportato dall\'esercizio 2025, qui sotto', 'Riportato dall\'esercizio 2024 · Mostra i movimenti']);
        expect(w.findAll('[data-testid="chiusura-blocco"]').map(t => parole(t.element)))
            .toEqual(['Saldo a oggi € 0,00', 'Saldo al 31/12/2025, riportato nel 2026 € 10,00']);
        expect(w.find('[data-testid="nascondi-6"]').exists()).toBe(false);

        w.get('[data-testid="nascondi-5"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7', { preserveState: true, preserveScroll: true });
        visita.mockRestore();
    });

    test('una differenza fra la chiusura del 2025 e l\'apertura del 2026 non si nasconde: una riga fra i due la dice', () => {
        const frase = 'Fra il saldo al 31/12/2025 e il saldo iniziale del 2026: + € 25,00 (saldi iniziali registrati nel 2026, o saldi non riportati).';
        const w = monta({ esercizi_scelti: [6, 5], blocchi: [{ ...BLOCCO_2026, precedente: { id: 5, anno: '2025', mostrato: true }, differenza: { raw: 2500, frase } }, BLOCCO_2025] });

        expect(w.get('[data-testid="blocco-6"]').get('[data-testid="differenza-blocchi"]').text()).toBe(frase);
    });
});

describe('l\'esercizio chiuso da solo', () => {
    const FASCIA = { anno: '2025', fine: '31/12/2025', oggi_raw: 4000, oggi: '€ 40,00', frase_oggi: 'Oggi Ugo deve € 40,00.', di_oggi: { id: 6, anno: '2026' }, credito_al_raw: 0, credito_al: '€ 0,00' };
    const chiuso = () => monta({
        esercizio: { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' }, esercizi_scelti: [5], blocchi: [{ ...BLOCCO_2025, precedente: null }], fascia_chiuso: FASCIA,
        stats: { ...STATS, saldo_raw: 1000, saldo_finale: '€ 10,00', saldo_iniziale_precedenti: null },
        rimborso: { quote: [], casse: [], credito_in_saldi: 0, rate_da_pagare: 0, in_attesa_cents: 0, altro_esercizio: true },
    });

    test('la fascia dice che si legge e non si modifica, quanto deve oggi, e porta al 2026', () => {
        const visita = vi.spyOn(router, 'visit').mockImplementation(() => undefined as never);
        const w = chiuso();

        expect(testo(w, '[data-testid="fascia-chiuso"]'))
            .toBe('Esercizio chiuso Il 2025 com\'era il 31/12/2025: si legge, non si modifica. Oggi Ugo deve € 40,00. Apri il 2026 →');
        expect(testo(w, '[data-testid="titolo-saldo-finale"]')).toBe('Saldo al 31/12/2025');
        expect(testo(w, '[data-testid="card-credito-al"]')).toBe('Credito al 31/12/2025 € 0,00 nessun credito');
        expect(testo(w, '[data-testid="esercizi-della-tabella"]')).toBe('Esercizio 2025 · fino al 31/12/2025');

        w.get('[data-testid="apri-esercizio-di-oggi"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/gestionale.anagrafiche.estratto-conto?condominio=28&anagrafica=7');
        visita.mockRestore();
    });

    test('niente «+ Nuovo», «Spese del ritardo», «Rimborsa», «Compensa»; «Prepara una lettera» resta', () => {
        const w = chiuso();

        for (const id of ['card-nuovo-addebito', 'card-spese-del-ritardo', 'voce-nuovo-addebito', 'voce-spese-del-ritardo', 'rimborsa', 'compensa', 'card-credito']) {
            expect(w.find(`[data-testid="${id}"]`).exists(), id).toBe(false);
        }
        expect(w.find('[data-testid="card-prepara-una-lettera"]').exists()).toBe(true);
        expect(w.find('[data-testid="prepara-una-lettera"]').exists()).toBe(true);
    });

    test('«Addebiti personali» dice fino a quale esercizio li conta', () => {
        const card = (w: ReturnType<typeof monta>) => testo(w, '[data-testid="card-addebiti-personali"]');
        const conAddebiti = (addebiti: unknown[]) => monta({
            esercizio: { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' }, esercizi_scelti: [5], blocchi: [{ ...BLOCCO_2025, precedente: null }], fascia_chiuso: FASCIA, addebiti: addebiti as never,
        });

        expect(card(conAddebiti([]))).toBe('Addebiti personali € 0,00 Nessun addebito personale fino al 2025');
        expect(card(conAddebiti([{ rata_id: 1, importo: 5000 }]))).toBe('Addebiti personali € 50,00 1 addebito fino al 2025');
        expect(card(conAddebiti([{ rata_id: 1, importo: 5000 }, { rata_id: 2, importo: 2000 }]))).toBe('Addebiti personali € 70,00 2 addebiti fino al 2025');
        // Sull'esercizio di oggi come sempre.
        expect(card(monta({ addebiti: [{ rata_id: 1, importo: 5000 }] as never }))).toContain('1 addebito · nel saldo');
    });

    test('controprova: sull\'esercizio di oggi i pulsanti ci sono e la fascia no', () => {
        const w = monta();

        for (const id of ['card-nuovo-addebito', 'card-spese-del-ritardo', 'voce-nuovo-addebito', 'voce-spese-del-ritardo', 'rimborsa', 'compensa', 'card-credito']) {
            expect(w.find(`[data-testid="${id}"]`).exists(), id).toBe(true);
        }
        expect(w.find('[data-testid="fascia-chiuso"]').exists()).toBe(false);
    });
});

describe('i movimenti in un esercizio dopo quello di oggi', () => {
    test('una riga sotto il menu li dice; senza, niente riga', () => {
        const frase = 'Dopo il 2026 ci sono movimenti nel 2027: aggiungilo dal menu.';

        expect(testo(monta({ avviso_dopo: frase }), '[data-testid="avviso-dopo"]')).toBe(frase);
        expect(monta({ avviso_dopo: null }).find('[data-testid="avviso-dopo"]').exists()).toBe(false);
        expect(monta().find('[data-testid="avviso-dopo"]').exists()).toBe(false);
    });
});

describe('da dove viene il riporto (Coda 1115)', () => {
    const CONGUAGLIO_2025 = '/admin/gestionale/28/esercizi/5/rendiconto/conguaglio?solo=p7';
    const RIPORTO = { ...RIGA(3, '01/01/2026', ''), descrizione: 'Rata 4, riportata nel 2026: −€ 200,00', tipo_movimento: 'riporto_chiusura', scrittura_id: null, riporto_href: CONGUAGLIO_2025 };
    const scritte = (w: ReturnType<typeof monta>) => w.findAllComponents(ScrittaDelRiporto).map((c) => [c.props('testo'), c.props('href') ?? null]);

    test('sotto il «Saldo iniziale», una scritta per saldo riportato, ognuna verso il conguaglio da cui viene', () => {
        const w = monta({ saldo_iniziale_riporti: [{ descrizione: 'Dal 2025: conguaglio € 100,00, rate non pagate € 200,00', href: CONGUAGLIO_2025 }] });
        const sotto = w.findAll('[data-testid="riporto-del-saldo-iniziale"]');

        expect(sotto).toHaveLength(1);
        expect(sotto[0].findComponent(ScrittaDelRiporto).props()).toMatchObject({ testo: 'Dal 2025: conguaglio € 100,00, rate non pagate € 200,00', href: CONGUAGLIO_2025 });
    });

    test('senza saldi riportati la card non ha scritte in più', () => {
        expect(monta().find('[data-testid="riporto-del-saldo-iniziale"]').exists()).toBe(false);
    });

    test('la causale «Rata 4, riportata nel 2026» porta al conguaglio del 2025; le altre righe restano testo', () => {
        const w = monta({ blocchi: [{ ...BLOCCO_2026, righe: [RIGA(1, '05/01/2026', 'SCR-2026-00001'), RIPORTO] }] });

        expect(scritte(w)).toEqual([['Emissione', null], ['Rata 4, riportata nel 2026: −€ 200,00', CONGUAGLIO_2025]]);
        expect(w.findAll('[data-testid="causale-del-riporto"]')).toHaveLength(1);
    });
});
