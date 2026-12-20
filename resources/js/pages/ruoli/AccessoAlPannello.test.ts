// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La frase sotto l'interruttore «Entra nel pannello amministratore» nelle pagine «Nuovo ruolo» e «Modifica ruolo»
 * (decisione 138.2). Fino alla grafica nuova (decisioni 949 e 950) stava nella finestrella accanto alla casella «Dai
 * accesso al layout amministratore»; adesso si legge sempre, e la frase è la stessa.
 *
 * L'accesso al pannello non è solo il menù: alcune pagine del pannello non hanno permessi propri e si aprono con il
 * solo accesso (il gestionale di ogni condominio, con i fornitori delle sue fatture e dei suoi pagamenti: Coda 110),
 * altre chiedono anche i loro permessi, e fra queste i fornitori, con i permessi delle anagrafiche (Coda 402): la
 * scheda, l'elenco e i moduli del fornitore. Nel gestionale le unità e i loro documenti chiedono anche «Modifica condomini», i caricamenti
 * delle altre schede «Crea documenti archivio». La frase lo dice nelle due pagine; che sia vera lo fissa dalla rotta
 * `tests/Feature/Users/AccessoAlPannelloDelRuoloTest.php`.
 *
 * Le due pagine sono scritte in italiano nel codice, e la frase con loro. I test cercano i pezzi della frase, non la
 * frase intera.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { name: 'Link', template: '<a><slot /></a>' },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const NuovoRuolo = (await import('./NuovoRuolo.vue')).default;
const ModificaRuolo = (await import('./ModificaRuolo.vue')).default;

const permessi = [{ id: 12, name: 'Visualizza comunicazioni', description: 'Vede le comunicazioni' }];

function testoDi(pagina: 'NuovoRuolo' | 'ModificaRuolo'): string {
    const opzioni = { global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } } };
    const w = pagina === 'NuovoRuolo'
        ? shallowMount(NuovoRuolo, { ...opzioni, props: { permissions: permessi as never } })
        : shallowMount(ModificaRuolo, {
            ...opzioni,
            props: {
                role: { id: 7, name: 'Segreteria «Aurora»', description: 'Ruolo su misura', permissions: [] } as never,
                permissions: permessi as never,
            },
        });

    return w.text().replace(/\s+/g, ' ');
}

describe.each(['NuovoRuolo', 'ModificaRuolo'] as const)('%s — che cosa apre l\'accesso al pannello (decisione 138.2)', (pagina) => {
    test('dice che alcune pagine del pannello si aprono con il solo accesso: il gestionale di ogni condominio e i fornitori delle sue fatture e dei suoi pagamenti, con i loro dati (Coda 110)', () => {
        const testo = testoDi(pagina);

        expect(testo).toContain('Alcune pagine del pannello non hanno permessi propri e si aprono con il solo accesso');
        expect(testo).toContain(
            'fra queste il gestionale di ogni condominio (contabilità, unità, titolari e i loro dati) e i fornitori delle fatture e dei pagamenti, con i loro dati.',
        );
    });

    test('non dice che i fornitori in quanto sezione si aprono con il solo accesso: la scheda e l\'elenco chiedono i permessi delle anagrafiche (Coda 402)', () => {
        const prima = testoDi(pagina).split('Altre sezioni')[0];

        // Fra le pagine che si aprono con il solo accesso i fornitori compaiono solo come quelli delle fatture e dei pagamenti.
        expect(prima.replace('i fornitori delle fatture e dei pagamenti', '')).not.toContain('fornitori');
    });

    test('dice che altre sezioni chiedono anche i loro permessi, fra queste i fornitori con quelli delle anagrafiche, nel campo «Permessi» della pagina', () => {
        const testo = testoDi(pagina);

        expect(testo).toContain('Altre sezioni, come comunicazioni, segnalazioni, agenda, le anagrafiche e i fornitori, chiedono anche i loro permessi');
        expect(testo).toContain('(per i fornitori quelli delle anagrafiche)');
        expect(testo).toContain('da scegliere in «Permessi»');
        expect(testo).toContain('Permessi');
    });

    test('dice che nel gestionale le unità, la struttura, le tabelle e i millesimi chiedono anche «Modifica condomini» e caricare un file «Crea documenti archivio»', () => {
        expect(testoDi(pagina)).toContain(
            'Nel gestionale, creare, modificare ed eliminare le unità e i loro documenti, le palazzine, le scale e le tabelle millesimali, e salvare i millesimi, chiede anche «Modifica condomini»; caricare un file nelle altre schede (fatture, lettere, dispense, accordi di rientro, rendiconto) chiede «Crea documenti archivio».',
        );
    });

    test('non dice più che la casella mostra soltanto il layout', () => {
        expect(testoDi(pagina)).not.toContain('permette di mostrare il layout amministratore con funzioni avanzate');
    });

    test('la frase sta sotto «Entra nel pannello amministratore», nell\'etichetta dell\'interruttore, e si legge senza aprire niente', () => {
        const opzioni = { global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } } };
        const w = pagina === 'NuovoRuolo'
            ? shallowMount(NuovoRuolo, { ...opzioni, props: { permissions: permessi as never } })
            : shallowMount(ModificaRuolo, {
                ...opzioni,
                props: { role: { id: 7, name: 'Segreteria', description: 'Ruolo', permissions: [] } as never, permissions: permessi as never },
            });
        const etichetta = w.get('label[for="accessAdmin"]');

        expect(etichetta.text()).toContain('Entra nel pannello amministratore');
        expect(etichetta.get('[data-frase-pannello]').text()).toContain('Alcune pagine del pannello non hanno permessi propri e si aprono con il solo accesso');
        expect(w.findComponent({ name: 'HoverCard' }).exists()).toBe(false);
    });
});

describe('ModificaRuolo — la pagina toccata, aperta e inviata', () => {
    test('aperta e inviata senza toccare niente, manda i dati ricevuti: nome e descrizione, i permessi del ruolo e la casella del pannello', async () => {
        vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
        const ruolo = {
            id: 7, name: 'Segreteria «Aurora» & C.', description: "Ruolo d'ufficio <b>",
            permissions: [
                { id: 1, name: 'Accesso pannello amministratore', description: 'x' },
                { id: 12, name: 'Visualizza comunicazioni', description: 'x' },
                { id: 15, name: 'Visualizza segnalazioni', description: 'x' },
            ],
        };
        const w = shallowMount(ModificaRuolo, {
            props: { role: ruolo as never, permissions: permessi as never },
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });
        await w.vm.$nextTick();

        (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

        const chiamata = vi.mocked(router.put).mock.calls.at(-1)!;
        expect(chiamata[0]).toBe('/ruoli.update');
        expect(chiamata[1]).toEqual({
            name: 'Segreteria «Aurora» & C.',
            description: "Ruolo d'ufficio <b>",
            permissions: [12, 15],
            accessAdmin: true,
        });
    });
});
