// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il campo dell'importo scrive le cifre all'italiana in ogni pagina che lo usa (Coda 1384).
 *
 * Il caso: in «Nuovo giroconto», «Regolazione immediata» e «Incasso da terzi» il campo non riceveva il formato, e la libreria usava il suo: scrivendo
 * 1234,50 si leggeva «1,234.50», accanto a un'anteprima che diceva «€ 1.234,50». La cifra registrata era giusta. Una pagina nuova che dimentica il
 * formato rende rossa la prima prova.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, test } from 'vitest';
import MoneyInput from '@/components/MoneyInput.vue';

const vue = (cartella: string): string[] => readdirSync(cartella, { withFileTypes: true }).flatMap((voce) => {
    const percorso = join(cartella, voce.name);
    return voce.isDirectory() ? vue(percorso) : percorso.endsWith('.vue') ? [percorso] : [];
});
const conIlCampo = vue('resources/js').map((file) => ({ file, testo: readFileSync(file, 'utf8') })).filter(({ testo }) => /<MoneyInput\b/.test(testo));

describe('il campo dell\'importo', () => {
    test('ogni pagina che lo usa gli passa il formato, con il punto per le migliaia e la virgola per i centesimi', () => {
        expect(conIlCampo.length).toBeGreaterThan(20);
        const senza = conIlCampo.filter(({ testo }) => (testo.match(/<MoneyInput\b(?:"[^"]*"|[^">])*>/g) ?? []).some((campo) => !/:money-?[oO]ptions=/.test(campo)));
        expect(senza.map(({ file }) => file)).toEqual([]);
    });

    test.each(['giroconti/GirocontoNew', 'regolazioni/RegolazioneImmediataNew', 'incassiDaTerzi/IncassoDaTerziNew'])('%s: 1234,50 si legge € 1.234,50 e parte come 1234.50', async (pagina) => {
        const testo = readFileSync(`resources/js/pages/gestionale/movimenti/${pagina}.vue`, 'utf8');
        const opzioni = new Function(`return ${testo.match(/const moneyOptions = (\{[^}]+\});/)![1]}`)();
        const campo = mount(MoneyInput, { props: { modelValue: 0, moneyOptions: opzioni } });
        await campo.find('input').setValue('1234,50');
        expect(campo.find('input').element.value).toBe('€ 1.234,50');
        expect(Number(campo.emitted('update:modelValue')!.at(-1)![0])).toBe(1234.5);
    });
});
