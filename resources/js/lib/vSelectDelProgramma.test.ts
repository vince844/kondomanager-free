// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Tre correzioni dei menu `v-select` per tutto il programma (`vSelectDelProgramma.ts`).
 *
 * - Coda 862: Esc con un menu aperto chiudeva tutta la finestra, e ciò che si era scritto si perdeva. Il tasto arrivava fino alla finestra (reka-ui lo
 *   ascolta su `window`); ora col menu aperto si ferma al menu, che si chiude; un secondo Esc chiude la finestra.
 * - Coda 842: una ricerca che non trova niente diceva «Sorry, no matching options.» in tutti i menu senza una frase loro. Ora dice «Nessun risultato.»
 *   (nelle lingue del portale, la sua), e i menu con la loro frase restano con la loro.
 * - Coda 1070: le parole per il lettore di schermo («Search for option», «Clear Selected», «Deselect …») in italiano.
 *
 * Che cosa non copre: Esc nel browser vero (a video, «Spese del ritardo» e una finestra del piano dei conti).
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, ref } from 'vue';

const lingua = vi.hoisted(() => ({ attiva: 'it' }));
vi.mock('laravel-vue-i18n', () => ({ getActiveLanguage: () => lingua.attiva }));

const { default: vSelect } = await import('vue-select');
const { mettiNeiMenuDelProgramma } = await import('./vSelectDelProgramma');
const { Dialog, DialogContent, DialogTitle } = await import('@/components/ui/dialog');

mettiNeiMenuDelProgramma();

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; lingua.attiva = 'it'; });

const BASI = [{ id: 1, nome: 'Il capitale scaduto' }, { id: 2, nome: 'Il capitale e le spese' }];

async function finestra() {
    const aperta = ref(true);
    const Pagina = defineComponent({
        setup: () => () => h(Dialog, { open: aperta.value, 'onUpdate:open': (v: boolean) => { aperta.value = v; } }, {
            default: () => h(DialogContent, null, { default: () => [h(DialogTitle, null, () => 'Spese del ritardo'), h(vSelect as never, { options: BASI, label: 'nome' })] }),
        }),
    });
    w = mount(Pagina, { attachTo: document.body });
    await flushPromises();
    const campo = () => document.body.querySelector<HTMLInputElement>('input.vs__search')!;
    const menuAperto = () => document.body.querySelector('.v-select')?.classList.contains('vs--open') ?? false;
    const esc = async () => {
        const dove = (document.activeElement as HTMLElement | null) ?? document.body;
        dove.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', keyCode: 27, bubbles: true }));
        await flushPromises();
    };

    return { aperta, campo, menuAperto, esc };
}

describe('Coda 862 — Esc con un menu aperto', () => {
    test('chiude il menu, non la finestra; un secondo Esc chiude la finestra', async () => {
        const { aperta, campo, menuAperto, esc } = await finestra();
        campo().focus();
        await flushPromises();
        expect(menuAperto()).toBe(true);

        await esc();
        expect(menuAperto()).toBe(false);
        expect(aperta.value).toBe(true);

        await esc();
        expect(aperta.value).toBe(false);
    });

    test('con il menu chiuso Esc chiude la finestra come prima', async () => {
        const { aperta, campo, menuAperto, esc } = await finestra();
        campo().focus();
        await flushPromises();
        campo().blur();
        await flushPromises();
        expect(menuAperto()).toBe(false);
        campo().closest<HTMLElement>('[role="dialog"]')!.focus();

        await esc();
        expect(aperta.value).toBe(false);
    });
});

describe('Coda 842 — la ricerca senza risultati', () => {
    const cercaNiente = async (slot?: Record<string, () => string>) => {
        w = mount(vSelect as never, { attachTo: document.body, props: { options: BASI, label: 'nome' }, slots: slot });
        const campo = w.get('input.vs__search');
        (campo.element as HTMLInputElement).focus();
        await campo.setValue('zzz');
        await flushPromises();

        return () => w!.find('.vs__no-options').text();
    };

    test('senza una frase sua il menu dice «Nessun risultato.»', async () => {
        const frase = await cercaNiente();
        expect(frase()).toBe('Nessun risultato.');
    });

    test('la frase resta anche dopo che la pagina si ridisegna', async () => {
        const frase = await cercaNiente();
        await w!.setProps({ options: [BASI[0]] } as never);
        await flushPromises();
        expect(frase()).toBe('Nessun risultato.');
    });

    test('con la sua frase il menu dice la sua', async () => {
        const frase = await cercaNiente({ 'no-options': () => 'Nessuna cassa con questo nome.' });
        expect(frase()).toBe('Nessuna cassa con questo nome.');
    });

    test.each([['en', 'No results.'], ['es', 'Sin resultados.'], ['pt', 'Nenhum resultado.']])('nella lingua %s dice «%s»', async (codice, attesa) => {
        lingua.attiva = codice;
        const frase = await cercaNiente();
        expect(frase()).toBe(attesa);
    });
});

describe('Coda 1070 — le parole per chi usa un lettore di schermo', () => {
    const nomi = () => [...w!.element.querySelectorAll('[aria-label]')].map((e) => e.getAttribute('aria-label'));

    test('cerca, togli la scelta e togli una voce in italiano, anche dopo che la scelta cambia', async () => {
        w = mount(vSelect as never, { attachTo: document.body, props: { options: BASI, label: 'nome', multiple: true, modelValue: [BASI[0]] } });
        await flushPromises();
        expect(nomi()).toEqual(['Scegli o cerca una voce', 'Togli Il capitale scaduto', 'Togli la scelta']);
        expect(w.get('.vs__clear').attributes('title')).toBe('Togli la scelta');

        await w.setProps({ modelValue: BASI } as never);
        await flushPromises();
        expect(nomi()).toContain('Togli Il capitale e le spese');
        expect(w.html()).not.toMatch(/Deselect|Clear Selected|Search for option/);
    });

    test('nel portale, nella lingua della persona', async () => {
        lingua.attiva = 'es';
        w = mount(vSelect as never, { attachTo: document.body, props: { options: BASI, label: 'nome' } });
        await flushPromises();
        expect(nomi()).toContain('Quitar la selección');
    });
});

describe('la correzione', () => {
    test('si mette una volta sola, e l\'applicazione la carica prima delle pagine', () => {
        const prima = (vSelect as unknown as { methods: Record<string, unknown> }).methods.onSearchKeyDown;
        const aggiunte = (vSelect as unknown as { mixins: unknown[] }).mixins.length;
        mettiNeiMenuDelProgramma();
        expect((vSelect as unknown as { methods: Record<string, unknown> }).methods.onSearchKeyDown).toBe(prima);
        expect((vSelect as unknown as { mixins: unknown[] }).mixins.length).toBe(aggiunte);
        expect(readFileSync(join(__dirname, '..', 'app.ts'), 'utf8')).toContain("import './lib/vSelectDelProgramma';");
    });
});
