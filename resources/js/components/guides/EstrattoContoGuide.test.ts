// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida dell'estratto conto di una persona, nella finestra di lato.
 *
 * - Aperta, mostra le sue parti: il menu «Azioni», le sei card, gli addebiti personali con le tre porte e il libro, quando un addebito non si annulla,
 *   il credito, gli accordi, i versamenti per conto di altri, chi risponde in solido, le lettere, la tabella con la legenda, la stampa; chiusa non c'è.
 * - Dice le cose che la pagina fa oggi: «Spese del ritardo» (non più il nome di prima), le sei card con «Rate emesse e addebiti», le tre porte, i perché
 *   di un addebito che non si annulla.
 * - Ogni nome tra virgolette basse che la guida cita (un pulsante, una card, una scheda, un conto, un bollino) c'è davvero nei sorgenti della pagina, dei
 *   suoi pezzi, delle altre due porte e dei servizi che scrivono quei nomi. «N» sta per il numero che la pagina scrive.
 * - Le parole che il programma non usa non ci sono.
 *
 * Che cosa NON copre: che ogni frase sia vera sul server; le frasi sono state controllate una per una sul codice quando la guida è stata scritta.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./EstrattoContoGuide.vue')).default;

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const sorgenteGuida = leggi('resources/js/components/guides/EstrattoContoGuide.vue');
// Nei sorgenti l'apostrofo dentro le stringhe è `\'`: si legge com'è a video.
const sorgentiPagina = [
    'resources/js/pages/gestionale/pianiRate/EstrattoContoAnagrafica.vue',
    'resources/js/components/gestionale/incassi/FinestraSpostaAcconto.vue', 'resources/js/components/gestionale/incassi/FinestraRimborsaAcconto.vue',
    'resources/js/lib/gestionale/incassi/acconto.ts', 'resources/js/pages/gestionale/dashboard/components/CreditiDaCompensareWidget.vue',
    'resources/js/components/gestionale/movimenti/incassi/DataTableRowActions.vue',
    'resources/js/lib/gestionale/pianiRate/statoRigaEstratto.ts',
    'resources/js/components/gestionale/addebiti/AddebitiDellaPersona.vue',
    'resources/js/components/gestionale/addebiti/NuovoAddebitoDialog.vue',
    'resources/js/components/gestionale/addebiti/AddebitaSpesaDialog.vue',
    'resources/js/lib/gestionale/addebiti/addebiti.ts', 'resources/js/lib/gestionale/addebiti/accessori.ts',
    'resources/js/components/gestionale/pianiRate/FinestraStampaEstratto.vue', 'resources/js/components/gestionale/pianiRate/RigaRapidaAnniPrima.vue',
    'resources/js/components/gestionale/accordi/AccordiDellaPersona.vue',
    'resources/js/components/gestionale/fascicolo/FascicoliDellaPersona.vue',
    'resources/js/components/gestionale/fascicolo/FascicoloLegaleDialog.vue',
    'resources/js/lib/gestionale/debiti/accordiRientro.ts',
    'resources/js/components/gestionale/movimenti/incassi/RicevutaDialog.vue',
    'resources/js/pages/gestionale/movimenti/rateScadute/RateScadute.vue',
    'resources/js/pages/gestionale/pianiRate/PianiRateShow.vue',
    'resources/js/pages/gestionale/movimenti/rendiconto/Conguaglio.vue',
    'resources/js/components/gestionale/movimenti/rendiconto/RendicontoSchede.vue',
    'app/Services/CondominioService.php',
    'app/Services/Gestionale/Accessori/AccessoriDaIncassare.php',
    'app/Services/Gestionale/Addebiti/AddebitiIndividuali.php',
    // 1.12.0-beta.13: le lettere per PEC dalla casella dello studio (la finestra, la corrispondenza, la casella, la consegna).
    'resources/js/components/gestionale/lettere/RegistroLettere.vue', 'resources/js/components/gestionale/lettere/LettereDialog.vue',
    'resources/js/lib/gestionale/lettere/lettere.ts', 'resources/js/lib/gestionale/lettere/consegnaProvata.ts', 'app/Services/Posta/PecDelloStudio.php',
    'app/Services/Posta/ConsegnaDellaPec.php', 'resources/js/components/gestionale/seiMesi/SeiMesiPerAgireWidget.vue',
].map(leggi).join('\n').replace(/\\'/g, '\'').replace(/\s+/g, ' ');

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la guida dell\'estratto conto', () => {
    test('aperta mostra le sue parti, chiusa non c\'è', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: false } });
        await flushPromises();
        expect(document.body.querySelector('[data-testid="guida-estratto-conto"]')).toBeNull();

        await w.setProps({ open: true });
        await flushPromises();
        const guida = document.body.querySelector('[data-testid="guida-estratto-conto"]');
        expect(guida).not.toBeNull();
        expect([...guida!.querySelectorAll('h3')].map((h) => (h.textContent ?? '').trim())).toEqual([
            'Il menu «Azioni»', 'Gli esercizi', 'Le sei card', 'Gli addebiti personali', 'Quando un addebito non si annulla', 'Il credito: «Compensa» e «Rimborsa»', 'L\'acconto senza quote: «Sposta…» e «Rimborsa…»',
            'Gli accordi di rientro', 'I versamenti per conto di altri', 'Chi risponde in solido', 'Le lettere e la corrispondenza', 'La lettera per PEC nella corrispondenza', 'La tabella dei movimenti',
            'La stampa',
        ]);
        expect([...guida!.querySelectorAll('h4')].map((h) => (h.textContent ?? '').trim())).toEqual(['Le tre porte di «Nuovo addebito»', 'Nel libro dei movimenti']);
    });

    test('dice le sei card, i quattro addebiti, le tre porte, i perché di un addebito che resta, con il nome nuovo delle spese', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: true } });
        await flushPromises();
        const testo = (document.body.querySelector('[data-testid="guida-estratto-conto"]')!.textContent ?? '').replace(/\s+/g, ' ');
        for (const card of ['Saldo iniziale.', 'Totale addebiti.', 'Totale versato.', 'Saldo finale.', 'Credito disponibile.', 'Addebiti personali.']) {
            expect(testo).toContain(card);
        }
        expect(testo).toContain('per questo la card di «Totale addebiti» dice «Rate emesse e addebiti»');
        for (const tipo of ['Il contributo.', 'La spesa di una sola unità già fatturata.', 'Le spese del ritardo.', 'Gli interessi di mora.']) {
            expect(testo).toContain(tipo);
        }
        expect(testo).toContain('Questa pagina, per un contributo o una spesa già fatturata');
        expect(testo).toContain('in «Da addebitare a una persona», «Addebita a una persona»');
        expect(testo).toContain('La scheda «Conguaglio» del rendiconto, in «Le uscite che nessuno paga»');
        expect(testo).toContain('Con un incasso, o un credito usato.');
        expect(testo).toContain('In un accordo di rientro, in corso o chiuso, che lo riconosce');
        expect(testo).toContain('Con l\'esercizio chiuso.');
        expect(testo).toContain('«Spese del ritardo»');
        expect(testo).not.toContain('Addebita una spesa');
        // Il riquadro del credito dice il netto della persona, e il rimborso a chi ha da versare chiede una conferma.
        expect(testo).toContain('Il netto della persona sulle rate emesse');
        expect(testo).toContain('Il credito di un\'altra persona non toglie mai dal suo debito.');
        expect(testo).toContain('il programma chiede «Rimborsi lo stesso?»');
        expect(testo).not.toContain('Non toglie il debito delle altre rate');
        // Con credito e debito su gestioni diverse, una riga per gestione: il credito di una gestione non toglie dal debito di un'altra.
        expect(testo).toContain('Il credito di una gestione copre le rate della stessa gestione.');
        expect(testo).toContain('non un solo «da versare» di € 80,00');
        expect(testo).not.toContain('la «i» divide il lordo per gestione');
        // Coda 422 e 848 (3): le righe sotto i due totali, e il riporto di una rata non ancora emessa nel netto.
        expect(testo).toContain('Le righe sotto i due totali.');
        expect(testo).toContain('Un pagamento con il credito sta da tutte e due le parti: il saldo non cambia.');
        expect(testo).toContain('e il riporto già nei conti di una rata non ancora emessa');
    });

    test('dice gli esercizi: il menu a caselle, il riporto con «Mostra i movimenti» e «Nascondi», l\'esercizio chiuso, la stampa', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: true } });
        await flushPromises();
        const testo = (document.body.querySelector('[data-testid="guida-esercizi"]')?.textContent ?? '').replace(/\s+/g, ' ');
        for (const frase of ['«Esercizi da leggere e stampare», a caselle', 'Di serie solo l\'esercizio di oggi', '«Mostra i movimenti» li apre; «Nascondi» li richiude',
            'i movimenti degli esercizi dopo non entrano', 'Si legge com\'era alla sua fine e non si modifica', 'Segue il menu']) {
            expect(testo, frase).toContain(frase);
        }
    });

    test('dice l\'esercizio chiuso com\'era, i movimenti dopo l\'esercizio di oggi, e le finestre dopo un addebito', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: true } });
        await flushPromises();
        const testo = (document.body.querySelector('[data-testid="guida-estratto-conto"]')!.textContent ?? '').replace(/\s+/g, ' ');
        for (const frase of ['lo stato che avevano alla sua fine', 'conta quelli fino a quell\'esercizio', 'una riga sotto il menu lo dice',
            'nella stampa «A DEBITO» al posto di «DA VERSARE»', 'e il pulsante che registra resta spento finché non cambi qualcosa']) {
            expect(testo, frase).toContain(frase);
        }
    });

    test('l\'acconto senza quote: la frase, «Sposta…» che paga le rate come «Nuovo incasso» e «Rimborsa…» dalla cassa, con «Storna» per tornare indietro', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: true } });
        await flushPromises();
        const sezione = document.body.querySelector('[data-testid="guida-acconto-senza-quote"]');
        expect(sezione).not.toBeNull();
        const testo = (sezione!.textContent ?? '').replace(/\s+/g, ' ');
        for (const frase of ['non ha quote', 'Senza quote nella gestione Cortile: spostalo o rimborsalo e due pulsanti', 'la dashboard, in «Crediti da compensare»', 'dalla più vecchia, come in «Nuovo incasso»',
            'il resto rimane dov\'era', 'la prima emissione propone di scalarlo', 'La parte versata per le rate dell\'anno dopo non si sposta', 'denaro che esce da una cassa', 'con «Storna»']) {
            expect(testo, frase).toContain(frase);
        }
    });

    test('la stampa passa dalla finestra con gli esercizi, e le due finestre degli addebiti hanno i nomi di oggi', async () => {
        w = mount(Guida, { attachTo: document.body, props: { open: true } });
        await flushPromises();
        const testo = (document.body.querySelector('[data-testid="guida-estratto-conto"]')!.textContent ?? '').replace(/\s+/g, ' ');
        expect(testo).toContain('«Estratto conto», nel menu «Azioni», apre la finestra «Stampa l\'estratto conto»');
        expect(testo).toContain('«Apri il PDF» lo apre in un\'altra scheda del browser');
        expect(testo).toContain('«Una spesa già fatturata»');
        expect(testo).toContain('«Spesa per il ritardo»');
        expect(testo).not.toContain('«Che cos\'è»');
    });

    test('ogni nome tra virgolette basse c\'è nella pagina, nei suoi pezzi o nei servizi che lo scrivono', () => {
        // Le prove nei commenti (`<!-- prova: file:riga «testo» -->`) sono righe di codice, non nomi della pagina.
        const citati = [...new Set([...sorgenteGuida.replace(/<!--[\s\S]*?-->/g, ' ').matchAll(/«([^»]+)»/g)].map((m) => m[1].replace(/\s+/g, ' ')))];
        expect(citati.length).toBeGreaterThan(40);
        // «N» è il numero che la pagina scrive con `{{ … }}`.
        const nellaPagina = (nome: string) => new RegExp(nome.split(/\bN\b/).map((p) => p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
            .join('(?:\\{\\{[^}]+\\}\\}|\\$\\{[^}]+\\})')).test(sorgentiPagina);
        expect(citati.filter((nome) => !nellaPagina(nome))).toEqual([]);
    });

    test('nessuna parola che il programma non usa, e nessuna etichetta a pillola', () => {
        // 1.12.0-beta.13 (decisioni 577 e 588): «Consegnata» si dice della PEC con la ricevuta del gestore; la parte della lettera per PEC la nomina, il resto no.
        const senzaLaPec = sorgenteGuida.replace(/<section data-testid="guida-corrispondenza-pec">[\s\S]*?<\/section>/, ' ');
        const testo = senzaLaPec.replace(/<!--[\s\S]*?-->/g, ' ').replace(/\/\*[\s\S]*?\*\//g, ' ').toLowerCase();
        for (const parola of ['dovut', 'esigibil', 'pronto', 'pronta', 'conforme', 'regolare', 'fisiologic', 'consegnat', 'recapitat', 'notificat', 'garant']) {
            expect(testo, parola).not.toContain(parola);
        }
        expect(sorgenteGuida).not.toContain('rounded-full');
    });
});
