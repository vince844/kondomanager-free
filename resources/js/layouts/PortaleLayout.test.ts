// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il telaio del portale (compito 1, fase 2): `resources/js/layouts/PortaleLayout.vue`.
 *
 * Props `conteggi?` (`ConteggiDelMenu`, di serie zero) e `nomePalazzo?`; lo slot di serie è la pagina.
 * - Radice `[data-telaio]` con `data-menu="alto"` o `"lato"`, da `useMenuDelPortale`.
 * - Al computer (da `lg`, giro di correzioni 1: a 768 px le sette voci non ci stanno): con `alto` la barra `[data-telaio-alto]` (64 px, `border-b`, `bg-card`) con le voci di
 *   `vociDelMenu` come collegamenti (`route(<rotta>)`, con `prefetch`), la voce della pagina in corso con
 *   `aria-current="page"` (`route().current(<rotta>)`), il numero accanto ad «Assemblee» se è maggiore di zero (i documenti nuovi
 *   no: si leggono nel foglio «Altro», come nella bozza), e a destra
 *   l'avatar con le iniziali. Con `lato` la colonna `[data-telaio-lato]` larga 248 px, come quella dello studio (decisione 1559): le voci del gruppo `tu`, il titolo
 *   `portale.menu.il_palazzo`, le voci del gruppo `palazzo`, in fondo l'avatar con il nome e `nomePalazzo`;
 *   la colonna resta ferma mentre la pagina scorre (`lg:sticky lg:top-0 lg:h-screen`), con l'avatar in fondo allo schermo.
 * - Al telefono e sul tablet (sotto `lg`): in alto `[data-telaio-telefono]` (il logo, `nomePalazzo`, l'avatar); in basso, fissa,
 *   `nav[data-barra]` con `[data-voce-barra="<chiave>"]` per le voci di `vociDellaBarra` (con la loro etichetta: «La mia
 *   posizione» lì è «Posizione»); «Altro» è un
 *   `button[type="button"]` con il numero di `contoDiAltro` se è maggiore di zero.
 * - La pagina sta in un contenitore `max-w-7xl` con `px-4 md:px-6`, e ha in fondo lo spazio della barra.
 * - Una voce compare solo se la sua rotta esiste (`route().has(<nome>)`) e, dove serve, se c'è il permesso.
 *
 * Il menu del profilo e il foglio «Altro» hanno i loro file di prova accanto ai loro componenti.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const stato = vi.hoisted(() => ({
    permessi: [] as string[],
    rotte: new Set<string>(),
    corrente: 'user.dashboard',
    aspetto: { valore: 'system', imposta: null as unknown as (v: string) => void },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: {
        name: 'Link',
        props: ['href', 'method', 'as', 'prefetch'],
        template: `<component :is="as === 'button' ? 'button' : 'a'" :href="href" :data-method="method" :data-prefetch="prefetch === undefined || prefetch === false ? undefined : 'si'"><slot /></component>`,
    },
    usePage: () => ({
        props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: stato.permessi } } },
        url: '/user/dashboard',
    }),
}));
vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('system');

    return {
        useAppearance: () => ({ appearance, updateAppearance: (v: string) => { appearance.value = v; } }),
        updateTheme: () => undefined,
        initializeTheme: () => undefined,
    };
});

const route = (nome?: string, parametri?: Record<string, unknown>) => {
    if (nome === undefined) {
        return { has: (n: string) => stato.rotte.has(n), current: (n?: string) => (n === undefined ? stato.corrente : n === stato.corrente) };
    }

    return `/${nome}${parametri && 'condominio' in parametri ? `?condominio=${parametri.condominio}` : ''}`;
};
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const TUTTE_LE_ROTTE = [
    'user.dashboard', 'user.posizione', 'user.assemblee.index', 'user.comunicazioni.index', 'user.segnalazioni.index',
    'user.segnalazioni.create', 'user.categorie-documenti.index', 'user.eventi.index', 'profile.edit', 'password.edit',
    'user.settings.notifications.index', 'logout',
];
const TUTTI_I_PERMESSI = ['Visualizza comunicazioni', 'Visualizza segnalazioni', 'Visualizza documenti archivio', 'Visualizza scadenze in agenda'];
const MENU_COMPLETO = ['/user.dashboard', '/user.posizione', '/user.assemblee.index', '/user.comunicazioni.index', '/user.segnalazioni.index', '/user.categorie-documenti.index', '/user.eventi.index'];

const PortaleLayout = (await import('./PortaleLayout.vue')).default;
const { useMenuDelPortale } = await import('@/composables/useMenuDelPortale');

let w: VueWrapper | null = null;
function monta(props: Record<string, unknown> = {}) {
    w = mount(PortaleLayout, {
        props: { conteggi: { assemblee: 1, documenti: 4 }, nomePalazzo: 'Condominio Via Roma 12', ...props } as never,
        slots: { default: '<div data-pagina>La pagina</div>' },
        attachTo: document.body,
        global: { mocks: { route } },
    });

    return w;
}
/** Le voci del menu in un pezzo del telaio: i collegamenti con il nome di una voce. */
const voci = (pezzo: string) => w!.findAll(`${pezzo} a`).filter((a) => a.text().includes('portale.menu.'));
const voce = (pezzo: string, href: string) => voci(pezzo).find((a) => a.attributes('href') === href)!;
const classiDegliAvi = (elemento: Element | null) => {
    const classi: string[][] = [];
    for (let e = elemento; e && e !== document.body; e = e.parentElement) {
        classi.push([...e.classList]);
    }

    return classi;
};

beforeEach(() => {
    stato.permessi = [...TUTTI_I_PERMESSI];
    stato.rotte = new Set(TUTTE_LE_ROTTE);
    stato.corrente = 'user.dashboard';
    window.localStorage.clear();
    useMenuDelPortale().imposta('alto');
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('PortaleLayout — la radice e la pagina', () => {
    test('la radice dice dove sta il menu, e dentro c\'è la pagina', () => {
        monta();

        expect(w!.find('[data-telaio]').attributes('data-menu')).toBe('alto');
        expect(w!.find('[data-telaio] [data-pagina]').text()).toBe('La pagina');
    });

    test('la pagina sta nella larghezza delle pagine dello studio, con lo spazio della barra in fondo', () => {
        monta();
        const avi = classiDegliAvi(w!.find('[data-pagina]').element.parentElement);

        expect(avi.some((c) => c.includes('max-w-7xl') && c.includes('px-4') && c.includes('md:px-6'))).toBe(true);
        expect(avi.some((c) => c.some((x) => /^pb-/.test(x)))).toBe(true);
    });

    test('senza props il telaio si apre lo stesso, senza numeri', () => {
        w = mount(PortaleLayout, { slots: { default: '<div data-pagina>La pagina</div>' }, attachTo: document.body, global: { mocks: { route } } });

        expect(w.find('[data-telaio]').exists()).toBe(true);
        expect(voce('[data-telaio-alto]', '/user.assemblee.index').text()).not.toMatch(/\d/);
    });
});

describe('PortaleLayout — al computer, il menu in alto', () => {
    test('la barra in alto: alta 64 px, con il bordo sotto e lo sfondo delle card; si vede da lg in su', () => {
        monta();
        const barra = w!.find('[data-telaio-alto]');

        expect(barra.classes()).toEqual(expect.arrayContaining(['h-16', 'border-b', 'bg-card', 'hidden']));
        expect(barra.classes().some((c) => /^lg:(flex|grid|block)$/.test(c))).toBe(true);
        expect(barra.classes().some((c) => /^md:(flex|grid|block)$/.test(c))).toBe(false);
        expect(w!.find('[data-telaio-lato]').exists()).toBe(false);
    });

    test('con tutti i permessi: le sette voci, nell\'ordine, ognuna con il suo nome', () => {
        monta();

        expect(voci('[data-telaio-alto]').map((a) => a.attributes('href'))).toEqual(MENU_COMPLETO);
        expect(voce('[data-telaio-alto]', '/user.dashboard').text()).toContain('portale.menu.casa');
        expect(voce('[data-telaio-alto]', '/user.posizione').text()).toContain('portale.menu.posizione');
        expect(voce('[data-telaio-alto]', '/user.categorie-documenti.index').text()).toContain('portale.menu.documenti');
    });

    test('senza permessi restano Casa, La mia posizione e Assemblee', () => {
        stato.permessi = [];
        monta();

        expect(voci('[data-telaio-alto]').map((a) => a.attributes('href'))).toEqual(['/user.dashboard', '/user.posizione', '/user.assemblee.index']);
    });

    test('una voce la cui rotta non esiste non c\'è (fuori dall\'anteprima, «La mia posizione» e «Assemblee»)', () => {
        stato.rotte.delete('user.posizione');
        stato.rotte.delete('user.assemblee.index');
        monta();

        expect(voci('[data-telaio-alto]').map((a) => a.attributes('href'))).toEqual(['/user.dashboard', '/user.comunicazioni.index', '/user.segnalazioni.index', '/user.categorie-documenti.index', '/user.eventi.index']);
    });

    test('la voce della pagina in corso è evidenziata, le altre no', () => {
        stato.corrente = 'user.segnalazioni.index';
        monta();

        expect(voce('[data-telaio-alto]', '/user.segnalazioni.index').attributes('aria-current')).toBe('page');
        expect(voci('[data-telaio-alto]').filter((a) => a.attributes('aria-current') === 'page')).toHaveLength(1);
    });

    test('le voci si precaricano', () => {
        monta();

        expect(voci('[data-telaio-alto]').every((a) => a.attributes('data-prefetch') === 'si')).toBe(true);
    });

    // Prima il numero stava solo su «Assemblee» (la bozza, scene 1 e 7); con la decisione 1543 anche i documenti nuovi, come nella Casa e in «Altro».
    test('il numero, nero, sta accanto ad «Assemblee» e a «Documenti» se è maggiore di zero', () => {
        monta({ conteggi: { assemblee: 2, documenti: 4 } });

        expect(voce('[data-telaio-alto]', '/user.assemblee.index').text()).toContain('2');
        expect(voce('[data-telaio-alto]', '/user.categorie-documenti.index').text()).toContain('4');
        expect(voce('[data-telaio-alto]', '/user.categorie-documenti.index').find('[data-numero-della-voce]').classes()).toContain('bg-neutral-950');
        expect(voce('[data-telaio-alto]', '/user.dashboard').text()).not.toMatch(/\d/);
    });

    test('con i numeri a zero non c\'è niente accanto alle voci', () => {
        monta({ conteggi: { assemblee: 0, documenti: 0 } });

        expect(voce('[data-telaio-alto]', '/user.assemblee.index').text()).not.toMatch(/\d/);
        expect(voce('[data-telaio-alto]', '/user.categorie-documenti.index').text()).not.toMatch(/\d/);
    });

    test('a destra l\'avatar con le iniziali', () => {
        monta();

        expect(w!.find('[data-telaio-alto]').text()).toContain('MR');
    });
});

describe('PortaleLayout — al computer, il menu di lato', () => {
    test('la colonna larga 248 px come quella dello studio, al posto della barra in alto', () => {
        useMenuDelPortale().imposta('lato');
        monta();

        expect(w!.find('[data-telaio]').attributes('data-menu')).toBe('lato');
        expect(w!.find('[data-telaio-lato]').classes()).toContain('w-[248px]');
        expect(w!.find('[data-telaio-alto]').exists()).toBe(false);
    });

    test('la colonna resta ferma mentre la pagina scorre, alta quanto lo schermo, e si vede da lg in su (giro di correzioni 1)', () => {
        useMenuDelPortale().imposta('lato');
        monta();
        const colonna = w!.find('[data-telaio-lato]');

        expect(colonna.classes()).toEqual(expect.arrayContaining(['hidden', 'lg:flex', 'lg:sticky', 'lg:top-0', 'lg:h-screen']));
        expect(colonna.classes()).not.toContain('md:flex');
    });

    test('nella colonna il numero sta solo accanto ad «Assemblee»', () => {
        useMenuDelPortale().imposta('lato');
        monta({ conteggi: { assemblee: 1, documenti: 4 } });

        expect(voce('[data-telaio-lato]', '/user.assemblee.index').text()).toContain('1');
        expect(voce('[data-telaio-lato]', '/user.categorie-documenti.index').text()).not.toMatch(/\d/);
    });

    test('le voci tue, poi «Il palazzo» e le voci del palazzo', () => {
        useMenuDelPortale().imposta('lato');
        monta();
        const html = w!.find('[data-telaio-lato]').html();

        expect(voci('[data-telaio-lato]').map((a) => a.attributes('href'))).toEqual(MENU_COMPLETO);
        expect(html.indexOf('portale.menu.assemblee')).toBeLessThan(html.indexOf('portale.menu.il_palazzo'));
        expect(html.indexOf('portale.menu.il_palazzo')).toBeLessThan(html.indexOf('portale.menu.bacheca'));
    });

    test('in fondo l\'avatar con il nome della persona e il nome del palazzo', () => {
        useMenuDelPortale().imposta('lato');
        monta();
        const testo = w!.find('[data-telaio-lato]').text();

        expect(testo).toContain('MR');
        expect(testo).toContain('Mario Rossi');
        expect(testo).toContain('Condominio Via Roma 12');
    });

    test('cambiare la scelta cambia il telaio senza ricaricare', async () => {
        monta();
        useMenuDelPortale().imposta('lato');
        await flushPromises();

        expect(w!.find('[data-telaio]').attributes('data-menu')).toBe('lato');
        expect(w!.find('[data-telaio-lato]').exists()).toBe(true);
    });
});

describe('PortaleLayout — al telefono', () => {
    test('in alto il logo, il nome del palazzo e l\'avatar; si vede solo sotto lg', () => {
        monta();
        const testa = w!.find('[data-telaio-telefono]');

        expect(testa.classes()).toContain('lg:hidden');
        expect(testa.classes()).not.toContain('md:hidden');
        expect(testa.text()).toContain('Condominio Via Roma 12');
        expect(testa.text()).toContain('MR');
    });

    test('la barra in basso, fissa, solo sotto lg: Casa, La mia posizione, Segnalazioni, Bacheca, Altro', () => {
        monta();
        const barra = w!.find('nav[data-barra]');

        expect(barra.classes()).toEqual(expect.arrayContaining(['fixed', 'lg:hidden']));
        expect(barra.classes()).not.toContain('md:hidden');
        expect(barra.findAll('[data-voce-barra]').map((v) => v.attributes('data-voce-barra'))).toEqual(['casa', 'posizione', 'segnalazioni', 'bacheca', 'altro']);
    });

    test('le voci della barra portano alle loro pagine, con il nome sotto l\'icona in 12 px; «La mia posizione» è «Posizione»', () => {
        monta();
        const casa = w!.find('[data-voce-barra="casa"]');
        const posizione = w!.find('[data-voce-barra="posizione"]');

        expect(posizione.attributes('href')).toBe('/user.posizione');
        expect(posizione.findAll('*').some((e) => e.text() === 'portale.menu.posizione_breve')).toBe(true);
        expect(voce('[data-telaio-alto]', '/user.posizione').text()).not.toContain('portale.menu.posizione_breve');

        expect(casa.element.tagName).toBe('A');
        expect(casa.attributes('href')).toBe('/user.dashboard');
        expect(casa.find('svg').exists()).toBe(true);
        expect(casa.findAll('*').some((e) => e.text() === 'portale.menu.casa' && e.classes().includes('text-xs'))).toBe(true);
        expect(w!.find('[data-voce-barra="segnalazioni"]').attributes('href')).toBe('/user.segnalazioni.index');
    });

    test('«Altro» è un pulsante con il numero delle assemblee convocate: 1, non 5 (la bozza, scena 2)', () => {
        monta({ conteggi: { assemblee: 1, documenti: 4 } });
        const altro = w!.find('[data-voce-barra="altro"]');

        expect(altro.element.tagName).toBe('BUTTON');
        expect(altro.attributes('type')).toBe('button');
        expect(altro.text()).toContain('portale.menu.altro');
        expect(altro.text()).toContain('1');
        expect(altro.text()).not.toContain('5');
    });

    test('senza numeri «Altro» non ne mostra uno', () => {
        monta({ conteggi: { assemblee: 0, documenti: 0 } });

        expect(w!.find('[data-voce-barra="altro"]').text()).not.toMatch(/\d/);
    });

    test('senza permessi la barra ha Casa, La mia posizione e Altro', () => {
        stato.permessi = [];
        monta();

        expect(w!.findAll('[data-voce-barra]').map((v) => v.attributes('data-voce-barra'))).toEqual(['casa', 'posizione', 'altro']);
    });

    test('con il menu di lato la barra in basso resta la stessa', () => {
        useMenuDelPortale().imposta('lato');
        monta();

        expect(w!.findAll('nav[data-barra] [data-voce-barra]').map((v) => v.attributes('data-voce-barra'))).toEqual(['casa', 'posizione', 'segnalazioni', 'bacheca', 'altro']);
    });
});
