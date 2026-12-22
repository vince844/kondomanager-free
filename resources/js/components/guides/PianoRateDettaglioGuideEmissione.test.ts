// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della pagina del piano (`PianoRateDettaglioGuide.vue`), scheda «Emissione», a schema: i tre passi per emettere, la tabella di che cosa va a
 * giornale, la rata emessa che ferma il ricalcolo e le quote dei piani di prima della 1.8.0 senza il dettaglio del calcolo. Una prova per ogni cosa che la
 * scheda dice; le scritture le provano i test dell'emissione (`CreditiRevisioneEmissioneTest`, `CreditiEmissioneEstrattoContoTest`).
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PianoRateDettaglioGuide from './PianoRateDettaglioGuide.vue';

const passa = { template: '<div><slot /></div>' };
const STUBS = { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa };
const guida = () => mount(PianoRateDettaglioGuide, { props: { open: true }, global: { stubs: STUBS } });
const testo = () => guida().text().replace(/\s+/g, ' ');

describe('PianoRateDettaglioGuide — la scheda «Emissione»', () => {
    test('emettere in tre passi: il piano approvato, le rate non ancora emesse, il modulo con la causale facoltativa', () => {
        const t = testo();

        expect(t).toContain('Il piano dev\'essere «Approvato».');
        expect(t).toContain('Spunta le rate (le caselle in testa a ogni colonna) o usa «Seleziona tutte»: si scelgono solo quelle non ancora emesse.');
        expect(t).toContain('Premi «Emetti» e scegli la data di registrazione, la causale (facoltativa: senza, il programma usa una dicitura standard) e se mostrarle subito ai condòmini.');
    });

    test('la data dell\'emissione: nell\'esercizio in corso, e dal giorno del riporto per una rata con i saldi della chiusura (Coda 1106)', () => {
        const blocco = guida().find('[data-testid="guida-data-dell-emissione"]').text().replace(/\s+/g, ' ');

        expect(blocco).toContain('La data di registrazione sta nell\'esercizio in corso.');
        expect(blocco).toContain('Una rata con i saldi portati dalla chiusura dell\'anno prima si emette con una data dal giorno del riporto: prima di quel giorno quei saldi erano '
            + 'ancora nell\'anno chiuso, e una data di prima li conterebbe in tutti e due gli anni. La data di oggi, quella che la finestra propone, va sempre bene.');
    });

    test('che cosa va a giornale e che cosa no; fuori dal giornale i casi con «No», anche la quota riportata dalla chiusura, e l\'esito dice perché', () => {
        const t = testo();

        expect(t).toContain('Rata di soli creditiPer ogni quota a credito: la spesa della rata in dare e il credito riportato che la paga in avere, a nome del condòmino.');
        expect(t).toContain('Quota a zero (spesa e credito uguali)Con tutte e due le righe.');
        expect(t).toContain('Rata vuota, o con il credito già usato o rimborsato per interoNon ha niente da portare.');
        expect(t).toContain('Solo quote a credito o a zero senza il dettaglio del calcoloPiani di prima della 1.8.0: vedi sotto.');
        expect(t).toContain('Rata «emessa» senza scrittureL\'ha presa così un passaggio registrato con una versione di prima.');
        // La chiusura della 1.13.0-beta.3: una quota riportata non va a giornale (`EmissioneRateController::fraseQuoteRiportate`).
        expect(t).toContain('Quota riportata dalla chiusura dell\'esercizioIl suo importo è già nel conguaglio o nel saldo del nuovo esercizio. Una rata fatta solo di quote riportate non si emette e resta com\'è.');
        expect(t).toContain('Non vanno a giornale le rate e le quote dei casi con «No», e l\'esito dell\'emissione dice perché.');
    });

    test('l\'acconto scalato all\'emissione: che cosa mostra, spuntato di serie, che cosa scrive, come si annulla', () => {
        const t = testo();

        // prova: resources/js/lib/gestionale/pianiRate/accontiDaScalare.ts «export function spuntateDiSerie»
        expect(t).toContain('Di serie è spuntato: chi ha versato in anticipo si aspetta di trovarlo scalato.');
        // Coda 1193 (decisione 1603 (2)): la casella tolta, con il caso di Rossi.
        // prova: resources/js/lib/gestionale/pianiRate/accontiDaScalare.ts «export function fraseSenzaLoScalo»
        // prova: tests/Feature/Gestionale/Beta6_113SoloQuantoRestaTest.php «Coda 1193 — Rossi: la stampa toglie l'acconto dalla 3ª»
        expect(t).toContain('Se togli la spunta: la rata resta intera, e la finestra lo dice nella riga della persona. Rossi ha € 100,00 di acconto e la 3ª chiede € 250,00: '
            + 'tolta la spunta, la 3ª resta € 250,00. Se lo scadenziario «Solo quanto resta» che hai dato toglieva l\'acconto da quella rata, quella cifra non vale più.');
        expect(t).toContain('L\'acconto che resta: va alla prossima rata che chiede qualcosa alla persona, anche di un altro piano della gestione. Se non ce n\'è, resta a suo credito: la finestra lo dice nella riga.');
        expect(t).toContain('Che cosa scrive: una compensazione con la data dell\'emissione. Rossi ha € 120,00 di acconto e la rata chiede € 400,00: restano € 280,00 da pagare.');
        // prova: app/Http/Controllers/Gestionale/PianiRate/EmissioneRateController.php «$soloScali»
        expect(t).toContain('Come si annulla: annullando l\'emissione; lo scalo non la blocca, e l\'acconto torna alla persona.');
        expect(t).toContain('Una rata con una quota riportata dalla chiusura dell\'esercizio non si annulla: si annulla prima l\'approvazione dell\'esercizio.');
    });

    test('una rata emessa, anche di soli crediti, ferma il ricalcolo: si storna e si annulla l\'emissione', () => {
        const t = testo();

        expect(t).toContain('Una rata emessa, anche di soli crediti, ferma il ricalcolo del piano (vedi «Ricalcola»).');
        expect(t).toContain('Per ricalcolare: storna gli incassi, le compensazioni o i rimborsi che la toccano, poi annulla l\'emissione.');
    });

    test('le quote dei piani di prima della 1.8.0: che cosa resta fuori, che cosa mostrano le altre pagine, come portarle a giornale', () => {
        const t = testo();

        expect(t).toContain('Piani di prima della 1.8.0: quote senza il dettaglio del calcolo');
        expect(t).toContain('Una quota a credito, o a zero, senza il dettaglio resta fuori da sola: il programma non separa la spesa dal credito riportato. L\'esito nomina la persona e la rata.');
        expect(t).toContain('A credito: il condòmino tiene il credito, da usare o rimborsare.');
        expect(t).toContain('A zero: la spesa della rata e il credito riportato che la paga si pareggiano e restano fuori tutti e due; non c\'è niente da usare né da rimborsare, anche se l\'estratto conto può mostrare a credito il saldo pregresso.');
        expect(t).toContain('Se le altre quote della rata vanno a giornale, la card «Crediti da riallineare» degli incassi tiene la quota ferma fra le voci che restano come sono, anche dopo lo storno di un incasso o di un rimborso che ne ha usato il credito.');
        expect(t).toContain('Una rata fatta solo di quote ferme resta in bozza, e così la mostra la pagina del piano; il perché lo dice l\'esito dell\'emissione.');
        expect(t).toContain('Per portare la quota a giornale:');
        const passi = [...guida().element.querySelectorAll('details ol li')].map((li) => (li.textContent ?? '').replace(/\s+/g, ' ').trim());
        expect(passi).toEqual([
            'controlla il saldo pregresso della persona (prima della 1.8.0 si sottraeva invece di sommare);',
            'storna incassi, compensazioni e rimborsi;',
            'annulla le emissioni;',
            'ricalcola il piano.',
        ]);
    });
});
