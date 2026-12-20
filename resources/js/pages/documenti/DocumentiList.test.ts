// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'archivio dei documenti dello studio a card (decisioni 927, 933 e 965).
 *
 * - «Carica documento» chiede «Crea documenti archivio»; «Categorie» e «Guida» ci sono per tutti.
 * - Le linguette mandano `stato`, una alla volta; «Da approvare» sta dopo la riga, con il numero giallo se ce n'è.
 * - Le card: le tre categorie con più documenti, che scelgono la categoria da sola, e «Questo mese», che manda `card`; il
 *   secondo clic toglie il filtro. Senza documenti non ci sono. Le categorie sono sempre tre (decisione 1451): le vuote, con «0»
 *   e senza clic, dopo quelle con documenti; con meno di tre categorie in tutto, quante sono.
 * - La casella di ricerca rilegge il nome che il server rimanda (anche da un `?search=` dei collegamenti).
 * - «Azzera filtri» toglie tutto ciò che filtra, compreso lo stato di un segnalibro dell'elenco di prima.
 * - Approvare ricarica anche `flash`, così l'esito compare.
 * - L'ordine di serie è «Più recenti prima».
 *
 * Le regole dei numeri sono nel server (`ElencoArchivioCardEFiltriTest.php`): qui si guarda che cosa la pagina manda.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));
const tabella = vi.hoisted(() => ({ filtra: vi.fn(), vai: vi.fn(), suPaginazione: vi.fn(), precaricaFiltro: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/documenti',
        props: {
            flash: {},
            auth: { user: { id: 1, get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/useTabellaServer', () => ({
    useTabellaServer: () => ({
        inCorso: ref(false),
        caricamentoVisibile: ref(false),
        filtriAttivi: () => ({}),
        righePerPagina: () => 25,
        filtroMostrato: (_chiave: string, dalServer: unknown) => dalServer,
        precaricaFiltro: vi.fn(),
        ...tabella,
    }),
}));
vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({ condomini: ref([{ label: 'Condominio Via dei Gelsi', value: '174' }]), isLoading: ref(false), loadCondomini: vi.fn() }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const DocumentiList = (await import('./DocumentiList.vue')).default;

const ARCHIVIO = ['Accesso pannello amministratore', 'Visualizza documenti archivio', 'Crea documenti archivio', 'Modifica documenti archivio',
    'Elimina documenti archvio', 'Approva documenti archivio'];
const CONSULTAZIONE = ['Accesso pannello amministratore', 'Visualizza documenti archivio'];

function come(ruolo: string, permessi: string[]) {
    chiGuarda.ruoli = [ruolo];
    chiGuarda.permessi = permessi;
}

beforeEach(() => {
    come('amministratore', ARCHIVIO);
    tabella.filtra.mockClear();
    tabella.vai.mockClear();
    vi.mocked(router.put).mockClear();
});

const passa = { template: '<div><slot /></div>' };

const documento = (id: number, name: string, extra: Record<string, unknown> = {}) => ({
    id, name, description: 'Per la prova', is_published: true, is_approved: true, mime_type: 'PDF', file_size: 845824,
    created_at: '', created_at_data: '03/12/2026', condomini: { options: [], full: [] }, anagrafiche: [], categorie: [],
    created_by: { user: { id: 1, name: 'Vincenzo Vecchio' }, anagrafica: null }, ...extra,
});

function monta(props: Record<string, unknown> = {}) {
    return mount(DocumentiList as never, {
        props: {
            documenti: [documento(201, 'Verbale di ottobre'), documento(209, 'Foto del contatore', { is_approved: false })],
            meta: { current_page: 1, per_page: 25, last_page: 1, total: 2 },
            stats: { total_storage_bytes: 2_000_000, total_documents: 2, uploaded_this_month: 1, average_size_bytes: 1_000_000, versioni_bytes: 0 },
            categorie: [{ id: 3, name: 'Verbali' }],
            filters: {},
            sort: 'created_at',
            direction: 'desc',
            conteggi_card: { tutti: 2, pubblicati: 2, non_pubblicati: 0, da_approvare: 1, questo_mese: 1 },
            conteggi_filtri: { per_persone: 0 },
            documenti_per_condominio: { 174: 2 },
            documenti_per_categoria: { 3: 1 },
            ...props,
        } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                MenuFiltroSelect: { props: ['modelValue', 'options'], template: '<div data-ordine :data-valore="modelValue" />' },
                BarraPaginazioneElenco: true,
                GuidaDocumentiStudio: true,
                AzioniInBloccoDocumenti: {
                    emits: ['sposta'],
                    template: '<button data-sposta-in-blocco @click="$emit(\'sposta\', 4)">sposta</button>',
                },
                ConfirmDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" data-conferma>{{ title }}</div>' },
                CardDocumentoStudio: {
                    props: ['documento', 'categorie'],
                    emits: ['elimina', 'approvazione', 'sposta'],
                    template: '<div :data-card="documento.id" :data-categorie-menu="(categorie ?? []).length"><button data-approva @click="$emit(\'approvazione\', documento)">approva</button><button data-elimina @click="$emit(\'elimina\', documento)">elimina</button><button data-sposta @click="$emit(\'sposta\', documento, 4)">sposta</button></div>',
                },
            },
        },
    });
}

describe('Archivio dei documenti — la barra in alto', () => {
    test('con «Crea documenti archivio» c\'è «Carica documento»; «Categorie» e «Guida» ci sono, Guida ultima', () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="carica-documento"]').attributes('href')).toBe('/admin.documenti.create');
        expect(pagina.find('[data-azione="categorie"]').attributes('href')).toBe('/admin.categorie.index');
        const azioni = pagina.findAll('[data-azione="categorie"], [data-azione="carica-documento"], [data-azione="guida"]');
        expect(azioni.at(-1)?.attributes('data-azione')).toBe('guida');
    });

    test('con la sola consultazione «Carica documento» non c\'è', () => {
        come('Su misura', CONSULTAZIONE);
        expect(monta().find('[data-azione="carica-documento"]').exists()).toBe(false);
    });
});

describe('Archivio dei documenti — le linguette dello stato (decisione 965)', () => {
    const testo = (e: { text: () => string }) => e.text().replace(/\s+/g, '').trim();

    test('quattro linguette con i numeri del server; «Da approvare» dopo la riga, con il numero giallo se ce n\'è', () => {
        const pagina = monta();
        const linguette = pagina.findAll('[data-nav-stati] [data-stato]');
        expect(linguette.map((l) => l.attributes('data-stato'))).toEqual(['tutti', 'pubblicati', 'non_pubblicati', 'da_approvare']);
        expect(linguette.map(testo)).toEqual(['Tutti2', 'Pubblicati2', 'Nonpubblicati0', 'Daapprovare1']);
        expect(pagina.find('[data-stato="tutti"]').attributes('aria-pressed')).toBe('true');

        const figli = pagina.findAll('[data-nav-stati] > *').map((e) => e.attributes('data-stato') ?? (e.attributes('data-separatore-stati') !== undefined ? '|' : '?'));
        expect(figli).toEqual(['tutti', 'pubblicati', 'non_pubblicati', '|', 'da_approvare']);
        expect(pagina.find('[data-stato="da_approvare"] span:last-child').classes()).toContain('bg-amber-50');

        const senza = monta({ conteggi_card: { tutti: 2, pubblicati: 2, non_pubblicati: 0, da_approvare: 0, questo_mese: 1 } });
        expect(senza.find('[data-stato="da_approvare"] span:last-child').classes()).not.toContain('bg-amber-50');
    });

    test('un clic manda `stato`; «Tutti» lo toglie; la linguetta accesa non rimanda niente', async () => {
        await monta().find('[data-stato="da_approvare"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ stato: 'da_approvare' });

        const accesa = monta({ filters: { stato: 'pubblicati' } });
        expect(accesa.find('[data-stato="pubblicati"]').attributes('aria-pressed')).toBe('true');
        tabella.filtra.mockClear();
        await accesa.find('[data-stato="pubblicati"]').trigger('click');
        expect(tabella.filtra).not.toHaveBeenCalled();
        await accesa.find('[data-stato="tutti"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ stato: null });
    });

    test('le linguette ci sono anche con l\'archivio vuoto', () => {
        const pagina = monta({ documenti: [], meta: { current_page: 1, per_page: 25, last_page: 1, total: 0 }, conteggi_card: { tutti: 0, pubblicati: 0, non_pubblicati: 0, da_approvare: 0, questo_mese: 0 } });
        expect(pagina.findAll('[data-nav-stati] [data-stato]')).toHaveLength(4);
    });
});

describe('Archivio dei documenti — le card: le categorie e «Questo mese»', () => {
    const CATEGORIE = [{ id: 1, name: 'Bilanci' }, { id: 2, name: 'Regolamenti' }, { id: 3, name: 'Verbali' }, { id: 4, name: 'Contratti' }, { id: 5, name: 'Foto' }];
    const PER_CATEGORIA = { 1: 2, 2: 1, 3: 2, 4: 1, 5: 0 };

    test('le tre categorie con più documenti, a pari numero per nome, poi «Questo mese»; quelle vuote non ci sono', () => {
        const card = monta({ categorie: CATEGORIE, documenti_per_categoria: PER_CATEGORIA }).findAll('[data-card-filtro]');
        expect(card.map((c) => c.attributes('data-card-filtro'))).toEqual(['categoria-1', 'categoria-3', 'categoria-4', 'questo_mese']);
        expect(card.map((c) => c.text().replace(/\s+/g, '').trim())).toEqual(['Bilanci2', 'Verbali2', 'Contratti1', 'Questomese1']);
    });

    test('meno di tre categorie in tutto: le colonne seguono le card, senza buchi', () => {
        const due = monta().get('[data-card-riepilogo]');
        expect(due.findAll('[data-card-filtro]').map((c) => c.attributes('data-card-filtro'))).toEqual(['categoria-3', 'questo_mese']);
        expect(due.classes()).toContain('grid-cols-2');
        expect(due.classes()).not.toContain('sm:grid-cols-4');

        // La categoria senza documenti c'è lo stesso, con «0» (decisione 1451); senza categorie resta solo «Questo mese».
        const vuota = monta({ documenti_per_categoria: {} }).get('[data-card-riepilogo]');
        expect(vuota.findAll('[data-card-filtro]').map((c) => c.text().replace(/\s+/g, ''))).toEqual(['Verbali0', 'Questomese1']);
        const sola = monta({ categorie: [], documenti_per_categoria: {} }).get('[data-card-riepilogo]');
        expect(sola.classes()).toContain('grid-cols-1');
    });

    test('le categorie sono sempre tre (decisione 1451): dopo quelle piene, le vuote nell\'ordine del server, con «0» e senza clic; «Questo mese» è la quarta', async () => {
        const pagina = monta({ categorie: CATEGORIE, documenti_per_categoria: { 3: 4 } });
        const riepilogo = pagina.get('[data-card-riepilogo]');
        const card = riepilogo.findAll('[data-card-filtro]');
        expect(card.map((c) => c.attributes('data-card-filtro'))).toEqual(['categoria-3', 'categoria-1', 'categoria-2', 'questo_mese']);
        expect(card.map((c) => c.text().replace(/\s+/g, ''))).toEqual(['Verbali4', 'Bilanci0', 'Regolamenti0', 'Questomese1']);
        expect(riepilogo.classes()).toEqual(expect.arrayContaining(['grid-cols-2', 'sm:grid-cols-4']));
        expect(card.map((c) => c.attributes('disabled') !== undefined)).toEqual([false, true, true, false]);
        expect(card[1].classes()).toEqual(expect.arrayContaining(['disabled:cursor-default', 'disabled:hover:bg-card']));

        tabella.precaricaFiltro.mockClear();
        await card[1].trigger('pointerenter');
        await card[1].trigger('focus');
        await card[1].trigger('click');
        expect(tabella.precaricaFiltro).not.toHaveBeenCalled();
        expect(tabella.filtra).not.toHaveBeenCalled();

        // Una vuota scelta dal menu resta cliccabile, per toglierla.
        const scelta = monta({ categorie: CATEGORIE, documenti_per_categoria: { 3: 4 }, filters: { category_id: [1] } }).get('[data-card-filtro="categoria-1"]');
        expect(scelta.attributes('aria-pressed')).toBe('true');
        expect(scelta.attributes()).not.toHaveProperty('disabled');
        await scelta.trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: null });
    });

    test('un clic su una categoria la sceglie da sola, il secondo la toglie', async () => {
        const pagina = monta({ categorie: CATEGORIE, documenti_per_categoria: PER_CATEGORIA, filters: { category_id: [2, 4] } });
        await pagina.find('[data-card-filtro="categoria-1"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: ['1'] });

        const scelta = monta({ categorie: CATEGORIE, documenti_per_categoria: PER_CATEGORIA, filters: { category_id: [1] } });
        expect(scelta.find('[data-card-filtro="categoria-1"]').attributes('aria-pressed')).toBe('true');
        await scelta.find('[data-card-filtro="categoria-1"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: null });
    });

    test('«Questo mese» manda `card`, il secondo clic la toglie; vale insieme alla linguetta', async () => {
        await monta({ filters: { stato: 'da_approvare' } }).find('[data-card-filtro="questo_mese"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: 'questo_mese' });

        await monta({ filters: { card: 'questo_mese' } }).find('[data-card-filtro="questo_mese"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: null });
    });

    test('senza documenti nell\'archivio le card non ci sono, e lo stato vuoto invita a caricare', () => {
        const pagina = monta({ documenti: [], meta: { current_page: 1, per_page: 25, last_page: 1, total: 0 }, conteggi_card: { tutti: 0, pubblicati: 0, non_pubblicati: 0, da_approvare: 0, questo_mese: 0 } });
        expect(pagina.find('[data-card-riepilogo]').exists()).toBe(false);
        expect(pagina.find('[data-stato-vuoto]').text()).toContain('Nessun documento ancora nell’archivio');
    });
});

describe('Archivio dei documenti — ricerca, filtri, ordine', () => {
    test('la casella rilegge il nome che il server rimanda', () => {
        const casella = monta({ filters: { name: 'contatore' } }).find('[data-campo="cerca-documenti"]');
        expect((casella.element as HTMLInputElement).value).toBe('contatore');
    });

    test('«Azzera filtri» toglie tutto ciò che filtra, compreso lo stato di un segnalibro, e lascia ordine e righe a `vai`', async () => {
        const pagina = monta({ filters: { stato: 'da_approvare', category_id: [3], filtri: ['per_persone'], is_published: [false] } });
        await pagina.find('[data-azione="azzera-filtri"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({
            name: null, stato: null, category_id: null, condominio_id: null, filtri: null, card: null, is_published: null,
        });
    });

    test('le voci del menu «Filtri» compaiono come etichette, e la «x» le toglie; «Pubblicati» non è più una voce', async () => {
        const pagina = monta({ filters: { filtri: ['per_persone'] } });
        expect(pagina.find('[data-chip-voce="per_persone"]').text()).toContain('Per persone scelte');
        await pagina.find('[data-chip-voce="per_persone"] button').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ filtri: null });
    });

    test('l\'ordine di serie è «Più recenti prima»; senza ordine dal server la pagina lo dice lo stesso', () => {
        expect(monta().find('[data-ordine]').attributes('data-valore')).toBe('created_at:desc');
        expect(monta({ sort: null, direction: null }).find('[data-ordine]').attributes('data-valore')).toBe('created_at:desc');
        expect(monta({ sort: 'name', direction: 'asc' }).find('[data-ordine]').attributes('data-valore')).toBe('name:asc');
    });
});

describe('Archivio dei documenti — approvazione, eliminazione, spazio', () => {
    test('approvare ricarica anche `flash`, così l\'esito compare', async () => {
        await monta().find('[data-card="209"] [data-approva]').trigger('click');
        const [indirizzo, dati, opzioni] = vi.mocked(router.put).mock.calls.at(-1)!;
        expect(indirizzo).toBe('/admin.documenti.toggle-approval/209');
        expect(dati).toEqual({});
        expect((opzioni as { only: string[] }).only).toContain('flash');
        expect((opzioni as { only: string[] }).only).toContain('conteggi_card');
        expect((opzioni as { only: string[] }).only).toContain('documenti_per_categoria');
    });

    test('«Sposta in» (decisione 1356): la richiesta con la categoria; la riga cambia subito, esce se la ricerca è su altre categorie, e i numeri per categoria seguono', async () => {
        const categorie = [{ id: 3, name: 'Verbali' }, { id: 4, name: 'Contratti' }];
        const pagina = monta({ categorie });
        expect(pagina.find('[data-card="201"]').attributes('data-categorie-menu')).toBe('2');
        await pagina.find('[data-card="201"] [data-sposta]').trigger('click');
        const [indirizzo, dati, opzioni] = vi.mocked(router.post).mock.calls.at(-1)!;
        expect(indirizzo).toBe('/admin.documenti.sposta-in-blocco');
        expect(dati).toEqual({ ids: [201], categoria_id: 4 });
        expect((opzioni as { only: string[] }).only).toContain('documenti_per_categoria');

        const ottimista = (opzioni as { optimistic: (p: Record<string, unknown>) => Record<string, unknown> }).optimistic;
        const prima = { documenti: [documento(201, 'Verbale di ottobre', { categorie: [{ id: 3, name: 'Verbali' }] })], meta: { total: 1 }, documenti_per_categoria: { 3: 1 } };
        const dopo = ottimista({ ...prima, filters: {} });
        expect((dopo.documenti as Array<{ categorie: unknown }>)[0].categorie).toEqual([{ id: 4, name: 'Contratti' }]);
        expect(dopo.documenti_per_categoria).toEqual({ 3: 0, 4: 1 });
        // Con la ricerca su «Verbali» la riga esce.
        expect((ottimista({ ...prima, filters: { category_id: ['3'] } }).documenti as unknown[]).length).toBe(0);
        // Con la ricerca su «Contratti» resta.
        expect((ottimista({ ...prima, filters: { category_id: ['4'] } }).documenti as unknown[]).length).toBe(1);
    });

    test('«Sposta in» della barra (decisione 1357): gli scelti con la categoria; le righe scelte cambiano subito, le altre no', async () => {
        vi.mocked(router.post).mockClear();
        const pagina = monta({ categorie: [{ id: 3, name: 'Verbali' }, { id: 4, name: 'Contratti' }] });
        await pagina.get('[data-scegli-tutti]').trigger('click');
        await pagina.get('[data-sposta-in-blocco]').trigger('click');
        const [indirizzo, dati, opzioni] = vi.mocked(router.post).mock.calls.at(-1)!;
        expect(indirizzo).toBe('/admin.documenti.sposta-in-blocco');
        expect(dati).toEqual({ ids: [201, 209], categoria_id: 4 });
        expect((opzioni as { only: string[] }).only).toContain('documenti_per_categoria');

        const ottimista = (opzioni as { optimistic: (p: Record<string, unknown>) => Record<string, unknown> }).optimistic;
        const dopo = ottimista({ documenti: [
            documento(201, 'Verbale di ottobre', { categorie: [{ id: 3, name: 'Verbali' }] }),
            documento(300, 'Non scelto', { categorie: [{ id: 3, name: 'Verbali' }] }),
        ] });
        expect((dopo.documenti as Array<{ categorie: unknown }>).map((d) => d.categorie)).toEqual([
            [{ id: 4, name: 'Contratti' }],
            [{ id: 3, name: 'Verbali' }],
        ]);
    });

    test('«Elimina» apre la conferma con il nome del documento', async () => {
        const pagina = monta();
        await pagina.find('[data-card="201"] [data-elimina]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-conferma]').text()).toBe('Eliminare «Verbale di ottobre»?');
    });

    test('sotto l\'elenco lo spazio dell\'archivio, con le versioni di prima quando ci sono', () => {
        expect(monta().find('[data-spazio-archivio]').text().replace(/\s+/g, ' ')).not.toContain('versioni di prima');
        const conVersioni = monta({ stats: { total_storage_bytes: 2_000_000, total_documents: 2, uploaded_this_month: 1, average_size_bytes: 1_000_000, versioni_bytes: 500_000 } });
        expect(conVersioni.find('[data-spazio-archivio]').text().replace(/\s+/g, ' ')).toContain('di cui versioni di prima');
    });

    test('lo spazio: un decimale sempre, e sul telefono un dato per riga senza «·» (11/12)', () => {
        const pagina = monta({ stats: { total_storage_bytes: 425_190, total_documents: 4, uploaded_this_month: 1, average_size_bytes: 106_300, versioni_bytes: 0 } });
        const riga = pagina.get('[data-spazio-archivio]');
        expect(riga.get('[data-spazio-voce="totale"]').text().replace(/\s+/g, ' ')).toBe('Spazio dell’archivio 425,2 KB');
        expect(riga.get('[data-spazio-voce="media"]').text().replace(/\s+/g, ' ')).toBe('dimensione media 106,3 KB');
        expect(riga.get('[data-spazio-voce="media"]').classes()).toEqual(expect.arrayContaining(['whitespace-nowrap', 'max-sm:first-letter:uppercase']));
        const elenco = riga.get('p');
        expect(elenco.classes()).toEqual(expect.arrayContaining(['flex-col', 'sm:flex-row']));
        const puntini = elenco.findAll('span').filter((s) => s.text() === '·');
        expect(puntini.length).toBe(1);
        expect(puntini[0].classes()).toEqual(expect.arrayContaining(['hidden', 'sm:inline']));
        // Sul telefono centrato sotto la paginazione, come lei, e senza icona (scelta di Vincenzo, 11/12).
        expect(riga.classes()).toEqual(expect.arrayContaining(['justify-center', 'text-center', 'sm:justify-start', 'sm:text-left']));
        expect(riga.get('svg').classes()).toEqual(expect.arrayContaining(['hidden', 'sm:block']));
        expect(elenco.classes()).toContain('items-center');
    });
});
