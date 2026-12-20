// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Manca un condominio?» nei moduli «Nuova» e «Modifica» anagrafica del pannello manda a creare il condominio solo chi
 * lo può fare (Coda 403, decisione 924).
 *
 * Il collegamento «Nuovo condominio» porta a `route('condomini.create')` in un'altra scheda (`<a target="_blank" rel="noopener">`,
 * non il `Link` di Inertia). La rotta chiede «Visualizza condomini» e la policy `create` chiede «Crea condomini»: il collegamento
 * compare solo con entrambi i permessi; senza, la frase dice soltanto quali condomìni compaiono nella tendina. Al ritorno sulla
 * scheda (`visibilitychange` con documento visibile) ricarica la sola prop `condomini` lasciando intatti i campi già scritti.
 *
 * In fondo, il modulo di modifica aperto e inviato senza toccare niente: manda i dati che ha ricevuto.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import MenuFiltroMultiSelect from '@/components/MenuFiltroMultiSelect.vue';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => ({
        url: '/admin/anagrafiche/create',
        props: { flash: {}, auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('vue-select', () => ({ default: { name: 'VSelect', render: () => null } }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri?.id ? `/${parametri.id}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const AnagraficheNew = (await import('./AnagraficheNew.vue')).default;
const AnagraficheEdit = (await import('./AnagraficheEdit.vue')).default;

const passa = { template: '<div><slot /></div>' };

function monta(pagina: unknown, props: Record<string, unknown>) {
    return mount(pagina as never, {
        props: props as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a data-inertia-link :href="href"><slot /></a>' },
                VueDatePicker: true,
                HoverCard: passa, HoverCardTrigger: passa, HoverCardContent: passa,
            },
        },
    });
}

const MODULI = {
    'Nuova anagrafica': () => monta(AnagraficheNew, { condomini: [] }),
    'Modifica anagrafica': () => monta(AnagraficheEdit, { anagrafica: { id: 7, nome: 'Mario Rossi', indirizzo: 'Via Roma 1', condomini: [] }, condomini: [] }),
};

/** Il riquadro «Manca un condominio?»: il testo e i collegamenti che contiene. */
function mancaUnCondominio(modulo: keyof typeof MODULI) {
    const pagina = MODULI[modulo]();
    const riquadro = pagina.findAll('div.text-xs').find((d) => d.text().includes('Manca un condominio?'));
    expect(riquadro, 'il riquadro «Manca un condominio?» c\'è').toBeDefined();

    const risultato = {
        testo: riquadro!.text().replace(/\s+/g, ' ').trim(),
        collegamenti: riquadro!.findAll('a').map((a) => ({
            href: a.attributes('href'),
            target: a.attributes('target'),
            rel: a.attributes('rel'),
            inertia: a.attributes('data-inertia-link') !== undefined,
            testo: a.text().trim(),
        })),
    };
    pagina.unmount();
    return risultato;
}

afterEach(() => {
    vi.restoreAllMocks();
    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
});

beforeEach(() => {
    chiGuarda.ruoli = ['collaboratore'];
    chiGuarda.permessi = [
        'Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche',
        'Visualizza condomini', 'Crea condomini', 'Modifica condomini',
    ];
});

describe.each(Object.keys(MODULI) as (keyof typeof MODULI)[])('%s — «Manca un condominio?» porta a crearlo solo chi può (Coda 403, decisione 924)', (modulo) => {
    test('con «Visualizza» e «Crea condomini», come i ruoli di serie, il collegamento porta a condomini.create in un\'altra scheda', () => {
        const riquadro = mancaUnCondominio(modulo);

        expect(riquadro.collegamenti).toEqual([
            {
                href: '/condomini.create',
                target: '_blank',
                rel: 'noopener',
                inertia: false,
                testo: 'Nuovo condominio',
            },
        ]);
        expect(riquadro.testo).toBe("Manca un condominio? Crealo in Nuovo condominio (si apre in un'altra scheda).");
        expect(riquadro.testo).not.toContain('anagrafiche.tooltip.buildings_missing_registered_only');
    });

    test.each([
        ['i soli permessi delle anagrafiche', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche']],
        ['«Visualizza condomini» senza «Crea condomini»', ['Accesso pannello amministratore', 'Crea anagrafiche', 'Modifica anagrafiche', 'Visualizza condomini']],
        ['«Crea condomini» senza «Visualizza condomini»', ['Accesso pannello amministratore', 'Crea anagrafiche', 'Modifica anagrafiche', 'Crea condomini']],
    ])('con %s nessun collegamento e nessun «Crealo in»: la frase dice solo quali condomìni compaiono', (_caso, permessi) => {
        chiGuarda.ruoli = ['Su misura'];
        chiGuarda.permessi = permessi as string[];
        const riquadro = mancaUnCondominio(modulo);

        expect(riquadro.collegamenti).toEqual([]);
        expect(riquadro.testo).not.toContain('Crealo in');
        expect(riquadro.testo).toContain('anagrafiche.tooltip.buildings_missing_registered_only');
    });

    test('al ritorno sulla scheda ricarica solo i condomini e mantiene i campi già scritti', async () => {
        const reloadSpy = vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        const pagina = modulo === 'Nuova anagrafica'
            ? monta(AnagraficheNew, { condomini: [{ id: 1, nome: 'Condominio Aurora' }] })
            : monta(AnagraficheEdit, {
                anagrafica: { id: 7, nome: 'Mario Rossi', indirizzo: 'Via Roma 1', email: 'mario@example.com', condomini: [{ id: 1, nome: 'Condominio Aurora' }] },
                condomini: [{ id: 1, nome: 'Condominio Aurora' }],
            });

        await pagina.get('#nome').setValue('Giulia Verdi');
        await pagina.get('#indirizzo').setValue('Via Mazzini 15');
        await pagina.get('#email').setValue('giulia@example.com');

        // Quando la scheda diventa nascosta non parte nessuna ricarica
        Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
        expect(reloadSpy).not.toHaveBeenCalled();

        // Al ritorno sulla scheda parte la ricarica della sola prop condomini
        Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
        expect(reloadSpy).toHaveBeenCalledTimes(1);
        expect(reloadSpy).toHaveBeenCalledWith({ only: ['condomini'] });

        // Arrivano i condomini aggiornati: i campi già scritti restano intatti e il nuovo condominio compare nella tendina
        await pagina.setProps({
            condomini: [
                { id: 1, nome: 'Condominio Aurora' },
                { id: 9, nome: 'Palazzo Nuovo' },
            ],
        } as never);
        await flushPromises();

        expect((pagina.get('#nome').element as HTMLInputElement).value).toBe('Giulia Verdi');
        expect((pagina.get('#indirizzo').element as HTMLInputElement).value).toBe('Via Mazzini 15');
        expect((pagina.get('#email').element as HTMLInputElement).value).toBe('giulia@example.com');

        const tendina = pagina.findComponent(MenuFiltroMultiSelect);
        expect(tendina.props('options')).toEqual([
            { value: 1, label: 'Condominio Aurora' },
            { value: 9, label: 'Palazzo Nuovo' },
        ]);

        // Dopo la chiusura del modulo il listener non scatta più
        pagina.unmount();
        document.dispatchEvent(new Event('visibilitychange'));
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });
});

describe('AnagraficheEdit — aperta e inviata senza toccare niente', () => {
    test('manda i dati che ha ricevuto, anche con un documento scaduto e testi scomodi', () => {
        const spia = vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
        const anagrafica = {
            id: 7, nome: "Maria D'Àngelo «la portinaia»", indirizzo: 'Via dell\'Orto 3/B', codice_fiscale: 'DNGMRA80A41H501X',
            luogo_nascita: "Sant'Anna d'Alfaedo", data_nascita: '1980-01-01', numero_documento: 'CA 12345 XY',
            tipologia_documento: 'id_card', scadenza_documento: '2024-03-31', email: 'maria@example.com', email_secondaria: null,
            pec: null, telefono: '06 1234 5678', cellulare: '+39 333 123 4567', note: 'Riga uno\nriga «due» & <tre>',
            condomini: [{ id: 3, nome: 'Condominio Aurora' }, { id: 5, nome: "Residenza l'Ulivo" }],
        };
        const pagina = monta(AnagraficheEdit, { anagrafica, condomini: anagrafica.condomini });

        (pagina.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

        const [url, corpo] = spia.mock.calls.at(-1)! as [string, Record<string, unknown>];
        spia.mockRestore();
        expect(url).toContain('anagrafiche.update');
        expect(corpo).toEqual({
            nome: anagrafica.nome, indirizzo: anagrafica.indirizzo, codice_fiscale: anagrafica.codice_fiscale,
            luogo_nascita: anagrafica.luogo_nascita, data_nascita: anagrafica.data_nascita,
            numero_documento: anagrafica.numero_documento, tipologia_documento: anagrafica.tipologia_documento,
            scadenza_documento: '2024-03-31', email: anagrafica.email, email_secondaria: null, pec: null,
            telefono: anagrafica.telefono, cellulare: anagrafica.cellulare, note: anagrafica.note, condomini: [3, 5],
        });
    });
});
