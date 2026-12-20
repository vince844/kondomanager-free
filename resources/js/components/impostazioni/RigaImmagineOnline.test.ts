// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Una riga della card «Il logo online» (decisione 1341).
 *
 * - Vuota: «Carica il logo» o «Carica l'icona», con i formati e il peso.
 * - Caricata: l'anteprima su chiaro e su scuro, «Salvato», «Cambia» e «Togli».
 * - Scelto il file, parte subito come modulo con il file; «Togli» manda solo quale togliere. L'errore del server sta sotto la spiegazione.
 */
import { mount } from '@vue/test-utils';
import { describe, expect, test, vi } from 'vitest';

// La finta del router chiude subito il caricamento, come quello vero quando la risposta arriva.
const stato = vi.hoisted(() => ({
    errori: {} as Record<string, string>,
    post: vi.fn((_url: string, _dati: unknown, opzioni?: { onFinish?: () => void }) => opzioni?.onFinish?.()),
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { errors: stato.errori } }),
    router: { post: stato.post },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Riga = (await import('./RigaImmagineOnline.vue')).default;
const monta = (campo: 'logo_online' | 'icona_online', url: string | null) =>
    mount(Riga, { props: { campo, titolo: 'Titolo', spiegazione: 'Spiegazione', url, limite: '2 MB' } });

describe('RigaImmagineOnline', () => {
    test('vuota: il riquadro per caricare, con i formati e il peso', () => {
        expect(monta('logo_online', null).get('[data-azione="carica"]').text()).toContain('Carica il logo');
        const icona = monta('icona_online', null);
        expect(icona.get('[data-azione="carica"]').text()).toContain('Carica l’icona');
        expect(icona.get('[data-azione="carica"]').text()).toContain('PNG o JPG, fino a 2 MB');
        expect(icona.get('input[type="file"]').attributes('accept')).toBe('image/jpeg,image/png');
        expect(icona.find('[data-anteprima]').exists()).toBe(false);
    });

    test('caricata: l\'anteprima su chiaro e su scuro, «Salvato», «Cambia» e «Togli»', () => {
        const w = monta('logo_online', '/storage/logo.png');
        expect(w.findAll('[data-anteprima-chiara] img, [data-anteprima-scura] img').map((i) => i.attributes('src'))).toEqual(['/storage/logo.png', '/storage/logo.png']);
        expect(w.get('[data-anteprima-scura] img').classes()).toContain('bg-white');
        expect(w.text()).toContain('Salvato');
        expect(w.get('[data-azione="cambia"]').text()).toContain('Cambia');
        expect(w.get('[data-azione="togli"]').text()).toContain('Togli');
        // L'icona si vede nel riquadro del menu, quadrato.
        expect(monta('icona_online', '/storage/icona.png').get('[data-anteprima-chiara] img').classes()).toEqual(expect.arrayContaining(['size-8', 'rounded-lg']));
    });

    test('scelto il file parte subito, come modulo con il file; «Togli» manda solo quale togliere', async () => {
        stato.post.mockClear();
        const w = monta('icona_online', '/storage/icona.png');
        const file = new File(['png'], 'icona.png', { type: 'image/png' });
        const input = w.get('input[type="file"]');
        Object.defineProperty(input.element, 'files', { value: [file] });
        await input.trigger('change');
        expect(stato.post).toHaveBeenCalledWith('/impostazioni.generali.logo-online', { icona_online: file }, expect.objectContaining({ forceFormData: true, preserveScroll: true }));

        await w.get('[data-azione="togli"]').trigger('click');
        expect(stato.post).toHaveBeenLastCalledWith('/impostazioni.generali.logo-online', { togli: 'icona_online' }, expect.objectContaining({ preserveScroll: true }));
    });

    test('l\'errore del server sta sotto la spiegazione', () => {
        stato.errori = { logo_online: 'Il logo va caricato come PNG o JPG.' };
        expect(monta('logo_online', null).get('[data-errore-immagine]').text()).toBe('Il logo va caricato come PNG o JPG.');
        expect(monta('icona_online', null).find('[data-errore-immagine]').exists()).toBe(false);
        stato.errori = {};
    });
});
