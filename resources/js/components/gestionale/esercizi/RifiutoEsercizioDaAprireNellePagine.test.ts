// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il rifiuto «apri il 2027» in ogni pagina che registra (decisione 1125): le pagine e le finestre il cui flusso passa dalla regola della data
 * (`EsercizioDellaData`) mostrano il riquadro comune `RifiutoEsercizioDaAprire`, con il pulsante, e nessuna scrive più la frase da sé in una riga
 * rossa. L'elenco nasce dai chiamanti della regola nel server; una pagina nuova che registra con una data va aggiunta qui.
 *
 * Il ritorno: finita l'apertura, il server riporta alla pagina da cui si è partiti con il flash `esercizio_aperto`, e il riquadro lo dice in una riga
 * verde. Una finestra chiusa non la mostra: le istanze dentro una finestra hanno `solo-rifiuto`, e ogni pagina a cui si torna (anche l'elenco che apre la
 * finestra) ha un'istanza sola senza `solo-rifiuto`, in un punto che si vede.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';

const RADICE = join(__dirname, '..', '..', '..');

/** La pagina, e il flusso che la porta al rifiuto. */
const PAGINE: Array<[string, string]> = [
    ['pages/gestionale/pianiRate/PianiRateShow.vue', 'l\'emissione delle rate'],
    ['pages/gestionale/dashboard/components/EmissioneRapidaDialog.vue', 'l\'emissione dalla dashboard'],
    ['pages/gestionale/pianiRate/EstrattoContoAnagrafica.vue', 'il rimborso del credito e il suo storno'],
    ['pages/gestionale/movimenti/fatture/FatturaRegisterNew.vue', 'la registrazione della fattura'],
    ['pages/gestionale/movimenti/fatture/FatturaRegisterEdit.vue', 'la modifica della fattura'],
    ['components/gestionale/movimenti/fatture/DataTableRowActions.vue', 'lo storno della fattura'],
    ['pages/gestionale/movimenti/pagamenti/PagamentoNew.vue', 'il pagamento al fornitore'],
    ['pages/gestionale/movimenti/pagamenti/PagamentoEdit.vue', 'la modifica del pagamento'],
    ['components/gestionale/movimenti/pagamenti/StornoPagamentoDialog.vue', 'lo storno del pagamento, dall\'elenco e dal dettaglio'],
    ['pages/gestionale/movimenti/f24/F24List.vue', 'il calcolo delle scadenze F24'],
    ['pages/gestionale/movimenti/f24/F24Show.vue', 'il versamento F24 e il suo storno'],
    ['components/gestionale/movimenti/f24/DataTableRowActions.vue', 'lo storno del versamento F24 dall\'elenco'],
    ['components/gestionale/movimenti/f24/FinestraVersataFuori.vue', 'la delega versata fuori dal programma'],
    ['pages/gestionale/movimenti/incassi/IncassoRateNew.vue', 'l\'incasso delle rate'],
    ['components/gestionale/movimenti/incassi/DataTableRowActions.vue', 'lo storno dell\'incasso'],
    ['pages/gestionale/movimenti/giroconti/GirocontoNew.vue', 'il giroconto'],
    ['pages/gestionale/movimenti/giroconti/GirocontiList.vue', 'il riallineamento dei fondi'],
    ['components/gestionale/movimenti/giroconti/DataTableRowActions.vue', 'lo storno del giroconto'],
    ['pages/gestionale/movimenti/incassiDaTerzi/IncassoDaTerziNew.vue', 'l\'incasso da terzi'],
    ['pages/gestionale/movimenti/regolazioni/RegolazioneImmediataNew.vue', 'la regolazione immediata'],
    ['pages/gestionale/movimenti/scritture/Show.vue', 'lo storno dell\'incasso da terzi e della regolazione'],
    ['pages/gestionale/immobili/anagrafiche/PassaggioNew.vue', 'il passaggio di titolarità'],
    ['pages/gestionale/contributi/ContributiEdit.vue', 'il già versato con l\'accredito in cassa'],
];

describe('il rifiuto «apri il 2027» nelle pagine che registrano (1125)', () => {
    test.each(PAGINE)('%s (%s): il riquadro comune, e la frase non in una riga sua', (file) => {
        const sorgente = readFileSync(join(RADICE, file), 'utf-8');
        expect(sorgente).toContain('import RifiutoEsercizioDaAprire from \'@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue\'');
        expect(sorgente).toMatch(/<RifiutoEsercizioDaAprire[\s\S]*?:errore=/);
        // La frase non si scrive più da sé: niente `{{ ….esercizio_da_aprire }}` né `errors.esercizio_da_aprire` in un'alternativa di testo.
        expect(sorgente).not.toMatch(/\{\{[^}]*esercizio_da_aprire[^}]*\}\}/);
    });
});

/** Le istanze dentro una finestra (uno storno, un'emissione, un versamento): la riga verde del ritorno la dice la pagina. */
const IN_UNA_FINESTRA = [
    'components/gestionale/movimenti/giroconti/DataTableRowActions.vue',
    'components/gestionale/movimenti/incassi/DataTableRowActions.vue',
    'components/gestionale/movimenti/fatture/DataTableRowActions.vue',
    'components/gestionale/movimenti/f24/DataTableRowActions.vue',
    'components/gestionale/movimenti/pagamenti/StornoPagamentoDialog.vue',
    'components/gestionale/movimenti/f24/FinestraVersataFuori.vue',
    'pages/gestionale/dashboard/components/EmissioneRapidaDialog.vue',
];

/** Le pagine a cui si torna dopo l'apertura (`?ritorno=` è la pagina di adesso), comprese quelle che aprono le finestre qui sopra. */
const PAGINE_DEL_RITORNO = [
    'pages/gestionale/pianiRate/PianiRateShow.vue',
    'pages/gestionale/pianiRate/EstrattoContoAnagrafica.vue',
    'pages/gestionale/dashboard/Dashboard.vue',
    'pages/gestionale/movimenti/fatture/FatturaRegisterNew.vue',
    'pages/gestionale/movimenti/fatture/FatturaRegisterEdit.vue',
    'pages/gestionale/movimenti/fatture/FatturaRegisterList.vue',
    'pages/gestionale/movimenti/pagamenti/PagamentoNew.vue',
    'pages/gestionale/movimenti/pagamenti/PagamentoEdit.vue',
    'pages/gestionale/movimenti/pagamenti/PagamentiList.vue',
    'pages/gestionale/movimenti/incassi/IncassoRateNew.vue',
    'pages/gestionale/movimenti/incassi/IncassoRateList.vue',
    'pages/gestionale/movimenti/f24/F24List.vue',
    'pages/gestionale/movimenti/f24/F24Show.vue',
    'pages/gestionale/movimenti/giroconti/GirocontoNew.vue',
    'pages/gestionale/movimenti/giroconti/GirocontiList.vue',
    'pages/gestionale/movimenti/incassiDaTerzi/IncassoDaTerziNew.vue',
    'pages/gestionale/movimenti/regolazioni/RegolazioneImmediataNew.vue',
    'pages/gestionale/movimenti/scritture/Show.vue',
    'pages/gestionale/immobili/anagrafiche/PassaggioNew.vue',
    'pages/gestionale/contributi/ContributiEdit.vue',
];

/** I tag del riquadro nel sorgente, anche su più righe. */
const istanze = (file: string) => [...readFileSync(join(RADICE, file), 'utf-8').matchAll(/<RifiutoEsercizioDaAprire\b[^>]*>/g)].map((m) => m[0]);

describe('il ritorno dopo l\'apertura: la riga verde, una volta, dove si vede', () => {
    test.each(IN_UNA_FINESTRA)('%s: ogni istanza dentro la finestra ha `solo-rifiuto`', (file) => {
        const tag = istanze(file);
        expect(tag.length).toBeGreaterThan(0);
        for (const t of tag) expect(t, t).toMatch(/\bsolo-rifiuto\b/);
    });

    test.each(PAGINE_DEL_RITORNO)('%s: un\'istanza sola senza `solo-rifiuto`', (file) => {
        const senza = istanze(file).filter((t) => !/\bsolo-rifiuto\b/.test(t));
        expect(senza, istanze(file).join('\n')).toHaveLength(1);
        expect(readFileSync(join(RADICE, file), 'utf-8')).toContain('import RifiutoEsercizioDaAprire from \'@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue\'');
    });

    test.each(PAGINE_DEL_RITORNO)('%s: l\'istanza senza `solo-rifiuto` viene prima di ogni finestra, dove la pagina si apre', (file) => {
        const sorgente = readFileSync(join(RADICE, file), 'utf-8');
        const modello = sorgente.slice(sorgente.indexOf('<template>'));
        const visibile = [...modello.matchAll(/<RifiutoEsercizioDaAprire\b[^>]*>/g)].find((m) => !/\bsolo-rifiuto\b/.test(m[0]));
        const finestra = modello.search(/<Dialog\b|<AlertDialog\b|<Teleport\b|<Sheet\b|fixed inset-0/);
        expect(visibile).toBeDefined();
        if (finestra >= 0) expect(visibile!.index!).toBeLessThan(finestra);
    });
});
