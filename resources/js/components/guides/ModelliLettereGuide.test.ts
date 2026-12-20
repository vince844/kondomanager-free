// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Modelli delle lettere», nel cassetto di lato. Nella grafica nuova (decisione 1049):
 * - «Usare la pagina» in cima, poi il testo del programma, la finestra della lettera, come si scrive un modello, il verbale dell'assemblea;
 * - quello che la pagina diceva in testa (la lettera copia il testo, e cambiare un modello non cambia le lettere già scritte) sta qui;
 * - in bianco e nero, frasi corte, si apre dall'inizio;
 * - ogni frase porta, accanto nel sorgente, la riga di codice che la prova (`<!-- prova: file:riga «testo» -->`): la riga c'è e contiene quel testo;
 * - ogni nome fra virgolette basse c'è a video, nella pagina, nei modelli del verbale o nei nomi dei tipi (commenti esclusi).
 */
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./ModelliLettereGuide.vue')).default;

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const senzaCommenti = (s: string) => s.replace(/<!--[\s\S]*?-->/g, ' ').replace(/\/\*[\s\S]*?\*\//g, ' ').replace(/(^|[^:'"`])\/\/.*$/gm, '$1 ');
const GUIDA = 'resources/js/components/guides/ModelliLettereGuide.vue';
const PAGINA = 'resources/js/pages/impostazioni/ModelliLettere.vue';
const sorgenteGuida = leggi(GUIDA);
/** Dove si leggono a video i nomi che la guida cita: la pagina, i modelli del verbale, le frasi dei modelli, i nomi dei tipi. */
const A_VIDEO = [PAGINA, 'resources/js/components/assemblee/verbale/ModelliDelVerbale.vue', 'resources/js/lib/gestionale/lettere/modelli.ts',
    'app/Services/Gestionale/Lettere/ModelliLettere.php'];

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri(open = true) {
    w = mount(Guida, { attachTo: document.body, props: { open } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

const voci = (sezione: string) => [...document.body.querySelectorAll(`[data-testid="${sezione}"] li`)].map((li) => li.textContent!.replace(/\s+/g, ' ').trim());

describe('la pagina ha «Guida»', () => {
    test('il pulsante nero apre la guida, e la pagina non ha più la frase in testa', () => {
        const pagina = leggi(PAGINA);
        expect(pagina).toMatch(/<button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">/);
        expect(pagina).toMatch(/<ModelliLettereGuide v-model:open="mostraGuida" \/>/);
        expect(pagina).not.toContain('PageHeaderGuide');
        expect(pagina).not.toMatch(/\bFRASE_PAGINA\b/);
    });
});

describe('la guida di «Modelli delle lettere»', () => {
    test('aperta mostra le sue cinque parti; chiusa non c\'è', async () => {
        const t = await apri();
        for (const parte of ['Guida: modelli delle lettere', 'Usare la pagina', 'Il testo del programma', 'Nella finestra della lettera', 'Scrivere un modello', 'Il verbale dell\'assemblea']) {
            expect(t).toContain(parte);
        }
        w!.unmount();
        document.body.innerHTML = '';
        await apri(false);
        expect(document.body.querySelector('[data-testid="guida-modelli-lettere"]')).toBeNull();
    });

    test('«Usare la pagina»: le card, le schede, il filtro, «Nuovo modello», i pulsanti di ogni modello, chi li cambia', async () => {
        await apri();
        const v = voci('guida-usare-la-pagina');
        expect(v.map((x) => x.split(':')[0])).toEqual(['Le card', 'Le schede', 'Il filtro', '«Nuovo modello» apre la finestra con il tipo della scheda.', 'Su ogni modello',
            'I modelli li crea e li cambia chi gestisce le impostazioni di stampa. Gli altri li vedono e basta, senza «Stampe» in alto.']);
        expect(v[0]).toContain('«Modelli dello studio», lettere e verbale insieme');
    });

    test('quello che la pagina diceva in testa: il modello riempie il testo, la lettera lo copia, cambiarlo dopo non cambia le lettere già scritte', async () => {
        await apri();
        const t = voci('guida-nella-lettera').join(' ');
        expect(t).toContain('Il modello riempie il testo, che resta modificabile per quell\'invio.');
        expect(t).toContain('La lettera copia il testo: cambiare o eliminare un modello dopo non cambia le lettere già scritte.');
        expect(t).toContain('la finestra parte dal testo del programma e lo dice');
    });

    test('scrivere un modello: «Vale per», il nome unico, il tipo che non cambia, il clic sui campi, i campi dell\'email dei fogli', async () => {
        await apri();
        const t = voci('guida-scrivere-un-modello').join(' ');
        for (const pezzo of ['«Tutti i condomini», o uno solo', 'senza badare alle maiuscole', 'duplicalo, e nella copia scegli l\'altro tipo', 'Un clic su un campo lo mette nel testo, dove c\'è il cursore',
            '[nome], [condominio] ed [esercizio]', 'Maria Bianchi', '5000 caratteri']) {
            expect(t).toContain(pezzo);
        }
    });

    test('in bianco e nero, frasi corte, niente spaziatura fissa né testo sotto i 12 px; si apre dall\'inizio', () => {
        const visibile = sorgenteGuida.replace(/<!--[\s\S]*?-->/g, '').replace(/<script[\s\S]*?<\/script>/, '');
        expect(visibile).not.toMatch(/\b(?:bg|text|border|from|to)-(?:sky|indigo|blue|amber|red|green|emerald|orange|violet|purple|rose)-/);
        expect(visibile).not.toMatch(/font-mono|<code\b/);
        const frasi = [...visibile.matchAll(/<(p|li)\b[^>]*>([\s\S]*?)<\/\1>/g)].map((m) => m[2].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim());
        expect(frasi.length).toBeGreaterThanOrEqual(25);
        expect(frasi.filter((f) => f.length > 170)).toEqual([]);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]|text-xs\b/);
        expect(visibile).not.toMatch(/\buppercase\b/);
        expect(sorgenteGuida).toMatch(/<SheetContent [^>]*@open-auto-focus\.prevent/);
    });

    test('ogni frase ha la riga di codice che la prova, con il numero, e la riga c\'è', () => {
        const righe = sorgenteGuida.match(/<li class="flex gap-2">/g) ?? [];
        const prove = [...sorgenteGuida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(righe.length).toBeGreaterThanOrEqual(25);
        expect(prove.length).toBe(righe.length);
        const mancanti = prove.filter(([, file, riga, testo]) => !existsSync(resolve(process.cwd(), file))
            || !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(testo)).map(([, f, r, t]) => `${f}:${r} «${t}»`);
        expect(mancanti).toEqual([]);
    });

    test('ogni nome fra virgolette basse c\'è a video, nella pagina, nei modelli del verbale o nei nomi dei tipi', async () => {
        const t = await apri();
        const sorgenti = A_VIDEO.map((f) => senzaCommenti(leggi(f))).join('\n').replace(/\\'/g, '\'').replace(/\s+/g, ' ');
        const nomi = [...new Set([...t.matchAll(/«([^«»]+)»/g)].map((m) => m[1]))].filter((n) => !n.endsWith('…'));
        expect(nomi.length).toBeGreaterThan(12);
        expect(nomi.filter((n) => !sorgenti.includes(n))).toEqual([]);
    });
});
