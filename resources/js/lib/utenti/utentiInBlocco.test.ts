// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Su quali utenti scelti un'azione in blocco andrebbe a segno (decisione 952): le regole della card e del server.
 */

import { describe, expect, test } from 'vitest';
import { accessoColPortaleSpento, haPannello, utentiPerAzione } from './utentiInBlocco';

const utente = (id: number, altro: Record<string, unknown> = {}) => ({
    id, suspended_at: null as string | null, last_login_at: null as string | null, is_self: false, is_ultimo_amministratore: false, gestibile: true, ...altro,
});
const ids = (righe: Array<{ id: number }>) => righe.map((r) => r.id);

describe('utentiPerAzione', () => {
    const attivo = utente(1);
    const sospeso = utente(2, { suspended_at: '2026-11-01' });
    const entrato = utente(3, { last_login_at: '2026-11-02T10:00:00Z' });
    const io = utente(4, { is_self: true });
    const ultimo = utente(5, { is_ultimo_amministratore: true });
    const fuori = utente(6, { gestibile: false });
    const tutti = [attivo, sospeso, entrato, io, ultimo, fuori];

    test('«Sospendi»: gli attivi nella portata, mai il proprio account né l\'ultimo amministratore', () => {
        expect(ids(utentiPerAzione(tutti, 'sospendi'))).toEqual([1, 3]);
    });

    test('«Riattiva»: i sospesi nella portata', () => {
        expect(ids(utentiPerAzione(tutti, 'riattiva'))).toEqual([2]);
        expect(utentiPerAzione([utente(7, { suspended_at: '2026-11-01', gestibile: false })], 'riattiva')).toEqual([]);
    });

    test('«Invia l\'accesso»: chi non è mai entrato, nella portata, con le stesse guardie', () => {
        expect(ids(utentiPerAzione(tutti, 'accesso'))).toEqual([1, 2]);
    });

    test('senza `gestibile` dal server non si conta nessuno', () => {
        expect(utentiPerAzione([{ suspended_at: null }], 'sospendi')).toEqual([]);
    });
});

describe('«Invia l\'accesso» col portale dei condòmini spento (`UtentiInBloccoController::accesso`)', () => {
    const PANNELLO = { permissions: [{ name: 'Accesso pannello amministratore' }] };
    const studioNuovo = utente(1, PANNELLO);
    const studioEntrato = utente(2, { ...PANNELLO, last_login_at: '2026-11-02T10:00:00Z' });
    const condomino = utente(3, { permissions: [{ name: 'Visualizza comunicazioni' }] });
    const condominoEntrato = utente(4, { last_login_at: '2026-11-02T10:00:00Z' });
    const condominoFuoriPortata = utente(5, { gestibile: false });
    const io = utente(6, { ...PANNELLO, is_self: true });

    test('il pannello è il permesso «Accesso pannello amministratore», dal ruolo o dato in più', () => {
        expect(haPannello(studioNuovo)).toBe(true);
        expect(haPannello(condomino)).toBe(false);
        expect(haPannello(utente(7))).toBe(false);
    });

    test('parte solo a chi ha il pannello; chi non ce l\'ha resta fuori per il portale anche se è già entrato, come conta il server', () => {
        const { partono, perIlPortale } = accessoColPortaleSpento([studioNuovo, studioEntrato, condomino, condominoEntrato, condominoFuoriPortata, io]);

        expect(ids(partono)).toEqual([1]);
        // Fuori portata e il proprio account il server li rifiuta prima di guardare il portale: non sono «per il portale».
        expect(ids(perIlPortale)).toEqual([3, 4]);
    });
});
