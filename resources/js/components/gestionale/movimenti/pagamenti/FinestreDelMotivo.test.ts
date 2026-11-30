// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le due finestre del pagamento che chiedono un motivo (le bozze 2 e 3 della seconda ondata):
 *
 * - «Pagamento in contanti»: il fornitore e la fattura in testa, il motivo obbligatorio, la cifra nel piede; «Torna al bonifico» se il contante viene dal
 *   metodo, «Torna alla pagina» se viene dalla cassa; «Registra in contanti» spento senza il motivo. Nessun articolo di legge.
 * - «La nota di credito non ha la ritenuta»: i due documenti con i badge, le tre cifre così com'è e con la nota corretta (€ 936,00 / € 944,00,
 *   € 31,73 / € 32,00, € 8,27 / € 0,00), «€ 8,00 in meno»; «Paga comunque» spento senza il motivo; «Correggi la nota» porta alla nota, e se la nota non
 *   si modifica il pulsante è spento e la finestra dice perché.
 * - Le pagine: i due errori del server aprono le finestre e non finiscono nel ripiego dei rifiuti.
 *
 * Che cosa NON copre: le regole e le cifre del server (`Beta16ContantiConMotivoTest`, `Beta16NotaSenzaRitenutaAvvisoTest`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { motivoScritto, sottotitoloContanti, testoDelRitorno, type DatiContanti, type DatiNotaSenzaRitenuta } from '@/lib/gestionale/pagamenti/finestreDelPagamento';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const FinestraContanti = (await import('./FinestraContanti.vue')).default;
const FinestraNota = (await import('./FinestraNotaSenzaRitenuta.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const el = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) as HTMLButtonElement | null;

const CONTANTI: DatiContanti = { importo_cents: 30000, fornitore: 'Idraulica Rossi Srl', documenti: 'fattura n. 12 del 10/11/2026', dalla_cassa: false };
const NOTA: DatiNotaSenzaRitenuta = {
    fornitore: 'Idraulica Rossi Srl',
    fatture: [{ numero: 'FT-R', totale_cents: 122000, ritenuta_cents: 4000 }],
    note: [{ id: 7, numero: 'NC-R', totale_cents: 24400, modificabile: true, motivo_blocco: null }],
    bonifico_cents: 93600, bonifico_corretto_cents: 94400, ritenuta_cents: 3173, ritenuta_corretta_cents: 3200, erario_cents: 827, erario_corretto_cents: 0, in_meno_cents: 800,
};

describe('le frasi delle finestre', () => {
    test('il sottotitolo, il ritorno e il motivo', () => {
        expect(sottotitoloContanti(CONTANTI)).toBe('Idraulica Rossi Srl, fattura n. 12 del 10/11/2026.');
        expect(testoDelRitorno(CONTANTI)).toBe('Torna al bonifico');
        expect(testoDelRitorno({ ...CONTANTI, dalla_cassa: true })).toBe('Torna alla pagina');
        expect(motivoScritto('  ok ')).toBe(false);
        expect(motivoScritto('Urgente')).toBe(true);
    });
});

describe('la finestra «Pagamento in contanti»', () => {
    const monta = async (props: Record<string, unknown> = {}) => {
        w = mount(FinestraContanti, { attachTo: document.body, props: { open: true, dati: CONTANTI, motivo: '', ...props } });
        await flushPromises();
    };

    test('dice fornitore, fattura e cifra; senza articoli di legge; «Registra in contanti» spento senza il motivo', async () => {
        await monta();
        expect(testo()).toContain('Pagamento in contanti');
        expect(el('contanti-sottotitolo')!.textContent).toBe('Idraulica Rossi Srl, fattura n. 12 del 10/11/2026.');
        expect(el('contanti-riepilogo')!.textContent!.replace(/\s+/g, ' ')).toContain('€ 300,00 in contanti');
        expect(testo()).toContain('Obbligatorio. Resta scritto nel pagamento e si legge nel suo dettaglio.');
        expect(testo()).not.toMatch(/art\.|D\.Lgs|c\.c\./);
        expect(el('contanti-torna')!.textContent).toBe('Torna al bonifico');
        expect(el('contanti-conferma')!.disabled).toBe(true);
    });

    test('con il motivo il pulsante si accende e conferma; dalla cassa si torna alla pagina', async () => {
        await monta({ motivo: 'Riparazione urgente di sabato', dati: { ...CONTANTI, dalla_cassa: true } });
        expect(el('contanti-conferma')!.disabled).toBe(false);
        expect(el('contanti-torna')!.textContent).toBe('Torna alla pagina');
        expect(el('contanti-dalla-cassa')).not.toBeNull();
        el('contanti-conferma')!.click();
        el('contanti-torna')!.click();
        expect(w!.emitted('conferma')).toHaveLength(1);
        expect(w!.emitted('torna')).toHaveLength(1);
    });

    test('l\'errore del server sta sotto il campo, su una riga', async () => {
        await monta({ errore: 'Il motivo va scritto: almeno 3 caratteri.' });
        expect(el('errore-motivo-contanti')!.textContent).toBe('Il motivo va scritto: almeno 3 caratteri.');
        expect(el('errore-motivo-contanti')!.className).toContain('truncate');
    });
});

describe('la finestra «La nota di credito non ha la ritenuta»', () => {
    const monta = async (props: Record<string, unknown> = {}) => {
        w = mount(FinestraNota, { attachTo: document.body, props: { open: true, dati: NOTA, motivo: '', ...props } });
        await flushPromises();
    };

    test('i due documenti, le tre cifre così com\'è e con la nota corretta, e € 8,00 in meno', async () => {
        await monta();
        const t = testo();
        expect(t).toContain('La nota di credito non ha la ritenuta');
        expect(t).toContain('I due documenti di Idraulica Rossi Srl');
        expect(t).toContain('Fattura n. FT-R');
        expect(t).toContain('Ritenuta € 40,00');
        expect(t).toContain('Nota di credito n. NC-R');
        expect(t).toContain('Senza ritenuta');
        const cifre = [...el('cifre-nota-senza-ritenuta')!.querySelectorAll('tr')].map((r) => [...r.children].map((c) => c.textContent!.trim()).join(' ')).join(' | ').replace(/\s+/g, ' ');
        expect(cifre).toContain('Cifra Così com\'è Nota corretta');
        expect(cifre).toContain('Bonifico al fornitore € 936,00 € 944,00');
        expect(cifre).toContain('Ritenuta del pagamento € 31,73 € 32,00');
        expect(cifre).toContain('Resta verso l\'Erario senza F24 € 8,27 € 0,00');
        expect(el('nota-senza-ritenuta-avviso')!.textContent!.replace(/\s+/g, ' ')).toContain('Il fornitore riceverebbe € 8,00 in meno. Accendi la ritenuta sulla nota n. NC-R e poi paga.');
        expect(t).toContain('Bonifico di € 936,00');
    });

    test('«Paga comunque» vuole il motivo; «Correggi la nota» porta alla nota', async () => {
        await monta();
        expect(el('paga-comunque')!.disabled).toBe(true);
        el('correggi-la-nota')!.click();
        expect(w!.emitted('correggi')).toEqual([[7]]);
    });

    test('con il motivo «Paga comunque» parte', async () => {
        await monta({ motivo: 'La nota corregge solo l\'IVA' });
        el('paga-comunque')!.click();
        expect(w!.emitted('paga')).toHaveLength(1);
    });

    test('la nota che non si modifica: il pulsante è spento e la finestra dice perché', async () => {
        await monta({ dati: { ...NOTA, note: [{ ...NOTA.note[0], modificabile: false, motivo_blocco: 'Le fatture pregresse non sono modificabili direttamente: usa lo storno.' }] } });
        expect(el('correggi-la-nota')!.disabled).toBe(true);
        expect(el('nota-senza-ritenuta-avviso')!.textContent!.replace(/\s+/g, ' '))
            .toContain('La nota n. NC-R non si può modificare: Le fatture pregresse non sono modificabili direttamente: usa lo storno.');
    });
});

describe.each(['PagamentoNew.vue', 'PagamentoEdit.vue'])('le finestre nella pagina %s', (file) => {
    const sorgente = readFileSync(resolve(__dirname, '../../../../pages/gestionale/movimenti/pagamenti', file), 'utf8');

    test('l\'errore del contante apre la finestra, e non finisce fra i rifiuti', () => {
        expect(sorgente).toContain('<FinestraContanti');
        expect(sorgente).toContain('errors.contanti_motivo');
        expect(sorgente).toMatch(/CHIAVI_CON_FINESTRA_PROPRIA = \[[\s\S]*'contanti_motivo', 'contanti_motivo_data', 'motivo_contanti'/);
    });
});

describe('la finestra della nota nella registrazione', () => {
    const sorgente = readFileSync(resolve(__dirname, '../../../../pages/gestionale/movimenti/pagamenti/PagamentoNew.vue'), 'utf8');

    test('l\'errore della nota apre la finestra, «Correggi la nota» va alla modifica della nota', () => {
        expect(sorgente).toContain('<FinestraNotaSenzaRitenuta');
        expect(sorgente).toContain('errors.nota_senza_ritenuta');
        expect(sorgente).toMatch(/'nota_senza_ritenuta', 'nota_senza_ritenuta_data', 'motivo_nota_senza_ritenuta'/);
        expect(sorgente).toContain("route(generateRoute('gestionale.fatture.edit'), { condominio: props.condominio.id, fattura: notaId })");
    });
});
