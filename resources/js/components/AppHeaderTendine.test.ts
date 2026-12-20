// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le tendine «Condomini» e «Rubrica» del menu in alto dello studio (decisione 1444): ogni voce con l'icona e la frase; nella tendina c'è solo ciò che chi
 * guarda può aprire, e un raggruppamento senza voci visibili non c'è. Le voci, gli indirizzi e i permessi sono quelli di prima.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

const utente = vi.hoisted(() => ({ permissions: [] as string[], roles: [] as string[], url: '/admin/dashboard' }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: utente.url, props: { auth: { user: { id: 1, name: 'Studio', roles: utente.roles, permissions: utente.permissions } }, system_update: null, allegati_in_attesa: 0 } }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const AppHeader = (await import('./AppHeader.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

function monta(permessi: string[], ruoli: string[] = ['collaboratore']) {
    utente.permissions = permessi;
    utente.roles = ruoli;
    w = mount(AppHeader, {
        attachTo: document.body,
        global: {
            stubs: { Sheet: true, SheetContent: true, SheetTrigger: true, DropdownMenu: true, Tooltip: { template: '<div><slot /></div>' }, TooltipTrigger: { template: '<div><slot /></div>' }, TooltipContent: true, TooltipProvider: { template: '<div><slot /></div>' }, Breadcrumbs: true, UserMenuContent: true, AppLogo: true, AppLogoIcon: true },
        },
    });

    return w;
}

const tendine = () => w!.findAll('[data-tendina]').map((t) => t.attributes('data-tendina'));

/** Apre la tendina e dice le sue voci: il nome, l'indirizzo e la frase. */
async function vociDi(titolo: string) {
    await w!.get(`[data-tendina="${titolo}"] button`).trigger('click');
    await nextTick();
    await nextTick();
    const voci = [...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina]')].map((a) => ({
        titolo: a.dataset.voceTendina,
        href: a.getAttribute('href'),
        frase: a.querySelectorAll('span span')[1]?.textContent ?? null,
        icona: a.querySelector('svg') !== null,
    }));
    const colonne = document.querySelector('[data-voce-tendina]')!.closest('ul')!.className.includes('grid-cols-2') ? 2 : 1;
    await w!.get(`[data-tendina="${titolo}"] button`).trigger('click');
    await nextTick();

    return { voci, colonne };
}

describe('le tendine del menu in alto dello studio', () => {
    test('chi ha solo «Visualizza anagrafiche» vede «Rubrica» con le sue due voci, e non «Condomini» né «Importa dati»', async () => {
        monta(['Accesso pannello amministratore', 'Visualizza anagrafiche']);
        expect(tendine()).toEqual(['appHeader.rubrica']);
        const { voci, colonne } = await vociDi('appHeader.rubrica');
        expect(voci).toEqual([
            { titolo: 'appHeader.anagrafiche', href: '/admin/anagrafiche', frase: 'appHeader.anagraficheFrase', icona: true },
            { titolo: 'appHeader.fornitori', href: '/admin/fornitori', frase: 'appHeader.fornitoriFrase', icona: true },
        ]);
        expect(colonne).toBe(2);
        expect(document.body.innerHTML).not.toContain('/importa-dati');
        expect(document.body.innerHTML).not.toContain('appHeader.importaDati');
    });

    test('chi vede i condomini ma non importa i dati trova in «Condomini» solo «Elenco condomini», in una colonna', async () => {
        monta(['Accesso pannello amministratore', 'Visualizza condomini']);
        expect(tendine()).toEqual(['appHeader.condomini']);
        const { voci, colonne } = await vociDi('appHeader.condomini');
        expect(voci).toEqual([{ titolo: 'appHeader.elencoCondomini', href: '/condomini', frase: 'appHeader.elencoCondominiFrase', icona: true }]);
        expect(colonne).toBe(1);
    });

    test('chi può tutto trova «Importa dati» con la sua frase', async () => {
        monta(['Accesso pannello amministratore', 'Visualizza condomini', 'Importa dati', 'Visualizza anagrafiche'], ['amministratore']);
        expect(tendine()).toEqual(['appHeader.condomini', 'appHeader.rubrica']);
        const { voci } = await vociDi('appHeader.condomini');
        expect(voci.map((v) => [v.titolo, v.href, v.frase])).toEqual([
            ['appHeader.elencoCondomini', '/condomini', 'appHeader.elencoCondominiFrase'],
            ['appHeader.importaDati', '/importa-dati', 'appHeader.importaDatiFrase'],
        ]);
    });

    test('la voce della barra dice a chi legge lo schermo se la tendina è aperta, ed Esc la chiude', async () => {
        monta(['Accesso pannello amministratore', 'Visualizza anagrafiche']);
        const voce = w!.get('[data-tendina="appHeader.rubrica"] button');
        expect(voce.attributes('aria-expanded')).toBe('false');
        await voce.trigger('click');
        await nextTick();
        await nextTick();
        expect(voce.attributes('aria-expanded')).toBe('true');
        expect(voce.text()).toBe('appHeader.rubrica');
        document.querySelector<HTMLElement>('[data-voce-tendina]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await nextTick();
        await nextTick();
        expect(voce.attributes('aria-expanded')).toBe('false');
    });

    test('«Condomini» e «Rubrica», che hanno la tendina, hanno la freccia; le altre voci della barra no (decisione 1472)', () => {
        monta(['Accesso pannello amministratore', 'Visualizza condomini', 'Importa dati', 'Visualizza anagrafiche', 'Visualizza comunicazioni', 'Visualizza segnalazioni'], ['amministratore']);
        const barra = w!.get('nav.ml-6');
        const conFreccia = barra.findAll('[data-freccia-tendina]').map((f) => f.element.closest('[data-tendina]')?.getAttribute('data-tendina'));
        expect(conFreccia).toEqual(['appHeader.condomini', 'appHeader.rubrica']);
        const altre = barra.findAll('nav > a');
        expect(altre.length).toBeGreaterThan(1);
        for (const voce of altre) {
            expect(voce.find('[data-freccia-tendina]').exists()).toBe(false);
            expect(voce.find('svg.lucide-chevron-down').exists()).toBe(false);
            expect(voce.classes()).toContain('px-2');
        }
        for (const t of barra.findAll('[data-tendina] button')) expect(t.findAll('svg')).toHaveLength(2);
    });

    test('la tendina aperta sta sopra la pagina: l\'intestazione ha il suo `z-40`, il pannello `z-50` (il difetto della riga dei condomini)', async () => {
        monta(['Accesso pannello amministratore', 'Visualizza anagrafiche']);
        // `backdrop-blur` fa dell'intestazione un contesto di sovrapposizione: senza un suo `z-index` la riga seguente della pagina le passava sopra.
        const intestazione = w!.element.firstElementChild as HTMLElement;
        expect(intestazione.className).toContain('backdrop-blur');
        expect(intestazione.classList.contains('relative')).toBe(true);
        expect(intestazione.classList.contains('z-40')).toBe(true);
        await w!.get('[data-tendina="appHeader.rubrica"] button').trigger('click');
        await nextTick();
        await nextTick();
        const pannello = document.querySelector('[data-voce-tendina]')!.closest('ul')!.parentElement!;
        expect(pannello.classList.contains('z-50')).toBe(true);
        expect(intestazione.contains(pannello)).toBe(true);
    });
});
