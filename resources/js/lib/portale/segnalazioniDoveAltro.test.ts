// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il portale sotto il titolo con «Altro» (1.13.0-beta.6, Coda 1179, decisione 1601): con «Altro» e un testo si legge il testo di chi segnala («locale caldaia»), senza
 * testo niente come prima; le altre parti dicono la loro parola breve, e il testo di «Altro» non conta per loro.
 */

import { describe, expect, test, vi } from 'vitest';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

const { badgeDellaSegnalazione, doveBreve, testoDelSommario } = await import('./segnalazioni');

describe('doveBreve con «Altro»', () => {
    test('con il testo dice il testo, senza niente', () => {
        expect(doveBreve('altro', 'locale caldaia')).toBe('locale caldaia');
        expect(doveBreve('altro', '  ')).toBe('');
        expect(doveBreve('altro', null)).toBe('');
        expect(doveBreve('altro')).toBe('');
    });

    test('le altre parti dicono la loro e ignorano il testo', () => {
        expect(doveBreve('scale', 'locale caldaia')).toBe('portale.segnalazioni.dove_breve.scale');
        expect(doveBreve(null, 'locale caldaia')).toBe('');
    });
});

describe('il sommario e il badge', () => {
    const riga = { giorno: '2026-12-17', autore: null, mittente: 'Paolo Neri' };

    test('il sommario porta il testo di «Altro», e senza testo resta com\'era', () => {
        expect(testoDelSommario({ ...riga, dove: 'altro', dove_altro: 'locale caldaia' } as never, '2026-12-18')).toContain('· locale caldaia');
        expect(testoDelSommario({ ...riga, dove: 'altro', dove_altro: null } as never, '2026-12-18')).not.toContain('·  ');
        expect(testoDelSommario({ ...riga, dove: 'altro', dove_altro: null } as never, '2026-12-18').endsWith('·')).toBe(false);
    });

    test('il badge del luogo dice il testo con «Altro», e «Altro» senza testo', () => {
        const luogo = (dove_altro: string | null) => badgeDellaSegnalazione({ stato: 'aperta', priorita: 'media', dove: 'altro', dove_altro } as never).find((b) => b.chiave === 'dove')!.testo;
        expect(luogo('locale caldaia')).toBe('locale caldaia');
        expect(luogo(null)).toBe('portale.segnalazioni.dove.altro');
    });

    test('il testo lungo nel badge si tronca con i puntini, e il testo intero sta nel title', () => {
        const lungo = 'locale tecnico del riscaldamento centralizzato, piano interr';
        expect(lungo).toHaveLength(60);
        const b = badgeDellaSegnalazione({ stato: 'aperta', priorita: 'media', dove: 'altro', dove_altro: lungo } as never).find((v) => v.chiave === 'dove')!;
        expect(b.testo).toBe(lungo);
        expect(b.titolo).toBe(lungo);
        expect(b.classi).toMatch(/max-w-\[/);
        const altre = badgeDellaSegnalazione({ stato: 'aperta', priorita: 'media', dove: 'scale', dove_altro: null } as never).find((v) => v.chiave === 'dove')!;
        expect(altre.titolo).toBeUndefined();
    });
});
