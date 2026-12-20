// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole dell'elenco degli inviti a card (decisioni 949 e 950): numeri delle card, filtri, ordine e date della striscia.
 */

import { describe, expect, test } from 'vitest';
import { condominiDegliInviti, contaPerStato, filtraInviti, giornoDellIstante, ordinaInviti, type InvitoDellElenco } from './elencoInviti';

const adesso = new Date('2026-10-06T12:00:00Z');
const aurora = { id: 16, codice_identificativo: 'AUR', nome: 'Condominio Aurora' };
const betulle = { id: 7, codice_identificativo: 'BET', nome: 'Le Betulle' };

const inviti: InvitoDellElenco[] = [
    { id: 1, email: 'anna.bianchi@esempio.it', created_at: '2026-10-01T09:00:00Z', expires_at: '2026-10-04T09:00:00Z', accepted_at: '2026-10-01T10:00:00Z', condomini: [aurora] },
    { id: 2, email: 'Mario.Rossi@esempio.it', created_at: '2026-09-01T09:00:00Z', expires_at: '2026-09-04T09:00:00Z', accepted_at: null, condomini: [aurora, betulle] },
    { id: 3, email: 'carla.verdi@esempio.it', created_at: '2026-10-05T09:00:00Z', expires_at: '2026-10-08T09:00:00Z', accepted_at: null, condomini: [betulle] },
];

describe('contaPerStato', () => {
    test('conta tutti gli inviti e ognuno nel suo stato, l\'accettato anche dopo la scadenza', () => {
        expect(contaPerStato(inviti, adesso)).toEqual({ tutti: 3, accettato: 1, scaduto: 1, in_attesa: 1 });
    });

    test('senza inviti tutto è zero', () => {
        expect(contaPerStato([], adesso)).toEqual({ tutti: 0, accettato: 0, scaduto: 0, in_attesa: 0 });
    });
});

describe('condominiDegliInviti', () => {
    test('una voce per condominio, in ordine di nome, con quanti inviti lo nominano', () => {
        expect(condominiDegliInviti(inviti)).toEqual([
            { chiave: '16', nome: 'Condominio Aurora', inviti: 2 },
            { chiave: '7', nome: 'Le Betulle', inviti: 2 },
        ]);
    });

    test('un invito che nomina due volte lo stesso condominio conta una volta', () => {
        expect(condominiDegliInviti([{ id: 9, email: 'x@esempio.it', condomini: [aurora, aurora] }])).toEqual([
            { chiave: '16', nome: 'Condominio Aurora', inviti: 1 },
        ]);
    });
});

describe('filtraInviti', () => {
    const ids = (elenco: InvitoDellElenco[]) => elenco.map((i) => i.id);

    test('la card tiene solo gli inviti di quello stato', () => {
        expect(ids(filtraInviti(inviti, { stato: 'scaduto', ricerca: '', condominio: null }, adesso))).toEqual([2]);
        expect(ids(filtraInviti(inviti, { stato: 'in_attesa', ricerca: '', condominio: null }, adesso))).toEqual([3]);
        expect(ids(filtraInviti(inviti, { stato: 'tutti', ricerca: '', condominio: null }, adesso))).toEqual([1, 2, 3]);
    });

    test('la ricerca guarda l\'email senza badare alle maiuscole né agli spazi', () => {
        expect(ids(filtraInviti(inviti, { stato: 'tutti', ricerca: '  mario.ROSSI ', condominio: null }, adesso))).toEqual([2]);
    });

    test('il condominio tiene gli inviti che lo nominano, e si somma agli altri filtri', () => {
        expect(ids(filtraInviti(inviti, { stato: 'tutti', ricerca: '', condominio: '7' }, adesso))).toEqual([2, 3]);
        expect(ids(filtraInviti(inviti, { stato: 'in_attesa', ricerca: '', condominio: '7' }, adesso))).toEqual([3]);
    });
});

describe('ordinaInviti', () => {
    test('«Più recenti» e «Meno recenti» per data d\'invio; «Email (A–Z)» per indirizzo, senza badare alle maiuscole', () => {
        expect(ordinaInviti(inviti, 'recenti').map((i) => i.id)).toEqual([3, 1, 2]);
        expect(ordinaInviti(inviti, 'meno_recenti').map((i) => i.id)).toEqual([2, 1, 3]);
        expect(ordinaInviti(inviti, 'email').map((i) => i.id)).toEqual([1, 3, 2]);
    });

    test('non cambia l\'elenco ricevuto', () => {
        ordinaInviti(inviti, 'email');
        expect(inviti.map((i) => i.id)).toEqual([1, 2, 3]);
    });
});

describe('giornoDellIstante', () => {
    test('scrive il giorno come gg/mm/aaaa', () => {
        // A mezzogiorno di Greenwich il giorno è lo stesso in ogni fuso d'Europa.
        expect(giornoDellIstante('2026-06-08T12:00:00.000000Z')).toBe('08/06/2026');
    });

    test('vuoto senza una data o con una data che non si legge', () => {
        expect(giornoDellIstante(null)).toBe('');
        expect(giornoDellIstante('non è una data')).toBe('');
    });
});
