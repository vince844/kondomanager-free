// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Backup e ripristino», nel cassetto di lato.
 *
 * - «Usare la pagina» spiega a schema le parti nuove: le card, «Crea backup» sotto le scelte con ciò che manca in rosso,
 *   l'impronta dentro «Altro», «Salva impostazioni» che si accende per il numero, «Imposta password» con la sua finestra (decisione 1044).
 * - In bianco e nero, niente carattere a spaziatura fissa, niente paragrafi lunghi, niente testo sotto i 12 px.
 * - Le frasi sui fatti portano nel sorgente la riga di codice che le prova (`<!-- prova: file:riga «testo» -->`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./BackupGuide.vue')).default;
const sorgente = leggi('resources/js/components/guides/BackupGuide.vue');
const visibile = sorgente.replace(/<!--[\s\S]*?-->/g, ' ');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri() {
    w = mount(Guida, { attachTo: document.body, props: { open: true } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

describe('la guida di «Backup e ripristino»', () => {
    test('il titolo con il nome nuovo della pagina; le tre schede di prima ci sono ancora', async () => {
        const t = await apri();
        expect(t).toContain('Guida: backup e ripristino');
        for (const scheda of ['Contenuto', 'Ripristino', 'Sicurezza', 'La descrizione', 'I due tipi', 'Che cosa c\'è nello zip']) {
            expect(t, scheda).toContain(scheda);
        }
    });

    test('«Usare la pagina»: dieci voci, nell\'ordine della pagina', async () => {
        await apri();
        const voci = [...document.body.querySelectorAll('[data-testid="guida-usare-la-pagina"] li')].map((li) => li.textContent!.replace(/\s+/g, ' ').trim());
        expect(voci.map((v) => v.split(':')[0])).toEqual([
            'Le card', '«Crea backup»', 'Mentre gira', '«Ripristina»', '«Scarica»', '«Altro»',
            '«Backup da conservare»', '«Salva impostazioni»', '«Imposta password»', '«Storia»',
        ]);
        expect(voci[1]).toContain('sotto le scelte');
        expect(voci[1]).toContain('in rosso');
        expect(voci[5]).toContain('copia l\'impronta SHA-256');
        expect(voci[7]).toContain('salva solo «Backup da conservare»');
        expect(voci[8]).toContain('«Salva la password» la salva subito');
    });

    test('dice dove sta l\'impronta adesso, con il nome della voce che ha a video', () => {
        expect(visibile).toContain('(«Altro», «Copia l\'impronta SHA-256»)');
        expect(leggi('resources/js/pages/impostazioni/impostazioniBackups.vue')).toContain('copia: "Copia l\'impronta SHA-256"');
    });

    test('l\'interruttore della protezione e la riga della password si chiamano come a video', () => {
        expect(visibile).toContain('«Cifra questo backup»');
        expect(visibile).toContain('«La password dei backup»');
        const lingua = leggi('lang/it/impostazioni.php');
        expect(lingua).toContain('\'backup_protect_toggle\' => \'Cifra questo backup con la password dei backup (AES-256)\'');
        expect(lingua).toContain('\'backup_password_setting_title\' => \'La password dei backup\'');
        // Le frasi sotto l'interruttore: senza la password dice dove si imposta; con la password che cosa fa acceso e spento.
        expect(lingua).toContain('\'backup_protect_no_password_hint\' => \'Prima imposta la password dei backup, in fondo alla pagina: si fa una volta sola e poi vale per tutti i backup.\'');
        expect(lingua).toContain('\'backup_protect_card_desc\' => \'Acceso: questo backup si apre solo con la password dei backup. Spento: resta senza password.\'');
        // Il pulsante sotto l'interruttore non c'è più: la password si imposta solo dalla riga in fondo.
        expect(visibile).not.toContain('sotto la protezione');
    });

    test('in bianco e nero, senza spaziatura fissa, frasi corte, niente testo sotto i 12 px', () => {
        expect(visibile).not.toMatch(/\b(?:bg|text|border|from|to)-(?:indigo|blue|amber|red|green|emerald|orange|violet|purple|rose)-/);
        expect(visibile).not.toMatch(/font-mono|<code\b/);
        const paragrafi = [...visibile.matchAll(/<(p|li)\b[^>]*>([\s\S]*?)<\/\1>/g)].map((m) => m[2].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim());
        expect(paragrafi.filter((p) => p.length > 170)).toEqual([]);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]|text-(?:xs|\[11px\])\b/);
        expect(visibile).not.toMatch(/\buppercase\b/);
    });

    test('si apre dall\'inizio, non sulle schede', () => {
        expect(sorgente).toMatch(/<SheetContent [^>]*@open-auto-focus\.prevent/);
    });

    test('ogni riga di prova c\'è', () => {
        const tutte = sorgente.match(/<!-- prova:/g) ?? [];
        const prove = [...sorgente.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(prove.length).toBe(11);
        expect(prove.length).toBe(tutte.length);
        const mancanti = prove.filter(([, file, riga, pezzo]) => !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(pezzo))
            .map(([, file, riga, pezzo]) => `${file}:${riga} «${pezzo}»`);
        expect(mancanti).toEqual([]);
    });
});
