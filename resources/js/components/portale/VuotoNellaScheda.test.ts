// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il vuoto dentro una scheda del portale: `resources/js/components/portale/VuotoNellaScheda.vue`. È lo stesso delle schede della
 * dashboard dello studio (`AttivitaRecentiStudio`, `data-stato-vuoto-attivita`): il riquadro tratteggiato `rounded-xl border-dashed
 * bg-muted/20`, l'icona in un quadrato bianco `size-11 rounded-xl`, il titolo `text-sm font-semibold` e la frase `text-xs`; sotto,
 * se la pagina lo dà, il pulsante.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import { Tags } from 'lucide-vue-next';
import VuotoNellaScheda from './VuotoNellaScheda.vue';

describe('VuotoNellaScheda', () => {
    test('come i vuoti delle schede dello studio: tratteggio, icona nel quadrato bianco, titolo e frase', () => {
        const w = mount(VuotoNellaScheda, { props: { icona: Tags, titolo: 'Nessuna segnalazione aperta', testo: 'Qui ne segui lo stato.' } });
        const riquadro = w.find('.border-dashed');
        const icona = w.find('[aria-hidden="true"]');

        expect(riquadro.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'border-border', 'bg-muted/20', 'text-center']));
        expect(icona.classes()).toEqual(expect.arrayContaining(['size-11', 'rounded-xl', 'bg-card', 'shadow-2xs']));
        expect(icona.find('svg').exists()).toBe(true);
        expect(w.find('[data-campo="titolo"]').text()).toBe('Nessuna segnalazione aperta');
        expect(w.find('[data-campo="titolo"]').classes()).toEqual(expect.arrayContaining(['text-sm', 'font-semibold', 'text-foreground']));
        expect(w.find('[data-campo="testo"]').text()).toBe('Qui ne segui lo stato.');
        expect(w.find('[data-campo="testo"]').classes()).toEqual(expect.arrayContaining(['text-xs', 'text-muted-foreground']));
    });

    test('il pulsante sotto la frase c\'è solo se la pagina lo dà', () => {
        const senza = mount(VuotoNellaScheda, { props: { icona: Tags, titolo: 'T', testo: 'F' } });
        const con = mount(VuotoNellaScheda, {
            props: { icona: Tags, titolo: 'T', testo: 'F' },
            slots: { default: '<a data-pulsante href="/nuova">Nuova segnalazione</a>' },
        });

        expect(senza.find('.mt-4').exists()).toBe(false);
        expect(con.find('.mt-4 [data-pulsante]').text()).toBe('Nuova segnalazione');
    });
});
