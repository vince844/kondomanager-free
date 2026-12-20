// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le finestre dello studio hanno una forma sola (Coda 1070): il titolo della stessa misura, i pulsanti piccoli in fondo a destra, prima l'azione e poi
 * «Annulla» o «Chiudi», e nessun campo della data del browser.
 *
 * Restano fuori il gestionale e le assemblee dello studio, che hanno la loro grafica, le cartelle `user/` e le tabelle che nessuna pagina usa più.
 * Nelle `user/` dal 19/12/2026 ci sono le sette pagine dei moduli del condòmino nella forma dello studio (decisione 1547 (3)): non hanno finestre,
 * quindi la guardia non ha niente da guardare. Il portale dei condòmini (`components/portale/`, `pages/portale/`, anche le sue assemblee) è dentro dal 19/12/2026 (decisione 1547, gruppo E
 * della Coda 1070): le sue finestre hanno il titolo della misura comune, prima l'azione e poi «Annulla», e la scadenza del documento in «Benvenuto» è
 * il campo del giorno del programma (`CampoGiorno`).
 */

import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { ancoraVecchio, elencoVuoto } from '@/lib/cartelleAncoraVecchie';

const RADICE = join(__dirname);
// `assemblee/` è la cartella delle assemblee dello studio; quella del portale (`components/portale/assemblee/`, `pages/portale/assemblee/`) si guarda.
const FUORI = /(^|\/)(gestionale|(?<!portale\/)assemblee|user|ui)\/|DataTable(RowActions|Toolbar)\.vue$/;

function componenti(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return componenti(percorso);
        return nome.endsWith('.vue') ? [percorso] : [];
    });
}

const studio = componenti(RADICE)
    .map((percorso) => ({ file: relative(RADICE, percorso), sorgente: readFileSync(percorso, 'utf8') }))
    .filter(({ file }) => !FUORI.test(file))
    // Le cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
    .filter(({ file }) => !ancoraVecchio(file));
const finestre = studio.filter(({ sorgente }) => /<(Dialog(Scroll)?|AlertDialog)Content\b/.test(sorgente));

/**
 * Il visore delle foto del portale non è una finestra con il titolo: è la foto a tutto schermo sul nero, e il suo `DialogTitle` è il nome del file, piccolo e
 * bianco nella barra in alto, come nel visore degli allegati dello studio (`components/allegati/AllegatiRiquadro.vue`), che lo scrive in un `<p>`.
 */
const TITOLO_SUL_NERO = ['components/portale/segnalazioni/VisoreDelleFoto.vue'];

/** Le file di pulsanti in fondo alle finestre: il `div` con `FILA_PULSANTI` o `PULSANTI`, fino alla sua chiusura. */
function file(sorgente: string): string[] {
    return [...sorgente.matchAll(/^( *)<div[^>\n]*:class="\[?(?:FILA_PULSANTI|PULSANTI)\b[\s\S]*?^\1<\/div>/gm)].map((m) => m[0]);
}

describe('Le finestre dello studio (Coda 1070)', () => {
    // Le finestre da contare sono ancora quasi tutte nelle cartelle di prima: la soglia vale con l'elenco vuoto.
    test.skipIf(!elencoVuoto)('ci sono finestre da controllare, e le loro file di pulsanti', () => {
        expect(finestre.length).toBeGreaterThan(35);
        expect(finestre.flatMap(({ sorgente }) => file(sorgente)).length).toBeGreaterThan(30);
    });

    test('il titolo ha la misura comune', () => {
        const fuori = finestre.filter(({ file: nome }) => !TITOLO_SUL_NERO.includes(nome)).flatMap(({ file: nome, sorgente }) =>
            [...sorgente.matchAll(/<(?:Alert)?DialogTitle[^>]*class="([^"]*)"/g)].filter((m) => /(^|\s)(text-(\[\d|xs|sm|base|lg|xl|\dxl)|font-)/.test(m[1])).map((m) => `${nome}: ${m[1]}`));
        expect(fuori).toEqual([]);
    });

    test('prima l\'azione, poi «Annulla»', () => {
        const fuori = finestre.flatMap(({ file: nome, sorgente }) =>
            file(sorgente).filter((fila) => {
                const azione = fila.search(/PULSANTE_(SCURO|ROSSO|NERO)/);
                const chiaro = fila.search(/PULSANTE_CHIARO/);
                return azione !== -1 && chiaro !== -1 && chiaro < azione;
            }).map(() => nome));
        expect(fuori).toEqual([]);
    });

    test('nessun piede con i pulsanti grandi di prima', () => {
        const fuori = finestre.filter(({ sorgente }) => /<AlertDialogFooter|<DialogFooter[^>]*>\s*<(Button|AlertDialogCancel)/.test(sorgente)).map(({ file: nome }) => nome);
        expect(fuori).toEqual([]);
    });

    test('nessun campo della data del browser (`CampoGiorno` lo nomina soltanto, nel suo commento)', () => {
        const fuori = studio.filter(({ file: nome, sorgente }) => nome !== 'components/CampoGiorno.vue' && /<(?:Input|input)\b[^>]*type="(date|datetime-local)"/.test(sorgente)).map(({ file: nome }) => nome);
        expect(fuori).toEqual([]);
    });

    test('per eliminare, la domanda è «Eliminare …?» e il pulsante «Elimina»: mai «Sei sicuro di volere…» con «Continua»', () => {
        const senza = studio.flatMap(({ file: nome, sorgente }) =>
            [...sorgente.matchAll(/<ConfirmDialog\b(?:"[^"]*"|[^>"])*>/g)].filter((m) => /elimina/i.test(m[0]) && !/confirm-text="/.test(m[0])).map((m) => `${nome}: ${m[0].replace(/\s+/g, ' ').slice(0, 100)}`));
        expect(senza).toEqual([]);
        expect(studio.filter(({ sorgente }) => /title="[^"]*Sei sicuro/.test(sorgente)).map(({ file: nome }) => nome)).toEqual([]);
    });
});

describe('Le pagine del profilo hanno lo sfondo delle altre (Coda 1070)', () => {
    // Le vede anche il condòmino: il fondo passa per il telaio secondo chi entra, che lo dà ad AppLayout solo per lo studio.
    test.each(['Profile', 'Password', 'TwoFactor', 'Notifications', 'Appearance'].filter((nome) => !ancoraVecchio(`pages/settings/${nome}.vue`)))('%s', (nome) => {
        const pagina = studio.find(({ file: f }) => f === `pages/settings/${nome}.vue`);
        expect(pagina?.sorgente).toMatch(/<TelaioSecondoIlRuolo[^>]* sfondo="grigio"/);
    });

    test.skipIf(ancoraVecchio('pages/system/upgrade/Changelog.vue'))('anche «Novità della versione», che non ha il menu', () => {
        expect(studio.find(({ file: f }) => f === 'pages/system/upgrade/Changelog.vue')?.sorgente).toContain('min-h-screen bg-slate-50');
    });
});
