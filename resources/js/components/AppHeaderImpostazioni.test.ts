// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menu del pannello: la voce «Impostazioni» c'è per chi può aprire almeno una scheda della pagina.
 *
 * Le schede e i loro permessi stanno nel server (`ImpostazioniController::SCHEDE`): «Gestisci impostazioni generali», «Visualizza
 * utenti», «Vede il registro delle modifiche» (mai per i ruoli del portale) e il ruolo amministratore. Il collaboratore, che vede
 * gli utenti, trova la voce; il condòmino no.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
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

function voci(permessi: string[], ruoli: string[] = []): string[] {
    return monta(permessi, ruoli).findAll('a').map((a) => a.attributes('href') ?? '');
}

function monta(permessi: string[], ruoli: string[] = [], altri: Record<string, unknown> = {}, nelDocumento = false) {
    utente.permissions = permessi;
    utente.roles = ruoli;
    return mount(AppHeader, {
        ...(nelDocumento ? { attachTo: document.body } : {}),
        global: {
            stubs: { Sheet: true, SheetContent: true, SheetTrigger: true, DropdownMenu: true, HoverCard: true, Tooltip: { template: '<div><slot /></div>' }, TooltipTrigger: { template: '<div><slot /></div>' }, TooltipContent: true, TooltipProvider: { template: '<div><slot /></div>' }, Breadcrumbs: true, UserMenuContent: true, AppLogo: true, AppLogoIcon: true, ...altri },
        },
    });
}

describe('AppHeader — la voce «Impostazioni»', () => {
    test('c\'è per il collaboratore, che vede gli utenti', () => {
        expect(voci(['Accesso pannello amministratore', 'Visualizza utenti'], ['collaboratore'])).toContain('/impostazioni');
    });

    test('c\'è per chi gestisce le impostazioni generali, per chi vede il registro e per l\'amministratore', () => {
        expect(voci(['Accesso pannello amministratore', 'Gestisci impostazioni generali'], ['tecnico'])).toContain('/impostazioni');
        expect(voci(['Accesso pannello amministratore', 'Vede il registro delle modifiche'], ['revisore'])).toContain('/impostazioni');
        expect(voci([], ['amministratore'])).toContain('/impostazioni');
    });

    test('non c\'è per chi non può aprire nessuna scheda', () => {
        expect(voci(['Accesso pannello amministratore', 'Visualizza condomini'], ['osservatore'])).not.toContain('/impostazioni');
        // Il registro non vale per i ruoli del portale, come nella sua pagina.
        expect(voci(['Vede il registro delle modifiche'], ['utente'])).not.toContain('/impostazioni');
    });
});

describe('AppHeader — la voce accesa (Coda 1069)', () => {
    /**
     * Gli indirizzi delle voci accese: il colore sta sul collegamento, o sul pulsante tondo dell'ingranaggio che lo contiene. Le voci di «Condomini» e
     * «Rubrica» stanno nella tendina comune (decisione 1444), che si disegna solo aperta: si aprono una alla volta e si legge la voce accesa
     * (`data-active`), con il raggruppamento acceso nella barra.
     */
    const accese = async (url: string, permessi = ['Accesso pannello amministratore', 'Visualizza condomini', 'Visualizza segnalazioni', 'Visualizza documenti archivio'], ruoli = ['amministratore']) => {
        utente.url = url;
        const w = monta(permessi, ruoli, {}, true);
        const acceso = (e: Element | null) => !!e && e.classList.contains('bg-accent') && e.classList.contains('text-accent-foreground');
        const trovate = w.findAll('a').filter((a) => acceso(a.element) || acceso(a.element.closest('button'))).map((a) => a.attributes('href'));
        for (const tendina of w.findAll('[data-tendina] button')) {
            await tendina.trigger('click');
            await nextTick();
            await nextTick();
            const nellaTendina = [...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina][data-active]')].map((a) => a.getAttribute('href') ?? '');
            // Una voce accesa nella tendina accende anche il raggruppamento nella barra, e viceversa.
            expect(acceso(tendina.element), tendina.text()).toBe(nellaTendina.length > 0);
            trovate.push(...nellaTendina);
            await tendina.trigger('click');
            await nextTick();
        }
        utente.url = '/admin/dashboard';
        w.unmount();
        return trovate;
    };

    test.each([
        ['/admin/segnalazioni?priority[]=alta&page=2', '/admin/segnalazioni'],
        ['/admin/segnalazioni/66/edit', '/admin/segnalazioni'],
        ['/condomini/create', '/condomini'],
        ['/admin/inbox', '/admin/dashboard'],
        ['/impostazioni/generali', '/impostazioni'],
        ['/utenti?page=2', '/impostazioni'],
    ])('in %s è accesa %s, e solo quella', async (url, voce) => {
        expect([...new Set(await accese(url))]).toEqual([voce]);
    });

    // Nel portale «Documenti» porta alle categorie, e «Nuovo» e «Modifica» hanno un indirizzo loro.
    test.each([
        ['/user/dashboard', '/user/dashboard'],
        ['/user/segnalazioni/66', '/user/segnalazioni'],
        ['/user/categorie-documenti/3?page=2', '/user/categorie-documenti'],
        ['/user/documenti/12/edit', '/user/categorie-documenti'],
    ])('per il condòmino, in %s è accesa %s, e solo quella', async (url, voce) => {
        expect([...new Set(await accese(url, ['Visualizza segnalazioni', 'Visualizza documenti archivio'], ['utente']))]).toEqual([voce]);
    });
});
