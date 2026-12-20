// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import {
    estrattoComunicazione,
    etichettaDestinatari,
    giornoEMeseCalendario,
    nomeAutore,
    nomiCondomini,
} from './bachecaStudio';
import type { Comunicazione } from '@/types/comunicazioni';

const baseComunicazione = (extra: Partial<Comunicazione> = {}): Comunicazione =>
    ({
        id: 1,
        subject: 'Chiusura acqua',
        description: '<p>Giovedì dalle <strong>08:30</strong> alle 13:00.</p>',
        created_at: '2 ore fa',
        data_riferimento: '2026-11-28',
        data_programmata: null,
        created_by: {
            user: { id: 1, name: 'Vincenzo Vecchio', email: 'v@example.it' },
            anagrafica: null,
        },
        condomini: {
            options: [{ value: 1, label: 'Via Roma 12' }],
            full: [{ id: 1, nome: 'Via Roma 12' }],
        },
        priority: 'urgente',
        is_featured: false,
        is_private: false,
        is_published: true,
        is_approved: true,
        can_comment: true,
        anagrafiche: [],
        ...extra,
    }) as unknown as Comunicazione;

describe('bachecaStudio — regole pure per le card delle comunicazioni', () => {
    test('giornoEMeseCalendario formatta data_riferimento ISO e data_programmata', () => {
        expect(giornoEMeseCalendario('2026-11-28')).toEqual({ giorno: '28', mese: 'nov' });
        expect(giornoEMeseCalendario(null, '2026-12-05T09:00')).toEqual({ giorno: '05', mese: 'dic' });
        expect(giornoEMeseCalendario(null, null)).toEqual({ giorno: '—', mese: '' });
    });

    test('estrattoComunicazione rimuove tag HTML e comprime gli spazi', () => {
        expect(estrattoComunicazione('<p>Giovedì dalle <strong>08:30</strong>\n  alle 13:00.</p>')).toBe(
            'Giovedì dalle 08:30 alle 13:00.',
        );
        expect(estrattoComunicazione('')).toBe('');
    });

    test('nomiCondomini legge i nomi completi con ripiego sulle options', () => {
        const c = baseComunicazione({
            condomini: {
                options: [
                    { value: 1, label: 'Via Roma 12' } as never,
                    { value: 2, label: 'Parco degli Ulivi' } as never,
                ],
                full: [{ id: 1, nome: 'Condominio Via Roma 12' } as never],
            },
        });
        expect(nomiCondomini(c)).toEqual(['Condominio Via Roma 12', 'Parco degli Ulivi']);
    });

    test('etichettaDestinatari distingue destinatari specifici, tutti i condòmini e solo studio', () => {
        expect(etichettaDestinatari(baseComunicazione())).toBe('Tutti i condòmini');
        expect(
            etichettaDestinatari(
                baseComunicazione({
                    anagrafiche: [{ id: 1, nome: 'Mario Rossi' } as never],
                }),
            ),
        ).toBe('1 destinatario');
        expect(
            etichettaDestinatari(
                baseComunicazione({
                    anagrafiche: [
                        { id: 1, nome: 'Mario Rossi' } as never,
                        { id: 2, nome: 'Laura Bianchi' } as never,
                    ],
                }),
            ),
        ).toBe('2 destinatari');
        expect(
            etichettaDestinatari(
                baseComunicazione({
                    is_private: true,
                    condomini: { options: [], full: [] },
                    anagrafiche: [],
                }),
            ),
        ).toBe('Solo studio');
    });

    test('nomeAutore preferisce il nome in anagrafica e ripiega sul nome utente', () => {
        expect(nomeAutore(baseComunicazione())).toBe('Vincenzo Vecchio');
        expect(
            nomeAutore(
                baseComunicazione({
                    created_by: {
                        user: { id: 2, name: 'gconti' } as never,
                        anagrafica: { id: 9, nome: 'Giulia Conti' } as never,
                    },
                }),
            ),
        ).toBe('Giulia Conti');
    });
});
