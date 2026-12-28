// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * ⚠️ **Questo file nasce il 03/09/2026 perché la finestra non aveva un solo test.**
 *
 * La rete costruita per il difetto del forum del 30/08 — «un campo validato senza un posto
 * dove comparire» — guarda `FornitoriNew.vue` e `FornitoriEdit.vue` e basta. Questa terza
 * porta sulla stessa parete, aperta nella beta.14, non la guardava nessuno: quando la natura
 * del percipiente è diventata obbligatoria, il pulsante sarebbe tornato da «Creo il
 * fornitore...» a «Crea e aggancia» **senza una parola**, e la guardia sarebbe restata verde.
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const post = vi.fn();
vi.mock('axios', () => ({ default: { post: (...a: unknown[]) => post(...a) } }));

// `route()` è un globale di Ziggy: nei test non esiste.
(globalThis as any).route = (nome: string) => `/${nome}`;

import ModalCreaFornitoreDaXml from './ModalCreaFornitoreDaXml.vue';

function montaFinestra(ritenuta: any = { importo: 12800, aliquota: 4, tipo: 'RT01' }) {
    return mount(ModalCreaFornitoreDaXml, {
        props: {
            // ⚠️ **Chiusa, e aperta dopo.** Il precompilamento vive in un `watch` su `show`
            // senza `immediate`: montando la finestra già aperta i campi restano vuoti, il
            // pulsante nasce disabilitato (`!data.ragione_sociale`) e il clic non fa niente
            // — un test così sarebbe verde per non aver premuto nulla.
            show: false,
            lettoDaXml: { denominazione: 'IMPRESA LETTA DAL FILE SRL', partita_iva: '01234567897', codice_fiscale: null } as any,
            documento: { modalita_pagamento: 'bonifico', data_documento: '2026-06-10', data_scadenza: '2026-07-10' },
            ritenuta,
            baseImponibileCents: 320000,
        },
        global: {
            stubs: { 'v-select': true, Teleport: true },
        },
    });
}

/**
 * Preme «Crea e aggancia».
 *
 * ⚠️ Si passa dal **pulsante**, non da una chiamata diretta alla funzione: `<script setup>`
 * non espone le funzioni sul componente, quindi invocarle da fuori non fa niente — il test
 * resterebbe verde senza aver premuto nulla, che è come è nato questo file al primo tentativo.
 */
async function apri(w: ReturnType<typeof montaFinestra>) {
    await w.setProps({ show: true });
    await flushPromises();
}

/** Spunta «Il fornitore è soggetto a ritenuta d'acconto», che è ciò che accende l'obbligo. */
async function spuntaRitenuta(w: ReturnType<typeof montaFinestra>) {
    // ⚠️ Nella finestra ci sono due caselle — il regime forfetario e la ritenuta — e la
    // prima del DOM è quella sbagliata: si sceglie per l'etichetta che la contiene.
    const casella = w.findAll('input[type="checkbox"]')
        .find((c) => c.element.closest('label')?.textContent?.includes('ritenuta'));
    expect(casella, 'la casella «soggetto a ritenuta» non è stata trovata').toBeTruthy();
    await casella!.setValue(true);
    await w.vm.$nextTick();
}

async function premiCrea(w: ReturnType<typeof montaFinestra>) {
    const pulsante = w.findAll('button').find((b) => b.text().includes('Crea e aggancia'));
    expect(pulsante, 'il pulsante «Crea e aggancia» non è stato trovato').toBeTruthy();
    await pulsante!.trigger('click');
    await flushPromises();
}

/**
 * Fa rifiutare la prossima chiamata, nella forma che Laravel manda davvero con Accept: json.
 *
 * ⚠️ La promessa si crea **dentro** l'implementazione, non fuori: un `Promise.reject()`
 * costruito al momento del mock viene rifiutato subito, prima che qualcuno lo attenda, e
 * Node lo conta come «unhandled rejection». La suite restava verde ma stampava due errori
 * in coda — e una suite che stampa errori da ignorare insegna a ignorare gli errori.
 */
function faRifiutare(errori: Record<string, string[]>) {
    post.mockImplementationOnce(() => Promise.reject({ response: { status: 422, data: { errors: errori } } }));
}

describe('un rifiuto del server non può essere muto', () => {
    test('l\'errore sulla natura del percipiente compare sotto il campo', async () => {
        faRifiutare({
            natura_percipiente: ["Per un fornitore soggetto a ritenuta d'appalto serve la natura del percipiente."],
        });

        const w = montaFinestra();
        await apri(w);
        await spuntaRitenuta(w);
        await premiCrea(w);

        expect(w.text()).toContain('serve la natura del percipiente');
    });

    test('e un campo che questa finestra non stampa finisce comunque a schermo', async () => {
        // ⚠️ È la guardia strutturale: l'elenco dei campi validati cresce dal server, quello
        // dei campi stampati qui dentro no. Ciò che non trova posto sotto a un campo deve
        // comparire in alto — meno preciso, ma non invisibile.
        faRifiutare({
            giorni_scadenza: ['Il campo giorni scadenza deve essere un numero intero.'],
        });

        const w = montaFinestra();
        await apri(w);
        await premiCrea(w);

        expect(w.text()).toContain('deve essere un numero intero');
    });

    test('l\'elenco dei campi «stampati» non deve mentire', async () => {
        // Se l'elenco dichiara stampato un campo che il template non rende, quel campo torna
        // invisibile: il ripiego lo scarterebbe credendo che abbia già un posto suo.
        const fs = await import('node:fs');
        const sorgente = fs.readFileSync(
            'resources/js/components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue', 'utf8');

        const elenco = [...sorgente.matchAll(/^\s{4}'([a-z_]+)',$/gm)].map((m) => m[1]);
        const resi = new Set([...sorgente.matchAll(/erroriCampo\.([a-z_]+)/g)].map((m) => m[1]));

        expect(elenco.length, 'l\'elenco non è stato trovato: il test sarebbe verde senza guardare').toBeGreaterThan(3);

        const bugiardi = elenco.filter((c) => !resi.has(c));
        expect(bugiardi, `dichiarati stampati ma assenti dal template: ${bugiardi.join(', ')}`).toEqual([]);
    });
});

describe('Coda 316 — le nature del percipiente dicono il codice tributo dell\'appalto', () => {
    test('ogni natura porta il codice che le dà la risoluzione 19/E del 5/2/2007: 1019 ai soggetti IRPEF, 1020 ai soggetti IRES, ente non commerciale compreso', async () => {
        // Le cifre vengono dalla regola, non dal programma: l'ente non commerciale (art. 73 c. 1 lett. c TUIR) è IRES.
        const attese: Record<string, string> = {
            persona_fisica_irpef: '1019',
            societa_persone_irpef: '1019',
            soggetto_ires: '1020',
            ente_non_commerciale: '1020',
        };

        const fs = await import('node:fs');
        const sorgente = fs.readFileSync(
            'resources/js/components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue', 'utf8');
        const blocco = sorgente.match(/const NATURE_PERCIPIENTE = \[([\s\S]*?)\];/)?.[1] ?? '';
        const voci = [...blocco.matchAll(/label: '[^']*— (\d{4})', value: '([a-z_]+)'/g)]
            .map((m) => [m[2], m[1]] as const);

        expect(voci.length, 'l\'elenco delle nature non è stato trovato: il test sarebbe verde senza guardare').toBe(4);
        expect(Object.fromEntries(voci)).toEqual(attese);
    });

    test('la frase sotto la natura proposta dal file non mette l\'ente non commerciale fra i casi in cui il codice cambia', async () => {
        const fs = await import('node:fs');
        const sorgente = fs.readFileSync(
            'resources/js/components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue', 'utf8');

        expect(sorgente).not.toContain('soprattutto se il fornitore è un ente non commerciale');
        expect(sorgente).toContain('soprattutto se il fornitore è una società di persone');
    });

    test('la frase sotto la natura proposta dal file non dice che la società di persone «è soggetto IRPEF»: la società di persone è trasparente (art. 5 TUIR) e l\'IRPEF la pagano i soci', async () => {
        // Il codice resta 1019 (dossier normativo, scheda dei codici tributo); cambia solo la parte imprecisa della frase.
        const fs = await import('node:fs');
        const sorgente = fs.readFileSync(
            'resources/js/components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue', 'utf8').replace(/\s+/g, ' ');

        expect(sorgente).not.toContain('che è soggetto IRPEF');
        expect(sorgente).toContain('soprattutto se il fornitore è una società di persone, che va a 1019.');
    });

    test('le due voci dei regimi proponibili dal file non citano l\'articolo del DPR 600/1973 (decisione 154.4)', async () => {
        const fs = await import('node:fs');
        const sorgente = fs.readFileSync(
            'resources/js/components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue', 'utf8');
        const blocco = sorgente.match(/const REGIMI_PROPONIBILI = \[([\s\S]*?)\];/)?.[1] ?? '';
        const etichette = [...blocco.matchAll(/label: '([^']*)', value: '([a-z0-9_]+)'/g)].map((m) => m[1]);

        expect(etichette.length, 'l\'elenco dei regimi non è stato trovato: il test sarebbe verde senza guardare').toBe(2);
        expect(etichette).toEqual([
            'Appalto di opere/servizi — 4%',
            'Lavoro autonomo — 20%',
        ]);
    });
});

describe('Coda 1379: senza una ritenuta nel file nessuno ha risposto', () => {
    const creaCon = async (ritenuta: any, prima?: (w: ReturnType<typeof montaFinestra>) => Promise<unknown>) => {
        post.mockReset();
        post.mockImplementationOnce(() => Promise.resolve({ data: { id: 9, ragione_sociale: 'IMPRESA LETTA DAL FILE SRL' } }));
        const w = montaFinestra(ritenuta);
        await apri(w);
        if (prima) await prima(w);
        await premiCrea(w);
        return { mandato: post.mock.calls[0][1] as any, creato: w.emitted('creato')![0][0] as any };
    };

    test('il file non la dichiara: il server lo sa, e la domanda la fa la fattura', async () => {
        const { mandato, creato } = await creaCon(null);
        expect(mandato.ritenuta_non_chiesta).toBe(true);
        expect(creato.posizione_ritenuta_mai_decisa).toBe(true);
    });

    test('il file la dichiara: chi salva ha avuto la casella davanti, e la risposta vale', async () => {
        const { mandato, creato } = await creaCon({ importo: 12800, aliquota: 4, tipo: 'RT01' });
        expect(mandato.ritenuta_non_chiesta).toBe(false);
        expect(creato.posizione_ritenuta_mai_decisa).toBe(false);
    });

    test('il forfetario non ha ritenuta: non si chiede niente', async () => {
        const { creato } = await creaCon(null, (w) => w.findAll('input[type="checkbox"]')
            .find((c) => c.element.closest('label')?.textContent?.includes('forfetario'))!.setValue(true));
        expect(creato.regime_forfetario).toBe(true);
        expect(creato.posizione_ritenuta_mai_decisa).toBe(false);
    });
});
