// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * I pezzi comuni dei tre elenchi del portale (tappa 14): i passi del piede, i badge, il giorno, le caselle e la ricerca con la pausa.
 * In fondo la guardia del colore: nei file dei tre elenchi niente viola, indaco, porpora o fucsia.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { defineComponent, h, nextTick, ref } from 'vue';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

import {
    badge,
    caselleDellElenco,
    classeDellaLinea,
    classiDelPallinoDelPasso,
    classiDelTestoDelPasso,
    giornoDelPiede,
    pezziDelPasso,
    quadratinoDelGiorno,
    ricercaDellElenco,
} from '@/lib/portale/elenco';

describe('i passi del piede', () => {
    test('fatto verde, da fare il cerchio vuoto, «Da leggere» azzurro, «Da confermare» ambra', () => {
        expect(classiDelPallinoDelPasso({ chiave: 'a', testo: 'Letta', fatto: true })).toBe('bg-emerald-500');
        expect(classiDelPallinoDelPasso({ chiave: 'a', testo: 'Risolta', fatto: false })).toContain('border-slate-300');
        expect(classiDelPallinoDelPasso({ chiave: 'a', testo: 'Da leggere', fatto: false, tono: 'azzurro' })).toBe('bg-sky-500');
        expect(classiDelPallinoDelPasso({ chiave: 'a', testo: 'Da confermare', fatto: false, tono: 'ambra' })).toBe('bg-amber-500');
        expect(classiDelTestoDelPasso({ chiave: 'a', testo: 'Da leggere', fatto: false, tono: 'azzurro' })).toContain('text-sky-700');
        expect(classiDelTestoDelPasso({ chiave: 'a', testo: 'Risolta', fatto: false })).toBe('');
    });

    test('la linea prima di un passo è verde solo quando quel passo è fatto', () => {
        expect(classeDellaLinea({ chiave: 'a', testo: 'Letta', fatto: true })).toBe('bg-emerald-500');
        expect(classeDellaLinea({ chiave: 'a', testo: 'Presa in carico', fatto: false })).toBe('bg-border');
        expect(classeDellaLinea({ chiave: 'a', testo: 'Da leggere', fatto: false, tono: 'azzurro' })).toBe('bg-border');
    });

    test('il nome di chi l\'ha mandata va in grassetto', () => {
        expect(pezziDelPasso({ chiave: 'a', testo: 'Inviata da Studio Bianchi il 23/11', nome: 'Studio Bianchi', fatto: true })).toEqual([
            { testo: 'Inviata da ', grassetto: false },
            { testo: 'Studio Bianchi', grassetto: true },
            { testo: ' il 23/11', grassetto: false },
        ]);
        expect(pezziDelPasso({ chiave: 'a', testo: 'Inviata il 17/12', fatto: true })).toEqual([{ testo: 'Inviata il 17/12', grassetto: false }]);
    });
});

describe('il giorno e i badge', () => {
    test('«23/11» nell\'anno di oggi, con l\'anno quando è un altro', () => {
        expect(giornoDelPiede('2026-11-23', '2026-12-18')).toBe('23/11');
        expect(giornoDelPiede('2025-02-20 10:00', '2026-12-18')).toBe('20/02/2025');
        expect(giornoDelPiede(null, '2026-12-18')).toBe('');
    });

    test('il quadratino della data: il numero e il mese breve', () => {
        expect(quadratinoDelGiorno('2026-11-23')).toEqual({ numero: '23', mese: 'portale.bacheca.mesi_brevi.11' });
    });

    test('lo stato ha il pallino; il resto no; l\'urgente è il rosso dello stato', () => {
        expect(badge('letta', 'Letta', 'grigio', true)).toMatchObject({ pallino: 'bg-slate-400 dark:bg-zinc-500' });
        expect(badge('urgente', 'Urgente', 'rosso').pallino).toBeNull();
        expect(badge('urgente', 'Urgente', 'rosso').classi).toContain('bg-red-50');
        expect(badge('da_leggere', 'Da leggere', 'azzurro', true).classi).toContain('bg-sky-50');
    });

    test('la casella di partenza è accesa senza la X', () => {
        const caselle = caselleDellElenco(
            [
                { chiave: 'tutte', etichetta: 'Tutte', numero: 5, pallino: 'bg-slate-700', attiva: true },
                { chiave: 'urgenti', etichetta: 'Urgenti', numero: 1, pallino: 'bg-red-500', attiva: false },
            ],
            'tutte',
        );
        expect(caselle.map((c) => [c.chiave, c.senzaCroce])).toEqual([
            ['tutte', true],
            ['urgenti', false],
        ]);
    });
});

describe('la ricerca della barra', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    test('la visita parte dopo la pausa, una sola; il campo segue il server solo quando non si sta scrivendo', async () => {
        const dalServer = ref('');
        const visita = vi.fn();
        let ricerca!: ReturnType<typeof ricercaDellElenco>;
        mount(
            defineComponent({
                setup() {
                    ricerca = ricercaDellElenco(() => dalServer.value, visita);
                    return () => h('div');
                },
            }),
        );

        ricerca.scrivi('por');
        ricerca.scrivi('portone ');
        expect(visita).not.toHaveBeenCalled();
        dalServer.value = 'altro';
        await nextTick();
        expect(ricerca.testo.value).toBe('portone ');
        vi.advanceTimersByTime(300);
        expect(visita).toHaveBeenCalledTimes(1);
        expect(visita).toHaveBeenCalledWith('portone');

        dalServer.value = 'cancello';
        await nextTick();
        expect(ricerca.testo.value).toBe('cancello');
    });
});

describe('niente viola nei tre elenchi del portale (tappa 14)', () => {
    const radice = resolve(__dirname, '../..');
    const cartelle = ['components/portale/elenco', 'components/portale/bacheca', 'components/portale/segnalazioni', 'components/portale/agenda'];
    const file = [
        ...cartelle.flatMap((cartella) =>
            readdirSync(join(radice, cartella))
                .filter((nome) => nome.endsWith('.vue'))
                .map((nome) => `${cartella}/${nome}`),
        ),
        'pages/portale/bacheca/Bacheca.vue',
        'pages/portale/bacheca/Comunicazione.vue',
        'pages/portale/segnalazioni/Elenco.vue',
        'pages/portale/agenda/Agenda.vue',
        'lib/portale/bacheca.ts',
        'lib/portale/segnalazioni.ts',
        'lib/portale/agenda.ts',
        'lib/portale/elenco.ts',
    ];

    test.each(file)('%s', (percorso) => {
        const righe = readFileSync(join(radice, percorso), 'utf8')
            .split('\n')
            .map((riga, i) => (/\b(?:[a-z]+:)*(?:bg|text|border|ring|fill|stroke|from|to|via|outline|divide|shadow)-(?:violet|indigo|purple|fuchsia)-/.test(riga) ? `${i + 1}: ${riga.trim()}` : null))
            .filter(Boolean);
        expect(righe).toEqual([]);
    });
});
