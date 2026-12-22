// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della creazione del piano rate (`PianoRateGuide.vue`), scheda delle scadenze: la distribuzione del preventivo fra le rate (la PR 77, 1.13.0-beta.1).
 *
 * Ciò che la guida dice si legge nei sorgenti: i tre modi del menu e il passaggio a «Percentuali» con la prima modifica (`PianiRateNew.vue`,
 * `scriviPercentuale`); il totale a 100,00 % o al preventivo (`PianoRateController::store`); un valore sopra zero per ogni rata
 * (`CreatePianoRateRequest`, `pesi_rate.*` con `min:1`); i saldi pregressi che restano a parti uguali (`GenerateRateQuotesAction`, `tutte_rate` con la
 * fettina, non con i pesi); la colonna «Importo indicativo» della tabella; il ricalcolo che si ferma se le scadenze non sono più quante i pesi
 * (`GenerateRateQuotesAction`); la pagina del piano che mostra i valori solo con percentuali o importi (`PianiRateShow.vue`, niente con le rate uguali).
 *
 * Cosa resta scoperto: il calcolo delle quote, che ha le sue prove (`PianoRatePercentualiTest`, `PianoRatePesiCascateTest`); le altre schede.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PianoRateGuide from './PianoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };
const sorgente = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');

function sezione(): string {
    return mount(PianoRateGuide, {
        props: { open: true },
        global: {
            stubs: {
                Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
                Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa,
            },
        },
    }).get('[data-testid="guida-distribuzione-rate"]').text().replace(/\s+/g, ' ');
}

describe('PianoRateGuide — la distribuzione delle rate', () => {
    test('i tre modi hanno i nomi del menu, e cambiare una percentuale indicativa passa a «Percentuali»', () => {
        const testo = sezione();
        const pagina = sorgente('resources/js/pages/gestionale/pianiRate/PianiRateNew.vue');

        for (const nome of ['Rate uguali', 'Percentuali', 'Importi in euro']) {
            expect(testo).toContain(nome);
            expect(pagina).toContain(`label: '${nome}'`);
        }
        expect(testo).toContain('Le percentuali sono indicative: se ne cambi una, si passa a «Percentuali».');
        expect(pagina).toContain("if (form.distribuzione_rate !== 'percentuali') cambiaDistribuzione('percentuali');");
    });

    test('il totale fa 100,00 % o il preventivo, e ogni rata ha un valore sopra zero', () => {
        const testo = sezione();
        const controller = sorgente('app/Http/Controllers/Gestionale/PianiRate/PianoRateController.php');
        const richiesta = sorgente('app/Http/Requests/Gestionale/PianoRate/CreatePianoRateRequest.php');

        expect(testo).toContain('Il totale fa 100,00 %.');
        expect(testo).toContain('La somma fa il preventivo da distribuire.');
        expect(controller).toContain("$obiettivo = $modo === 'percentuali' ? 10000 : $this->preventivoDaDistribuire($pianoRate);");
        expect(controller).toContain('if (array_sum($pesi) !== $obiettivo) {');

        expect(testo).toContain('Ogni rata ha un valore sopra zero.');
        expect(richiesta).toMatch(/'pesi_rate\.\*'\s*=>\s*\[[^\]]*'min:1'/);
    });

    test('i saldi pregressi seguono «Debiti pregressi» e «Crediti pregressi», e la pagina del piano mostra la distribuzione', () => {
        const testo = sezione();
        const quote = sorgente('app/Actions/PianoRate/GenerateRateQuotesAction.php');
        const ripartizione = sorgente('app/Actions/PianoRate/RipartizionePregresso.php');

        expect(testo).toContain('I saldi pregressi non seguono questa scelta: seguono «Debiti pregressi» e «Crediti pregressi». Con «A esaurimento» il credito scala ogni rata fino al suo importo.');
        expect(quote).toContain("'tutte_rate' => $calcolaFettina(");
        // PR 86: le parti uguali con la fettina, e «A esaurimento» con la capienza della rata (la sua quota della spesa).
        expect(ripartizione).toContain("'tutte_rate' => $rata > 0 ? GenerateRateQuotesAction::fettina($importo, $numeroRate, $rata) : 0,");
        expect(ripartizione).toContain('$capienza = $rata > 0 ? max(0, $quotaOrdinaria($totale, $rata) + $partiDebito[$rata]) : 0;');
        expect(sorgente('resources/js/pages/gestionale/pianiRate/PianiRateNew.vue')).toContain("const etichettePregresso = { debiti: 'Debiti pregressi', crediti: 'Crediti pregressi' };");

        expect(testo).toContain('Con «Percentuali» o «Importi in euro» la pagina del piano mostra i valori scelti.');
        const pagina = sorgente('resources/js/pages/gestionale/pianiRate/PianiRateShow.vue');
        expect(pagina).toContain('Distribuzione del preventivo:');
        // Con «Rate uguali» `regole_rate` è vuoto e la riga non c'è.
        expect(pagina).toContain("if (!regole?.rate?.length) return '';");
    });

    test('la tabella dice la parte del preventivo, e il ricalcolo si ferma se le scadenze non tornano', () => {
        const testo = sezione();

        expect(testo).toContain("Prima di salvare, la tabella mostra ogni rata con la data e la sua parte del preventivo, l'«Importo indicativo».");
        expect(sorgente('resources/js/pages/gestionale/pianiRate/PianiRateNew.vue')).toContain('>Importo indicativo</th>');

        expect(testo).toContain('Se le scadenze non sono più quante le rate, il ricalcolo si ferma e lo dice.');
        expect(sorgente('app/Actions/PianoRate/GenerateRateQuotesAction.php')).toContain("'Il numero di scadenze generate deve coincidere con il numero di rate configurate.'");
    });
});
