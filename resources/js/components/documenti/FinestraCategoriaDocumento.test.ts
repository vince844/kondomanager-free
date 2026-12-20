// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Nuova categoria» / «Modifica «…»» dell'archivio (decisioni 927 e 933).
 *
 * - Nuova: `POST` alla creazione; Modifica: `PUT` alla categoria, con i suoi dati già nei campi.
 * - Gli errori viaggiano nel loro `errorBag` (`categoriaDocumento`), e il ricaricamento è quello che chiede chi la usa.
 * - Il nome va ripulito una volta, e la stessa stringa va al server e all'evento `salvata`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const invii = vi.hoisted(() => ({ chiamate: [] as Array<{ metodo: string; url: string; dati: unknown; opzioni: Record<string, unknown> }> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
        useForm: (iniziali: Record<string, string>) => {
            const form = vero.useForm(iniziali);
            let trasforma = (d: Record<string, string>) => d as unknown;
            form.transform = ((f: (d: Record<string, string>) => unknown) => { trasforma = f; return form; }) as never;
            const registra = (metodo: string) => (url: string, opzioni: Record<string, unknown>) => {
                invii.chiamate.push({ metodo, url, dati: trasforma(form.data() as Record<string, string>), opzioni });
            };
            form.post = registra('post') as never;
            form.put = registra('put') as never;
            return form;
        },
    };
});

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri?.categoria ? `/${parametri.categoria}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const FinestraCategoriaDocumento = (await import('./FinestraCategoriaDocumento.vue')).default;

beforeEach(() => {
    invii.chiamate = [];
});

const passa = { template: '<div><slot /></div>' };

function monta(props: Record<string, unknown>) {
    return mount(FinestraCategoriaDocumento as never, {
        props: { open: true, ricarica: ['categorie', 'meta', 'flash', 'errors'], ...props } as never,
        global: {
            mocks: { route },
            stubs: {
                Dialog: passa, DialogContent: passa, DialogHeader: passa, DialogTitle: passa, DialogDescription: passa,
                Input: { props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
                Textarea: { props: ['modelValue'], emits: ['update:modelValue'], template: '<textarea :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
            },
        },
    });
}

describe('Finestra della categoria', () => {
    test('nuova: il nome ripulito va al server e all\'evento, con l\'errorBag e il ricaricamento chiesto', async () => {
        const finestra = monta({});
        expect(finestra.text()).toContain('Nuova categoria');
        await finestra.find('[data-campo="nome-categoria"]').setValue('  Regolamenti  ');
        await finestra.find('[data-campo="descrizione-categoria"]').setValue(' Regolamento e tabelle ');
        await finestra.find('form').trigger('submit');

        const invio = invii.chiamate.at(-1)!;
        expect(invio.metodo).toBe('post');
        expect(invio.url).toBe('/admin.categorie.store');
        expect(invio.dati).toEqual({ name: 'Regolamenti', description: 'Regolamento e tabelle' });
        expect(invio.opzioni.errorBag).toBe('categoriaDocumento');
        expect(invio.opzioni.only).toEqual(['categorie', 'meta', 'flash', 'errors']);

        (invio.opzioni.onSuccess as () => void)();
        expect(finestra.emitted('salvata')?.[0]).toEqual(['Regolamenti']);
        expect(finestra.emitted('update:open')?.[0]).toEqual([false]);
    });

    test('modifica: i campi hanno la categoria, e il salvataggio è un PUT alla categoria', async () => {
        const finestra = monta({ categoria: { id: 5, name: 'Verbali', description: 'Le assemblee' } });
        await nextTick();
        expect(finestra.text()).toContain('Modifica «Verbali»');
        expect((finestra.find('[data-campo="nome-categoria"]').element as HTMLInputElement).value).toBe('Verbali');
        await finestra.find('form').trigger('submit');
        const invio = invii.chiamate.at(-1)!;
        expect(invio.metodo).toBe('put');
        expect(invio.url).toBe('/admin.categorie.update/5');
    });

    test('«Salva» viene prima di «Annulla», e «Annulla» chiude senza mandare niente', async () => {
        const finestra = monta({});
        const pulsanti = finestra.findAll('button').map((b) => b.attributes('data-azione'));
        expect(pulsanti).toEqual(['salva-categoria', 'annulla-categoria']);
        await finestra.find('[data-azione="annulla-categoria"]').trigger('click');
        expect(finestra.emitted('update:open')?.[0]).toEqual([false]);
        expect(invii.chiamate).toHaveLength(0);
    });
});
