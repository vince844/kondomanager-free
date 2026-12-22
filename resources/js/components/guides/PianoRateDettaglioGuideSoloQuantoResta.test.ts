// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della pagina del piano (`PianoRateDettaglioGuide.vue`), scheda «Stampe e altro»: le due scelte dello scadenziario, «Tutto il piano» e «Solo
 * quanto resta» (Coda 1126, decisione 1598), con il caso di Bianchi, e le parole che la guida prende dal menu e dalla stampa.
 */
import { describe, expect, test } from 'vitest';
import { readFileSync } from 'node:fs';
import { mount } from '@vue/test-utils';

import PianoRateDettaglioGuide from './PianoRateDettaglioGuide.vue';

const passa = { template: '<div><slot /></div>' };

function sezione(id: string): string {
    const w = mount(PianoRateDettaglioGuide, {
        props: { open: true },
        global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa } },
    });

    return w.get(`[data-testid="${id}"]`).text().replace(/\s+/g, ' ');
}

describe('PianoRateDettaglioGuide — «Solo quanto resta» nello scadenziario', () => {
    test('le due scelte hanno i nomi del menu, e la frase di «Solo quanto resta» è quella del menu', () => {
        const testo = sezione('guida-solo-quanto-resta');
        const pagina = readFileSync('resources/js/pages/gestionale/pianiRate/PianiRateShow.vue', 'utf8');

        expect(testo).toContain('«Tutto il piano», di serie, stampa le rate come sono nel piano.');
        expect(testo).toContain('«Solo quanto resta» stampa ogni rata al netto di quanto è già pagato e degli acconti non ancora scalati, al giorno della stampa.');
        expect(pagina).toContain('Tutto il piano');
        expect(pagina).toContain('Solo quanto resta');
        expect(pagina).toContain('Ogni rata al netto di quanto è già pagato e degli acconti non ancora scalati, al ');
        expect(pagina).toContain('Le rate come sono nel piano.');
    });

    test('l\'acconto va sulla rata che lo scalerà, e la stampa lo dice con le parole che usa', () => {
        const testo = sezione('guida-solo-quanto-resta');
        const stampa = readFileSync('resources/views/pdf/gestionale/_tabella_quanto_resta.blade.php', 'utf8');

        expect(testo).toContain('L\'acconto è della gestione e si toglie una volta sola, dalla rata da cui lo scalerà l\'emissione: la prossima da emettere, anche di un altro piano della gestione.');
        expect(testo).toContain('Una rata pagata tutta dice «pagata» e conta zero.');
        expect(stampa).toContain('Un acconto si toglie dalla rata da cui lo scalerà l\'emissione');
        expect(stampa).toContain('«pagata»: la rata è pagata tutta');
    });

    test('il caso di Bianchi: acconto di € 150,00, 1ª rata di € 300,00, la stampa dice € 150,00 e il piano resta di € 300,00 anche dopo l\'emissione', () => {
        const testo = sezione('guida-solo-quanto-resta');

        expect(testo).toContain('Un caso: Bianchi ha versato un acconto di € 150,00 e la 1ª rata è di € 300,00. '
            + 'Con «Solo quanto resta» la stampa dice € 150,00 «di € 300,00»; il piano resta di € 300,00: l\'emissione della 1ª, con la casella spuntata, scalerà l\'acconto e la rata sarà pagata per € 150,00.');
        expect(testo).not.toContain('finché l\'emissione');
    });

    test('la convocazione allega le rate intere', () => {
        expect(sezione('guida-solo-quanto-resta')).toContain('La convocazione dell\'assemblea allega sempre «Tutto il piano», le rate intere che l\'assemblea approva.');
        expect(readFileSync('app/Services/Assemblee/Convocazione/VersioniDelPreventivo.php', 'utf8')).toContain("'importi' => 'tutto'");
    });
});
