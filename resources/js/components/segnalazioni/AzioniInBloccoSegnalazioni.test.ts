// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'elenco delle segnalazioni (decisione 943): ognuno c'è se chi guarda ha il permesso della sua
 * azione nella scheda; «Approva» se almeno una scelta è da approvare; «Metti in evidenza» diventa «Togli l'evidenza» se lo sono tutte; nel menu
 * «Assegna a» solo chi può ricevere oggi, più «Nessuno». Le richieste le fa la pagina: qui si guarda che cosa la barra le chiede.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: [], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const AzioniInBloccoSegnalazioni = (await import('./AzioniInBloccoSegnalazioni.vue')).default;

const TUTTI = ['Modifica segnalazioni', 'Assegna segnalazioni', 'Approva segnalazioni', 'Elimina segnalazioni'];

function segnalazione(id: number, campi: Record<string, unknown> = {}) {
    return { id, subject: `S${id}`, stato: 'aperta', priority: 'media', is_approved: true, is_published: true, is_featured: false, assegnata_a: null, ...campi };
}

function monta(scelte: unknown[]) {
    return mount(AzioniInBloccoSegnalazioni, {
        props: {
            scelte: scelte as never,
            assegnatari: [
                { id: 1, name: 'Elena Studio', attivo: true },
                { id: 2, name: 'Piero Sospeso', attivo: false },
            ],
            inCorso: false,
        },
        global: {
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { emits: ['select'], template: '<button class="voce" @click="$emit(\'select\')"><slot /></button>' },
            },
        },
    });
}

// L'ordine a video lo dà il template; qui conta quali ci sono.
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco')).sort();

beforeEach(() => {
    chiGuarda.permessi = [...TUTTI];
});

describe('AzioniInBloccoSegnalazioni', () => {
    test('con tutti i permessi e una da approvare: stato, priorità, assegna, approva, evidenza, elimina', () => {
        expect(pulsanti(monta([segnalazione(1), segnalazione(2, { is_approved: false })]))).toEqual(
            ['stato', 'priorita', 'assegna', 'approva', 'evidenza', 'elimina'].sort(),
        );
    });

    test('«Approva» non c\'è se sono tutte approvate, né senza il permesso', () => {
        expect(pulsanti(monta([segnalazione(1)]))).not.toContain('approva');
        chiGuarda.permessi = TUTTI.filter((p) => p !== 'Approva segnalazioni');
        expect(pulsanti(monta([segnalazione(1, { is_approved: false })]))).not.toContain('approva');
    });

    test('ogni pulsante chiede il suo permesso: con «Modifica proprie» e «Elimina proprie» restano stato, priorità, evidenza ed elimina', () => {
        chiGuarda.permessi = ['Modifica proprie segnalazioni', 'Elimina proprie segnalazioni'];
        expect(pulsanti(monta([segnalazione(1)]))).toEqual(['stato', 'priorita', 'evidenza', 'elimina'].sort());
    });

    test('«Togli l\'evidenza» se lo sono tutte, e lo chiede', async () => {
        const w = monta([segnalazione(1, { is_featured: true }), segnalazione(2, { is_featured: true })]);
        const evidenza = w.find('[data-azione-blocco="evidenza"]');
        expect(evidenza.text()).toBe("Togli l'evidenza");
        await evidenza.trigger('click');
        expect(w.emitted('evidenza')).toEqual([[false]]);
        expect(monta([segnalazione(1, { is_featured: true }), segnalazione(2)]).find('[data-azione-blocco="evidenza"]').text()).toBe('Metti in evidenza');
    });

    test('nel menu «Assegna a» solo chi può ricevere oggi, più «Nessuno»; la voce chiede l\'id', async () => {
        const w = monta([segnalazione(1)]);
        const menu = w.findAll('.menu')[2];
        const voci = menu.findAll('.voce').map((v) => v.text());
        expect(voci).toHaveLength(2);
        expect(voci[0]).toContain('Elena Studio');
        expect(voci[1]).toBe('Nessuno');
        await menu.findAll('.voce')[0].trigger('click');
        await menu.findAll('.voce')[1].trigger('click');
        expect(w.emitted('assegna')).toEqual([[1], [null]]);
    });

    test('lo stato: l\'intestazione dice quante, la spunta sta sul valore che hanno tutte', async () => {
        const w = monta([segnalazione(1, { stato: 'chiusa' }), segnalazione(2, { stato: 'chiusa' })]);
        const menu = w.findAll('.menu')[0];
        expect(menu.text()).toContain('Per le 2 segnalazioni scelte');
        expect(menu.find('[data-voce="chiusa"] svg').exists()).toBe(true);
        expect(menu.find('[data-voce="aperta"] svg').exists()).toBe(false);
        await menu.find('[data-voce="in lavorazione"]').trigger('click');
        expect(w.emitted('stato')).toEqual([['in lavorazione']]);
    });
});
