// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { fuoriDallaVisibilita, propDopoLAzione, rigaSubito, spostaNelConteggio, unicoValore } from './rigaSubito';

type Riga = { id: number; stato: string };

describe('rigaSubito: un’azione sulla riga che si vede subito', () => {
    it('cambia la riga di un elenco semplice e lascia le altre', () => {
        const pagina = { righe: [{ id: 1, stato: 'in_attesa' }, { id: 2, stato: 'in_attesa' }] };
        const dopo = propDopoLAzione<Riga>(pagina, { prop: 'righe', id: 2, cambia: () => ({ stato: 'pubblicato' }) });
        expect(dopo).toEqual({ righe: [{ id: 1, stato: 'in_attesa' }, { id: 2, stato: 'pubblicato' }] });
        expect(pagina.righe[1].stato).toBe('in_attesa');
    });

    it('in un paginatore la riga che esce toglie uno dal totale', () => {
        const pagina = { elenco: { data: [{ id: 1, stato: 'in_attesa' }, { id: 2, stato: 'in_attesa' }], total: 2, current_page: 1 } };
        const dopo = propDopoLAzione<Riga>(pagina, { prop: 'elenco', id: '1', cambia: () => ({ stato: 'pubblicato' }), esce: (r) => r.stato !== 'in_attesa' });
        expect(dopo).toEqual({ elenco: { data: [{ id: 2, stato: 'in_attesa' }], total: 1, current_page: 1 } });
    });

    it('in un elenco senza paginatore il totale è in `meta`', () => {
        const pagina = { righe: [{ id: 1, stato: 'a' }], meta: { total: 7, per_page: 10 } };
        const dopo = propDopoLAzione<Riga>(pagina, { prop: 'righe', id: 1, cambia: () => ({ stato: 'b' }), esce: () => true });
        expect(dopo).toEqual({ righe: [], meta: { total: 6, per_page: 10 } });
    });

    it('aggiunge le altre prop dallo stato di prima e di dopo', () => {
        const pagina = { righe: [{ id: 1, stato: 'in_attesa' }], numeri: { in_attesa: 3, pubblicati: 5 } };
        const dopo = propDopoLAzione<Riga>(pagina, {
            prop: 'righe',
            id: 1,
            cambia: () => ({ stato: 'pubblicati' }),
            altro: (prima, nuova, p) => ({ numeri: spostaNelConteggio(p.numeri, prima.stato, nuova.stato) }),
        });
        expect(dopo.numeri).toEqual({ in_attesa: 2, pubblicati: 6 });
    });

    it('una riga che non è nella pagina non cambia niente', () => {
        expect(propDopoLAzione<Riga>({ righe: [] }, { prop: 'righe', id: 9, cambia: () => ({ stato: 'x' }) })).toEqual({});
    });

    it('le opzioni della visita: niente barra, stato e posizione restano', () => {
        const opzioni = rigaSubito<Riga>({ prop: 'righe', id: 1, cambia: () => ({ stato: 'b' }) });
        expect(opzioni).toMatchObject({ preserveScroll: true, preserveState: true, showProgress: false });
        expect(opzioni.optimistic({ righe: [{ id: 1, stato: 'a' }] })).toEqual({ righe: [{ id: 1, stato: 'b' }] });
    });

    it('i conteggi non scendono sotto zero e restano se manca la chiave', () => {
        expect(spostaNelConteggio({ a: 0, b: 1 }, 'a', 'b')).toEqual({ a: 0, b: 2 });
        expect(spostaNelConteggio({ a: 1 }, 'a', 'manca')).toEqual({ a: 0 });
        expect(spostaNelConteggio(null, 'a', 'b')).toBeNull();
    });

    it('un filtro con un solo valore filtra; vuoto o con tutti e due i valori no', () => {
        expect(unicoValore(['sospeso'])).toBe('sospeso');
        expect(unicoValore(['sospeso', 'attivo'])).toBeNull();
        expect(unicoValore([])).toBeNull();
        expect(unicoValore(undefined)).toBeNull();
    });

    it('la visibilità di segnalazioni e comunicazioni come nel server', () => {
        const approvata = { is_approved: true, is_published: true, is_private: false };
        expect(fuoriDallaVisibilita(approvata, ['pending'])).toBe(true);
        expect(fuoriDallaVisibilita({ ...approvata, is_approved: false, is_published: false }, ['pending'])).toBe(false);
        expect(fuoriDallaVisibilita(approvata, ['published'])).toBe(false);
        expect(fuoriDallaVisibilita({ ...approvata, is_published: false }, ['draft'])).toBe(false);
        expect(fuoriDallaVisibilita({ ...approvata, is_private: true }, ['pending', 'private'])).toBe(false);
        expect(fuoriDallaVisibilita(approvata, [])).toBe(false);
        expect(fuoriDallaVisibilita(approvata, undefined)).toBe(false);
    });
});
