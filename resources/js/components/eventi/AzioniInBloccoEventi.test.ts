// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'agenda (decisione 946): che cosa si può fare lo dice la riga (`puo`, con la
 * policy), come il menu «…» della card. «Approva» se almeno uno scelto è da approvare e si può approvare.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import AzioniInBloccoEventi from './AzioniInBloccoEventi.vue';

const evento = (id: number, campi: Record<string, unknown> = {}) => ({
    id,
    title: `E${id}`,
    is_approved: true,
    puo: { modificare: true, eliminare: true, approvare: true },
    ...campi,
});

const monta = (scelte: unknown[]) => mount(AzioniInBloccoEventi, { props: { scelte: scelte as never, inCorso: false } });
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco'));

describe('AzioniInBloccoEventi', () => {
    test('uno da approvare: approva ed elimina; tutti approvati: solo elimina', () => {
        expect(pulsanti(monta([evento(1), evento(2, { is_approved: false })]))).toEqual(['approva', 'elimina']);
        expect(pulsanti(monta([evento(1)]))).toEqual(['elimina']);
    });

    test('senza il permesso della riga il pulsante non c\'è', () => {
        const soloLettura = { modificare: false, eliminare: false, approvare: false };
        expect(pulsanti(monta([evento(1, { is_approved: false, puo: soloLettura })]))).toEqual([]);
    });

    test('i clic chiedono l\'azione alla pagina', async () => {
        const w = monta([evento(1, { is_approved: false })]);
        await w.get('[data-azione-blocco="approva"]').trigger('click');
        await w.get('[data-azione-blocco="elimina"]').trigger('click');
        expect(w.emitted('approva')).toHaveLength(1);
        expect(w.emitted('elimina')).toHaveLength(1);
    });
});
