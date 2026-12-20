// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida dell'importazione nel cassetto, nella forma delle altre guide della grafica nuova: in bianco e nero, la promessa e i cinque passi in cima,
 * il resto in tre schede. I testi sono quelli approvati nella bozza; le frasi che altri test proteggono sono in `paroleDellImportazione.test.ts` e
 * `frasiVereDellImportazione.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./ImportGuide.vue')).default;
const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/components/guides/ImportGuide.vue'), 'utf8').replace(/<!--[\s\S]*?-->/g, ' ').replace(/\s+/g, ' ');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

const testo = (e: Element | null) => (e?.textContent ?? '').replace(/\s+/g, ' ').trim();
async function apri() {
    w = mount(Guida, { attachTo: document.body, props: { open: true } });
    await flushPromises();

    return document.body.querySelector('[data-testid="guida-importazione"]')!;
}
const titoli = (cassetto: Element) => [...cassetto.querySelectorAll('h3')].map(testo);

describe('la guida dell\'importazione', () => {
    test('in cima la promessa e i cinque passi, nell\'ordine delle pagine', async () => {
        const cassetto = await apri();
        expect(testo(cassetto)).toContain('Guida: importazione dati');
        expect(titoli(cassetto).slice(0, 2)).toEqual(['Niente viene scritto finché non confermi', 'I cinque passi']);
        expect([...cassetto.querySelectorAll('[data-testid="guida-usare-le-pagine"] li')].map((li) => testo(li).split(':')[0]))
            .toEqual(['I file', 'Riconoscimento', 'Verifica', 'Conferma', 'Esito']);
    });

    test('tre schede: i file, le scelte, dopo; ognuna con le sue parti', async () => {
        const cassetto = await apri();
        const schede = [...cassetto.querySelectorAll<HTMLElement>('[role="tab"]')];
        expect(schede.map(testo)).toEqual(['I file', 'Le scelte', 'Dopo']);
        expect(titoli(cassetto).slice(2)).toEqual(['Da dove puoi arrivare', 'Strada 1 · cosa esportare da Danea', 'Strada 2 · il modello da compilare a mano', 'Quattro casi da sapere', 'Un anno passato, uno straordinario']);

        const apriScheda = async (i: number) => {
            schede[i].dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0 }));
            await flushPromises();
        };
        await apriScheda(1);
        expect(titoli(cassetto).slice(2)).toEqual(['Errori, decisioni, avvisi', 'Le cose che non posso decidere io', 'Perché i saldi non entrano se non quadrano']);
        await apriScheda(2);
        expect(titoli(cassetto).slice(2)).toEqual(['Cosa succede dopo', 'Cosa non entra', 'Le parole dell\'esito', 'Se cambi idea']);
    });

    test('si apre dall\'inizio, e non è colorata', () => {
        expect(sorgente).toContain('@open-auto-focus.prevent');
        expect(sorgente).not.toMatch(/\b(?:bg|text|border)-(?:indigo|blue|sky|emerald|green|amber|yellow|orange|rose|red|violet|purple|destructive)\b/);
        expect(sorgente).not.toMatch(/font-mono|text-\[1[01]px\]|\buppercase\b/);
    });

    test('le regole del core: l\'anno passato, lo straordinario, le cifre diverse dei saldi', async () => {
        const cassetto = await apri();
        // Il testo come si legge: fra un paragrafo e l'altro uno spazio.
        const parte = (id: string) => [...cassetto.querySelectorAll(`[data-testid="${id}"] p, [data-testid="${id}"] > span`)].map(testo).join(' ');
        expect(parte('guida-anno-passato')).toContain('Il 2025 entra già terminato: è un anno passato. Se dopo ce n\'è uno approvato o bloccato, entra bloccato. I saldi del file entrano nel 2026, con il 2025 come esercizio d\'origine.');
        expect(parte('guida-straordinario')).toContain('in «Dove entra», leggi «Esercizio straordinario TETTO 2026» con le date sotto. Se il file non ha un nome, leggi «Esercizio straordinario».');
        // I saldi dell'anno passato non entrano anche con la chiusura (`chiusura`) e senza un esercizio in corso (`nessun_in_corso`), con le frasi di
        // `AnnoImportato`; un secondo straordinario con lo stesso nome si ferma (`esercizi.gestione_nome_gia_usato`).
        expect(parte('guida-anno-passato')).toContain('o il 2025 è già in archivio con i suoi saldi, o ha già la sua chiusura, non entrano: si conterebbero due volte.');
        expect(parte('guida-anno-passato')).toContain('Non entrano nemmeno se il condominio non ha un esercizio in corso: lo apri con l\'apertura guidata da «Esercizi», e i saldi li scrivi dalla loro pagina.');
        expect(parte('guida-straordinario')).toContain('Un secondo, con altre date e un altro nome, ne ha una sua.');
        expect(parte('guida-straordinario')).toContain('Se ha lo stesso nome, come la facciata e il tetto scritti tutti e due «2026», mi fermo: due gestioni dello stesso condominio non possono avere lo stesso nome.');
        const dopo = [...cassetto.querySelectorAll<HTMLElement>('[role="tab"]')][2];
        dopo.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0 }));
        await flushPromises();
        expect(parte('guida-cifre-diverse')).toBe('Cifre diverse, da controllare: un saldo del file non è entrato, perché in archivio quella posizione ha già un\'altra cifra. Mario Rossi, interno 3, ha € 120,00 in archivio e € 150,00 nel file: quale sia giusta non lo scelgo io. Confronta le due cifre e, se serve, correggi dalla pagina dei saldi.');
    });

    test('«Unisci i N» decide le persone, e l\'annullamento dice anche le importazioni fatte dopo (decisione 1445)', () => {
        expect(sorgente).toContain('«Unisci i 5 con lo stesso codice fiscale»</strong> decide insieme le persone. Il condominio lo decidi sulla sua riga');
        expect(sorgente).toContain('Se dopo hai importato altro nello stesso condominio, come uno straordinario, sparisce anche quello');
    });

    test('ciò che chi importa deve sapere prima è ancora scritto', () => {
        for (const frase of [
            'art. 63 disp. att. c.c.', 'saldo resta in solido sull\'unità', 'Scale (2)', '«1.000» in un CSV', 'importi a zero', 'Saldi iniziali',
            'Da controllare dopo l\'importazione', 'un accesso al programma', 'Se il condominio esisteva già', 'niente da quadrare',
        ]) {
            expect(sorgente, frase).toContain(frase);
        }
    });
});
