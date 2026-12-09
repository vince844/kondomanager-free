// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida a cassetto dell'elenco «Gestioni» (1.13.0-beta.2): la pagina aveva solo le card in alto, e «Aggancia al 2027» (decisione 1161) è una funzione
 * nuova del menu della riga.
 *
 * - La pagina ha «Guida» nell'intestazione, come le altre, e apre questa guida nel cassetto; aperta c'è, chiusa no.
 * - Tre schede (`Tabs`), ognuna con i titoli con l'icona: l'elenco, «Modifica» ed «Elimina» con i loro rifiuti, «Aggancia al 2027» con quando c'è, che
 *   cosa fa, che cosa non fa e il rifiuto.
 * - Ogni frase porta, accanto nel sorgente, la riga di codice che la prova (`<!-- prova: file:riga «testo» -->`): la riga c'è e contiene quel testo.
 * - Ogni nome fra virgolette basse c'è a video nella pagina, nel suo menu, nella scheda o nei messaggi del server (commenti esclusi).
 */
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

import GestioniGuide from './GestioniGuide.vue';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const senzaCommenti = (s: string) => s.replace(/<!--[\s\S]*?-->/g, ' ').replace(/\/\*[\s\S]*?\*\//g, ' ').replace(/(^|[^:'"`])\/\/.*$/gm, '$1 ');
const piatto = (t: string) => t.replace(/\s+/g, ' ').trim();
const PAGINA = 'resources/js/pages/gestionale/gestioni/GestioniList.vue';
const GUIDA = 'resources/js/components/guides/GestioniGuide.vue';
const MENU = 'resources/js/components/gestionale/gestioni/DataTableRowActions.vue';
const CONTROLLER = 'app/Http/Controllers/Gestionale/Gestioni/GestioneController.php';

const passa = { template: '<div><slot /></div>' };
const monta = () => mount(GestioniGuide as never, {
    props: { open: true } as never,
    global: {
        stubs: {
            Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
            Tabs: passa, TabsList: passa, TabsTrigger: passa,
            TabsContent: { props: ['value'], template: '<div :data-valore="value"><slot /></div>' },
        },
    },
});
const scheda = (w: ReturnType<typeof monta>, valore: string) => piatto(w.find(`[data-valore="${valore}"]`).text());

describe('l\'elenco delle gestioni ha «Guida»', () => {
    test('l\'intestazione ha «Guida», che apre la guida della pagina nel cassetto', () => {
        const pagina = leggi(PAGINA);
        expect(pagina).toMatch(/<PageHeaderGuide[\s\S]*?has-text-guide[\s\S]*?text-guide-title="Guida"[\s\S]*?@open-text-guide="mostraGuida = true"/);
        expect(pagina).toContain('import GestioniGuide from \'@/components/guides/GestioniGuide.vue\';');
        expect(pagina).toMatch(/<GestioniGuide v-model:open="mostraGuida" \/>/);
    });
});

describe('la guida delle gestioni', () => {
    let w: VueWrapper | null = null;
    afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

    test('aperta c\'è, chiusa no', async () => {
        for (const open of [true, false]) {
            w = mount(GestioniGuide, { attachTo: document.body, props: { open } });
            await flushPromises();
            expect(document.body.querySelector('[data-testid="guida-gestioni"]') !== null).toBe(open);
            w.unmount(); w = null; document.body.innerHTML = '';
        }
    });

    test('tre schede, ognuna con i titoli con l\'icona', () => {
        const m = monta();
        expect(m.findAll('[data-valore]').map((s) => s.attributes('data-valore'))).toEqual(['elenco', 'modifica', 'aggancio']);
        const titoli = m.findAll('h3');
        expect(titoli.length).toBeGreaterThanOrEqual(7);
        for (const h of titoli) expect(h.find('svg').exists(), h.text()).toBe(true);
        for (const s of m.findAll('[data-valore]')) expect(s.find('h3').exists(), s.attributes('data-valore')).toBe(true);
        m.unmount();
    });

    test('l\'elenco: che cosa mostra, il filtro e «Nuova gestione»', () => {
        const m = monta();
        const t = scheda(m, 'elenco');
        expect(t).toContain('Le gestioni dell\'esercizio scelto in alto. Una gestione su due anni compare in tutti e due.');
        expect(t).toContain('«Filtra per nome...» cerca nella denominazione.');
        // Coda 967: il periodo nell'esercizio della pagina, e dove la riga non ne ha uno le date della gestione.
        expect(t).toContain('«Inizio» e «Fine» dicono il periodo della gestione in quell\'esercizio');
        expect(t).toContain('Una straordinaria che in quell\'esercizio non ha un periodo mostra le date della gestione, in grigio, e la «i» accanto lo dice.');
        expect(t).toContain('Ordinando per «Inizio» o per «Fine» l\'elenco segue le date che vedi.');
        expect(t).toContain('«Nuova gestione» la crea nell\'esercizio della pagina, con nome, tipologia, date e note.');
        m.unmount();
    });

    test('più di una ordinaria (1180): la fattura, il wizard, la prima sempre, le altre con la spunta, i saldi dell\'importazione', () => {
        const m = monta();
        const t = scheda(m, 'elenco');
        expect(t).toContain('Più di una ordinaria');
        expect(t).toContain('un riscaldamento dal 01/10/2026 al 30/09/2027 accanto all\'ordinaria generale');
        expect(t).toContain('Una fattura propone l\'ordinaria che contiene la data del documento; se la data sta in più d\'una, o in nessuna, ti chiede di scegliere.');
        expect(t).toContain('All\'apertura del nuovo esercizio la prima ordinaria attiva continua sempre.');
        expect(t).toContain('Ogni altra ordinaria attiva è proposta come una straordinaria: spuntata se il suo periodo finisce dopo l\'anno vecchio, con il motivo, e la spunta si toglie.');
        expect(t).toContain('Le rate non emesse o non pagate restano sull\'anno vecchio.');
        expect(t).toContain('Un\'altra ordinaria che finisce con l\'anno vecchio, come una scala, la scegli tu: non è spuntata, e un controllo lo dice.');
        expect(t).toContain('il riscaldamento va dal 01/01/2027 al 30/09/2027');
        expect(t).toContain('I saldi di un\'importazione vanno sulla prima ordinaria attiva.');
        expect(m.findAll('[data-testid="piu-ordinarie"] li')).toHaveLength(7);
        m.unmount();
    });

    test('«Modifica» e «Elimina»: dove va la gestione salvata, e i tre perché per cui non si elimina', () => {
        const m = monta();
        const t = scheda(m, 'modifica');
        expect(t).toContain('Dalla pagina dell\'anno in corso o di un terminato, la gestione resta in quell\'anno.');
        expect(t).toContain('In un anno approvato o bloccato «Modifica» non c\'è, e il programma la rifiuta: le gestioni di quell\'anno non cambiano.');
        expect(t).not.toContain('salvando, la gestione entra anche nell\'anno in corso');
        // I tre rifiuti di `GestioneController::destroy`, ognuno con la sua riga.
        expect(t).toContain('Con rate emesse non si elimina: togli prima le rate dal piano rate.');
        expect(t).toContain('Con saldi iniziali non si elimina: il messaggio dice quanti sono e dove si tolgono.');
        expect(t).toContain('Con scritture contabili non si elimina: elimina prima i movimenti.');
        m.unmount();
    });

    test('«Aggancia al 2027»: quando c\'è, che cosa fa, che cosa non fa, il rifiuto', () => {
        const m = monta();
        const t = scheda(m, 'aggancio');
        for (const titolo of ['Quando c\'è', 'Che cosa fa', 'Che cosa non fa', 'Il rifiuto']) expect(t).toContain(titolo);
        // Quando c'è: dalla pagina di un anno che non è in corso, se dopo ce n'è uno in corso, per le gestioni che quello non ha.
        expect(t).toContain('Nel menu della riga, nella pagina di un anno che non è in corso: il 2026 terminato, approvato o bloccato.');
        expect(t).toContain('Solo se dopo c\'è un anno in corso: il 2027. Dalla pagina del 2027 non c\'è.');
        expect(t).toContain('Solo per le gestioni che il 2027 non ha: per le altre la voce non c\'è.');
        // Che cosa fa: l'aggancio, il periodo, la fotografia del 2026, le voci tecniche dell'ordinaria (1148 con la 1161).
        expect(t).toContain('La gestione prende i suoi giorni dentro il 2027, come al clic dell\'apertura: un riscaldamento fino al 30/09/2027 entra dal 01/01/2027 al 30/09/2027.');
        expect(t).toContain('Un\'ordinaria finita con il 2026 vale tutto il 2027, e il messaggio lo dice con le date.');
        expect(t).toContain('nel 2026 le sue voci restano con gli importi di oggi, anche se nel 2027 li cambi');
        // Coda 968: una straordinaria già finita entra senza un periodo, e la conferma lo dice prima del clic.
        expect(t).toContain('Una straordinaria già finita prima del 2027 (finita il 30/06/2026, per esempio) entra nel 2027 senza un periodo: nessuna data si inventa, e il messaggio dice quando è finita.');
        expect(t).toContain('La conferma lo dice già prima del clic, per una straordinaria che finisce prima dell\'inizio del 2027 o comincia dopo la sua fine.');
        expect(t).toContain('Un\'ordinaria riparte da € 0,00 nelle voci tecniche, come al clic dell\'apertura: il messaggio dice quali.');
        // Che cosa non fa.
        expect(t).toContain('Nome, date e riga della gestione nel 2026 non cambiano.');
        expect(t).toContain('Non crea il piano rate del 2027: lo crei tu da «Piani rate».');
        // Il rifiuto, con il messaggio del server.
        expect(t).toContain('il messaggio dice che è già nel 2027 e niente cambia.');
        expect(t).toContain('«Non c\'è un esercizio in corso dopo il 2026 a cui agganciare la gestione.»');
        m.unmount();
    });

    test('ogni frase ha la riga di codice che la prova, con il numero, e la riga c\'è', () => {
        const sorgente = leggi(GUIDA);
        const voci = sorgente.match(/<li class="flex gap-2">/g) ?? [];
        const prove = [...sorgente.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(voci.length).toBeGreaterThanOrEqual(15);
        expect(prove.length).toBe(voci.length);
        const mancanti = prove.filter(([, file, riga, testo]) => !existsSync(resolve(process.cwd(), file))
            || !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(testo)).map(([, f, r, t]) => `${f}:${r} «${t}»`);
        expect(mancanti).toEqual([]);
    });

    test('ogni nome fra virgolette basse c\'è a video nella pagina, nel menu, nella scheda o nei messaggi', () => {
        const m = monta();
        const t = piatto(m.text());
        m.unmount();
        const sorgenti = [PAGINA, MENU, CONTROLLER, 'resources/js/components/gestionale/gestioni/DataTableToolbar.vue', 'resources/js/components/gestionale/gestioni/columns.ts',
            'resources/js/lib/gestionale/gestioni/constants.ts', 'resources/js/pages/gestionale/gestioni/GestioniEdit.vue']
            .map((f) => senzaCommenti(leggi(f))).join('\n').replace(/\\'/g, '\'').replace(/\s+/g, ' ');
        // L'esempio della guida, e «Aggancia al 2027», il cui anno viene dal server: il menu lo compone con `aggancio.al`, che il server scrive «al 2027».
        const esempi = ['Rifacimento facciata', 'Aggancia al 2027'];
        const nomi = [...new Set([...t.matchAll(/«([^«»]+)»/g)].map((n) => n[1]))].filter((n) => !n.endsWith('.') && !esempi.includes(n));
        expect(nomi.length).toBeGreaterThan(5);
        expect(nomi.filter((n) => !sorgenti.includes(n))).toEqual([]);
        expect(sorgenti).toContain('Aggancia {{ aggancio?.al }}');
        expect(sorgenti).toContain('\'al\' => \'al \' . self::anni($inCorso)');
    });
});
