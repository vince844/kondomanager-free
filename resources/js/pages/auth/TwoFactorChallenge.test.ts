// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La pagina del codice all'accesso (compito 8, fase 5; bozza dei due passaggi, scena 5): `resources/js/pages/auth/TwoFactorChallenge.vue`,
 * rifatta nella grafica del portale per tutti (decisione 716 (5)) e messa nella cornice nuova delle pagine d'ingresso
 * (decisione 961 (2)): il titolo e la riga sono della cornice, «Torna all'accesso» sta nella striscia in fondo. La richiesta
 * non cambia: `useForm` con `code`, `recovery_code` e `recovery`, a `route('two-factor.challenge')`. Due modi: il codice
 * dell'app (le sei caselle di `CifreDelCodice`, che con l'ultima cifra mandano da sole) e il codice di recupero (un campo
 * senza etichetta visibile).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const modulo = vi.hoisted(() => ({ ultimo: null as null | Record<string, unknown> }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive: reattivo } = await import('vue');
    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
        Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
        useForm: (iniziali: Record<string, unknown>) => {
            const f = reattivo({ ...iniziali, errors: {} as Record<string, string>, processing: false, post: vi.fn() });
            modulo.ultimo = f;
            return f;
        },
    };
});
vi.mock('@/layouts/AuthLayout.vue', () => ({
    // Come la cornice vera: il titolo, la riga, il modulo e la striscia in fondo.
    default: {
        name: 'AuthLayout',
        props: ['title', 'description'],
        template: '<div data-layout><h1>{{ title }}</h1><p>{{ description }}</p><slot /><div data-piede-ingresso><slot name="piede" /></div></div>',
    },
}));
const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;

const Pagina = (await import('./TwoFactorChallenge.vue')).default;
const monta = () => mount(Pagina, { global: { mocks: { route: rotta } } });
const scriviIlCodice = async (w: ReturnType<typeof monta>, codice: string) => {
    for (const [i, cifra] of [...codice].entries()) {
        await w.find(`[data-cifra="${i}"]`).setValue(cifra);
    }
    await flushPromises();
};
const nero = (e: { classes: () => string[] }) => e.classes().some((c) => /^bg-(primary|slate-900|neutral-950|foreground)$/.test(c));

beforeEach(() => {
    modulo.ultimo = null;
    rotta.mockClear();
});

describe('il codice dell\'app', () => {
    test('la card: il titolo, la riga, le sei caselle al centro, «Entra» nero e largo, la strada del codice di recupero, «Torna all\'accesso»', () => {
        const w = monta();
        const card = w.find('[data-layout]');

        expect(card.find('h1, h2, h3').text()).toBe('auth.codice.titolo');
        expect(card.text()).toContain('auth.codice.testo');
        expect(card.find('[data-cifre]').classes()).toEqual(expect.arrayContaining(['flex', 'justify-center']));
        expect(card.findAll('[data-cifra]')).toHaveLength(6);
        const entra = card.find('button[data-azione="entra"]');
        expect(entra.text()).toBe('auth.codice.entra');
        expect(nero(entra)).toBe(true);
        expect(entra.classes()).toContain('w-full');
        expect(entra.attributes('disabled')).toBeDefined();
        expect(card.find('button[data-azione="usa-recupero"]').text()).toBe('auth.codice.usa_recupero');
        expect(card.text()).toContain('auth.codice.sbagliato');
        expect(card.find('[data-piede-ingresso] [data-azione="torna"]').attributes('href')).toBe('/login');
        expect(card.find('[data-azione="torna"]').text()).toBe('auth.codice.torna');
    });

    test('con l\'ultima cifra il codice parte da solo, alla richiesta di oggi', async () => {
        const w = monta();
        await scriviIlCodice(w, '481207');

        const f = modulo.ultimo!;
        expect(f.code).toBe('481207');
        expect(f.recovery).toBe(false);
        expect(f.post).toHaveBeenCalledWith('/two-factor.challenge');
    });

    test('l\'errore del codice sotto le caselle', async () => {
        const w = monta();
        (modulo.ultimo!.errors as Record<string, string>).code = 'Il codice non è giusto.';
        await flushPromises();

        expect(w.find('[data-errore="code"]').text()).toBe('Il codice non è giusto.');
        expect(w.find('[data-errore="code"]').classes()).toContain('text-destructive');
    });
});

describe('il codice di recupero', () => {
    test('il titolo suo, un campo senza etichetta visibile (il nome solo per chi legge con lo schermo), «Entra» manda il codice di recupero', async () => {
        const w = monta();
        await w.find('button[data-azione="usa-recupero"]').trigger('click');
        const card = w.find('[data-layout]');

        expect(card.find('h1, h2, h3').text()).toBe('auth.codice.recupero_titolo');
        expect(card.text()).toContain('auth.codice.recupero_testo');
        expect(card.findAll('[data-cifra]')).toHaveLength(0);
        const campo = card.find('input[data-campo="codice-di-recupero"]');
        expect(campo.attributes('aria-label')).toBe('auth.codice.recupero_campo');
        expect(campo.attributes('placeholder')).toBe('auth.codice.recupero_segnaposto');
        expect(card.findAll('label')).toHaveLength(0);
        expect(card.text()).toContain('auth.codice.recupero_dopo');

        await campo.setValue('k7p2-m9xq');
        await card.find('form').trigger('submit');
        const f = modulo.ultimo!;
        expect(f.recovery_code).toBe('k7p2-m9xq');
        expect(f.recovery).toBe(true);
        expect(f.post).toHaveBeenCalledWith('/two-factor.challenge');

        await card.find('button[data-azione="usa-app"]').trigger('click');
        expect(w.findAll('[data-cifra]')).toHaveLength(6);
    });
});
