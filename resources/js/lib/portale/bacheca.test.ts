// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole della Bacheca nel portale (compito 4, fase 1): `resources/js/lib/portale/bacheca.ts`.
 * Funzioni pure, più le quattro richieste, che partono solo da qui e solo verso gli indirizzi ricevuti nei dati.
 *
 * - `nomeDelMese('2026-11')`: usa `portale.bacheca.mese` e `portale.bacheca.mesi.<mm>` -> «Novembre 2026».
 * - `giornoEMese('2026-11-20')`: restituisce `{ giorno: '20', mese }` con `portale.bacheca.mesi_brevi.<mm>` -> `{ giorno: '20', mese: 'nov' }`.
 * - `pesoDelFile(byte)`: sotto 1 KB in `B`, sotto 1 MB in `KB` arrotondati (`245760` -> «240 KB»), da 1 MB in `MB` con virgola (`1153434` -> «1,1 MB»).
 * - La bacheca è un elenco solo dalla tappa 14 (scelta 1): i gruppi per mese non ci sono più.
 * - `parametriDellaBacheca(scelto, filtro, cerca, priorita, ordine)`: i parametri per `route('user.comunicazioni.index')`: `condominio` (se
 *   presente), `filtro`, `cerca` solo se non vuota (senza spazi ai lati), `priorita` solo se scelta, `ordine` solo se non è `recenti`.
 * - Le richieste (`router` di Inertia, con `preserveScroll: true`):
 *   - `confermaLettura(url, opzioni)`: `router.post(url, {}, { preserveScroll: true, only: ['lettura', 'presa_visione_url', 'flash'], ...opzioni })`;
 *   - `mandaCommento(url, corpo, opzioni)`: `router.post(url, { corpo }, { preserveScroll: true, only: ['discussione', 'flash'], ...opzioni })`;
 *   - `modificaCommento(url, corpo, opzioni)`: `router.patch(url, { corpo }, { preserveScroll: true, only: ['discussione', 'flash'], ...opzioni })`;
 *   - `eliminaCommento(url, opzioni)`: `router.delete(url, { preserveScroll: true, only: ['discussione', 'flash'], ...opzioni })`.
 */

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/vue3';

const MESI_IT: Record<string, string> = {
    '01': 'Gennaio', '02': 'Febbraio', '03': 'Marzo', '04': 'Aprile',
    '05': 'Maggio', '06': 'Giugno', '07': 'Luglio', '08': 'Agosto',
    '09': 'Settembre', '10': 'Ottobre', '11': 'Novembre', '12': 'Dicembre',
};
const MESI_BREVI_IT: Record<string, string> = {
    '01': 'gen', '02': 'feb', '03': 'mar', '04': 'apr',
    '05': 'mag', '06': 'giu', '07': 'lug', '08': 'ago',
    '09': 'set', '10': 'ott', '11': 'nov', '12': 'dic',
};

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => {
        if (chiave === 'portale.bacheca.mese' && valori) {
            return `${valori.mese} ${valori.anno}`;
        }
        if (chiave.startsWith('portale.bacheca.mesi.')) {
            return MESI_IT[chiave.slice('portale.bacheca.mesi.'.length)] ?? chiave;
        }
        if (chiave.startsWith('portale.bacheca.mesi_brevi.')) {
            return MESI_BREVI_IT[chiave.slice('portale.bacheca.mesi_brevi.'.length)] ?? chiave;
        }

        return valori ? `${chiave} ${JSON.stringify(valori)}` : chiave;
    },
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

const {
    badgeDellaScheda,
    confermaLettura,
    eliminaCommento,
    giornoEMese,
    mandaCommento,
    modificaCommento,
    nomeDelMese,
    parametriDellaBacheca,
    passiDellaComunicazione,
    pesoDelFile,
} = await import('./bacheca');

describe('le date e il peso degli allegati', () => {
    test('nomeDelMese formatta AAAA-MM senza calcoli sulle date del fuso', () => {
        expect(nomeDelMese('2026-11')).toBe('Novembre 2026');
        expect(nomeDelMese('2026-10')).toBe('Ottobre 2026');
        expect(nomeDelMese('2026-01')).toBe('Gennaio 2026');
    });

    test('giornoEMese estrae giorno a due cifre e mese breve', () => {
        expect(giornoEMese('2026-11-20')).toEqual({ giorno: '20', mese: 'nov' });
        expect(giornoEMese('2026-10-05')).toEqual({ giorno: '05', mese: 'ott' });
        expect(giornoEMese('2026-08-03')).toEqual({ giorno: '03', mese: 'ago' });
    });

    test('pesoDelFile scrive B, KB e MB all\'italiana con la virgola', () => {
        expect(pesoDelFile(512)).toBe('512 B');
        expect(pesoDelFile(245760)).toBe('240 KB');
        expect(pesoDelFile(1153434)).toBe('1,1 MB');
        expect(pesoDelFile(2097152)).toBe('2 MB');
    });

    test('pesoDelFile per eccesso: un file appena sopra il limite di 10 MB non pesa «10 MB»', () => {
        expect(pesoDelFile(10485761)).toBe('10 MB');
        expect(pesoDelFile(10485761, true)).toBe('10,1 MB');
        expect(pesoDelFile(10485760, true)).toBe('10 MB');
        expect(pesoDelFile(22 * 1024 * 1024, true)).toBe('22 MB');
        expect(pesoDelFile(512 * 1024 + 1, true)).toBe('513 KB');
    });
});

describe('una tua comunicazione che gli altri non vedono ancora', () => {
    const voce = { da_confermare: false, priorita: 'media' as const, nuova: false, solo_per_te: false, mittente: 'Mario Rossi', giorno: '2026-12-22' };

    test('dice «Da approvare» in ambra, mai «Letta», nei badge e nel piede', () => {
        const badge = badgeDellaScheda({ ...voce, non_uscita: 'da_approvare' });
        expect(badge[0].testo).toBe('portale.elenco.da_approvare');
        expect(badge[0].classi).toContain('bg-amber-50');
        expect(badge.map((b) => b.testo)).not.toContain('portale.bacheca.stato.letta');
        const lettura = passiDellaComunicazione({ ...voce, non_uscita: 'da_approvare' }, '2026-12-22').find((p) => p.chiave === 'lettura');
        expect(lettura).toMatchObject({ testo: 'portale.elenco.da_approvare', fatto: false });
    });

    test('approvata e non pubblicata lo dice; uscita torna «Letta»', () => {
        expect(badgeDellaScheda({ ...voce, non_uscita: 'bozza' })[0].testo).toBe('portale.elenco.non_pubblicata');
        expect(badgeDellaScheda({ ...voce, non_uscita: null })[0].testo).toBe('portale.bacheca.stato.letta');
    });
});

describe('i parametri dei filtri', () => {
    test('parametriDellaBacheca: condominio se presente, filtro, cerca solo se piena', () => {
        expect(parametriDellaBacheca(6, 'tutte', '')).toEqual({ condominio: 6, filtro: 'tutte' });
        expect(parametriDellaBacheca(6, 'da_confermare', '  tetto  ')).toEqual({
            condominio: 6,
            filtro: 'da_confermare',
            cerca: 'tetto',
        });
        expect(parametriDellaBacheca(null, 'nuove', '   ')).toEqual({ filtro: 'nuove' });
        // Tappa 14: la priorità solo se scelta, l'ordine solo se non è «Più recenti».
        expect(parametriDellaBacheca(6, 'tutte', '', 'urgente', 'vecchie')).toEqual({ condominio: 6, filtro: 'tutte', priorita: 'urgente', ordine: 'vecchie' });
        expect(parametriDellaBacheca(6, 'tutte', '', null, 'recenti')).toEqual({ condominio: 6, filtro: 'tutte' });
    });
});

describe('le richieste', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
    });

    test('confermaLettura manda POST all\'indirizzo ricevuto e ricarica lettura e presa_visione_url', () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const onSuccess = vi.fn();

        confermaLettura('/user/comunicazioni/991001/presa-visione', { onSuccess });
        expect(post).toHaveBeenCalledWith(
            '/user/comunicazioni/991001/presa-visione',
            {},
            expect.objectContaining({ preserveScroll: true, only: ['lettura', 'presa_visione_url', 'flash'], onSuccess }),
        );
    });

    test('mandaCommento manda POST con corpo senza spazi ai lati e ricarica discussione', () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const onFinish = vi.fn();

        mandaCommento('/user/comunicazioni/991001/commenti', '  Grazie per l\'avviso.  ', { onFinish });
        expect(post).toHaveBeenCalledWith(
            '/user/comunicazioni/991001/commenti',
            { corpo: 'Grazie per l\'avviso.' },
            expect.objectContaining({ preserveScroll: true, only: ['discussione', 'flash'], onFinish }),
        );
    });

    test('modificaCommento manda PATCH con corpo senza spazi ai lati e ricarica discussione', () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
        const onSuccess = vi.fn();

        modificaCommento('/user/commenti/991204', '  Testo aggiornato.  ', { onSuccess });
        expect(patch).toHaveBeenCalledWith(
            '/user/commenti/991204',
            { corpo: 'Testo aggiornato.' },
            expect.objectContaining({ preserveScroll: true, only: ['discussione', 'flash'], onSuccess }),
        );
    });

    test('eliminaCommento manda DELETE e ricarica discussione', () => {
        const del = vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);

        eliminaCommento('/user/commenti/991204');
        expect(del).toHaveBeenCalledWith(
            '/user/commenti/991204',
            expect.objectContaining({ preserveScroll: true, only: ['discussione', 'flash'] }),
        );
    });

    test('nessun * 100 né / 100 nel modulo bacheca.ts', () => {
        const sorgente = readFileSync(join(__dirname, 'bacheca.ts'), 'utf8');

        expect(sorgente).not.toMatch(/[\w)\]]\s*[\/*]\s*100\b/);
    });
});
