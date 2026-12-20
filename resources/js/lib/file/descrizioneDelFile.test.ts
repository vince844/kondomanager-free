// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { descrizioneDelFile, dimensioneDelFile, eUnaFoto, eUnFoglio, tipoDelFile } from './descrizioneDelFile';

const f = (name: string, size: number, type = '') => ({ name, size, type });

describe('la riga sotto il nome del file scelto', () => {
    test('il tipo dall\'estensione, la dimensione all\'italiana con la virgola', () => {
        expect(descrizioneDelFile(f('Preventivo_tetto.pdf', 245 * 1024, 'application/pdf'))).toBe('PDF · 245 KB');
        expect(descrizioneDelFile(f('Foto_infiltrazione.png', 1.2 * 1024 * 1024, 'image/png'))).toBe('PNG · 1,2 MB');
        expect(descrizioneDelFile(f('Scansione.PDF', 512))).toBe('PDF · 512 B');
    });

    test('le soglie: una cifra dopo la virgola sotto 10 KB e sotto 100 MB', () => {
        expect(dimensioneDelFile(8.4 * 1024)).toBe('8,4 KB');
        expect(dimensioneDelFile(12.6 * 1024)).toBe('13 KB');
        expect(dimensioneDelFile(150 * 1024 * 1024)).toBe('150 MB');
        expect(dimensioneDelFile(0)).toBe('0 B');
    });

    test('senza estensione il tipo viene dal MIME, e senza niente si legge «FILE»', () => {
        expect(tipoDelFile(f('foto', 1, 'image/jpeg'))).toBe('JPEG');
        expect(tipoDelFile(f('documento', 1))).toBe('FILE');
        expect(tipoDelFile(f('.nascosto', 1))).toBe('FILE');
    });

    test('le foto da mostrare in miniatura e i fogli di calcolo', () => {
        expect(eUnaFoto(f('a.JPG', 1))).toBe(true);
        expect(eUnaFoto(f('a', 1, 'image/webp'))).toBe(true);
        expect(eUnaFoto(f('a.heic', 1, 'image/heic'))).toBe(false);
        expect(eUnaFoto(f('a.pdf', 1, 'application/pdf'))).toBe(false);
        expect(eUnFoglio(f('Rate.xlsx', 1))).toBe(true);
    });
});
