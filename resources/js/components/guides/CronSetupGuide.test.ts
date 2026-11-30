// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Automazione cloud», nel cassetto di lato.
 *
 * - Spiega a schema che cosa fa il pianificatore, chi lo fa girare e le tre card in alto, con le parole della pagina.
 * - Parole semplici: niente «demone», «background», «cron jobs» o «scheduler» sciolti, niente paragrafi lunghi, niente testo sotto i 12 px.
 * - Le frasi sui fatti portano nel sorgente la riga di codice che le prova (`<!-- prova: file:riga «testo» -->`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');

/** Le traduzioni vere del file italiano, per la sezione che viene da lì. */
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => {
        const nome = chiave.split('.').pop()!;
        const trovata = new RegExp(`'${nome}' => '((?:[^'\\\\]|\\\\.)*)'`).exec(readFileSync(resolve(process.cwd(), 'lang/it/impostazioni.php'), 'utf8'));

        return trovata ? trovata[1].replace(/\\'/g, '\'') : chiave;
    },
}));

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./CronSetupGuide.vue')).default;
const sorgente = leggi('resources/js/components/guides/CronSetupGuide.vue');
const visibile = sorgente.replace(/<!--[\s\S]*?-->/g, ' ');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri() {
    w = mount(Guida, { attachTo: document.body, props: { open: true } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

describe('la guida di «Automazione cloud»', () => {
    test('le tre sezioni a schema: che cosa fa, chi lo fa girare, le card', async () => {
        const t = await apri();
        for (const parte of ['Guida: automazione cloud', 'Che cosa fa il pianificatore', 'Chi lo fa girare', 'Le tre card in alto', 'Come si imposta']) {
            expect(t).toContain(parte);
        }
        const voci = [...document.body.querySelectorAll('[data-testid="che-cosa-fa"] li')].map((li) => li.textContent!.trim());
        expect(voci.length).toBe(5);
        expect(voci).toContain('Pubblica le comunicazioni programmate');
        for (const parte of ['con il cron del server', 'con cron-job.org', 'con il pianificatore interno', 'Pianificatore', 'Lavori in attesa', 'Email ferme', '10 minuti', '15 minuti', '3 giorni']) {
            expect(t, parte).toContain(parte);
        }
    });

    test('parole semplici, niente paragrafi lunghi, niente testo sotto i 12 px', () => {
        // Il nome dell'interruttore della pagina e il menu di cPanel si citano come sono scritti a video.
        const senzaNomi = visibile.replace(/«Abilita scheduler esterno»/g, ' ').replace(/«Cron jobs»/g, ' ');
        expect(senzaNomi).not.toMatch(/\bdemone\b|background|scheduler\b|cron jobs?\b|mutex/i);
        const paragrafi = [...visibile.matchAll(/<p\b[^>]*>([\s\S]*?)<\/p>/g)].map((m) => m[1].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim());
        expect(paragrafi.filter((p) => p.length > 170)).toEqual([]);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('non indica più cose che la pagina non ha', () => {
        expect(visibile).not.toContain('Processo Cron');
    });

    test('ogni riga di prova c\'è', () => {
        const tutte = sorgente.match(/<!-- prova:/g) ?? [];
        const prove = [...sorgente.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(prove.length).toBeGreaterThanOrEqual(10);
        expect(prove.length).toBe(tutte.length);
        const mancanti = prove.filter(([, file, riga, pezzo]) => !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(pezzo))
            .map(([, file, riga, pezzo]) => `${file}:${riga} «${pezzo}»`);
        expect(mancanti).toEqual([]);
    });
});
