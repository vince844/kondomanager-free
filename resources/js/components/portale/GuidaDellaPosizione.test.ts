// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La guida a cassetto della pagina della posizione, a schede (1.13.0-beta.6, decisione 1630):
 * `resources/js/components/portale/GuidaDellaPosizione.vue`.
 *
 * Riceve `open` e chiede di chiudersi con `update:open`; il cassetto aperto è `[data-guida="posizione"]`. Sei schede (`[data-linguetta]`), una per
 * argomento: le cifre, pagare, il credito, a parte, le rate, i versamenti. Ogni scheda (`[data-scheda]`) ha le sue voci (`[data-voce]`), e ogni
 * voce a che cosa serve (`.serve`), una riga per caso con l'esempio (`[data-caso]`, `.casi.<caso>.caso` ed `.esempio`) e, dove serve, quando conta
 * (`.conta`). Gli esempi sono quelli di Tobia Cecchino: gli importi arrivano scritti in euro, con lo spazio non separabile dopo «€» (per questo
 * `\s`). La voce dei palazzi c'è solo con `piuPalazzi`. Niente testo sotto i 12 px, niente viola (decisione 1515).
 */

import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, test, vi } from 'vitest';

/** Le frasi chieste con `trans` e i valori dati: per controllare che nessun segnaposto resti scritto nella pagina. */
const chieste = vi.hoisted(() => new Map<string, Set<string>>());
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => {
        chieste.set(chiave, new Set(Object.keys(valori ?? {})));

        return valori ? `${chiave} ${JSON.stringify(valori)}` : chiave;
    },
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const GuidaDellaPosizione = (await import('./GuidaDellaPosizione.vue')).default;

const G = 'portale.guida.posizione';
const SCHEDE = ['cifre', 'pagare', 'credito', 'a_parte', 'rate', 'versamenti'];

// Le voci di ogni scheda, nell'ordine, con i loro casi.
const VOCI: Record<string, Record<string, string[]>> = {
    cifre: {
        resta: ['scaduto', 'prossima', 'conguaglio', 'niente'],
        credito: ['netto', 'in_parte', 'da_usare', 'niente'],
        versato: ['segnalato', 'compensazione'],
    },
    pagare: {
        bollettino: ['cifra', 'entro', 'dati', 'causale', 'vuoto'],
        righe: ['unita', 'tante', 'conto', 'poi'],
        segnala: ['finestra', 'spunte', 'una', 'dopo', 'tutte', 'rivedere'],
    },
    credito: {
        gestione: ['poco', 'tanto'],
        conto: ['parte', 'tutte', 'coperta'],
        richiesta: ['finestra', 'attesa', 'fatto', 'no'],
        studio: ['cifra', 'frase'],
        prima: ['parte', 'tutta'],
    },
    a_parte: {
        modulo: ['dove', 'conto', 'causale', 'cifra'],
        scadenze: ['insieme', 'sola'],
    },
    rate: {
        linea: ['pagata', 'parziale', 'scaduta', 'da_pagare', 'non_emessa'],
        giorno: ['testa', 'righe', 'frecce'],
        tutte: ['segnala', 'credito', 'rivedi', 'dettaglio', 'quote'],
    },
    versamenti: {
        elenco: ['bonifico', 'acconto', 'misto', 'compensazione', 'ricevuta'],
        mesi: [],
        estratto: [],
        manca: ['segnalato', 'non_segnalato', 'altro'],
    },
};

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const guida = () => document.body.querySelector('[data-guida="posizione"]') as HTMLElement | null;
const scheda = (chiave: string) => guida()!.querySelector(`[data-scheda="${chiave}"]`) as HTMLElement | null;
const testoDi = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ');

/** `lang/it/portale.php` riga per riga: «portale.guida.posizione.cifre.titolo» e la sua frase. */
function testiDelPortale(): Map<string, string> {
    const testi = new Map<string, string>();
    const strada = ['portale'];
    for (const riga of readFileSync('lang/it/portale.php', 'utf8').split('\n')) {
        const apre = /^\s*'([^']+)'\s*=>\s*\[\s*$/.exec(riga);
        const frase = /^\s*'([^']+)'\s*=>\s*(['"])(.*)\2,/.exec(riga);
        if (apre) strada.push(apre[1]);
        else if (frase) testi.set([...strada, frase[1]].join('.'), frase[3].replace(/\\'/g, "'"));
        else if (/^\s*\],/.test(riga)) strada.pop();
    }

    return testi;
}

async function apri(piuPalazzi = false) {
    w = mount(GuidaDellaPosizione, { props: { open: true, piuPalazzi } as never, attachTo: document.body });
    await aspetta();
}

// Le schede di reka si scelgono con il tasto sinistro premuto (mousedown), come col mouse vero.
async function scegli(chiave: string) {
    const linguetta = guida()!.querySelector(`[data-linguetta="${chiave}"]`) as HTMLElement;
    linguetta.dispatchEvent(new MouseEvent('mousedown', { button: 0, bubbles: true }));
    await aspetta();
}

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('GuidaDellaPosizione', () => {
    test("chiusa non c'è; aperta ha il titolo, la descrizione, «Chiudi» e la persona degli esempi", async () => {
        w = mount(GuidaDellaPosizione, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(guida()).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();

        const tutto = testoDi(guida());
        expect(tutto).toContain(`${G}.titolo`);
        expect(tutto).toContain(`${G}.descrizione`);
        expect(tutto).toContain('portale.guida.chiudi');
        const esempio = testoDi(guida()!.querySelector('[data-campo="esempio"]'));
        expect(esempio).toContain(`${G}.esempio`);
        expect(esempio).toMatch(/€\s521,11/);
        expect(esempio).toMatch(/€\s96,25/);
    });

    test("sei schede su una barra che scorre, nell'ordine; si apre sulla prima", async () => {
        await apri();

        const linguette = [...guida()!.querySelectorAll('[data-linguetta]')];
        expect(linguette.map((l) => l.getAttribute('data-linguetta'))).toEqual(SCHEDE);
        expect(linguette.map((l) => testoDi(l).trim())).toEqual(SCHEDE.map((s) => `${G}.schede.${s}`));
        expect(linguette[0].getAttribute('aria-selected')).toBe('true');
        const barra = guida()!.querySelector('[role="tablist"]')!;
        expect(barra.className).toContain('overflow-x-auto');
        expect(barra.getAttribute('aria-label')).toBe(`${G}.schede.etichetta`);
        // Le schede chiuse ci sono, nascoste e vuote: si riempiono quando si aprono.
        expect(scheda('cifre')!.querySelectorAll('[data-voce]').length).toBeGreaterThan(0);
        expect(scheda('pagare')!.hasAttribute('hidden')).toBe(true);
        expect(scheda('pagare')!.querySelectorAll('[data-voce]').length).toBe(0);
    });

    test.each(SCHEDE)('la scheda «%s» ha le sue voci, ognuna con a che cosa serve e i suoi casi', async (chiave) => {
        await apri();
        await scegli(chiave);

        const pannello = scheda(chiave)!;
        expect(pannello).not.toBeNull();
        const voci = [...pannello.querySelectorAll('[data-voce]')];
        expect(voci.map((v) => v.getAttribute('data-voce'))).toEqual(Object.keys(VOCI[chiave]));
        for (const voce of voci) {
            const nome = voce.getAttribute('data-voce')!;
            expect(testoDi(voce.querySelector('[data-campo="serve"]'))).toContain(`${G}.${chiave}.${nome}.serve`);
            expect([...voce.querySelectorAll('[data-caso]')].map((c) => c.getAttribute('data-caso'))).toEqual(VOCI[chiave][nome]);
        }
    });

    test('i titoli delle voci usano le parole della pagina dove la voce porta il nome di una sua parte', async () => {
        await apri();
        const titolo = (voce: string) => testoDi(guida()!.querySelector(`[data-voce="${voce}"] h3`));

        expect(titolo('resta')).toContain('portale.posizione.cifre.da_pagare');
        expect(titolo('credito')).toContain('portale.posizione.cifre.credito');
        expect(titolo('versato')).toContain('portale.posizione.cifre.versato {"anno":"2026"}');

        await scegli('pagare');
        expect(titolo('bollettino')).toContain('portale.posizione.da_pagare_adesso.titolo');
        expect(titolo('righe')).toContain('portale.posizione.da_pagare_adesso.che_cosa_paghi');
        expect(titolo('segnala')).toContain('portale.bonifico.titolo');

        await scegli('rate');
        expect(titolo('linea')).toContain('portale.posizione.scadenze.titolo');
        expect(titolo('tutte')).toContain('portale.rate.tutte_titolo');
    });

    test('le cifre: le tre caselle di Tobia e il credito di una gestione', async () => {
        await apri();
        const cifre = scheda('cifre')!;

        expect([...cifre.querySelectorAll('[data-schema="cifre"] [data-cifra]')].map((c) => c.getAttribute('data-cifra'))).toEqual([
            'da_pagare',
            'credito',
            'versato',
        ]);
        expect(testoDi(cifre.querySelector('[data-cifra="da_pagare"]'))).toMatch(/€\s521,11/);
        expect(testoDi(cifre.querySelector('[data-caso="netto"]'))).toMatch(/"credito":"€\s120,00","netto":"€\s23,75"/);
        expect(testoDi(cifre.querySelector('[data-caso="in_parte"]'))).toMatch(/"poco":"€\s30,00","scaduto":"€\s96,25"/);
        expect(testoDi(cifre.querySelector('[data-voce="credito"] [data-campo="conta"]'))).toMatch(/"credito":"€\s120,00","scaduto":"€\s96,25"/);
        expect(testoDi(cifre.querySelector('[data-caso="conguaglio"]'))).toMatch(/"totale":"€\s521,11","conguaglio":"€\s424,86"/);
    });

    test('pagare: il bollettino con la cifra, le rate scadute e i quattro dati; la segnalazione di € 94,95', async () => {
        await apri();
        await scegli('pagare');
        const bollettino = scheda('pagare')!.querySelector('[data-schema="bollettino"]')!;

        expect(testoDi(bollettino.querySelector('[data-campo="cifra"]'))).toMatch(/€\s96,25/);
        expect(testoDi(bollettino)).toContain('portale.bonifico.matrice_rate#5');
        expect(testoDi(bollettino)).toContain('portale.bonifico.matrice_scadute#5 {"giorno":"05/01/2026"}');
        expect([...bollettino.querySelectorAll('[data-dato]')].map((d) => d.getAttribute('data-dato'))).toEqual([
            'beneficiario',
            'iban',
            'importo',
            'causale',
        ]);
        expect(testoDi(bollettino.querySelector('[data-dato="iban"]'))).toContain('IT60 X054 2811 1010 0000 0123 456');
        expect(testoDi(bollettino.querySelector('[data-dato="causale"]'))).toContain(`${G}.pagare.esempio_causale`);

        expect(testoDi(scheda('pagare')!.querySelector('[data-caso="dopo"]'))).toMatch(/"verifica":"€\s94,95","addebiti":"€\s1,30"/);
        expect(testoDi(scheda('pagare')!.querySelector('[data-caso="unita"]'))).toMatch(/"interno_c":"€\s95,90","interno_b":"€\s0,35"/);
        expect(testoDi(scheda('pagare')!.querySelector('[data-schema="passi"]'))).toContain('portale.bonifico.in_verifica_badge');
    });

    test("il credito: € 30,00 ne paga una parte e si versano € 66,25; € 120,00 sull'ordinaria coprono tutte e cinque le rate", async () => {
        await apri();
        await scegli('credito');
        const credito = scheda('credito')!;
        const conto = testoDi(credito.querySelector('[data-schema="conto"]'));

        expect(conto).toMatch(/portale\.bonifico\.le_rate €\s96,25/);
        expect(conto).toMatch(/portale\.bonifico\.conto_dal_credito €\s30,00/);
        expect(conto).toMatch(/portale\.bonifico\.etichetta_da_versare €\s66,25/);
        expect(testoDi(credito.querySelector('[data-voce="gestione"] [data-caso="poco"]'))).toMatch(/"poco":"€\s30,00","resto":"€\s20,00"/);
        expect(testoDi(credito.querySelector('[data-voce="gestione"] [data-caso="tanto"]'))).toMatch(
            /"credito":"€\s120,00","scaduto":"€\s96,25"/,
        );
    });

    test('a parte: i due bonifici, € 96,25 del palazzo e € 80,00 dei lavori del tetto, ognuno con il suo IBAN', async () => {
        await apri();
        await scegli('a_parte');
        const parte = scheda('a_parte')!;

        expect(testoDi(parte.querySelector('[data-bonifico="palazzo"]'))).toMatch(/€\s96,25/);
        const tetto = testoDi(parte.querySelector('[data-bonifico="a_parte"]'));
        expect(tetto).toMatch(/€\s80,00/);
        expect(tetto).toContain('IT02 L030 6909 6061 0000 0012 345');
        expect(tetto).toContain('portale.bonifico.a_parte');
        expect(testoDi(parte.querySelector('[data-caso="conto"]'))).toContain('IT02 L030 6909 6061 0000 0012 345');
    });

    test('le rate: le righe della linea hanno il nome degli stati della rata e il loro punto', async () => {
        await apri();
        await scegli('rate');
        const righe = [...scheda('rate')!.querySelectorAll('[data-voce="linea"] [data-caso]')];

        for (const riga of righe) {
            const stato = riga.getAttribute('data-caso')!;
            expect(testoDi(riga.querySelector('dt'))).toContain(`portale.stati.${stato}`);
            expect(testoDi(riga.querySelector('dd'))).toContain(`${G}.rate.linea.casi.${stato}`);
            expect(riga.querySelector('dt [aria-hidden="true"]')).not.toBeNull();
        }
    });

    test('senza più palazzi niente voce dei palazzi; con più palazzi è in fondo alle cifre', async () => {
        await apri();
        expect(guida()!.querySelector('[data-voce="palazzi"]')).toBeNull();
        w!.unmount();
        document.body.innerHTML = '';

        await apri(true);
        const voci = [...scheda('cifre')!.querySelectorAll('[data-voce]')].map((v) => v.getAttribute('data-voce'));
        expect(voci).toEqual(['resta', 'credito', 'versato', 'palazzi']);
        expect(testoDi(scheda('cifre')!.querySelector('[data-voce="palazzi"]'))).toContain(`${G}.cifre.palazzi.casi.cifre.esempio`);
    });

    test('in nessuna scheda testo sotto i 12 px, né viola, indaco o porpora (decisione 1515)', async () => {
        await apri(true);
        for (const chiave of SCHEDE) {
            await scegli(chiave);
            const html = guida()!.innerHTML;
            expect(html, chiave).not.toMatch(/\btext-\[(?:[0-9]|1[01])(?:\.\d+)?px\]/);
            expect(html, chiave).not.toMatch(/\btext-2xs\b/);
            expect(html, chiave).not.toMatch(/\b(?:[a-z]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-/);
        }
    });

    test('ogni segnaposto dei testi veri ha il suo valore: in nessuna scheda si legge «:importo»', async () => {
        const testi = testiDelPortale();
        chieste.clear();
        await apri(true);
        for (const chiave of SCHEDE) await scegli(chiave);
        const scoperti: string[] = [];
        for (const [chiave, dati] of chieste) {
            const testo = testi.get(chiave);
            expect(testo, chiave).toBeDefined();
            for (const [, nome] of testo!.matchAll(/:([a-z_]+)/g)) if (!dati.has(nome)) scoperti.push(`${chiave} :${nome}`);
        }
        expect(chieste.size).toBeGreaterThan(100);
        expect(scoperti).toEqual([]);
    });

    test("«Chiudi» ed Escape chiedono di chiudere a chi l'ha aperto", async () => {
        await apri();

        const chiudi = [...guida()!.querySelectorAll('button')].find((b) => testoDi(b).trim() === 'portale.guida.chiudi')!;
        chiudi.click();
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);

        guida()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();
        expect(w!.emitted('update:open')?.length).toBeGreaterThanOrEqual(2);
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});
