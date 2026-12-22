// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole della Casa (compito 1, fase 1): `resources/js/lib/portale/casa.ts` esporta
 * - `tonoDelDaFare(tipo)`: `rata` → `attenzione`, `delega` → `assemblea`, `conferma` → `informazione`, `verbale` → `positivo`;
 * - `classiDelTonoDelDaFare(tono)`: le classi dell'icona quadrata di una cosa da fare (sfondo, bordo, testo, con `dark:`);
 * - `disposizioneDelDaFare(daFare)`: il bonifico della parte scura, le righe in vista e le altre (decisione 1658);
 * - `tonoDellaComunicazione(stato)`: `da_confermare` → `attenzione` (l'ambra di «da confermare», dalla tappa 14), `da_leggere` → `informazione`,
 *   `letta` → `neutro`;
 * - `tonoDellaSegnalazione(stato)`: `aperta` → `informazione` (l'azzurro della bozza delle segnalazioni, dal compito 5),
 *   `in_lavorazione` → `attenzione`, `chiusa` → `positivo`;
 * - `classiDelBadge(tono)`: le classi del `Badge` per tono (con `dark:`);
 * - `classiDelTesto(tono)`: il solo colore del testo per tono (con `dark:`), per ciò che è colorato senza essere un badge;
 *   il mese di `DataDelCalendario` è `classiDelMeseDelCalendario()`, in ardesia.
 * - Dalla tappa 14 (decisione 1515, scelta D15) nel portale non c'è viola: `assemblea` ha l'azzurro di `informazione` (lo stesso di
 *   «Da leggere» e di «Convocata»); il numero pieno della barra, il mese del calendario e lo stato vuoto sono in ardesia.
 * - Le linguette della Casa (tappa 14, Casa G): `linguetteVisibili(numeri)` toglie quelle senza permesso (`null`), `linguettaIniziale(numeri)` dà
 *   la prima con un numero più di zero, con tutte a zero «Bacheca» (scelta D2), e `numeroInEvidenza` colora solo il numero della bacheca.
 *
 * I toni sono sei: `attenzione`, `assemblea` (le assemblee, nell'azzurro di `informazione` dalla tappa 14), `informazione`, `positivo`,
 * `neutro`, e dal giro di correzioni 1 `avviso`, l'arancio di «Da rivedere» e del motivo di una segnalazione non accolta
 * (la bozza di «La mia posizione», scena 3: diverso dall'ambra di «Da pagare» e di «Pagata in parte»). Questo file è l'unico punto dove i colori della Casa sono scritti: nei `.vue` del portale non ce ne sono
 * (`tests/Feature/PortalePosizione/PortaleCorrezioni1Test.php`).
 */

import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { casaDelCaso } from './casiDiProva';
import type { CosaDaFare } from '@/types/portale';
import {
    allegatiDellaComunicazione,
    classiDelBadge,
    classiDelMeseDelCalendario,
    classiDelNumero,
    classiDelNumeroPieno,
    classiDelTesto,
    classiDelloStatoSulNero,
    classiDelTonoDelDaFare,
    disposizioneDelDaFare,
    LINGUETTE_DELLA_CASA,
    linguettaIniziale,
    linguetteVisibili,
    numeroInEvidenza,
    statoDelBonifico,
    tonoDelDaFare,
    tonoDellaComunicazione,
    tonoDellaSegnalazione,
} from './casa';

const TONI = ['attenzione', 'assemblea', 'informazione', 'positivo', 'neutro', 'avviso'] as const;
const classi = (testo: string) => testo.split(/\s+/).filter(Boolean);

describe('il tono di una cosa da fare', () => {
    test('ogni tipo ha il suo tono', () => {
        expect(tonoDelDaFare('rata')).toBe('attenzione');
        expect(tonoDelDaFare('delega')).toBe('assemblea');
        expect(tonoDelDaFare('conferma')).toBe('informazione');
        expect(tonoDelDaFare('verbale')).toBe('positivo');
    });

    test('l\'icona quadrata ha sfondo, bordo e testo nei due temi, diversi per tono', () => {
        const viste = new Set<string>();
        for (const tono of ['attenzione', 'informazione', 'positivo'] as const) {
            const c = classi(classiDelTonoDelDaFare(tono));

            expect(c.some((x) => x.startsWith('bg-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('border-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('text-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('dark:bg-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('dark:text-')), tono).toBe(true);
            expect(viste.has(classiDelTonoDelDaFare(tono))).toBe(false);
            viste.add(classiDelTonoDelDaFare(tono));
        }
    });

    test('la delega ha l\'azzurro delle assemblee, lo stesso di «Da leggere»: niente viola (decisione 1515)', () => {
        expect(classiDelTonoDelDaFare('assemblea')).toBe(classiDelTonoDelDaFare('informazione'));
        expect(classiDelTonoDelDaFare('assemblea')).toMatch(/\bsky-/);
    });
});

describe('il biglietto: il bonifico, le righe in vista e le altre (decisione 1658)', () => {
    const cosa = (dati: Partial<CosaDaFare> & { id: string }): CosaDaFare => ({
        tipo: 'conferma', palazzo: null, titolo: dati.id, testo: '', importo: null, stato: null, giorno: null, azioni: [], ...dati,
    });
    const id = (cose: CosaDaFare[]) => cose.map((c) => c.id);

    test('con cinque cose: il primo bonifico nella parte scura, due righe, e due che si aprono dopo', () => {
        const d = disposizioneDelDaFare(casaDelCaso('scaduto').da_fare);

        expect(d.bonifico!.id).toBe('rata-990200');
        expect(id(d.righe)).toEqual(['rata-990203', 'rata-990204']);
        expect(id(d.altre)).toEqual(['conferma-991012', 'verbale-990803']);
    });

    test('solo un bonifico: nessuna riga; niente da fare: niente', () => {
        const solo = disposizioneDelDaFare([cosa({ id: 'b', tipo: 'rata', importo: 9625 })]);
        expect([solo.bonifico!.id, solo.righe, solo.altre]).toEqual(['b', [], []]);
        expect(disposizioneDelDaFare([])).toEqual({ bonifico: null, righe: [], altre: [] });
    });

    test('senza un bonifico le righe in vista sono tre', () => {
        const d = disposizioneDelDaFare(['a', 'b', 'c', 'd'].map((x) => cosa({ id: x })));
        expect(d.bonifico).toBeNull();
        expect(id(d.righe)).toEqual(['a', 'b', 'c']);
        expect(id(d.altre)).toEqual(['d']);
    });

    test('«Il tuo credito paga la rata» non ha una cifra: è una riga, e nella parte scura va il bonifico che viene dopo', () => {
        const d = disposizioneDelDaFare([cosa({ id: 'credito', tipo: 'rata' }), cosa({ id: 'zero', tipo: 'rata', importo: 0 }), cosa({ id: 'bonifico', tipo: 'rata', importo: 20000 })]);
        expect(d.bonifico!.id).toBe('bonifico');
        expect(id(d.righe)).toEqual(['credito', 'zero']);
    });

    test('non cambia l\'elenco che riceve', () => {
        const daFare = casaDelCaso('tutti').da_fare;
        const prima = JSON.parse(JSON.stringify(daFare));
        disposizioneDelDaFare(daFare);
        expect(daFare).toEqual(prima);
    });

    test('nella parte scura lo stato si scrive se è scaduta o da rivedere; «Da pagare» lo dice già il titolo', () => {
        expect(statoDelBonifico(cosa({ id: 'a', stato: 'scaduta', giorno: '2026-01-05' }))?.tono).toBe('critico');
        expect(statoDelBonifico(cosa({ id: 'a', stato: 'da_rivedere' }))?.tono).toBe('avviso');
        expect(statoDelBonifico(cosa({ id: 'a', stato: 'da_pagare', giorno: '2026-01-31' }))).toBeNull();
        for (const tono of ['critico', 'avviso', 'attenzione', 'neutro'] as const) {
            expect(classiDelloStatoSulNero(tono), tono).toMatch(/^text-\w+-300 dark:text-\w+-(600|700)$/);
        }
    });
});

describe('i toni della bacheca e delle segnalazioni', () => {
    test('una comunicazione da confermare o da leggere è un\'informazione; una letta è neutra', () => {
        expect(tonoDellaComunicazione('da_confermare')).toBe('attenzione');
        expect(tonoDellaComunicazione('da_leggere')).toBe('informazione');
        expect(tonoDellaComunicazione('letta')).toBe('neutro');
    });

    test('una segnalazione aperta o in lavorazione chiede attenzione; una chiusa è a posto', () => {
        expect(tonoDellaSegnalazione('aperta')).toBe('informazione');
        expect(tonoDellaSegnalazione('in_lavorazione')).toBe('attenzione');
        expect(tonoDellaSegnalazione('chiusa')).toBe('positivo');
    });
});

describe('allegatiDellaComunicazione', () => {
    test('legge solo il campo numerico allegati e ignora dettaglio', () => {
        expect(allegatiDellaComunicazione({ allegati: 2 })).toBe(2);
        expect(allegatiDellaComunicazione({ allegati: 0 })).toBe(0);
        expect(allegatiDellaComunicazione({ allegati: null })).toBe(0);
        expect(allegatiDellaComunicazione({ allegati: undefined })).toBe(0);
        expect(allegatiDellaComunicazione({ dettaglio: '20/11 · 2 allegati' } as { allegati?: number | null; dettaglio: string })).toBe(0);
    });
});

describe('i colori dei badge e dei testi stanno in un posto solo', () => {
    test('ogni tono ha le classi del badge nei due temi, diverse per tono, e mai una pillola', () => {
        const viste = new Set<string>();
        for (const tono of TONI.filter((t) => t !== 'assemblea')) {
            const testo = classiDelBadge(tono);
            const c = classi(testo);

            expect(c.some((x) => x.startsWith('bg-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('text-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('dark:')), tono).toBe(true);
            expect(c).not.toContain('rounded-full');
            expect(viste.has(testo), tono).toBe(false);
            viste.add(testo);
        }
    });

    test('il badge «Convocata» e il numero di «Assemblee» hanno l\'azzurro di «Da leggere» (decisione 1515)', () => {
        expect(classiDelBadge('assemblea')).toBe(classiDelBadge('informazione'));
        expect(classiDelBadge('assemblea')).toMatch(/\bsky-/);
    });

    test('«Da rivedere» è arancio, non ambra: badge e testo (giro di correzioni 1)', () => {
        expect(classiDelBadge('avviso')).toMatch(/\borange-/);
        expect(classiDelTesto('avviso')).toMatch(/\borange-/);
        expect(classiDelBadge('avviso')).not.toMatch(/\bamber-/);
        expect(classiDelBadge('attenzione')).toMatch(/\bamber-/);
    });

    test('il colore del solo testo: un testo, nei due temi, senza sfondo né bordo', () => {
        const viste = new Set<string>();
        for (const tono of TONI.filter((t) => t !== 'assemblea')) {
            const c = classi(classiDelTesto(tono));

            expect(c.length, tono).toBeGreaterThan(0);
            expect(c.every((x) => x.startsWith('text-') || x.startsWith('dark:text-')), tono).toBe(true);
            expect(c.some((x) => x.startsWith('dark:text-')), tono).toBe(true);
            expect(viste.has(classiDelTesto(tono)), tono).toBe(false);
            viste.add(classiDelTesto(tono));
        }
        expect(classiDelTesto('assemblea')).toBe(classiDelTesto('informazione'));
    });

    test('nessun carattere a spaziatura fissa e nessuna scritta sotto i 12 pixel', () => {
        for (const tono of TONI) {
            for (const testo of [classiDelBadge(tono), classiDelTesto(tono)]) {
                expect(testo).not.toContain('font-mono');
                expect(testo).not.toMatch(/text-\[(?:\d|1[01])(?:\.\d+)?px\]/);
            }
        }
    });
});

describe('niente viola nella Casa (decisione 1515, scelta D15 della tappa 14)', () => {
    const VIETATI = /\b(?:violet|indigo|purple|fuchsia)-/;

    test('nessuna classe di questo file è viola, indaco, porpora o fucsia', () => {
        const tutte = [
            ...TONI.flatMap((tono) => [classiDelBadge(tono), classiDelTesto(tono), classiDelTonoDelDaFare(tono)]),
            classiDelNumeroPieno(),
            classiDelMeseDelCalendario(),
        ];

        expect(tutte.filter((testo) => VIETATI.test(testo))).toEqual([]);
    });

    // Lo stato vuoto non ha più colori suoi: è `VuotoNellaScheda`, grigio come nelle schede dello studio (decisione 1532).
    // Il numero pieno della barra del telefono è il nero del numero del menu (decisione 1543); il mese del calendario resta in ardesia nel tema chiaro,
    // e nel tema scuro è il grigio neutro dello studio (decisione 1547).
    test('il numero pieno è il nero del menu, il mese del calendario è in ardesia (grigio neutro nel tema scuro)', () => {
        expect(classiDelNumeroPieno()).toBe(classiDelNumero(1));
        expect(classiDelNumero(1)).toMatch(/\bbg-neutral-950\b/);
        expect(classiDelNumero(0)).toMatch(/\bbg-muted\b/);
        expect(classiDelMeseDelCalendario()).toMatch(/\bslate-/);
        expect(classi(classiDelMeseDelCalendario()).every((c) => /^(text-slate|dark:text-neutral)-\d{3}$/.test(c))).toBe(true);
    });

    test('nei file della Casa non c\'è nessuna di quelle classi', () => {
        const radice = join(__dirname, '..', '..');
        const cartella = join(radice, 'components', 'portale', 'casa');
        const file = [
            join(radice, 'pages', 'portale', 'Casa.vue'),
            join(__dirname, 'casa.ts'),
            ...readdirSync(cartella)
                .filter((nome) => /\.(vue|ts)$/.test(nome) && !nome.endsWith('.test.ts'))
                .map((nome) => join(cartella, nome)),
        ];

        expect(file.length).toBeGreaterThan(5);
        expect(file.filter((f) => VIETATI.test(readFileSync(f, 'utf8')))).toEqual([]);
    });
});

describe('le linguette della Casa (tappa 14, Casa G)', () => {
    const numeri = (bacheca: number | null, segnalazioni: number | null, agenda: number | null, documenti: number | null) => ({
        bacheca,
        segnalazioni,
        agenda,
        documenti,
    });

    test('quattro, in quest\'ordine', () => {
        expect([...LINGUETTE_DELLA_CASA]).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
    });

    test('senza il permesso la linguetta non c\'è (decisione 1493); lo zero invece c\'è', () => {
        expect(linguetteVisibili(numeri(0, 0, 0, 0))).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
        expect(linguetteVisibili(numeri(null, 2, 0, null))).toEqual(['segnalazioni', 'agenda']);
        expect(linguetteVisibili(numeri(null, null, null, null))).toEqual([]);
    });

    test('si apre la prima con un numero, nei cinque stati delle bozze', () => {
        // Stato 1: tutto pieno. Stato 2: niente segnalazioni. Stato 3: bacheca a zero. Stato 4: come l'1. Stato 5: solo l'agenda.
        expect(linguettaIniziale(numeri(4, 2, 3, 1))).toBe('bacheca');
        expect(linguettaIniziale(numeri(4, 0, 3, 1))).toBe('bacheca');
        expect(linguettaIniziale(numeri(0, 2, 3, 1))).toBe('segnalazioni');
        expect(linguettaIniziale(numeri(3, 2, 3, 1))).toBe('bacheca');
        expect(linguettaIniziale(numeri(0, 0, 3, 0))).toBe('agenda');
        expect(linguettaIniziale(numeri(0, 0, 0, 2))).toBe('documenti');
    });

    test('con tutte a zero «Bacheca» (scelta D2); senza la bacheca la prima che c\'è; senza nessuna, nessuna', () => {
        expect(linguettaIniziale(numeri(0, 0, 0, 0))).toBe('bacheca');
        expect(linguettaIniziale(numeri(null, 0, 0, 0))).toBe('segnalazioni');
        expect(linguettaIniziale(numeri(null, null, 5, null))).toBe('agenda');
        expect(linguettaIniziale(numeri(null, null, null, null))).toBeNull();
    });

    test('solo il numero della bacheca, se più di zero, è in evidenza', () => {
        expect(numeroInEvidenza('bacheca', 3)).toBe(true);
        expect(numeroInEvidenza('bacheca', 0)).toBe(false);
        for (const chiave of ['segnalazioni', 'agenda', 'documenti'] as const) {
            expect(numeroInEvidenza(chiave, 7)).toBe(false);
        }
    });
});
