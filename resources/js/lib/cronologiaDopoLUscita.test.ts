// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guardia della cronologia (Coda 1206): dopo «Esci», «indietro» non ridisegna la pagina di chi è uscito. Che cosa non prova: il browser vero, dove la
 * pagina e la cronologia le muove Inertia (la prova a video, con https e senza).
 */
import { readFileSync } from 'node:fs';
import { describe, expect, test, vi } from 'vitest';
import { buttaLaVoceDiUnAltro, chiHaApertoLaPagina, sorvegliaLaCronologia } from './cronologiaDopoLUscita';

const paginaDi = (id: number | null) => ({ component: 'portale/Casa', props: { auth: { user: id === null ? null : { id, name: 'Anna Verdi' } } } });

let adesso: number | null = null;
const chiediAlServer = vi.fn();
const inertia = vi.fn();
sorvegliaLaCronologia(() => adesso, chiediAlServer);
window.addEventListener('popstate', inertia);

const indietro = (stato: unknown) => {
    chiediAlServer.mockClear();
    inertia.mockClear();
    window.dispatchEvent(new PopStateEvent('popstate', { state: stato }));
};

describe('«Indietro» dopo «Esci»', () => {
    test('la Casa di Anna, con nessuno dentro: si chiede al server, e Inertia non la ridisegna', () => {
        adesso = null;
        indietro({ page: paginaDi(7) });
        expect(chiediAlServer).toHaveBeenCalledTimes(1);
        expect(inertia).not.toHaveBeenCalled();
    });

    test('se intanto è entrato Bruno, la Casa di Anna non si ridisegna', () => {
        adesso = 8;
        indietro({ page: paginaDi(7) });
        expect(chiediAlServer).toHaveBeenCalledTimes(1);
        expect(inertia).not.toHaveBeenCalled();
    });

    test('Anna che torna indietro nelle sue pagine non se ne accorge: ci pensa Inertia, senza chiedere niente', () => {
        adesso = 7;
        indietro({ page: paginaDi(7) });
        expect(chiediAlServer).not.toHaveBeenCalled();
        expect(inertia).toHaveBeenCalledTimes(1);
    });

    test('la pagina di accesso, una voce cifrata e una voce che non è di Inertia passano a Inertia', () => {
        adesso = null;
        for (const stato of [{ page: paginaDi(null) }, { page: new ArrayBuffer(8) }, { altro: 1 }, null]) {
            indietro(stato);
            expect(chiediAlServer).not.toHaveBeenCalled();
            expect(inertia).toHaveBeenCalledTimes(1);
        }
    });

    test('la pagina intera che il browser teneva in memoria si chiede di nuovo, se dentro c\'è qualcuno; una pagina nuova no', () => {
        const torna = (persisted: boolean) => {
            chiediAlServer.mockClear();
            window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted }));

            return chiediAlServer.mock.calls.length;
        };
        adesso = 7;
        expect(torna(true)).toBe(1);
        expect(torna(false)).toBe(0);
        adesso = null;
        expect(torna(true)).toBe(0);
    });

    test('il browser che ridà la voce di Anna alla pagina di accesso arrivata al suo posto: la voce si butta, quella di chi è dentro resta', () => {
        const dopo = (voce: unknown, nelDocumento: number | null) => {
            window.history.replaceState(voce, '');
            buttaLaVoceDiUnAltro(() => nelDocumento);

            return window.history.state;
        };
        expect(dopo({ page: paginaDi(7) }, null)).toBeNull();
        expect(dopo({ page: paginaDi(7) }, 8)).toBeNull();
        expect(dopo({ page: paginaDi(7) }, 7)).toEqual({ page: paginaDi(7) });
        expect(dopo({ page: paginaDi(null) }, 7)).toEqual({ page: paginaDi(null) });
        expect(dopo(null, null)).toBeNull();
    });

    test('chi ha aperto la pagina: l\'id, o nessuno', () => {
        expect(chiHaApertoLaPagina(paginaDi(7))).toBe(7);
        for (const senza of [paginaDi(null), {}, null, undefined, new ArrayBuffer(8)]) expect(chiHaApertoLaPagina(senza)).toBeNull();
    });

    test('nell\'avvio la guardia viene prima di Inertia, che ascolta la stessa cronologia', () => {
        const avvio = readFileSync('resources/js/app.ts', 'utf8');
        expect(avvio.indexOf('buttaLaVoceDiUnAltro(() =>')).toBeGreaterThan(0);
        expect(avvio.indexOf('buttaLaVoceDiUnAltro(() =>')).toBeLessThan(avvio.indexOf('sorvegliaLaCronologia(() =>'));
        expect(avvio.indexOf('sorvegliaLaCronologia(() =>')).toBeLessThan(avvio.indexOf('\ncreateInertiaApp({'));
    });
});
