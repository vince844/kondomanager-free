// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida delle email ferme: la finestra «Email ferme» ha «Guida», che apre questa guida nel cassetto.
 *
 * - Aperta mostra le sue parti e le regole; chiusa non c'è.
 * - Ogni frase con una prova porta, accanto nel sorgente, la riga di codice che la prova (`<!-- prova: file:riga «testo» -->`): la riga c'è e contiene quel testo.
 * - A schema: nessuna voce è un paragrafo lungo, e niente scritte sotto i 12 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const GUIDA = 'resources/js/components/guides/EmailFermeGuide.vue';

describe('La guida delle email ferme', () => {
    let w: VueWrapper | null = null;
    afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });
    async function apri(open = true) {
        const Guida = (await import('./EmailFermeGuide.vue')).default;
        w = mount(Guida, { attachTo: document.body, props: { open } });
        await flushPromises();
        return (document.body.textContent ?? '').replace(/\s+/g, ' ');
    }

    test('la finestra ha «Guida», che apre questa guida', () => {
        const s = leggi('resources/js/components/coda/EmailFermeDialog.vue');
        expect(s).toContain('@click="guida = true"');
        expect(s).toContain('<EmailFermeGuide v-model:open="guida" />');
    });

    test('aperta mostra le sue parti e le regole; chiusa non c\'è', async () => {
        const t = await apri();
        for (const parte of ['Come funziona', 'Chi decide', 'Casi', 'Nel registro degli invii']) expect(t, parte).toContain(parte);
        for (const regola of ['più di 3 giorni', 'tutte spuntate', 'Finché nessuno decide, non parte niente', 'parte sempre, con la data dell\'accesso',
            'Ferma dal 30/11: decidi nell\'Action inbox', 'senza casella']) expect(t, regola).toContain(regola);
        w!.unmount();
        document.body.innerHTML = '';
        expect(await apri(false)).not.toContain('Come funziona');
    });

    test('ogni prova punta a una riga che c\'è e contiene il testo', () => {
        const prove = [...leggi(GUIDA).matchAll(/<!-- prova: ([^:]+):(\d+) «(.+?)» -->/g)];
        expect(prove.length).toBeGreaterThanOrEqual(10);
        for (const [, file, riga, testo] of prove) {
            const linea = leggi(file).split('\n')[Number(riga) - 1] ?? '';
            expect(linea, `${file}:${riga}`).toContain(testo);
        }
    });

    test('a schema: niente paragrafi lunghi, niente sotto i 12 pixel', () => {
        const s = leggi(GUIDA).replace(/<!--[\s\S]*?-->/g, '');
        expect(s).not.toMatch(/text-\[(?:8|9|10|11)px\]/);
        for (const [, voce] of s.matchAll(/<(?:span|dd|p)[^>]*>([^<]{40,})</g)) expect(voce.length, voce).toBeLessThanOrEqual(220);
    });
});
