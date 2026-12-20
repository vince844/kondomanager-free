// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Una riga delle linguette della Casa: `resources/js/components/portale/casa/RigaDellaScheda.vue` (decisione 1529). È la riga delle
 * «Attività recenti» dello studio (`AttivitaRecentiStudio`): l'icona in un quadrato grigio `size-8 rounded-lg`, il titolo a 13 px in
 * grassetto con il badge accanto, sotto i dettagli divisi dal punto, la freccia a destra.
 *
 * - Con `href` è un `Link` di Inertia che precarica al passaggio del mouse (`prefetch`), con `precarica` a `false` no; con `scarica`
 *   è un `a` normale, che scarica il file; senza `href` è un `div` fermo, senza freccia e senza colore al passaggio del mouse.
 * - Il badge è grigio come nello studio; con un tono (non neutro) prende il colore del suo stato (`classiDelBadge`).
 * - I dettagli vuoti o nulli non lasciano punti in più.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Megaphone } from 'lucide-vue-next';
import { classiDelBadge } from '@/lib/portale/casa';
import RigaDellaScheda from './RigaDellaScheda.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a :href="href" :data-prefetch="prefetch"><slot /></a>' },
}));

const monta = (props: Record<string, unknown>) => mount(RigaDellaScheda, { props: { icona: Megaphone, titolo: 'Lavori al tetto', ...props } as never });

describe('RigaDellaScheda', () => {
    test('come la riga delle «Attività recenti» dello studio: icona nel quadrato grigio, titolo, badge, dettagli col punto', () => {
        const w = monta({ badge: 'Letta', dettagli: ['Inviata dallo studio il 23/11', null, '', '1 allegato'], href: '/user/comunicazioni/1' });

        expect(w.classes()).toEqual(expect.arrayContaining(['flex', 'items-start', 'justify-between', 'gap-3', 'px-5', 'py-3']));
        expect(w.find('.size-8.rounded-lg.bg-muted\\/50 svg').exists()).toBe(true);
        expect(w.find('[data-campo="titolo"]').classes()).toEqual(expect.arrayContaining(['text-[13px]', 'font-semibold', 'truncate', 'max-md:break-words']));
        expect(w.find('[data-campo="titolo"]').attributes('title')).toBe('Lavori al tetto');
        expect(w.find('[data-campo="badge"]').text()).toBe('Letta');
        expect(w.find('[data-campo="badge"]').classes()).toEqual(expect.arrayContaining(['rounded-md', 'border-border', 'bg-muted/60']));
        expect(w.find('[data-campo="dettagli"]').text()).toBe('Inviata dallo studio il 23/11 · 1 allegato');
    });

    test('con un tono il badge prende il colore del suo stato', () => {
        const badge = monta({ badge: 'Da confermare', tono: 'attenzione' }).find('[data-campo="badge"]');

        expect(badge.classes()).toEqual(expect.arrayContaining(classiDelBadge('attenzione').split(' ')));
        expect(badge.classes()).not.toContain('bg-muted/60');
    });

    test('con `href` è un collegamento di Inertia che precarica, con la freccia; con `precarica` a false non precarica', () => {
        const w = monta({ href: '/user/segnalazioni/7' });

        expect(w.findComponent({ name: 'Link' }).props('prefetch')).toBe('');
        expect(w.findComponent({ name: 'Link' }).props('href')).toBe('/user/segnalazioni/7');
        expect(w.classes()).toContain('hover:bg-muted/40');
        expect(w.findAll('svg')).toHaveLength(2);
        expect(monta({ href: '/user/comunicazioni/1', precarica: false }).findComponent({ name: 'Link' }).props('prefetch')).toBeUndefined();
    });

    test('con `scarica` è un collegamento normale, che scarica il file e non precarica', () => {
        const w = monta({ href: '/user/documenti/3/download', scarica: true });

        expect(w.findComponent({ name: 'Link' }).exists()).toBe(false);
        expect(w.element.tagName).toBe('A');
        expect(w.attributes('href')).toBe('/user/documenti/3/download');
        expect(w.attributes('prefetch')).toBeUndefined();
        expect(w.find('[data-icona="scarica"]').exists()).toBe(true);
        expect(w.find('[data-icona="vai"]').exists()).toBe(false);
    });

    test('senza `href` è una riga ferma: niente freccia, niente colore al passaggio del mouse; senza badge e dettagli non li mostra', () => {
        const w = monta({});

        expect(w.element.tagName).toBe('DIV');
        expect(w.classes()).not.toContain('hover:bg-muted/40');
        expect(w.findAll('svg')).toHaveLength(1);
        expect(w.find('[data-campo="badge"]').exists()).toBe(false);
        expect(w.find('[data-campo="dettagli"]').exists()).toBe(false);
    });
});
