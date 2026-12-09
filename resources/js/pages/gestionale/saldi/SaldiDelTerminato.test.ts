// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina dei saldi con l'esercizio terminato (S02, decisione 1105; 1.13.0-beta.2). Il caso (laboratorio, K44): il 10/02/2027, con il
 * 2026 terminato, il saldo di Rossi di € 320,00 si corregge a € 230,00 dalla pagina del 2026.
 *
 * - La pagina offre i due esercizi, «Esercizio 2027, in corso» e «Esercizio 2026, terminato», segna quello scelto e porta il terminato nell'indirizzo;
 *   nel terminato dice la frase del server e lo passa al pannello.
 * - Il pannello del terminato non offre «Aggiungi credito» né «Aggiungi debito» (un saldo nuovo si scrive nell'in corso); il saldo libero ha la matita, quello
 *   preso dal piano «Preventivo 2026» ha il lucchetto con la frase e niente matita, e l'avviso «Ricalcola» non c'è. Nell'in corso tutto come prima.
 *
 * Che cosa non copre: le props e la correzione del server (`tests/Feature/Gestionale/Beta2_113SaldiDelTerminatoNellaPaginaTest.php`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), reload: vi.fn(), patch: vi.fn(), get: vi.fn() },
    usePage: () => ({ props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
const indirizzo = (nome: string, parametri: Record<string, unknown> = {}) => `/${nome}?${new URLSearchParams(Object.entries(parametri).map(([k, v]) => [k, String(v)]))}`;
(globalThis as unknown as { route: unknown }).route = indirizzo;

const SaldiList = (await import('./SaldiList.vue')).default;
const SaldiDetailPanel = (await import('@/components/gestionale/saldi/SaldiDetailPanel.vue')).default;

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

const FRASE = 'Saldi dell\'«Esercizio 2026», terminato: si correggono finché nessun piano li ha presi, e quelli presi da un piano si correggono dal piano. '
    + 'Un saldo nuovo si scrive nell\'«Esercizio 2027», in corso. Nella creazione di un suo piano rate i saldi liberi di qui sono a parte, e il piano li '
    + 'prende se restano spuntati.';
const ESERCIZI = [
    { id: 42, nome: 'Esercizio 2027', stato: 'in corso', scelto: false },
    { id: 41, nome: 'Esercizio 2026', stato: 'terminato', scelto: true },
];

describe('la pagina dei saldi: l\'in corso e il terminato', () => {
    const stubs = {
        GestionaleLayout: { template: '<div><slot /></div>' }, StrutturaLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' },
        SaldiGuide: true, DichiaraOrigineDialog: true, Head: { template: '<span />' },
        SaldiDetailPanel: { name: 'SaldiDetailPanel', props: ['immobile', 'terminato'], template: '<div data-testid="pannello">{{ terminato ? \'terminato\' : \'in corso\' }}</div>' },
    };
    const IMMOBILI = [{ id: 5, nome: 'Interno 4', interno: '4', saldi: [], anagrafiche: [] }];
    async function monta(extra: Record<string, unknown>) {
        w = mount(SaldiList, {
            attachTo: document.body,
            props: { condominio: { id: 28, nome: 'Via dei Tigli 4' } as never, condomini: [], esercizio: { id: 41, nome: 'Esercizio 2026' }, immobili: IMMOBILI as never,
                gestioni: [], saldi_incassabili: [], ...extra },
            global: { stubs },
        });
        await flushPromises();
    }
    const voce = (id: number) => document.body.querySelector(`[data-testid="esercizio-dei-saldi-${id}"]`) as HTMLAnchorElement;

    test('i due esercizi, quello scelto segnato; il terminato nell\'indirizzo, l\'in corso senza', async () => {
        await monta({ esercizi_della_pagina: ESERCIZI, terminato: true, frase_del_terminato: FRASE });

        expect(normalizza(voce(42).textContent)).toBe('Esercizio 2027, in corso');
        expect(normalizza(voce(41).textContent)).toBe('Esercizio 2026, terminato');
        expect(voce(41).getAttribute('aria-current')).toBe('page');
        expect(voce(42).getAttribute('aria-current')).toBeNull();
        expect(voce(41).getAttribute('href')).toBe('/gestionale.saldi.index?condominio=28&esercizio=41');
        expect(voce(42).getAttribute('href')).toBe('/gestionale.saldi.index?condominio=28');
    });

    test('nel terminato la frase del server, e il pannello lo sa', async () => {
        await monta({ esercizi_della_pagina: ESERCIZI, terminato: true, frase_del_terminato: FRASE });
        (document.body.querySelector('button.w-full') as HTMLButtonElement).click();
        await flushPromises();

        expect(normalizza(document.body.querySelector('[data-testid="frase-del-terminato"]')!.textContent)).toBe(FRASE);
        expect(normalizza(document.body.querySelector('[data-testid="pannello"]')!.textContent)).toBe('terminato');
    });

    test('controprova: senza un terminato né la scelta né la frase, e il pannello è dell\'in corso', async () => {
        await monta({ esercizi_della_pagina: [], terminato: false, frase_del_terminato: null });
        (document.body.querySelector('button.w-full') as HTMLButtonElement).click();
        await flushPromises();

        expect(document.body.querySelector('[data-testid="esercizi-della-pagina"]')).toBeNull();
        expect(document.body.querySelector('[data-testid="frase-del-terminato"]')).toBeNull();
        expect(normalizza(document.body.querySelector('[data-testid="pannello"]')!.textContent)).toBe('in corso');
    });
});

describe('il pannello del terminato', () => {
    const GESTIONE = { id: 7, nome: 'Ordinaria', tipo: 'ordinaria', saldo_applicato: true };
    const base = { origine: 'manuale', gestione_id: 7, gestione: GESTIONE, e_bloccato: false };
    const ROSSI = { ...base, id: 1, saldo_iniziale: 32000, is_applicato: false, piano_rate_id: null, piano_rate: null, anagrafica_id: 11, anagrafica: { id: 11, nome: 'Rossi', cognome: '' } };
    const VERDI = { ...base, id: 2, saldo_iniziale: 15000, is_applicato: true, piano_rate_id: 3, piano_rate: { id: 3, nome: 'Preventivo 2026' }, anagrafica_id: 12,
        anagrafica: { id: 12, nome: 'Verdi', cognome: '' } };

    async function pannello(terminato: boolean) {
        w = mount(SaldiDetailPanel, {
            attachTo: document.body,
            props: { immobile: { id: 5, nome: 'Interno 4', interno: '4', anagrafiche: [], saldi: [ROSSI, VERDI] } as never, gestioni: [GESTIONE],
                esercizio: { id: 41, nome: 'Esercizio 2026' }, condominio: { id: 28, nome: 'Via dei Tigli 4' } as never, valoriInCentesimi: true, terminato },
        });
        await w.findAll('button').find((b) => b.text().includes('Ordinaria'))!.trigger('click');
        await flushPromises();
    }
    const matite = () => w!.findAll('button').filter((b) => b.attributes('class')?.includes('hover:text-indigo-500')).length;

    test('niente «Aggiungi»; Rossi libero con la matita, Verdi preso dal piano con il lucchetto e la frase; niente avviso «Ricalcola»', async () => {
        await pannello(true);
        const t = normalizza(w!.text());

        expect(t).not.toContain('Aggiungi credito');
        expect(t).not.toContain('Aggiungi debito');
        expect(matite()).toBe(1);
        const preso = w!.findAll('[data-testid="preso-nel-terminato"]');
        expect(preso).toHaveLength(1);
        expect(preso[0].attributes('title')).toBe('Il piano rate «Preventivo 2026» ha già preso questo saldo: si corregge dal piano.');
        expect(t).not.toContain('Ricalcola');
    });

    test('controprova: nell\'in corso «Aggiungi», due matite e l\'avviso come prima', async () => {
        await pannello(false);
        const t = normalizza(w!.text());

        expect(t).toContain('Aggiungi credito');
        expect(t).toContain('Aggiungi debito');
        expect(matite()).toBe(2);
        expect(w!.findAll('[data-testid="preso-nel-terminato"]')).toHaveLength(0);
        expect(t).toContain('Ricalcola');
    });
});
