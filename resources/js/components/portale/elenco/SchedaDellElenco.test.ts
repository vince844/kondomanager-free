// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La scheda, i passi e la barra comuni ai tre elenchi del portale (tappa 14).
 * - La scheda: il quadratino della data, il titolo (un collegamento se c'è la pagina), «In evidenza», i badge con il pallino dello stato, il
 *   piede con due spazi; al telefono il piede chiuso dietro «Dettagli», o aperto.
 * - I passi: il pallino verde del passo fatto, il cerchio di quello da fare, la linea verde prima di un passo fatto, il nome in grassetto.
 * - La barra: la ricerca, il menu in più se c'è, l'ordine due volte (telefono e computer).
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
}));

import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import PassiDelPiede from '@/components/portale/elenco/PassiDelPiede.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import { badge } from '@/lib/portale/elenco';

describe('SchedaDellElenco', () => {
    const base = {
        numero: '23',
        mese: 'nov',
        titolo: 'Chiusura dell’acqua',
        href: '/user/comunicazioni/7',
        testo: 'Martedì dalle 9 alle 12.',
        badge: [badge('da_leggere', 'Da leggere', 'azzurro', true), badge('urgente', 'Urgente', 'rosso')],
    };

    test('la data, il titolo che apre la pagina, il testo e i badge nell\'ordine, il pallino solo sullo stato', () => {
        const w = mount(SchedaDellElenco, { props: base, slots: { piede: '<span data-sinistra>passi</span>', 'piede-destra': '<span data-destra>4 commenti</span>' } });
        expect(w.find('[data-campo="numero"]').text()).toBe('23');
        expect(w.find('[data-campo="mese"]').text()).toBe('nov');
        expect(w.find('a[data-campo="titolo"]').attributes('href')).toBe('/user/comunicazioni/7');
        expect(w.find('[data-campo="testo"]').text()).toBe('Martedì dalle 9 alle 12.');
        expect(w.findAll('[data-badge]').map((b) => b.attributes('data-badge'))).toEqual(['da_leggere', 'urgente']);
        expect(w.find('[data-badge="da_leggere"] .bg-sky-500').exists()).toBe(true);
        expect(w.find('[data-badge="urgente"] .rounded-full').exists()).toBe(false);
        expect(w.find('[data-badge="urgente"]').classes()).toEqual(expect.arrayContaining(['rounded-md', 'bg-red-50']));
        expect(w.find('[data-piede] [data-sinistra]').exists()).toBe(true);
        expect(w.find('[data-piede] [data-destra]').text()).toBe('4 commenti');
        expect(w.find('[data-in-evidenza]').exists()).toBe(false);
    });

    test('senza pagina il titolo è un testo; «In evidenza» accanto al titolo', () => {
        const w = mount(SchedaDellElenco, { props: { ...base, href: null, inEvidenza: true } });
        expect(w.find('a[data-campo="titolo"]').exists()).toBe(false);
        expect(w.find('p[data-campo="titolo"]').text()).toBe('Chiusura dell’acqua');
        expect(w.find('[data-in-evidenza]').text()).toContain('portale.elenco.in_evidenza');
    });

    test('il corpo è facoltativo: senza lo slot non c\'è niente, con lo slot sta fra la riga e il piede', () => {
        const senza = mount(SchedaDellElenco, { props: base, slots: { piede: '<span>passi</span>' } });
        expect(senza.find('[data-corpo]').exists()).toBe(false);

        const con = mount(SchedaDellElenco, { props: base, slots: { corpo: '<p data-dentro>Ordine del giorno</p>', piede: '<span>passi</span>' } });
        expect(con.find('[data-corpo] [data-dentro]').text()).toBe('Ordine del giorno');
        const html = con.html();
        expect(html.indexOf('data-corpo')).toBeGreaterThan(html.indexOf('data-giorno'));
        expect(html.indexOf('data-corpo')).toBeLessThan(html.indexOf('data-piede'));
    });

    test('al telefono il piede chiuso si apre con «Dettagli»; quello aperto non ha il pulsante', async () => {
        const chiusa = mount(SchedaDellElenco, { props: { ...base, piedeAlTelefono: 'chiuso' } });
        expect(chiusa.find('[data-piede]').classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        await chiusa.find('[data-azione="dettagli"]').trigger('click');
        expect(chiusa.find('[data-piede]').classes()).toContain('flex');
        expect(chiusa.find('[data-piede]').classes()).not.toContain('hidden');
        expect(chiusa.find('[data-azione="dettagli"]').attributes('aria-expanded')).toBe('true');
        expect(chiusa.find('[data-azione="dettagli"]').text()).toBe('portale.elenco.nascondi');

        const aperta = mount(SchedaDellElenco, { props: base });
        expect(aperta.find('[data-azione="dettagli"]').exists()).toBe(false);
        expect(aperta.find('[data-piede]').classes()).not.toContain('hidden');
    });
});

describe('PassiDelPiede', () => {
    test('fatto verde, da fare vuoto, la linea verde solo prima di un passo fatto, il nome in grassetto', () => {
        const w = mount(PassiDelPiede, {
            props: {
                passi: [
                    { chiave: 'inviata', testo: 'Inviata da Luigi Verdi il 17/12', nome: 'Luigi Verdi', fatto: true },
                    { chiave: 'presa_in_carico', testo: 'Presa in carico', fatto: true },
                    { chiave: 'risolta', testo: 'Risolta', fatto: false },
                ],
            },
        });
        expect(w.findAll('[data-passo]').map((p) => [p.attributes('data-passo'), p.attributes('data-fatto')])).toEqual([
            ['inviata', 'true'],
            ['presa_in_carico', 'true'],
            ['risolta', 'false'],
        ]);
        expect(w.findAll('[data-linea]').map((l) => l.classes().includes('bg-emerald-500'))).toEqual([true, false]);
        expect(w.find('[data-passo="inviata"] strong').text()).toBe('Luigi Verdi');
        expect(w.find('[data-passo="risolta"] .rounded-full').classes()).toContain('border-slate-300');
    });
});

describe('BarraDellElenco', () => {
    const opzioniOrdine = [
        { value: 'recenti', label: 'Più recenti' },
        { value: 'vecchie', label: 'Meno recenti' },
    ];

    test('la ricerca scrive, l\'ordine sta due volte (telefono e computer), il menu solo se c\'è', async () => {
        const w = mount(BarraDellElenco, { props: { cerca: 'acqua', segnaposto: 'Cerca nella bacheca…', ordine: 'recenti', opzioniOrdine } });
        const campo = w.find('input[data-campo="cerca"]');
        expect((campo.element as HTMLInputElement).value).toBe('acqua');
        expect(campo.attributes('placeholder')).toBe('Cerca nella bacheca…');
        await campo.setValue('portone');
        expect(w.emitted('update:cerca')?.[0]).toEqual(['portone']);
        expect(w.find('[data-menu="ordine"]').exists()).toBe(true);
        expect(w.find('[data-menu="ordine-telefono"]').exists()).toBe(true);
        expect(w.find('[data-menu="filtro"]').exists()).toBe(false);
        expect(w.find('select').exists()).toBe(false);

        const conMenu = mount(BarraDellElenco, {
            props: {
                cerca: '',
                segnaposto: 'Cerca',
                ordine: 'recenti',
                opzioniOrdine,
                menu: { valore: 'urgente', opzioni: [{ value: 'urgente', label: 'Urgenti' }], segnaposto: 'Priorità: tutte', ariaLabel: 'Priorità' },
            },
        });
        expect(conMenu.find('[data-menu="filtro"]').text()).toContain('Urgenti');
    });
});
