// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I comandi delle pagine dei fornitori si mostrano solo a chi la rotta li accetta (Coda 402).
 *
 * `FornitorePolicy` e `CategoriaFornitorePolicy` chiedono i permessi delle anagrafiche: un fornitore si crea con «Crea
 * anagrafiche»; si modifica, con i suoi referenti, i suoi documenti e i suoi debiti pregressi, con «Modifica anagrafiche»; una
 * categoria si crea con «Crea» o «Modifica anagrafiche» (anche dal «+» del modulo «Nuovo fornitore», che si apre con
 * «Crea») e si rinomina o si elimina con «Modifica anagrafiche». Un comando che risponderebbe con un rifiuto non compare:
 *
 * - elenco dei fornitori: «Crea fornitori» con «Crea anagrafiche»;
 * - scheda del fornitore: «Modifica dati» con «Modifica anagrafiche»;
 * - referenti: «Aggiungi referente» e «Togli dai referenti» nel menu della card con «Modifica anagrafiche»; «Apri la scheda
 *   della persona» per tutti;
 * - documenti: «Carica documento» e il menu con «Modifica» ed «Elimina» con «Modifica anagrafiche»;
 * - categorie: «Nuova categoria» con «Crea» o «Modifica anagrafiche», il menu della card con «Modifica anagrafiche».
 *
 * Dalla decisione 947 le pagine della scheda e le categorie sono nella grafica nuova: i comandi si cercano per
 * `data-azione`, e le voci dei menu sono scritte in italiano nella pagina.
 *
 * L'amministratore e il collaboratore di serie hanno i permessi in gioco, e vedono tutti i comandi. I permessi degli
 * account («Crea utenti») e dell'archivio («Crea documenti archivio») non c'entrano. La pagina dei debiti pregressi ha il
 * suo test (`FornitoreSituazioneDebitoria.test.ts`).
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/fornitori/9',
        props: {
            flash: {}, fornitore: { id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l." },
            auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/useTabellaServer', () => ({ useTabellaServer: () => ({ filtra: vi.fn(), filtroIniziale: () => '' }) }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const ToolbarFornitori = (await import('@/components/fornitori/DataTableToolbar.vue')).default;
const SchedaFornitore = (await import('./FornitoriView.vue')).default;
const Referenti = (await import('./anagrafiche/AnagraficheList.vue')).default;
const Documenti = (await import('./documenti/DocumentiList.vue')).default;
const CategorieList = (await import('./categorie/CategorieList.vue')).default;

const passa = { template: '<div><slot /></div>' };
const stubMenu = {
    DropdownMenu: { template: '<div class="menu"><slot /></div>' },
    DropdownMenuContent: passa, DropdownMenuTrigger: passa, DropdownMenuLabel: passa,
    DropdownMenuItem: { template: '<div class="voce"><slot /></div>' },
    ConfirmDialog: true,
    Button: { template: '<button><slot /></button>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
};
const tabella = { getColumn: () => undefined, reset: vi.fn() } as never;
/** Le parti della pagina che qui non contano: la cornice, la testa, la guida, le finestre. */
const cornice = {
    AppLayout: passa, FornitoreLayout: passa, TestaSchedaFornitore: true, GuidaSchedaFornitore: true, StoriaDellaScheda: true,
    FinestraReferenteFornitore: true, FinestraCategoriaFornitore: true, BarraPaginazioneElenco: true, Alert: true,
    DropdownMenuSeparator: true, Popover: passa, PopoverTrigger: passa, PopoverContent: true, MenuFiltroSelect: true,
    Dialog: true,
};

const COLLABORATORE = ['Accesso pannello amministratore', 'Crea utenti', 'Modifica utenti', 'Visualizza utenti', 'Crea anagrafiche', 'Modifica anagrafiche', 'Visualizza anagrafiche'];
const AMMINISTRATORE = [...COLLABORATORE, 'Elimina anagrafiche', 'Crea documenti archivio'];
const CONSULTAZIONE = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
// I permessi che le rotte dei fornitori non chiedono: gli account e l'archivio dei documenti.
const ALTRI = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea utenti', 'Modifica utenti', 'Crea documenti archivio', 'Modifica documenti archivio'];

function come(ruolo: string, permessi: string[]) {
    chiGuarda.ruoli = [ruolo];
    chiGuarda.permessi = permessi;
}

beforeEach(() => {
    come('collaboratore', COLLABORATORE);
});

function linkVersoRotta(componente: unknown, props: Record<string, unknown>, rotta: string) {
    return mount(componente as never, { props: props as never, global: { mocks: { route }, stubs: { ...stubMenu, Input: true, DataTableFacetedFilter: true } } })
        .findAll('a')
        .filter((a) => a.attributes('href')?.startsWith(`/${rotta}`));
}

describe('Elenco dei fornitori — «Crea fornitori» chiede «Crea anagrafiche»', () => {
    const creaFornitori = () => linkVersoRotta(ToolbarFornitori, { table: tabella }, 'admin.fornitori.create');

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['l\'amministratore', 'amministratore', AMMINISTRATORE],
        ['«Crea anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
    ])('con %s il comando c\'è', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(creaFornitori()).toHaveLength(1);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['«Crea utenti» senza «Crea anagrafiche»', ALTRI],
        ['«Modifica anagrafiche» senza «Crea anagrafiche»', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s il comando non c\'è', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(creaFornitori()).toHaveLength(0);
    });
});

describe('Scheda del fornitore — «Modifica dati» chiede «Modifica anagrafiche»', () => {
    const modifica = () => mount(SchedaFornitore as never, {
        props: { fornitore: { id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l.", stato: 'attivo' } as never },
        global: {
            mocks: { route },
            stubs: { ...stubMenu, ...cornice, TestaSchedaFornitore: false },
        },
    }).findAll('[data-azione="modifica-fornitore"]').filter((a) => a.attributes('href') === '/admin.fornitori.edit/9');

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['«Modifica anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s il comando c\'è', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(modifica()).toHaveLength(1);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['«Crea anagrafiche» senza «Modifica anagrafiche»', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
        ['i permessi degli account', ALTRI],
    ])('con %s il comando non c\'è', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(modifica()).toHaveLength(0);
    });
});

describe('Scheda del fornitore — sul telefono la fila in alto sta su una riga (11/12)', () => {
    test('«Modifica dati» è la sola matita sotto md, con il nome al lettore di schermo e al passaggio del mouse', () => {
        come('collaboratore', COLLABORATORE);
        const pagina = mount(SchedaFornitore as never, {
            props: { fornitore: { id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l.", stato: 'attivo' } as never },
            global: { mocks: { route }, stubs: { ...stubMenu, ...cornice, TestaSchedaFornitore: false } },
        });
        const modifica = pagina.get('[data-azione="modifica-fornitore"]');
        expect(modifica.classes()).toEqual(expect.arrayContaining(['max-md:w-[30px]', 'max-md:px-0']));
        expect(modifica.get('span').classes()).toContain('max-md:sr-only');
        expect(modifica.attributes('title')).toBe('Modifica dati');
        const fila = pagina.get('[data-azione="torna-elenco"]').element.parentElement!;
        expect(fila.className).not.toMatch(/(^|\s)flex-wrap(\s|$)/);
    });

    test('categoria, partita IVA e codice fiscale: i «·» solo da md in su, ogni dato intero, così nessun «·» resta da solo in fondo alla riga', () => {
        come('collaboratore', COLLABORATORE);
        const pagina = mount(SchedaFornitore as never, {
            props: {
                fornitore: {
                    id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l.", stato: 'attivo',
                    categoria: { name: 'Idraulico' }, partita_iva: '01234567890', codice_fiscale: 'DNGMRA80A01C351X',
                } as never,
            },
            global: { mocks: { route }, stubs: { ...stubMenu, ...cornice, TestaSchedaFornitore: false } },
        });
        const riga = pagina.get('[data-riga-fiscale]');
        expect(riga.text().replace(/\s*·\s*/g, ' · ').replace(/\s+/g, ' ')).toBe('Idraulico · P. IVA 01234567890 · Codice fiscale DNGMRA80A01C351X');
        const puntini = riga.findAll('span').filter((s) => s.text() === '·');
        expect(puntini).toHaveLength(2);
        expect(puntini.every((p) => p.classes().includes('hidden') && p.classes().includes('md:inline'))).toBe(true);
        const dati = riga.findAll(':scope > span').filter((s) => /P\. IVA|Codice fiscale/.test(s.text()));
        expect(dati.every((d) => d.classes().includes('whitespace-nowrap'))).toBe(true);
    });
});

describe('Referenti — «Aggiungi referente» e «Togli dai referenti» chiedono «Modifica anagrafiche»', () => {
    const pagina = () => mount(Referenti as never, {
        props: {
            fornitore: { id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l." },
            referenti: [{ id: 4, nome: 'Mario Rossi', ruolo: 'Tecnico', email: null, telefono: null, cellulare: null, ha_accesso: false }],
            ruoli: [],
        },
        global: { mocks: { route }, stubs: { ...stubMenu, ...cornice } },
    });
    const aggiungi = () => pagina().findAll('[data-azione="aggiungi-referente"]');
    const menu = () => pagina().findAll('.voce').map((v) => v.text().trim());

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['«Modifica anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s i due comandi ci sono', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(aggiungi()).toHaveLength(1);
        expect(menu()).toEqual(['Apri la scheda della persona', 'Togli dai referenti']);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['«Crea anagrafiche» senza «Modifica anagrafiche»', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
        ['«Crea utenti» senza «Modifica anagrafiche»', ALTRI],
    ])('con %s i due comandi non ci sono, e la scheda della persona si apre', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(aggiungi()).toHaveLength(0);
        expect(menu()).toEqual(['Apri la scheda della persona']);
    });

    test('le iniziali nel quadrato delle anagrafiche e la barra come quella dei documenti, con una sola crocetta (decisione 1004)', async () => {
        come('collaboratore', COLLABORATORE);
        const w = pagina();

        const quadrato = w.get('[data-iniziali-referente]');
        expect(quadrato.text()).toBe('MR');
        expect(quadrato.classes()).toEqual(expect.arrayContaining(['rounded-lg', 'border', 'bg-background', 'font-bold']));
        expect(quadrato.classes()).not.toContain('rounded-full');

        const campo = w.get('[data-campo="cerca-referente"]');
        expect(campo.attributes('type')).toBe('text');
        expect(campo.element.parentElement?.className).toContain('sm:max-w-[300px]');
        expect(w.find('[data-azione="azzera-ricerca"]').exists()).toBe(false);
        await campo.setValue('nessuno');
        expect(w.get('[data-conteggio-referenti]').text()).toBe('0 referenti');
        await w.get('[data-azione="azzera-ricerca"]').trigger('click');
        expect(w.get('[data-conteggio-referenti]').text()).toBe('1 referente');
        expect(w.find('[data-azione="azzera-ricerca"]').exists()).toBe(false);
    });
});

describe('Documenti del fornitore — «Carica documento», «Modifica» ed «Elimina» chiedono «Modifica anagrafiche»', () => {
    const pagina = () => mount(Documenti as never, {
        props: {
            fornitore: { id: 9, ragione_sociale: "Idraulica D'Àngelo S.r.l.", stato: 'attivo' },
            documenti: [{ id: 31, name: 'DURC 2026', is_approved: true, is_published: true }],
            meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
        },
        global: { mocks: { route }, stubs: { ...stubMenu, ...cornice } },
    });
    const crea = () => pagina().findAll('a').filter((a) => a.attributes('href')?.startsWith('/admin.fornitori.documenti.create'));
    const menu = () => pagina().findAll('.voce').map((v) => v.text().trim());

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['«Modifica anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s i comandi ci sono', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(crea()).toHaveLength(1);
        expect(menu()).toEqual(['Scarica', 'Modifica', 'Elimina']);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['«Crea documenti archivio» e «Modifica documenti archivio» senza «Modifica anagrafiche»', ALTRI],
        ['«Crea anagrafiche» senza «Modifica anagrafiche»', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
    ])('con %s i comandi non ci sono', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(crea()).toHaveLength(0);
        expect(menu()).toEqual([]);
    });
});

describe('Categorie dei fornitori — «Nuova categoria» chiede «Crea» o «Modifica anagrafiche», il menu della card «Modifica anagrafiche»', () => {
    const categorie = [{ id: 2, name: 'Idraulico', description: null, fornitori_count: 0, fornitori: [] }];
    const pagina = () => mount(CategorieList as never, {
        props: { categorie },
        global: { mocks: { route }, stubs: { ...stubMenu, ...cornice } },
    });
    const nuova = () => pagina().findAll('[data-azione="nuova-categoria"]');
    const menuDiRiga = () => pagina().findAll('.voce').map((v) => v.text().trim());

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['«Crea anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
        ['«Modifica anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s «Nuova categoria» c\'è', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(nuova()).toHaveLength(1);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['i permessi degli account', ALTRI],
    ])('con %s «Nuova categoria» non c\'è', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(nuova()).toHaveLength(0);
    });

    test.each([
        ['il collaboratore di serie', 'collaboratore', COLLABORATORE],
        ['«Modifica anagrafiche» da solo', 'Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche']],
    ])('con %s il menu della card offre «Modifica» ed «Elimina»', (_chi, ruolo, permessi) => {
        come(ruolo, permessi);

        expect(menuDiRiga()).toEqual(['Modifica', 'Elimina']);
    });

    test.each([
        ['la sola consultazione', CONSULTAZIONE],
        ['«Crea anagrafiche» senza «Modifica anagrafiche»', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche']],
    ])('con %s il menu della card non compare', (_caso, permessi) => {
        come('Su misura', permessi);

        expect(menuDiRiga()).toEqual([]);
    });
});
