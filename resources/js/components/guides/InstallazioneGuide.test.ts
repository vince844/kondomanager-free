// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Questa installazione», nel cassetto di lato: la voce «L'ultimo avvio». Ogni frase porta, accanto nel sorgente, la
 * riga di codice che la prova (`<!-- prova: file:riga «testo» -->`): la riga c'è e contiene quel testo.
 */
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./InstallazioneGuide.vue')).default;

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const sorgenteGuida = leggi('resources/js/components/guides/InstallazioneGuide.vue');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri(open = true) {
    w = mount(Guida, { attachTo: document.body, props: { open } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

describe('la guida di «Questa installazione»', () => {
    test('aperta spiega l\'ultimo avvio; chiusa non c\'è', async () => {
        const t = await apri();
        for (const parte of ['Guida: questa installazione', 'L\'ultimo avvio', 'Che cosa dice', 'Se non riesce', 'Dove sta il diario', 'AVVIO FERMO al passo', '503']) {
            expect(t).toContain(parte);
        }
        w!.unmount();
        document.body.innerHTML = '';
        await apri(false);
        expect(document.body.querySelector('[data-testid="guida-installazione"]')).toBeNull();
    });

    test('ogni frase ha la riga di codice che la prova, e la riga c\'è', () => {
        const prove = [...sorgenteGuida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(prove.length).toBeGreaterThanOrEqual(4);
        const mancanti = prove.filter(([, file, riga, testo]) => {
            if (!existsSync(resolve(process.cwd(), file))) return true;

            return !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(testo);
        }).map(([, file, riga, testo]) => `${file}:${riga} «${testo}»`);
        expect(mancanti).toEqual([]);
        expect((sorgenteGuida.match(/<dd><!-- prova:/g) ?? []).length).toBe((sorgenteGuida.match(/<dd>/g) ?? []).length);
    });
});
