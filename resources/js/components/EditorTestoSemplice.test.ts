// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import EditorTestoSemplice from './EditorTestoSemplice.vue';
import { preparaContenutoPerEditor, sanificaHtmlTesto } from '@/lib/testoFormattato';

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
});

describe('EditorTestoSemplice (editor con barra del modulo Assemblee)', () => {
    test('monta la barra con gli 8 formati del verbale e aggiorna il v-model', () => {
        wrapper = mount(EditorTestoSemplice, {
            attachTo: document.body,
            props: { modelValue: '<p>Testo <strong>iniziale</strong></p>' },
        });

        const bottoni = wrapper.findAll('[data-testid="barra-dell-editor"] button').map((b) => b.attributes('aria-label'));
        expect(bottoni).toEqual([
            'Grassetto',
            'Corsivo',
            'Sottolineato',
            'Elenco puntato',
            'Elenco numerato',
            'Titolo',
            'Annulla',
            'Ripeti',
        ]);

        const ed = (wrapper.vm as unknown as { editor: { commands: { setContent: (v: string) => void } } }).editor;
        ed.commands.setContent('<p>Aggiornato</p>');

        const emessi = wrapper.emitted('update:modelValue');
        expect(emessi?.at(-1)?.[0]).toBe('<p>Aggiornato</p>');

        // Svuotando il testo emette stringa vuota per attivare la validazione required
        ed.commands.setContent('<p></p>');
        expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toBe('');
    });

    test('testoFormattato sanifica HTML rimuovendo script/attributi e converte testo semplice per l\'editor', () => {
        const pulito = sanificaHtmlTesto('<h2 onclick="x()">Titolo</h2><p style="color:red"><strong>Ok</strong></p><script>bad()</script>');
        expect(pulito).toBe('<h2>Titolo</h2><p><strong>Ok</strong></p>');

        expect(preparaContenutoPerEditor("Riga uno\n\nRiga due")).toBe('<p>Riga uno</p><p>Riga due</p>');
    });
});
