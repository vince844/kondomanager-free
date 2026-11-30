// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';

/**
 * Nessuna scritta sotto gli 11 pixel (Coda 647): al telefono non si legge. La guardia legge i `.vue` e i `.ts` sotto `resources/js`, fuori dai commenti, e
 * conta le righe con una misura più piccola, scritta come classe (`text-[10px]`, `text-[0.65rem]`) o nello stile (`font-size: 10px`).
 *
 * Le righe che c'erano quando la guardia è nata stanno in `ARRETRATO`, file per file: l'elenco è chiuso, un file nuovo o una riga in più fanno fallire la
 * guardia, e un file che non ne ha più esce dall'elenco. Si sistema quando si tocca la pagina.
 */

const RADICE = join(__dirname, '..');

/** I tre file della Coda 647: nessuna riga sotto gli 11 pixel. */
const DELLA_CODA = [
    'components/PageHeaderGuide.vue',
    'pages/gestionale/dashboard/Dashboard.vue',
    'pages/gestionale/movimenti/giroconti/GirocontiList.vue',
];

const ARRETRATO: Record<string, number> = {
    'components/anagrafiche/columns.ts': 1,
    'components/AnagraficheStack.vue': 4,
    'components/buildings/columns.ts': 2,
    'components/commenti/Commento.vue': 3,
    'components/comunicazioni/ComunicazioniList.vue': 2,
    'components/comunicazioni/ComunicazioniStats.vue': 1,
    'components/documenti/DocumentiList.vue': 2,
    'components/documenti/DocumentiStats.vue': 1,
    'components/eventi/EventDetailsDialog.vue': 5,
    'components/eventi/EventiStats.vue': 1,
    'components/fornitori/columns.ts': 2,
    'components/gestionale/casse/columns.ts': 8,
    'components/gestionale/immobili/anagrafiche/columns.ts': 1,
    'components/gestionale/immobili/AnteprimaPassaggio.vue': 13,
    'components/gestionale/immobili/BadgeRuolo.vue': 2,
    'components/gestionale/immobili/columns.ts': 5,
    'components/gestionale/immobili/documenti/columns.ts': 7,
    'components/gestionale/immobili/TitolaritaSheet.vue': 3,
    'components/gestionale/movimenti/f24/columns.ts': 3,
    'components/gestionale/movimenti/fatture/AssistantCard.vue': 1,
    'components/gestionale/movimenti/fatture/columns.ts': 3,
    'components/gestionale/movimenti/fatture/ModalCreaFornitoreDaXml.vue': 18,
    'components/gestionale/movimenti/fatture/WidgetDoubleLock.vue': 11,
    'components/gestionale/movimenti/giroconti/columns.ts': 1,
    'components/gestionale/movimenti/giroconti/DataTableRowActions.vue': 1,
    'components/gestionale/movimenti/incassi/columns.ts': 9,
    'components/gestionale/movimenti/mastrino/columns.ts': 1,
    'components/gestionale/movimenti/mastrino/DataTableToolbar.vue': 1,
    'components/gestionale/movimenti/mastrino/RigaEspansa.vue': 3,
    'components/gestionale/movimenti/pagamenti/columns.ts': 8,
    'components/gestionale/movimenti/pagamenti/DataTableRowActions.vue': 2,
    'components/gestionale/movimenti/registroContabilita/columns.ts': 2,
    'components/gestionale/movimenti/registroContabilita/RigaEspansa.vue': 3,
    'components/gestionale/movimenti/scritture/columns.ts': 1,
    'components/gestionale/movimenti/scritture/RigheEspanse.vue': 1,
    'components/gestionale/pianiDeiConti/columns.ts': 3,
    'components/gestionale/pianiDeiConti/conti/AlberoDeiConti.vue': 3,
    'components/gestionale/pianiDeiConti/conti/DettaglioConto.vue': 15,
    'components/gestionale/pianiDeiConti/conti/ModalAssociaTabella.vue': 2,
    'components/gestionale/pianiDeiConti/conti/ModalModificaConto.vue': 1,
    'components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue': 1,
    'components/gestionale/pianiDeiConti/conti/MovimentiVoceDialog.vue': 5,
    'components/gestionale/pianiRate/BudgetHistoryPopover.vue': 6,
    'components/gestionale/pianiRate/columns.ts': 4,
    'components/gestionale/pianiRate/ModalSpostaSpesa.vue': 1,
    'components/gestionale/pianiRate/PianoRateSpaccatoSheet.vue': 1,
    'components/gestionale/saldi/SaldiDetailPanel.vue': 12,
    'components/gestionale/tabelle/columns.ts': 3,
    'components/segnalazioni/SegnalazioniList.vue': 2,
    'components/segnalazioni/SegnalazioniStats.vue': 1,
    'components/users/UtentiStats.vue': 1,
    'pages/anagrafiche/AnagraficheView.vue': 4,
    'pages/dashboard/Dashboard.vue': 25,
    'pages/fornitori/FornitoreSituazioneDebitoria.vue': 6,
    'pages/fornitori/FornitoriView.vue': 10,
    'pages/gestionale/casse/CasseNew.vue': 4,
    'pages/gestionale/gestioni/GestioniEdit.vue': 2,
    'pages/gestionale/gestioni/GestioniNew.vue': 2,
    'pages/gestionale/immobili/anagrafiche/AnagraficheEdit.vue': 4,
    'pages/gestionale/immobili/anagrafiche/AnagraficheList.vue': 2,
    'pages/gestionale/immobili/anagrafiche/PassaggioNew.vue': 3,
    'pages/gestionale/immobili/documenti/DocumentiEdit.vue': 7,
    'pages/gestionale/immobili/documenti/DocumentiList.vue': 2,
    'pages/gestionale/immobili/documenti/DocumentiNew.vue': 4,
    'pages/gestionale/immobili/ImmobiliEdit.vue': 2,
    'pages/gestionale/immobili/ImmobiliNew.vue': 3,
    'pages/gestionale/immobili/ImmobiliView.vue': 11,
    'pages/gestionale/immobili/pertinenze/PertinenzeList.vue': 3,
    'pages/gestionale/movimenti/f24/F24List.vue': 1,
    'pages/gestionale/movimenti/f24/F24Show.vue': 1,
    'pages/gestionale/movimenti/fatture/FatturaRegisterEdit.vue': 32,
    'pages/gestionale/movimenti/fatture/FatturaRegisterNew.vue': 39,
    'pages/gestionale/movimenti/fatture/FatturaShow.vue': 9,
    'pages/gestionale/movimenti/incassi/IncassoRateNew.vue': 35,
    'pages/gestionale/movimenti/incassiDaTerzi/IncassoDaTerziNew.vue': 2,
    'pages/gestionale/movimenti/pagamenti/PagamentoEdit.vue': 37,
    'pages/gestionale/movimenti/pagamenti/PagamentoNew.vue': 55,
    'pages/gestionale/movimenti/pagamenti/PagamentoShow.vue': 11,
    'pages/gestionale/movimenti/regolazioni/RegolazioneImmediataNew.vue': 4,
    'pages/gestionale/movimenti/rendiconto/Cassa.vue': 2,
    'pages/gestionale/movimenti/rendiconto/Controlli.vue': 1,
    'pages/gestionale/movimenti/scritture/List.vue': 8,
    'pages/gestionale/movimenti/scritture/Show.vue': 28,
    'pages/gestionale/movimenti/statoPatrimoniale/Show.vue': 6,
    'pages/gestionale/palazzine/PalazzineEdit.vue': 2,
    'pages/gestionale/palazzine/PalazzineNew.vue': 2,
    'pages/gestionale/pianiDeiConti/conti/ContiNew.vue': 16,
    'pages/gestionale/pianiDeiConti/PianiDeiContiEdit.vue': 2,
    'pages/gestionale/pianiDeiConti/PianiDeiContiNew.vue': 2,
    'pages/gestionale/pianiRate/PianiRateNew.vue': 14,
    'pages/gestionale/pianiRate/PianiRateShow.vue': 33,
    'pages/gestionale/scale/ScaleEdit.vue': 2,
    'pages/gestionale/scale/ScaleNew.vue': 2,
    'pages/gestionale/tabelle/quote/QuoteList.vue': 10,
    'pages/gestionale/tabelle/TabelleEdit.vue': 2,
    'pages/gestionale/tabelle/TabelleNew.vue': 2,
    'pages/impostazioni/impostazioni.vue': 3,
};

const sotto11 = (valore: number, unita: string) => (unita === 'rem' ? valore * 16 : valore) < 11;

/** La riga ha una misura del testo sotto gli 11 pixel. */
function piccola(riga: string): boolean {
    const misure = [
        ...riga.matchAll(/text-\[(\d*\.?\d+)(px|rem)\]/g),
        ...riga.matchAll(/(?:font-size|fontSize)\s*:\s*['"`]?\s*(\d*\.?\d+)(px|rem)/g),
    ];

    return misure.some((m) => sotto11(Number(m[1]), m[2]));
}

/** Il sorgente senza i commenti HTML, i blocchi e le righe `//`, con le stesse righe. */
function senzaCommenti(sorgente: string): string {
    return sorgente
        .replace(/<!--[\s\S]*?-->/g, (c) => c.replace(/[^\n]/g, ' '))
        .replace(/\/\*[\s\S]*?\*\//g, (c) => c.replace(/[^\n]/g, ' '))
        .replace(/(^|\s)\/\/.*$/gm, '$1');
}

function file(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return file(percorso);

        return /\.(vue|ts)$/.test(nome) && !/\.test\.ts$/.test(nome) ? [percorso] : [];
    });
}

const conteggi: Record<string, number> = {};
for (const percorso of file(RADICE)) {
    const n = senzaCommenti(readFileSync(percorso, 'utf8')).split('\n').filter(piccola).length;
    if (n > 0) conteggi[relative(RADICE, percorso)] = n;
}

describe('le scritte sono almeno di 11 pixel', () => {
    test('i tre file della Coda 647 non ne hanno nessuna', () => {
        expect(DELLA_CODA.filter((f) => conteggi[f])).toEqual([]);
        expect(DELLA_CODA.filter((f) => f in ARRETRATO)).toEqual([]);
    });

    test('nessun file ne ha più di quante ne aveva: un file nuovo non ne ha', () => {
        const cresciuti = Object.entries(conteggi).filter(([f, n]) => n > (ARRETRATO[f] ?? 0)).map(([f, n]) => `${f}: ${n} (in arretrato ${ARRETRATO[f] ?? 0})`);

        expect(cresciuti).toEqual([]);
    });

    test('chi non ne ha più esce dall\'arretrato', () => {
        expect(Object.keys(ARRETRATO).filter((f) => !conteggi[f])).toEqual([]);
    });

    test('la guardia legge le misure in pixel, in rem e nello stile', () => {
        for (const riga of ['class="text-[10px]"', 'class="text-[10.5px]"', 'class="text-[0.65rem]"', 'font-size: 9px;', 'fontSize: "10px"']) {
            expect(piccola(riga), riga).toBe(true);
        }
        for (const riga of ['class="text-[11px]"', 'class="text-[0.6875rem]"', 'class="text-xs"', 'font-size: 0.75rem;', 'font-size: 16px !important']) {
            expect(piccola(riga), riga).toBe(false);
        }
    });
});
