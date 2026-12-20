// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La verifica in due passaggi (compito 8, fase 1): `resources/js/lib/portale/duePassaggi.ts`. Le richieste rispondono in JSON
 * e le manda axios, come la ricerca della delega (`delega.ts`). Ogni richiesta restituisce un esito, mai un'eccezione:
 * `{ ok: true, dati }` oppure `{ ok: false, motivo, messaggio }`, dove `motivo` è `password` (risposta 423: la password non è più
 * recente, la finestra torna al primo passo), `non_valido` (422: la password o il codice sono sbagliati, con il messaggio del
 * server) o `errore` (tutto il resto, senza messaggio). Più le funzioni pure della chiave, delle cifre e del file dei codici.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/core';

const finti = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn() }));
vi.mock('axios', () => ({ default: { post: finti.post, delete: finti.delete } }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
}));

const {
    aggiornaIDuePassaggi,
    confermaIlCodice,
    confermaLaPassword,
    disattivaIDuePassaggi,
    chiaveIntera,
    NOME_DEL_FILE_DEI_CODICI,
    nuoviCodiciDiRecupero,
    preparaIDuePassaggi,
    scaricaICodici,
    soloCifre,
    testoDeiCodici,
} = await import('./duePassaggi');

const risposta = (status: number, data: unknown) => Object.assign(new Error('richiesta'), { isAxiosError: true, response: { status, data } });
const PREPARAZIONE = { qr_immagine: 'data:image/svg+xml;base64,AAA', chiave: 'JBSWY3DPEHPK3PXPK7QM', collegamento: 'otpauth://totp/x' };

beforeEach(() => {
    finti.post.mockReset();
    finti.delete.mockReset();
});
afterEach(() => vi.restoreAllMocks());

describe('le richieste', () => {
    test('la password: va con `password`; 422 dà il messaggio del campo; una rete giù è un errore senza messaggio', async () => {
        finti.post.mockResolvedValueOnce({ data: { confermata: true } });
        expect(await confermaLaPassword('/p', 'segreta')).toEqual({ ok: true, dati: null });
        expect(finti.post).toHaveBeenCalledWith('/p', { password: 'segreta' });

        finti.post.mockRejectedValueOnce(risposta(422, { message: 'x', errors: { password: ['La password non è giusta.'] } }));
        expect(await confermaLaPassword('/p', 'no')).toEqual({ ok: false, motivo: 'non_valido', messaggio: 'La password non è giusta.' });

        finti.post.mockRejectedValueOnce(new Error('rete'));
        expect(await confermaLaPassword('/p', 'no')).toEqual({ ok: false, motivo: 'errore', messaggio: null });
    });

    test('la preparazione: i dati del passo «Inquadra»; 423 vuole di nuovo la password', async () => {
        finti.post.mockResolvedValueOnce({ data: PREPARAZIONE });
        expect(await preparaIDuePassaggi('/prepara')).toEqual({ ok: true, dati: PREPARAZIONE });
        expect(finti.post).toHaveBeenCalledWith('/prepara');

        finti.post.mockRejectedValueOnce(risposta(423, { conferma_password: true }));
        expect(await preparaIDuePassaggi('/prepara')).toEqual({ ok: false, motivo: 'password', messaggio: null });
    });

    test('il codice: va come `code`; risponde i codici di recupero; 422 con il messaggio del codice (o il messaggio generale)', async () => {
        finti.post.mockResolvedValueOnce({ data: { recovery_codes: ['a', 'b'] } });
        expect(await confermaIlCodice('/conferma', '481207')).toEqual({ ok: true, dati: ['a', 'b'] });
        expect(finti.post).toHaveBeenCalledWith('/conferma', { code: '481207' });

        finti.post.mockRejectedValueOnce(risposta(422, { message: 'Il codice non è giusto.', errors: { code: ['Il codice non è giusto, o è scaduto.'] } }));
        expect(await confermaIlCodice('/conferma', '000000')).toEqual({ ok: false, motivo: 'non_valido', messaggio: 'Il codice non è giusto, o è scaduto.' });

        finti.post.mockRejectedValueOnce(risposta(422, { message: 'Il codice non è giusto.' }));
        expect(await confermaIlCodice('/conferma', '000000')).toEqual({ ok: false, motivo: 'non_valido', messaggio: 'Il codice non è giusto.' });

        finti.post.mockRejectedValueOnce(risposta(423, {}));
        expect((await confermaIlCodice('/conferma', '481207')).ok).toBe(false);
    });

    test('i codici nuovi e la disattivazione; dopo, la pagina chiede indietro solo i due passaggi', async () => {
        finti.post.mockResolvedValueOnce({ data: { recovery_codes: ['c'] } });
        expect(await nuoviCodiciDiRecupero('/codici')).toEqual({ ok: true, dati: ['c'] });
        expect(finti.post).toHaveBeenCalledWith('/codici');

        finti.delete.mockResolvedValueOnce({ data: '' });
        expect(await disattivaIDuePassaggi('/due')).toEqual({ ok: true, dati: null });
        expect(finti.delete).toHaveBeenCalledWith('/due');
        finti.delete.mockRejectedValueOnce(risposta(423, {}));
        expect(await disattivaIDuePassaggi('/due')).toEqual({ ok: false, motivo: 'password', messaggio: null });

        const ricarica = vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        aggiornaIDuePassaggi();
        expect(ricarica).toHaveBeenCalledWith({ only: ['due_passaggi'] });
    });
});

describe('le regole', () => {
    test('la chiave intera, maiuscola, senza spazi: non a pezzi (19/12)', () => {
        expect(chiaveIntera('JBSWY3DPEHPK3PXPK7QM')).toBe('JBSWY3DPEHPK3PXPK7QM');
        expect(chiaveIntera(' jbsw y3dp ehp ')).toBe('JBSWY3DPEHP');
        expect(chiaveIntera('')).toBe('');
    });

    test('solo le cifre, al massimo sei (un codice incollato con gli spazi va bene)', () => {
        expect(soloCifre('481 207')).toBe('481207');
        expect(soloCifre('12a34')).toBe('1234');
        expect(soloCifre('12345678')).toBe('123456');
    });

    test('il file dei codici: la riga di testa tradotta, una riga vuota, un codice per riga', () => {
        expect(testoDeiCodici(['k7p2-m9xq', 'r4tz-8vne'])).toBe('portale.due_passaggi.file_intestazione\n\nk7p2-m9xq\nr4tz-8vne\n');
        expect(NOME_DEL_FILE_DEI_CODICI).toBe('kondomanager-codici-di-recupero.txt');
    });

    test('«Scarica i codici» fa scaricare il file con il suo nome', () => {
        const creati: Blob[] = [];
        URL.createObjectURL = vi.fn((b: Blob) => {
            creati.push(b);
            return 'blob:finto';
        });
        URL.revokeObjectURL = vi.fn();
        const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
            expect(this.download).toBe('kondomanager-codici-di-recupero.txt');
            expect(this.href).toBe('blob:finto');
        });

        scaricaICodici(['k7p2-m9xq']);

        expect(clic).toHaveBeenCalledTimes(1);
        expect(creati[0].type).toContain('text/plain');
        expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:finto');
    });
});
