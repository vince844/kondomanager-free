// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 944, Fase 1-bis (RC-11, RB-1, RB-3) — il campo trappola dal lato delle pagine.
 *
 * La prova PHP (`CampoTrappolaTest.php`) costruisce i due campi dai props e non vede la pagina: se una pagina non li mettesse nel modulo, il server
 * fermerebbe ogni persona vera. Qui le tre pagine dei moduli (registrazione, «Password dimenticata», «Rimanda l'email») mettono nel modulo il campo
 * vuoto e il momento cifrato, e il campo nascosto scrive nel modulo (un programma che lo riempie viene fermato). Il collegamento di Impostazioni › Profilo
 * manda gli stessi due campi. Il campo è nascosto con `display: none` e `autocomplete="nope"`, come nella vista del pacchetto: il riempimento automatico
 * non lo tocca.
 *
 * Cosa resta scoperto: che il browser non riempia davvero il campo si guarda solo a video; le traduzioni non sono caricate (`trans()` rende la chiave).
 */

import { describe, expect, test, vi } from 'vitest';
import { defineComponent, h, nextTick, reactive } from 'vue';
import { mount } from '@vue/test-utils';

let moduli: Record<string, unknown>[] = [];
let erroriDellaPagina: Record<string, string> = {};
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: defineComponent({
        props: { href: String, method: String, as: String, data: Object },
        setup: (props, { slots }) => () => h('button', { 'data-campi': JSON.stringify(props.data ?? null) }, slots.default?.()),
    }),
    useForm: (dati: Record<string, unknown>) => {
        const f = reactive({ ...dati, errors: {}, processing: false, recentlySuccessful: false, post: vi.fn(), patch: vi.fn(), reset: vi.fn() });
        moduli.push(f as Record<string, unknown>);
        return f;
    },
    usePage: () => ({ props: { auth: { user: { name: 'Persona Vera', email: 'persona@example.test', email_verified_at: null } }, errors: erroriDellaPagina } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const trappola = { nome: 'my_name_Ab12', nomeDelMomento: 'valid_from', momento: 'cifrato' };
const contenitore = { template: '<div><slot /></div>' };

describe('le pagine dei moduli mettono i due campi nel modulo, e il campo nascosto scrive nel modulo', () => {
    test.each([
        ['Register', async () => (await import('./Register.vue')).default],
        ['ForgotPassword', async () => (await import('./ForgotPassword.vue')).default],
        ['VerifyEmail', async () => (await import('./VerifyEmail.vue')).default],
    ])('%s', async (_nome, carica) => {
        moduli = [];
        const w = mount(await carica(), {
            props: { trappola },
            global: { stubs: { AuthLayout: contenitore, AuthBase: contenitore, TextLink: true }, mocks: { route: (n: string) => `/${n}` } },
        });
        const modulo = moduli[0];
        expect(modulo.valid_from).toBe('cifrato');
        expect(modulo.my_name_Ab12).toBe('');

        const campo = w.find('input[name="my_name_Ab12"]');
        expect(campo.attributes('autocomplete')).toBe('nope');
        expect((campo.element.parentElement as HTMLElement).style.display).toBe('none');

        await campo.setValue('bot');
        expect(modulo.my_name_Ab12).toBe('bot');
        w.unmount();
    });
});

describe('Impostazioni › Profilo: «Clicca qui per ricevere una nuova email di verifica» manda i due campi (RB-1)', () => {
    test('il collegamento porta il campo vuoto e il momento cifrato', async () => {
        const Profile = (await import('../settings/Profile.vue')).default;
        const w = mount(Profile, {
            props: { mustVerifyEmail: true, trappola },
            global: {
                stubs: { TelaioSecondoIlRuolo: contenitore, AppLayout: contenitore, SettingsLayout: contenitore, DeleteUser: true, HeadingSmall: true, TransitionRoot: contenitore },
                mocks: { route: (n: string) => `/${n}` },
            },
        });
        const collegamento = w.find('button[data-campi]');
        expect(JSON.parse(collegamento.attributes('data-campi') as string)).toEqual({ my_name_Ab12: '', valid_from: 'cifrato' });
        w.unmount();
    });
});

describe('quando il server ferma il modulo, la pagina dice perché (`errors.modulo`)', () => {
    const frase = 'Il modulo è rimasto aperto troppo a lungo: ricarica la pagina.';

    test.each([
        ['Register', async () => (await import('./Register.vue')).default],
        ['ForgotPassword', async () => (await import('./ForgotPassword.vue')).default],
        ['VerifyEmail', async () => (await import('./VerifyEmail.vue')).default],
    ])('%s', async (_nome, carica) => {
        moduli = [];
        const w = mount(await carica(), {
            props: { trappola },
            global: { stubs: { AuthLayout: contenitore, AuthBase: contenitore, TextLink: true }, mocks: { route: (n: string) => `/${n}` } },
        });
        expect(w.find('[data-errore="modulo"]').exists()).toBe(false);

        (moduli[0] as { errors: Record<string, string> }).errors = { modulo: frase };
        await nextTick();
        expect(w.find('[data-errore="modulo"]').text()).toBe(frase);
        w.unmount();
    });

    test('Impostazioni › Profilo', async () => {
        erroriDellaPagina = { modulo: frase };
        const Profile = (await import('../settings/Profile.vue')).default;
        const w = mount(Profile, {
            props: { mustVerifyEmail: true, trappola },
            global: {
                stubs: { TelaioSecondoIlRuolo: contenitore, AppLayout: contenitore, SettingsLayout: contenitore, DeleteUser: true, HeadingSmall: true, TransitionRoot: contenitore },
                mocks: { route: (n: string) => `/${n}` },
            },
        });
        expect(w.text()).toContain(frase);
        w.unmount();
        erroriDellaPagina = {};
    });
});
