// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Questa installazione», nel cassetto di lato. Nella grafica nuova (decisione 1048):
 * - c'è sempre, non più solo nel contenitore: «Usare la pagina» in cima, poi dove si accendono le funzioni, poi l'ultimo avvio;
 * - le variabili stanno qui e non sulla pagina, una per funzione, in grassetto e non nel carattere a spaziatura fissa;
 * - in bianco e nero, frasi corte, si apre dall'inizio;
 * - ogni frase porta, accanto nel sorgente, la riga di codice che la prova (`<!-- prova: file:riga «testo» -->`): la riga c'è e contiene quel testo;
 * - ogni nome fra virgolette basse c'è a video, nella pagina o nell'elenco delle impostazioni (commenti esclusi).
 */
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./InstallazioneGuide.vue')).default;

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const senzaCommenti = (s: string) => s.replace(/<!--[\s\S]*?-->/g, ' ').replace(/\/\*[\s\S]*?\*\//g, ' ').replace(/(^|[^:'"`])\/\/.*$/gm, '$1 ');
const GUIDA = 'resources/js/components/guides/InstallazioneGuide.vue';
const PAGINA = 'resources/js/pages/impostazioni/impostazioniInstallazione.vue';
const sorgenteGuida = leggi(GUIDA);
/** Dove si leggono a video i nomi che la guida cita: la pagina, l'elenco delle impostazioni e i suoi titoli, il registro del contenitore. */
const A_VIDEO = [PAGINA, 'lang/it/impostazioni.php', 'docker/production/avvio.sh'];

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri(open = true) {
    w = mount(Guida, { attachTo: document.body, props: { open } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

const voci = (sezione: string) => [...document.body.querySelectorAll(`[data-testid="${sezione}"] li`)].map((li) => li.textContent!.replace(/\s+/g, ' ').trim());

describe('la pagina ha sempre «Guida»', () => {
    test('il pulsante non dipende più dall\'ultimo avvio', () => {
        const pagina = leggi(PAGINA);
        expect(pagina).toMatch(/<button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">/);
        expect(pagina).toMatch(/<InstallazioneGuide v-model:open="mostraGuida" \/>/);
        expect(pagina).not.toContain('has-text-guide');
    });
});

describe('la guida di «Questa installazione»', () => {
    test('aperta mostra le sue tre parti; chiusa non c\'è', async () => {
        const t = await apri();
        for (const parte of ['Guida: questa installazione', 'Usare la pagina', 'Dove si accendono le funzioni', 'L\'ultimo avvio', 'AVVIO FERMO al passo', '503', 'storage/logs/avvio.json']) {
            expect(t).toContain(parte);
        }
        w!.unmount();
        document.body.innerHTML = '';
        await apri(false);
        expect(document.body.querySelector('[data-testid="guida-installazione"]')).toBeNull();
    });

    test('«Usare la pagina»: le card, i condomini con i dimostrativi nel tetto, lo spazio, i documenti, le funzioni, il piano', async () => {
        await apri();
        const v = voci('guida-usare-la-pagina');
        expect(v.map((x) => x.split(':')[0])).toEqual(['Le card', '«Condomini»', '«Spazio dei documenti»', 'Lo spazio si mostra e basta', '«Dove stanno i documenti»', 'Le funzioni', '«Gestisci il tuo piano» c\'è solo se chi ospita l\'installazione ha dato l\'indirizzo della sua area clienti.']);
        expect(v[1]).toContain('I dimostrativi sono accanto e contano nel tetto');
        expect(v[5]).toContain('«Accesa» in verde, «Spenta» in grigio');
    });

    test('dove si accendono le funzioni: una variabile per funzione, con i nomi della pagina', async () => {
        await apri();
        const t = voci('guida-dove-si-accendono').join(' ');
        for (const variabile of ['INSTALLER_ENABLED=true', 'CONTROLLO_VERSIONE_NUOVA=true', 'PIANIFICATORE_DELL_INSTALLAZIONE=1', 'BACKUP_ENABLED=false', 'DOCUMENTI_DISK=s3', 'POSTA_DELL_INSTALLAZIONE=1', 'LIMITE_CONDOMINI', 'LIMITE_SPAZIO_MB', 'GESTIONE_PIANO_URL']) {
            expect(t).toContain(variabile);
        }
        // Ogni funzione della pagina ha la sua voce, con il nome della pagina.
        const pagina = leggi(PAGINA);
        const nomi = [...pagina.matchAll(/nome: '((?:[^'\\]|\\.)+)'/g)].map((m) => m[1].replace(/\\'/g, '\''));
        expect(nomi).toHaveLength(7);
        for (const nome of nomi) expect(t).toContain(`«${nome}»`);
        // cron-job.org non ha una variabile: si accende dalla sua pagina.
        expect(t).toContain('l\'interruttore in «Automazione cloud»');
    });

    test('in bianco e nero, frasi corte, niente spaziatura fissa né testo sotto i 12 px; si apre dall\'inizio', () => {
        const visibile = sorgenteGuida.replace(/<!--[\s\S]*?-->/g, '').replace(/<script[\s\S]*?<\/script>/, '');
        expect(visibile).not.toMatch(/\b(?:bg|text|border|from|to)-(?:sky|indigo|blue|amber|red|green|emerald|orange|violet|purple|rose)-/);
        expect(visibile).not.toMatch(/font-mono|<code\b/);
        const frasi = [...visibile.matchAll(/<(p|li)\b[^>]*>([\s\S]*?)<\/\1>/g)].map((m) => m[2].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim());
        expect(frasi.length).toBeGreaterThanOrEqual(20);
        expect(frasi.filter((f) => f.length > 170)).toEqual([]);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]|text-xs\b/);
        expect(visibile).not.toMatch(/\buppercase\b/);
        expect(sorgenteGuida).toMatch(/<SheetContent [^>]*@open-auto-focus\.prevent/);
    });

    test('ogni frase ha la riga di codice che la prova, con il numero, e la riga c\'è', () => {
        const righe = sorgenteGuida.match(/<li class="flex gap-2">/g) ?? [];
        const prove = [...sorgenteGuida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(righe.length).toBeGreaterThanOrEqual(20);
        expect(prove.length).toBe(righe.length);
        const mancanti = prove.filter(([, file, riga, testo]) => !existsSync(resolve(process.cwd(), file))
            || !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(testo)).map(([, f, r, t]) => `${f}:${r} «${t}»`);
        expect(mancanti).toEqual([]);
    });

    test('ogni nome fra virgolette basse c\'è a video, nella pagina o nell\'elenco delle impostazioni', async () => {
        const t = await apri();
        const sorgenti = A_VIDEO.map((f) => senzaCommenti(leggi(f))).join('\n').replace(/\\'/g, '\'').replace(/\s+/g, ' ');
        const nomi = [...new Set([...t.matchAll(/«([^«»]+)»/g)].map((m) => m[1]))].filter((n) => !n.endsWith('…'));
        expect(nomi.length).toBeGreaterThan(10);
        expect(nomi.filter((n) => !sorgenti.includes(n))).toEqual([]);
    });
});
