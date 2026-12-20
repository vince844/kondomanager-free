// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le richieste della delega (tappa 15): `resources/js/lib/portale/delega.ts`. Manda richieste solo agli indirizzi che riceve nei dati
 * (`cerca_url`, `manda_url`, `revoca_url`), mai a una rotta scritta qui.
 * - `cercaDelegabili`: con meno di tre lettere non chiede niente; da tre chiede con il testo senza spazi ai lati.
 * - `mandaLaDelega`: il corpo del contratto (a chi, tutti i punti o i numeri, la firma, il file solo con la firma a mano); multipart solo con il file.
 * - `revocaLaDelega`: DELETE sull'indirizzo ricevuto.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import type { DelegaDaMandare } from '@/types/portale';

const finti = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), del: vi.fn() }));
vi.mock('axios', () => ({ default: { get: finti.get } }));
vi.mock('@inertiajs/vue3', () => ({ router: { post: finti.post, delete: finti.del } }));

const { abbastanzaLettere, cercaDelegabili, corpoDellaDelega, fileDellaDelegaValido, mandaLaDelega, revocaLaDelega } = await import('./delega');

const delega = (v: Partial<DelegaDaMandare> = {}): DelegaDaMandare => ({
    a_chi: 'condomino',
    condomino_id: 990861,
    nome: null,
    cognome: null,
    tutti_i_punti: true,
    punti: [],
    firma: 'accesso',
    file: null,
    ...v,
});

beforeEach(() => {
    finti.get.mockReset();
    finti.post.mockReset();
    finti.del.mockReset();
});

describe('la ricerca dei condòmini', () => {
    test('con meno di tre lettere (spazi esclusi) non chiede niente', async () => {
        expect(abbastanzaLettere('Bi')).toBe(false);
        expect(abbastanzaLettere('  B i  ')).toBe(false);
        expect(abbastanzaLettere('Bia')).toBe(true);
        expect(await cercaDelegabili('/cerca', 'Bi')).toEqual([]);
        expect(await cercaDelegabili('/cerca', '  Bi  ')).toEqual([]);
        expect(finti.get).not.toHaveBeenCalled();
    });

    test('da tre lettere chiede all\'indirizzo ricevuto, con il testo senza spazi ai lati', async () => {
        finti.get.mockResolvedValue({ data: [{ id: 1, nome: 'Lucia Bianchi', scala: 'scala A' }] });
        expect(await cercaDelegabili('/user/assemblee/990801/delegabili', ' Bian ')).toEqual([{ id: 1, nome: 'Lucia Bianchi', scala: 'scala A' }]);
        expect(finti.get).toHaveBeenCalledWith('/user/assemblee/990801/delegabili', { params: { cerca: 'Bian' } });
    });
});

describe('il corpo della richiesta', () => {
    test('a un condòmino: l\'id, non il nome; tutti i punti senza l\'elenco; l\'accesso senza il file', () => {
        expect(corpoDellaDelega(delega())).toEqual({ a_chi: 'condomino', condomino_id: 990861, tutti_i_punti: true, firma: 'accesso' });
    });

    test('a un\'altra persona: nome e cognome, non l\'id; alcuni punti con i numeri', () => {
        expect(corpoDellaDelega(delega({ a_chi: 'altra', condomino_id: null, nome: 'Marta', cognome: 'Rossi', tutti_i_punti: false, punti: [2, 5] }))).toEqual({
            a_chi: 'altra',
            nome: 'Marta',
            cognome: 'Rossi',
            tutti_i_punti: false,
            punti: [2, 5],
            firma: 'accesso',
        });
    });

    test('a mano: il file; con l\'accesso il file non si manda anche se c\'è', () => {
        const file = new File(['x'], 'delega.pdf');
        expect(corpoDellaDelega(delega({ firma: 'mano', file }))).toMatchObject({ firma: 'mano', file });
        expect(corpoDellaDelega(delega({ firma: 'accesso', file }))).not.toHaveProperty('file');
    });

    test('il file: pdf, jpg, jpeg o png, fino a 10 MB', () => {
        expect(fileDellaDelegaValido({ name: 'delega.PDF', size: 1000 })).toBe(true);
        expect(fileDellaDelegaValido({ name: 'foto.jpeg', size: 10 * 1024 * 1024 })).toBe(true);
        expect(fileDellaDelegaValido({ name: 'foto.png', size: 10 * 1024 * 1024 + 1 })).toBe(false);
        expect(fileDellaDelegaValido({ name: 'delega.docx', size: 10 })).toBe(false);
        expect(fileDellaDelegaValido({ name: 'senzaestensione', size: 10 })).toBe(false);
    });
});

describe('mandare e revocare', () => {
    test('con l\'accesso: POST sull\'indirizzo ricevuto, senza multipart', () => {
        mandaLaDelega('/user/assemblee/990801/delega', delega(), { onSuccess: vi.fn() });
        expect(finti.post).toHaveBeenCalledWith(
            '/user/assemblee/990801/delega',
            { a_chi: 'condomino', condomino_id: 990861, tutti_i_punti: true, firma: 'accesso' },
            expect.objectContaining({ preserveScroll: true, forceFormData: false, onSuccess: expect.any(Function) }),
        );
    });

    test('a mano con il file: multipart', () => {
        const file = new File(['x'], 'delega.pdf');
        mandaLaDelega('/user/assemblee/990801/delega', delega({ firma: 'mano', file }));
        expect(finti.post.mock.calls[0][1]).toMatchObject({ file });
        expect(finti.post.mock.calls[0][2]).toMatchObject({ forceFormData: true });
    });

    test('revoca: DELETE sull\'indirizzo ricevuto, senza tornare in cima', () => {
        revocaLaDelega('/user/assemblee/990801/delega', { onFinish: vi.fn() });
        expect(finti.del).toHaveBeenCalledWith('/user/assemblee/990801/delega', expect.objectContaining({ preserveScroll: true, onFinish: expect.any(Function) }));
    });
});
