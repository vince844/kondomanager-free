// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della pagina delle commissioni e degli storni senza voce, nel cassetto, a schede: Che cos'è, Cambia, Togli, Fino a quando, Che cosa resta.
 *
 * - Aperta mostra l'intestazione, le cinque schede e la prima; chiusa non c'è.
 * - Le frasi delle schede dicono ciò che il server fa (la frase della nota, il rendiconto approvato, dove torna la riga).
 * - A schema: niente paragrafi lunghi, niente sotto i 12 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const GUIDA = 'resources/js/components/guides/CommissioniSenzaVoceGuide.vue';

describe('La guida delle commissioni senza voce', () => {
    let w: VueWrapper | null = null;
    afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });
    async function apri(open = true) {
        const Guida = (await import('./CommissioniSenzaVoceGuide.vue')).default;
        w = mount(Guida, { attachTo: document.body, props: { open } });
        await flushPromises();
        return (document.body.textContent ?? '').replace(/\s+/g, ' ');
    }

    test('aperta mostra le cinque schede e la prima; chiusa non c\'è', async () => {
        const t = await apri();
        for (const scheda of ['Che cos\'è', 'Cambia', 'Togli', 'Fino a quando', 'Che cosa resta']) expect(t, scheda).toContain(scheda);
        expect(t).toContain('Sotto: assegnate da qui');
        expect(t).toContain('Una commissione e il suo storno vanno insieme');
        w!.unmount();
        document.body.innerHTML = '';
        expect(await apri(false)).not.toContain('Sotto: assegnate da qui');
    });

    test('le schede dicono ciò che il server fa', () => {
        const s = leggi(GUIDA);
        const server = leggi('app/Services/Gestionale/CommissioniSenzaVoce.php');
        // La frase della nota ha la forma che il server scrive.
        expect(server).toContain("'Voce cambiata il '.$giorno.($chi ? ' da '.$chi : '').': era «'");
        expect(server).toContain("'Voce tolta il '.$giorno.($chi ? ' da '.$chi : '').': era «'");
        expect(s).toContain('«Voce cambiata il 14/11/2026 da Mario: era «Pulizie»»');
        // Il rendiconto approvato non ferma il gesto: la frase del server lo dice.
        expect(server).toContain('il documento approvato non cambia');
        expect(s).toContain('Il documento approvato non cambia');
        // Togli: la commissione sulle «Spese bancarie» di sistema, lo storno sul conto dell'originale.
        expect(server).toContain("->where('ruolo', 'spese_bancarie')->value('id'))");
        expect(server).toContain('private function contoDellOriginale');
        for (const t of ['Sulle «Spese bancarie» di sistema', 'Sul conto della registrazione stornata', 'Chiuso: la voce resta com\'è']) expect(s).toContain(t);
    });

    test('a schede, a schema: niente paragrafi lunghi, niente sotto i 12 pixel', () => {
        const s = leggi(GUIDA).replace(/<!--[\s\S]*?-->/g, '');
        expect(s.match(/<TabsTrigger /g)).toHaveLength(5);
        expect(s.match(/<TabsContent /g)).toHaveLength(5);
        expect(s).not.toMatch(/text-\[(?:8|9|10|11)px\]/);
        for (const [, voce] of s.matchAll(/<(?:span|li|p)[^>]*>([^<]{40,})</g)) expect(voce.length, voce).toBeLessThanOrEqual(140);
    });
});
