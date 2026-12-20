// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati di prova di «La mia posizione» sono coerenti fra loro: il promemoria di ogni rata, la segnalazione e il pulsante
 * raccontano la stessa storia. Sono guardie sul contratto: verdi anche prima del codice del compito, e devono restarlo.
 *
 * - Ogni rata dice se ha un promemoria (`promemoria`, un oggetto o `null`) e se il bonifico si può segnalare (`segnalabile`).
 * - `segnalazione` e lo stato del promemoria vanno insieme: `in_verifica` con `reported`, `rifiutata` con `rejected`.
 * - `segnalabile` segue la regola del server: la rata è emessa (o la segnalazione di prima non è stata accolta), non è
 *   pagata, non ha già una segnalazione in verifica, e resta qualcosa da versare.
 * - Il promemoria è uno per rata e per persona: nello stesso palazzo le righe della stessa rata (stessa gestione, stesso
 *   numero) portano lo stesso.
 * - Gli id dei promemoria di prova stanno da 990000 in su: non esistono in nessun database.
 *
 * Compito 1 del portale: i palazzi con le rate sono cinque (il 6 è quello di Mario Rossi delle bozze, il 7 quello senza
 * niente da fare), e due rate di gestioni diverse possono avere lo stesso numero.
 */

import { describe, expect, test } from 'vitest';
import { posizioneDiProva, promemoriaDiProva, rataDiProva, rateDiProva, tuttiIPromemoriaDiProva } from './casiDiProva';

const PALAZZI_CON_LE_RATE = [1, 2, 5, 6, 7];
const tutteLeRate = () => PALAZZI_CON_LE_RATE.flatMap((palazzo) => rateDiProva(palazzo).map((rata) => ({ palazzo, rata })));

describe('ogni rata dice se ha un promemoria e se si può segnalare', () => {
    test('i due campi ci sono sempre', () => {
        expect(tutteLeRate()).toHaveLength(28);
        for (const { rata } of tutteLeRate()) {
            expect(rata.promemoria === null || typeof rata.promemoria === 'object', rata.id).toBe(true);
            expect(typeof rata.segnalabile, rata.id).toBe('boolean');
        }
    });

    test('c\'è una rata senza promemoria, e non si può segnalare', () => {
        expect(promemoriaDiProva(5, '2-51')).toBeNull();
        expect(rataDiProva(5, '2-51').segnalabile).toBe(false);
    });

    test('il promemoria ha i campi che la finestra della rata legge', () => {
        for (const promemoria of tuttiIPromemoriaDiProva()) {
            expect(Number.isInteger(promemoria.id) && promemoria.id >= 990000, String(promemoria.id)).toBe(true);
            expect(promemoria.title.trim()).not.toBe('');
            expect(promemoria.start_time).toMatch(/^\d{4}-\d{2}-\d{2}T00:00:00\.000000Z$/);
            expect(promemoria.meta.type).toBe('scadenza_rata_condomino');
            expect(['pending', 'partial', 'paid', 'reported', 'rejected']).toContain(promemoria.meta.status);
            expect(typeof promemoria.meta.is_emitted).toBe('boolean');
            for (const campo of ['importo_originale', 'importo_pagato', 'importo_restante', 'credito_rata_zero'] as const) {
                expect(Number.isInteger(promemoria.meta[campo]), `${promemoria.id} ${campo}`).toBe(true);
            }
            expect(promemoria.meta.dettaglio_quote.length).toBeGreaterThan(0);
            for (const quota of promemoria.meta.dettaglio_quote) {
                expect(Number.isInteger(quota.importo) && quota.importo === quota.componente_spesa + quota.componente_saldo, `${promemoria.id} ${quota.descrizione}`).toBe(true);
            }
        }
    });

    test('c\'è un promemoria salvato da una versione precedente, senza il versato e senza il da compensare', () => {
        const diPrima = tuttiIPromemoriaDiProva().filter((p) => p.meta.importo_versato === undefined && p.meta.da_compensare === undefined);

        expect(diPrima.map((p) => p.id)).toEqual([990101, 990604]);
    });
});

describe('il promemoria, la segnalazione e il pulsante raccontano la stessa storia', () => {
    test('la segnalazione sulla riga è quella del promemoria', () => {
        for (const { rata } of tutteLeRate()) {
            const stato = rata.promemoria?.meta.status;

            expect(rata.segnalazione, rata.id).toBe(stato === 'reported' ? 'in_verifica' : stato === 'rejected' ? 'rifiutata' : null);
        }
    });

    test('«segnalabile» segue la regola del server', () => {
        for (const { rata } of tutteLeRate()) {
            const meta = rata.promemoria?.meta;
            const attesa = meta !== undefined
                && (meta.is_emitted || meta.status === 'rejected')
                && meta.status !== 'paid'
                && meta.status !== 'reported'
                && meta.importo_restante > 0;

            expect(rata.segnalabile, rata.id).toBe(attesa);
        }
    });

    test('ci sono tutti e due i casi, più di una volta', () => {
        const rate = tutteLeRate().map(({ rata }) => rata);

        expect(rate.filter((r) => r.segnalabile).map((r) => r.id)).toEqual(['4-11', '4-12', '0-21', '3-21', '4-21', '1-51', 'o4-61']);
        expect(rate.filter((r) => r.promemoria !== null && !r.segnalabile).length).toBe(20);
    });

    test('il promemoria parla della stessa rata e dello stesso palazzo della riga', () => {
        for (const { palazzo, rata } of tutteLeRate()) {
            if (rata.promemoria === null) {
                continue;
            }
            expect(rata.promemoria.meta.numero_rata, rata.id).toBe(rata.numero);
            expect(rata.promemoria.meta.condominio_nome, rata.id).toBe(posizioneDiProva(palazzo)!.palazzo.nome);
            expect(rata.promemoria.meta.gestione, rata.id).toBe(rata.gestione);
            expect(rata.promemoria.meta.is_emitted, rata.id).toBe(rata.stato !== 'non_emessa');
        }
    });
});

describe('il promemoria è uno per rata e per persona', () => {
    test('nello stesso palazzo le righe della stessa rata portano lo stesso promemoria', () => {
        expect(promemoriaDiProva(1, '4-11')).toEqual(promemoriaDiProva(1, '4-12'));
        expect(promemoriaDiProva(1, '4-11')!.id).toBe(990104);
        expect(promemoriaDiProva(1, '4-11')!.meta.dettaglio_quote).toHaveLength(2);

        for (const palazzo of PALAZZI_CON_LE_RATE) {
            const perRata = new Map<string, number>();
            for (const rata of rateDiProva(palazzo)) {
                if (rata.promemoria === null) {
                    continue;
                }
                const chiave = `${rata.gestione_chiave}-${rata.numero}`;
                expect(perRata.get(chiave) ?? rata.promemoria.id, rata.id).toBe(rata.promemoria.id);
                perRata.set(chiave, rata.promemoria.id);
            }
        }
    });

    test('due rate diverse non hanno mai lo stesso promemoria', () => {
        const chiavi = new Map<number, string>();
        for (const { palazzo, rata } of tutteLeRate()) {
            if (rata.promemoria === null) {
                continue;
            }
            const chiave = `${palazzo}-${rata.gestione_chiave}-${rata.numero}`;
            expect(chiavi.get(rata.promemoria.id) ?? chiave, rata.id).toBe(chiave);
            chiavi.set(rata.promemoria.id, chiave);
        }
        expect(tuttiIPromemoriaDiProva()).toHaveLength(chiavi.size);
    });

    test('ciò che resta da versare nel promemoria è ciò che resta sulle righe della rata', () => {
        for (const promemoria of tuttiIPromemoriaDiProva()) {
            const righe = tutteLeRate().filter(({ rata }) => rata.promemoria?.id === promemoria.id).map(({ rata }) => rata);
            let resta = 0;
            for (const riga of righe) {
                resta += riga.residuo;
            }

            expect(resta, String(promemoria.id)).toBe(Math.max(0, promemoria.meta.importo_restante));
        }
    });
});
