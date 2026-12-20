// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I moduli di caricamento e modifica dei documenti della persona (`DocumentiNew.vue`, `DocumentiEdit.vue`):
 * - barra in alto con solo `Guida` nera (e `Storia` prima di `Guida` in modifica); barra in basso sticky e mobile con `Salva` (icona Check) poi `Annulla`;
 * - intestazione con il nome della persona subito visibile; card del tema senza tratteggi né `slate`;
 * - `MenuFiltroSelect` per la visibilità («Pubblicato» / «Bozza», mai «Privato»), nessun `v-select`;
 * - caricamento file PDF con compilazione automatica del nome solo in creazione e rimozione con `×`;
 * - in modifica: `VersioniDiPrima` con `aspetto="scheda"` nella colonna di destra sotto «Impostazioni»,
 *   `StoriaDellaScheda` con `tipo="documento"`, invio POST con `_method: 'put'` e frase guida corretta sulle versioni.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, reactive } from 'vue';

const postMock = vi.fn();
let ultimoForm: Record<string, unknown> | null = null;

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        url: '/admin/anagrafiche/7/documenti/create',
        props: {
            flash: {},
            auth: {
                user: {
                    id: 1,
                    name: 'Vincenzo',
                    roles: ['amministratore'],
                    permissions: ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche', 'Vede la storia delle schede'],
                },
            },
        },
    }),
    useForm: (dati: Record<string, unknown>) => {
        const stato = reactive({
            ...dati,
            errors: {} as Record<string, string | undefined>,
            processing: false,
            post: (...args: unknown[]) => postMock(...args),
            clearErrors: (campo?: string) => {
                if (campo) {
                    delete (stato.errors as Record<string, string | undefined>)[campo];
                } else {
                    stato.errors = {};
                }
            },
        });
        ultimoForm = stato;
        return stato;
    },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string, params?: Record<string, number>) => {
            let out = `/admin/${p}`;
            if (params) {
                for (const [k, v] of Object.entries(params)) {
                    out = out.replace(`:${k}`, String(v));
                }
            }
            return out;
        },
        generateRoute: (n: string) => `admin.${n}`,
        hasPermission: () => true,
        hasRole: () => true,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (k: string) => {
        const mappa: Record<string, string> = {
            'documenti.publication.published': 'Pubblicato',
            'documenti.publication.draft': 'Bozza',
        };
        return mappa[k] ?? k;
    },
}));

const routeMock = (nome: string, parametri?: Record<string, unknown>) => {
    const query = parametri ? `?${new URLSearchParams(Object.entries(parametri).map(([k, v]) => [k, String(v)])).toString()}` : '';
    return `/${nome}${query}`;
};
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const DocumentiNew = (await import('./DocumentiNew.vue')).default;
const DocumentiEdit = (await import('./DocumentiEdit.vue')).default;
const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;
const VersioniDiPrima = (await import('@/components/documenti/VersioniDiPrima.vue')).default;

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup(props) {
        return () =>
            h(
                'button',
                { type: 'button', 'data-testid': 'pulsante-storia', 'data-tipo': props.tipo, 'data-id': props.id },
                'Storia',
            );
    },
});

const SheetStub = defineComponent({
    name: 'Sheet',
    props: ['open'],
    emits: ['update:open'],
    setup(props, { slots }) {
        return () => (props.open ? h('div', { 'data-sheet-aperto': 'true' }, slots.default?.()) : null);
    },
});

const passa = { template: '<div><slot /></div>' };

const stubsComuni = {
    AppLayout: passa,
    StoriaDellaScheda: StoriaStub,
    Sheet: SheetStub,
    SheetContent: passa,
    SheetHeader: passa,
    SheetTitle: { template: '<h2><slot /></h2>' },
    SheetDescription: { template: '<p><slot /></p>' },
};

type RuoloPulsante = 'salva' | 'annulla' | 'storia' | 'guida';

function classifica(el: Element): RuoloPulsante {
    const azione = el.getAttribute('data-azione');
    if (azione === 'salva-alto' || azione === 'salva-basso' || azione === 'salva-mobile') return 'salva';
    if (azione === 'guida') return 'guida';
    if (el.getAttribute('data-testid') === 'pulsante-storia') return 'storia';
    if (el.tagName === 'A' || azione === 'annulla-basso') return 'annulla';
    throw new Error(`Pulsante non riconosciuto: ${el.outerHTML}`);
}

function ruoliInOrdine(contenitore: Element): RuoloPulsante[] {
    return Array.from(contenitore.querySelectorAll('a, button')).map(classifica);
}

let w: VueWrapper | null = null;

beforeEach(() => {
    postMock.mockReset();
    ultimoForm = null;
});

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('Moduli documenti della persona — struttura e regole di stile', () => {
    test('DocumentiNew e DocumentiEdit non usano PageHeaderGuide, v-select, bordi tratteggiati né colori slate', () => {
        for (const nome of ['DocumentiNew.vue', 'DocumentiEdit.vue']) {
            const sorgente = readFileSync(resolve(__dirname, nome), 'utf8');
            expect(sorgente, nome).not.toContain('PageHeaderGuide');
            expect(sorgente, nome).not.toContain('vue-select');
            expect(sorgente, nome).not.toContain('v-select');
            expect(sorgente, nome).not.toMatch(/\bborder-dashed\b/);
            // L'unico slate ammesso è `bg-slate-50` della barra in basso: è il grigio che il layout dà alla pagina, e barra
            // e pagina devono essere dello stesso colore (decisione 924). Card, bordi e testi restano del tema.
            expect(sorgente.replace(/\bbg-slate-50(?![\/\d])/g, ''), nome).not.toMatch(/\bslate-\d+/);
            expect(sorgente, nome).not.toContain('font-mono');
            expect(sorgente, nome).not.toMatch(/text-\[(\d|10|11)px\]/);
        }
    });
});

describe('DocumentiNew.vue', () => {
    function montaNuovo() {
        w = mount(DocumentiNew as never, {
            attachTo: document.body,
            props: {
                anagrafica: { id: 7, nome: 'Mario Rossi' },
                limiteFile: '20 MB',
            },
            global: {
                mocks: { route: routeMock },
                stubs: stubsComuni,
            },
        });
        return w;
    }

    test('barra in alto (solo Guida nera), barra in basso sticky e mobile (Salva, Annulla) e intestazione persona', () => {
        const pagina = montaNuovo();

        expect(pagina.get('[data-azione="torna-documenti"]').attributes('href')).toBe('/admin.anagrafiche.documenti.index?anagrafica=7');
        expect(pagina.get('[data-intestazione-persona]').text()).toContain('Carica documento per');
        expect(pagina.get('[data-intestazione-persona]').text()).toContain('Mario Rossi');
        // Le iniziali nel quadrato, come nella card della persona, al posto dell'omino (decisione 1005).
        expect(pagina.get('[data-iniziali-persona]').text()).toBe('MR');

        expect(pagina.find('[data-azione="salva-alto"]').exists()).toBe(false);
        const barraAlta = pagina.get('[data-azione="guida"]').element.parentElement!;
        expect(ruoliInOrdine(barraAlta)).toEqual(['guida']);
        expect(pagina.get('[data-azione="guida"]').classes()).toContain('bg-neutral-950');

        const barraBassa = pagina.get('[data-azione="salva-basso"]').element.parentElement!;
        expect(ruoliInOrdine(barraBassa)).toEqual(['salva', 'annulla']);
        expect(barraBassa.classList.contains('sticky')).toBe(true);
        expect(barraBassa.classList.contains('bottom-0')).toBe(true);
        expect(pagina.get('[data-azione="salva-basso"]').classes()).toContain('h-[30px]');
        expect(pagina.get('[data-azione="annulla-basso"]').classes()).toContain('h-[30px]');

        const barraMobile = pagina.get('[data-azione="salva-mobile"]').element.parentElement!;
        expect(ruoliInOrdine(barraMobile)).toEqual(['salva', 'annulla']);
        expect(pagina.get('[data-azione="salva-mobile"]').classes()).toContain('h-[34px]');
    });

    test('MenuFiltroSelect visibilità (Pubblicato/Bozza), scelta file con compilazione nome e invio verso store', async () => {
        const pagina = montaNuovo();

        const select = pagina.findComponent(MenuFiltroSelect);
        expect(select.exists()).toBe(true);
        expect(select.props('modelValue')).toBe('true');
        expect(pagina.text()).not.toContain('Privato');

        select.vm.$emit('update:modelValue', 'false');
        await flushPromises();
        expect(ultimoForm?.is_published).toBe(false);

        const pdf = new File(['%PDF-1.4'], 'delega_assemblea.pdf', { type: 'application/pdf' });
        const inputFile = pagina.get<HTMLInputElement>('#file-upload');
        Object.defineProperty(inputFile.element, 'files', { value: [pdf], configurable: true });
        await inputFile.trigger('change');
        await flushPromises();

        expect(ultimoForm?.file).toBe(pdf);
        expect(ultimoForm?.name).toBe('delega_assemblea');
        expect(pagina.get('[data-file-selezionato]').text()).toContain('delega_assemblea.pdf');
        // Il file scelto nel riquadro comune (decisione 1461 (4)): «PDF · 8 B» e la X con il nome del file.
        expect(pagina.get('[data-file-selezionato]').text()).toContain('PDF · 8 B');
        expect(pagina.get('[data-azione="rimuovi-file"]').attributes('aria-label')).toBe('Rimuovi delega_assemblea.pdf');

        await pagina.get('form').trigger('submit');
        expect(postMock).toHaveBeenCalledWith(
            '/admin.anagrafiche.documenti.store?anagrafica=7',
            expect.objectContaining({ preserveScroll: true, onError: expect.any(Function) }),
        );

        await pagina.get('[data-azione="rimuovi-file"]').trigger('click');
        await flushPromises();
        expect(ultimoForm?.file).toBeNull();
        expect(pagina.find('[data-file-selezionato]').exists()).toBe(false);
    });

    test('il pulsante Guida apre il cassetto con il limite file dal server', async () => {
        const pagina = montaNuovo();

        expect(pagina.find('[data-sheet-aperto]').exists()).toBe(false);
        await pagina.get('[data-azione="guida"]').trigger('click');
        await flushPromises();

        const guida = pagina.get('[data-sheet-aperto]');
        expect(guida.text()).toContain('Guida: carica documento');
        expect(guida.text()).toContain('Il documento va caricato in PDF, fino a 20 MB.');
    });
});

describe('DocumentiEdit.vue', () => {
    const versioniDiProva = [
        {
            id: 11,
            nome: 'carta_2025.pdf',
            sostituita_il: '18/11/2026 14:20',
            sostituita_da: 'Andrea Costa',
            grandezza: 862515,
            impronta: '3f2a9c1b04de' + 'a'.repeat(52),
        },
    ];

    function montaModifica(versioni = versioniDiProva) {
        w = mount(DocumentiEdit as never, {
            attachTo: document.body,
            props: {
                anagrafica: { id: 7, nome: 'Mario Rossi' },
                documento: {
                    id: 42,
                    name: "Carta d'identità fronte-retro",
                    description: 'Copia aggiornata',
                    is_published: true,
                    is_approved: true,
                    mime_type: 'application/pdf',
                },
                limiteFile: '20 MB',
                versioni,
            },
            global: {
                mocks: { route: routeMock },
                stubs: stubsComuni,
            },
        });
        return w;
    }

    test('barra in alto (Storia tipo documento, Guida nera), barra in basso sticky e VersioniDiPrima nella colonna di destra sotto Impostazioni', () => {
        const pagina = montaModifica();

        expect(pagina.get('[data-intestazione-persona]').text()).toContain('Modifica documento di');
        expect(pagina.get('[data-intestazione-persona]').text()).toContain('Mario Rossi');
        // Le iniziali nel quadrato, come nella card della persona, al posto dell'omino (decisione 1005).
        expect(pagina.get('[data-iniziali-persona]').text()).toBe('MR');

        expect(pagina.find('[data-azione="salva-alto"]').exists()).toBe(false);
        const barraAlta = pagina.get('[data-azione="guida"]').element.parentElement!;
        expect(ruoliInOrdine(barraAlta)).toEqual(['storia', 'guida']);

        const barraBassa = pagina.get('[data-azione="salva-basso"]').element.parentElement!;
        expect(ruoliInOrdine(barraBassa)).toEqual(['salva', 'annulla']);
        expect(barraBassa.classList.contains('sticky')).toBe(true);
        expect(barraBassa.classList.contains('bottom-0')).toBe(true);

        const storia = pagina.get('[data-testid="pulsante-storia"]');
        expect(storia.attributes('data-tipo')).toBe('documento');
        expect(storia.attributes('data-id')).toBe('42');

        const colonnaDestra = pagina.get('[data-colonna-destra]');
        const impostazioni = colonnaDestra.get('[data-card-impostazioni]').element;
        const versioni = colonnaDestra.get('[data-testid="versioni-di-prima"]').element;
        expect(Boolean(impostazioni.compareDocumentPosition(versioni) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);

        const componenteVersioni = pagina.findComponent(VersioniDiPrima);
        expect(componenteVersioni.props('aspetto')).toBe('scheda');
        expect(componenteVersioni.props('rotta')).toBe('anagrafiche.documenti.versioni.download');
        expect(componenteVersioni.props('parametri')).toEqual({ anagrafica: 7 });
        expect(componenteVersioni.props('documentoId')).toBe(42);
    });

    test('la guida riporta la frase aggiornata su «Versioni di prima» e non promette la cancellazione del vecchio file', async () => {
        const pagina = montaModifica();

        await pagina.get('[data-azione="guida"]').trigger('click');
        await flushPromises();

        const guida = pagina.get('[data-sheet-aperto]');
        expect(guida.text()).toContain(
            "Lascia l'area vuota per tenere il file attuale. Se ne carichi uno nuovo (PDF, fino a 20 MB), prende il posto di quello attuale; quello di prima resta in «Versioni di prima», da dove si può scaricare.",
        );
        expect(guida.text()).not.toContain('viene cancellato dal disco');
    });

    test('sostituire il file non sovrascrive il nome già salvato e l\'invio manda POST con _method put verso update', async () => {
        const pagina = montaModifica();

        const pdf = new File(['%PDF-1.4'], 'nuova_scansione.pdf', { type: 'application/pdf' });
        const inputFile = pagina.get<HTMLInputElement>('#file-upload');
        Object.defineProperty(inputFile.element, 'files', { value: [pdf], configurable: true });
        await inputFile.trigger('change');
        await flushPromises();

        expect(ultimoForm?.file).toBe(pdf);
        expect(ultimoForm?.name).toBe("Carta d'identità fronte-retro");
        expect(ultimoForm?._method).toBe('put');

        await pagina.get('form').trigger('submit');
        expect(postMock).toHaveBeenCalledWith(
            '/admin.anagrafiche.documenti.update?anagrafica=7&documento=42',
            expect.objectContaining({ preserveScroll: true, onError: expect.any(Function) }),
        );
    });
});

// Il riquadro di caricamento comune nelle sei pagine dei documenti dello studio (decisioni 1461 (4) e 1462 (2)): ognuna tiene le sue frasi, il campo
// `#file-upload` (lo scorrimento al primo errore lo cerca) e solo i PDF; il file scelto è nel riquadro comune, con la X `rimuovi-file`.
describe('Il riquadro «Seleziona un documento» comune', () => {
    const radice = resolve(__dirname, '../..');
    const PAGINE: Array<[string, string, string]> = [
        ['anagrafiche/documenti/DocumentiNew.vue', 'Seleziona un documento', 'Trascina qui il file oppure clicca per selezionarlo.'],
        ['anagrafiche/documenti/DocumentiEdit.vue', 'Sostituisci il file', 'Trascina qui il file nuovo oppure clicca per selezionarlo.'],
        ['fornitori/documenti/DocumentiNew.vue', 'Seleziona un documento', 'Trascina qui il file oppure clicca per selezionarlo.'],
        ['fornitori/documenti/DocumentiEdit.vue', 'Sostituisci il file', 'Trascina qui il file nuovo oppure clicca per selezionarlo.'],
        ['documenti/DocumentiNew.vue', 'Trascina qui il tuo documento', 'Oppure clicca per selezionarlo dal tuo dispositivo. Il nome del documento si propone dal nome del file.'],
        ['documenti/DocumentiEdit.vue', 'Sostituisci il file', 'Trascina qui il file nuovo oppure clicca per selezionarlo: quello di adesso passa fra le «Versioni di prima».'],
    ];

    test.each(PAGINE)('%s usa il riquadro comune con le sue frasi, solo PDF, e il file scelto nel riquadro comune', (file, titolo, frase) => {
        const sorgente = readFileSync(resolve(radice, file), 'utf8');
        const riquadro = sorgente.match(/<RiquadroDiCaricamento\b[\s\S]*?\/>/)?.[0] ?? '';
        expect(riquadro, 'il riquadro non c\'è').not.toBe('');
        expect(riquadro).toContain('id="file-upload"');
        expect(riquadro).toContain('accept="application/pdf"');
        expect(riquadro).toContain(`titolo="${titolo}"`);
        expect(riquadro).toContain(`frase="${frase}"`);
        expect(riquadro).toMatch(/:riga="`[^`]*PDF \(max \$\{limiteFile\}\)`"/);
        expect(riquadro).toContain(':errore="Boolean(form.errors.file)"');
        const scelto = sorgente.match(/<FileScelto\b[\s\S]*?\/>/)?.[0] ?? '';
        expect(scelto).toContain('data-file-selezionato');
        expect(scelto).toContain('azione="rimuovi-file"');
        // Il riquadro di prima, scritto nella pagina, non c'è più.
        expect(sorgente).not.toMatch(/<label\s+for="file-upload"/);
        expect(sorgente).not.toContain('trascinamentoAttivo');
    });
});
