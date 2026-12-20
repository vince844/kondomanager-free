// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il campo delle pagine d'accesso (12/12): sul telefono il testo è a 16 px, perché sotto i 16 Safari dell'iPhone ingrandisce la
 * pagina al tocco del campo e, dopo l'accesso, la dashboard restava ingrandita; da md in su resta a 13 px.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import { Input } from '@/components/ui/input';
import { CAMPO, CAMPO_FISSO } from './stile';

describe('Campi delle pagine d’accesso', () => {
    test.each([
        ['CAMPO', CAMPO],
        ['CAMPO_FISSO', CAMPO_FISSO],
    ])('%s: 16 px sul telefono, 13 px da md in su, e nessun altra grandezza vince', (_nome, classi) => {
        const campo = mount(Input, { props: { modelValue: '' }, attrs: { class: classi } }).get('input');
        const date = campo.classes();
        expect(date).toContain('text-base');
        expect(date).toContain('md:text-[13px]');
        // Né i 13 px senza variante (Safari ingrandirebbe), né i 14 di md:text-sm del campo di base.
        expect(date).not.toContain('text-[13px]');
        expect(date).not.toContain('md:text-sm');
    });
});
