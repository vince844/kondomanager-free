// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida a cassetto di «Apri gli esercizi» (tappa 4b; Coda 990, decisione 1195): tre schede brevi, a schema, come la bozza approvata
 * (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`): La fila, Il wizard, Dopo il clic. Ogni frase dice ciò che la pagina e il wizard fanno
 * oggi: la prova legge la pagina e il wizard come testo, così un pulsante che cambia nome senza la sua riga nella guida la fa diventare rossa.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import AperturaInBloccoGuide from './AperturaInBloccoGuide.vue';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const PAGINA = 'resources/js/pages/gestionale/esercizi/AperturaInBlocco.vue';
const WIZARD = 'resources/js/pages/gestionale/esercizi/AperturaEsercizio.vue';
const LIB = 'resources/js/lib/gestionale/esercizi/aperturaInBlocco.ts';

const passa = { template: '<div><slot /></div>' };
const monta = () => mount(AperturaInBloccoGuide as never, {
    props: { open: true } as never,
    global: {
        stubs: {
            Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
            Tabs: passa, TabsList: passa, TabsTrigger: passa,
            TabsContent: { props: ['value'], template: '<div :data-valore="value"><slot /></div>' },
        },
    },
});
const piatto = (t: string) => t.replace(/\s+/g, ' ').trim();
const scheda = (w: ReturnType<typeof monta>, k: string) => w.findAll(`[data-valore="${k}"] li`).map((li) => piatto(li.text()));

describe('la guida di «Apri gli esercizi»', () => {
    test('tre schede, con i titoli con l\'icona e senza paragrafi lunghi', () => {
        const w = monta();
        expect(w.findAll('[data-valore]').map((s) => s.attributes('data-valore'))).toEqual(['fila', 'wizard', 'dopo']);
        expect(w.text()).toContain('Guida: apri gli esercizi');
        expect(w.text()).toContain('Come si apre l\'anno nuovo di più condomini, uno alla volta.');
        for (const h of w.findAll('h3')) expect(h.find('svg').exists(), h.text()).toBe(true);
        for (const li of w.findAll('li')) expect(piatto(li.text()).length, li.text()).toBeLessThan(200);
        expect(w.findAll('p').length).toBe(0);
    });

    test('La fila: che cosa c\'è e perché uno alla volta', () => {
        const w = monta();
        expect(w.findAll('[data-valore="fila"] h3').map((h) => h.text())).toEqual(['Che cosa c\'è', 'Perché uno alla volta']);
        expect(scheda(w, 'fila')).toEqual([
            'Un condominio per riga: quelli con l\'esercizio in corso già finito, per nome.',
            '«Controlli»: quanti sono da guardare nel primo passo del wizard. Nessuno ferma l\'apertura.',
            '«Aperto oggi»: aperto con il wizard oggi, con il riepilogo e il piano rate.',
            'Una riga con un avviso, per esempio due esercizi in corso, non è mai il prossimo.',
            'Ogni condominio ha i suoi controlli, le sue date, le sue gestioni e il suo preventivo: il wizard li fa rileggere tutti prima del clic.',
        ]);
    });

    test('Il wizard e Dopo il clic: i nomi dei pulsanti sono quelli della pagina e del wizard', () => {
        const w = monta();
        expect(scheda(w, 'wizard')).toEqual([
            '«Apri il prossimo» apre il wizard del primo da aprire; «Apri col wizard» quello della riga.',
            'In alto, accanto al condominio, quanti ne sono aperti oggi, come nella fila: «aperti oggi: 1 di 6».',
            '«‹ Torna alla fila» esce senza aprire niente.',
        ]);
        expect(scheda(w, 'dopo')).toEqual([
            'Si torna alla fila: la riga del condominio è «Aperto oggi», con «Scarica il riepilogo» e «Crea il piano rate»; il prossimo è nella barra in fondo.',
            'Il piano rate si può creare anche dopo, dagli esercizi del condominio.',
            'Un anno di prima aperto in ritardo, già finito, resta «Da aprire» per l\'anno dopo: il riepilogo è negli esercizi del condominio.',
        ]);
        const pagina = leggi(PAGINA);
        for (const nome of ['Apri il prossimo', 'Apri col wizard', 'Aperto oggi', 'Scarica il riepilogo', 'Crea il piano rate', 'Controlli']) expect(pagina, nome).toContain(nome);
        expect(leggi(LIB)).toContain('posto = (righe: Riga[]): string => `${righe.filter((r) => r.stato === \'aperto_oggi\').length + 1} di ${righe.length}`');
        const wizard = leggi(WIZARD);
        expect(wizard).toContain('\'Torna alla fila\'');
        expect(wizard).toContain('aperti oggi: {{ fila.aperti }} di {{ fila.totale }}');
        expect(pagina).toContain('Aperti oggi: {{ apertiOggi }} di {{ righe.length }}');
        expect(wizard).toContain('è già finito, e ${props.condominio.nome} resta da aprire.');
        expect(leggi(LIB)).toContain('r.stato === \'da_aprire\' && r.apribile');
    });

    test('niente della pagina di prima: né «Pronto», né la conferma in blocco, né «Ferma dopo questo»', () => {
        const t = monta().text();
        for (const vecchio of ['Pronto', 'Per sapere', 'Ferma dopo questo', 'Apri 4 esercizi', 'Già aperto', 'insieme']) expect(t, vecchio).not.toContain(vecchio);
    });
});
