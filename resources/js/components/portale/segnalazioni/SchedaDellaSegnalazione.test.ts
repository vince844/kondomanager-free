// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Una segnalazione nell'elenco del portale (tappa 14, bozza C): lo stato, la priorità e il luogo a destra; «Approvata, punto 3» sotto il titolo
 * quando è passata dall'assemblea; i tre passi nel piede, con la linea verde fino all'ultimo fatto; il piede aperto anche al telefono.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { segnalazioneNellElenco } from '@/lib/portale/casiDiProva';
import type { SegnalazioneNellElenco } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
}));

import SchedaDellaSegnalazione from '@/components/portale/segnalazioni/SchedaDellaSegnalazione.vue';

const monta = (segnalazione: SegnalazioneNellElenco) => mount(SchedaDellaSegnalazione, { props: { segnalazione, oggi: '2026-11-22' } });

describe('SchedaDellaSegnalazione', () => {
    test('risolta e passata dall\'assemblea: «Approvata, punto 3», tre passi fatti, le linee verdi, il luogo grigio', () => {
        const voce: SegnalazioneNellElenco = {
            ...segnalazioneNellElenco(990936),
            stato: 'chiusa',
            dove: 'scale',
            passi: { presa_in_carico: '2026-02-12', chiusa: '2026-04-20', assemblea: { punto: 3, esito: 'approvata' } },
        };
        const w = monta(voce);
        expect(w.find('a[data-campo="titolo"]').attributes('href')).toBe(voce.href);
        expect(w.find('[data-campo="assemblea"]').text()).toBe('portale.segnalazioni.esito_punto {"esito":"portale.assemblee.esiti.approvata","punto":3}');
        expect(w.findAll('[data-badge]').map((b) => b.attributes('data-badge'))).toEqual(['stato', 'priorita', 'dove']);
        expect(w.findAll('[data-passo]').map((p) => p.attributes('data-fatto'))).toEqual(['true', 'true', 'true']);
        expect(w.findAll('[data-linea]').every((l) => l.classes().includes('bg-emerald-500'))).toBe(true);
        expect(w.find('[data-passo="risolta"]').text()).toBe('portale.segnalazioni.passi.risolta_il {"giorno":"20/04"}');
        expect(w.find('[data-azione="dettagli"]').exists()).toBe(false);
    });

    test('aperta, senza assemblea: niente riga sotto il titolo; solo «Inviata» fatta; «Nessun commento o allegato»', () => {
        const w = monta({ ...segnalazioneNellElenco(990937), stato: 'aperta', foto: 0, commenti: 0, passi: { presa_in_carico: null, chiusa: null, assemblea: null } });
        expect(w.find('[data-campo="assemblea"]').exists()).toBe(false);
        expect(w.findAll('[data-passo]').map((p) => p.attributes('data-fatto'))).toEqual(['true', 'false', 'false']);
        expect(w.findAll('[data-linea]').map((l) => l.classes().includes('bg-emerald-500'))).toEqual([false, false]);
        expect(w.find('[data-campo="numeri"]').text()).toBe('portale.elenco.nessun_commento');
    });

    test('il badge del luogo con il testo di «Altro» è troncato con i puntini, e il testo intero sta nel title', () => {
        const lungo = 'locale tecnico del riscaldamento centralizzato, piano interr';
        const w = monta({ ...segnalazioneNellElenco(990937), dove: 'altro', dove_altro: lungo } as SegnalazioneNellElenco);
        const luogo = w.find('[data-badge="dove"]');
        expect(luogo.attributes('title')).toBe(lungo);
        expect(luogo.classes().some((c) => c.startsWith('max-w-'))).toBe(true);
        expect(luogo.find('span.truncate').text()).toBe(lungo);
        expect(w.find('[data-badge="stato"]').attributes('title')).toBeUndefined();
    });
});
