// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La conferma di «Elimina» non promette «e dal portale» per un evento che il portale non ha mai mostrato (D6 dello scettico della tappa 6).
 *
 * Un evento «Solo lo studio» (la card lo dice così: nascosto, o senza il portale e senza persone scelte) sparisce «dall’agenda». Lo stesso in blocco, quando
 * tutti gli eventi scelti lo sono; basta un evento che il portale mostra, e la frase resta quella di prima. I compiti rimandati con «Ricordamelo» sono nascosti
 * e non cambiano la frase.
 */

import { describe, expect, test, vi } from 'vitest';
import { confermaEliminaInBlocco, useAzioniEvento } from '@/composables/useAzioniEvento';
import type { RigaAgendaStudio } from '@/types/eventi';

vi.mock('@inertiajs/vue3', () => ({
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));

const riga = (id: number, extra: Record<string, unknown> = {}) =>
    ({
        id, title: `Evento ${id}`, giorno: '2027-01-14', ora: '09:00', ora_fine: '10:00', occurs: '2027-01-14T09:00:00.000000Z', recurrence_id: null,
        visibility: 'public', is_approved: true, condomini: [], anagrafiche: [], meta: null, gruppo: null, rinvio_del_compito: null,
        puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra,
    }) as unknown as RigaAgendaStudio;
const soloStudio = (id: number) => riga(id, { visibility: 'hidden' });
const compito = (id: number) => riga(id, { visibility: 'hidden', rinvio_del_compito: { torna_il: '14/01/2027', cambiato: false } });

describe('In blocco', () => {
    test('tutti «Solo lo studio»: spariscono dall’agenda', () => {
        expect(confermaEliminaInBlocco([soloStudio(1)]).testo).toBe('Sparisce dall’agenda. Non si annulla.');
        expect(confermaEliminaInBlocco([soloStudio(1), soloStudio(2), riga(3, { visibility: 'private' })]).testo).toBe('Spariscono dall’agenda. Non si annulla.');
    });

    test('uno che il portale mostra basta per dire «e dal portale»', () => {
        expect(confermaEliminaInBlocco([soloStudio(1), riga(2)]).testo).toBe('Spariscono dall’agenda e dal portale. Non si annulla.');
        // Nascosto agli altri, ma scelto per una persona: il portale lo mostra a lei.
        expect(confermaEliminaInBlocco([riga(1, { visibility: 'private', anagrafiche: [{ id: 9 }] })]).testo).toBe('Sparisce dall’agenda e dal portale. Non si annulla.');
    });

    test('con i compiti rimandati: la frase degli eventi dice «dall’agenda» se tutti sono «Solo lo studio»', () => {
        expect(confermaEliminaInBlocco([soloStudio(1), soloStudio(2), compito(3)]).testo).toBe(
            '2 eventi spariscono dall’agenda. Non si annulla. Per 1 compito rimandato con «Ricordamelo» si toglie solo il rinvio: torna in «Da fare».',
        );
        expect(confermaEliminaInBlocco([soloStudio(1), riga(2), compito(3)]).testo).toBe(
            '2 eventi spariscono dall’agenda e dal portale. Non si annulla. Per 1 compito rimandato con «Ricordamelo» si toglie solo il rinvio: torna in «Da fare».',
        );
    });
});

describe('Dalla card e dal calendario', () => {
    test('un evento «Solo lo studio» sparisce dall’agenda; uno del portale, dall’agenda e dal portale', () => {
        const azioni = useAzioniEvento(['eventi', 'flash'], 'agenda');

        azioni.elimina(soloStudio(1));
        expect(azioni.testoEliminazione.value).toBe('L’evento sparisce dall’agenda. Non si può annullare.');

        azioni.elimina(riga(2));
        expect(azioni.testoEliminazione.value).toBe('L’evento sparisce dall’agenda e dal portale. Non si può annullare.');
    });
});
