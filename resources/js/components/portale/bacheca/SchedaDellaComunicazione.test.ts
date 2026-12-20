// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Una comunicazione nella bacheca del portale (tappa 14, bozza D):
 * - i badge: lo stato della lettura per primo con il pallino («Da leggere» azzurro, «Letta» grigio, «Da confermare» ambra), poi «Urgente»
 *   rosso o «Importante» ambra; «In evidenza» accanto al titolo;
 * - il piede: «Inviata da <studio> il 23/11» con il nome in grassetto (decisione 1490), poi lo stato come passo; mai «Letta il …»;
 * - a destra «4 commenti», «1 commento», o «Nessun commento o allegato»; «Leggi e conferma» piccolo solo per le da confermare (scelta 3);
 * - al telefono il piede chiuso dietro «Dettagli» (scelta 10).
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { ComunicazioneNellaBacheca } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => {
        if (chiave === 'portale.casa.invio.da_il') return `Inviata da ${valori?.nome} il ${valori?.giorno}`;
        if (chiave === 'portale.casa.invio.studio_il') return `Inviata dallo studio il ${valori?.giorno}`;
        return chiave;
    },
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
}));

import SchedaDellaComunicazione from '@/components/portale/bacheca/SchedaDellaComunicazione.vue';

function riga(campi: Partial<ComunicazioneNellaBacheca> = {}): ComunicazioneNellaBacheca {
    return {
        id: 7,
        titolo: 'Chiusura dell’acqua',
        incipit: 'Martedì dalle 9 alle 12 l’acqua resta chiusa.',
        mittente: 'Studio Bianchi Amministrazioni',
        giorno: '2026-11-23',
        mese: '2026-11',
        in_evidenza: false,
        priorita: null,
        da_confermare: false,
        nuova: false,
        solo_per_te: false,
        palazzi: ['Condominio Via Roma 12'],
        allegati: 0,
        commenti: 0,
        href: '/user/comunicazioni/7',
        ...campi,
    } as ComunicazioneNellaBacheca;
}

const monta = (campi: Partial<ComunicazioneNellaBacheca> = {}) => mount(SchedaDellaComunicazione, { props: { comunicazione: riga(campi), oggi: '2026-12-18' } });

describe('SchedaDellaComunicazione', () => {
    test('letta: «Inviata da <studio> il 23/11», la linea verde, «Letta» verde; il badge grigio; nessun commento', () => {
        const w = monta();
        const inviata = w.find('[data-passo="inviata"]');
        expect(inviata.text()).toBe('Inviata da Studio Bianchi Amministrazioni il 23/11');
        expect(inviata.find('strong').text()).toBe('Studio Bianchi Amministrazioni');
        expect(w.find('[data-passo="lettura"]').text()).toBe('portale.bacheca.stato.letta');
        expect(w.find('[data-passo="lettura"]').attributes('data-fatto')).toBe('true');
        expect(w.find('[data-linea]').classes()).toContain('bg-emerald-500');
        expect(w.find('[data-badge="stato"]').text()).toBe('portale.bacheca.stato.letta');
        expect(w.find('[data-badge="stato"]').classes()).toContain('bg-slate-100');
        expect(w.findAll('[data-campo="numeri"]').map((n) => n.text())).toEqual(['portale.elenco.nessun_commento']);
        expect(w.text()).not.toMatch(/Letta il/);
        expect(w.find('[data-azione="leggi-e-conferma"]').exists()).toBe(false);
    });

    test('da leggere azzurro, urgente rosso dopo lo stato; commenti e allegati a destra; in evidenza accanto al titolo', () => {
        const w = monta({ nuova: true, priorita: 'urgente', commenti: 4, allegati: 1, in_evidenza: true });
        expect(w.findAll('[data-badge]').map((b) => b.attributes('data-badge'))).toEqual(['stato', 'urgente']);
        expect(w.find('[data-badge="stato"]').classes()).toContain('bg-sky-50');
        expect(w.find('[data-badge="urgente"]').classes()).toContain('bg-red-50');
        expect(w.find('[data-passo="lettura"]').classes()).toContain('text-sky-700');
        expect(w.find('[data-linea]').classes()).toContain('bg-border');
        expect(w.findAll('[data-campo="numeri"]').map((n) => n.text())).toEqual(['portale.bacheca.commenti#4', 'portale.bacheca.allegati#1']);
        expect(w.find('[data-in-evidenza]').exists()).toBe(true);
    });

    test('da confermare: ambra, e «Leggi e conferma» piccolo che apre la comunicazione', () => {
        const w = monta({ da_confermare: true, nuova: true, priorita: 'importante' });
        expect(w.find('[data-badge="stato"]').text()).toBe('portale.bacheca.stato.da_confermare');
        expect(w.find('[data-badge="stato"]').classes()).toContain('bg-amber-50');
        expect(w.find('[data-badge="importante"]').exists()).toBe(true);
        expect(w.find('[data-passo="lettura"]').classes()).toContain('text-amber-700');
        const conferma = w.find('[data-azione="leggi-e-conferma"]');
        expect(conferma.attributes('href')).toBe('/user/comunicazioni/7');
        expect(conferma.classes()).toContain('h-6');
    });

    test('senza le aperture registrate niente stato; senza il nome dello studio «Inviata dallo studio»; al telefono il piede è chiuso', () => {
        const w = monta({ nuova: null, mittente: null, giorno: '2025-02-20' });
        expect(w.find('[data-badge="stato"]').exists()).toBe(false);
        expect(w.find('[data-passo="lettura"]').exists()).toBe(false);
        expect(w.find('[data-passo="inviata"]').text()).toBe('Inviata dallo studio il 20/02/2025');
        expect(w.find('[data-piede]').classes()).toContain('hidden');
        expect(w.find('[data-azione="dettagli"]').exists()).toBe(true);
    });
});
