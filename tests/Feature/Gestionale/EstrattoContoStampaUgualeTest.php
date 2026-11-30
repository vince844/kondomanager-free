<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il calcolo dell'estratto conto di una persona sta in un servizio con l'esercizio come parametro ({@see \App\Services\Gestionale\EstrattoContoDellaPersona}):
 * il fascicolo per il legale lo stampa per gli esercizi dei piani delle rate, la pagina per gli esercizi del suo menu. Il PDF di un esercizio solo, quello del
 * fascicolo, è quello di prima, parola per parola (scritto qui com'era prima dello spostamento). La stampa della pagina segue il menu: di serie il solo
 * esercizio di oggi, con le stesse righe e le stesse cifre, il titolo che dice gli esercizi, il saldo iniziale con da dove viene e la riga «Saldo a oggi».
 */

use App\Http\Controllers\Gestionale\PianiRate\EstrattoContoAnagraficaController;

require_once __DIR__.'/FascicoloLegaleScenario.php';

beforeEach(function () {
    $this->user = smaUtente();
    $this->withoutVite();
});

it('spostato il calcolo in un servizio, il PDF dell\'estratto conto della pagina dice lo stesso, e il calcolo della pagina è quello del servizio', function () {
    fslSenzaPdftotext($this);
    $s = fslScenario($this);
    $s['c']->update(['indirizzo' => 'Via Verdi 12, 20121 Milano (MI)']);
    $this->travelTo('2026-04-10 10:00:00');
    lcdIncassa($this, $s, 'rossi', [lcdQuota($s, 'rossi', 1) => 10000, lcdQuota($s, 'rossi', 2) => 4000], '2026-04-10');
    $this->travelTo('2026-05-20 10:00:00');
    $rossi = $s['persone']['rossi'];

    $r = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto.print', ['condominio' => $s['c']->id, 'anagrafica' => $rossi->id]));
    expect($r->status())->toBe(200);
    $testo = str_replace([(string) $rossi->codice_fiscale, (string) $rossi->email], ['[CF]', '[EMAIL]'], fslTesto((string) $r->getContent(), '-layout'));
    fwrite(STDERR, "\n" . $testo . "\n");

    expect($testo)->toBe(ECS_PAGINA);

    // Il calcolo della pagina (`buildLedger`, che `show()` e `print()` usano) è quello del servizio, e il PDF del servizio per lo stesso esercizio è quello della pagina.
    $servizio = app(\App\Services\Gestionale\EstrattoContoDellaPersona::class);
    // L'esercizio corrente della pagina: con il 2025 e il 2026 aperti, il più recente (Coda 646, decisione 707 (4)), dove stanno anche le emissioni del suo piano.
    $esercizio = $s['e'];
    $metodo = new ReflectionMethod(EstrattoContoAnagraficaController::class, 'buildLedger');
    $dellaPagina = $metodo->invoke(app(EstrattoContoAnagraficaController::class), $s['c'], $esercizio, $rossi);
    expect($servizio->ledger($s['c'], $esercizio, $rossi))->toEqual($dellaPagina);
    $pdfDelServizio = $servizio->pdf($s['c'], $esercizio, $rossi);
    expect(str_replace([(string) $rossi->codice_fiscale, (string) $rossi->email], ['[CF]', '[EMAIL]'], fslTesto($pdfDelServizio, '-layout')))->toBe(ECS_ATTESO);

    // Con un altro esercizio come parametro: il 2025, che la pagina non stampa perché il suo esercizio corrente è il 2026.
    $altro = fslTesto($servizio->pdf($s['c'], $s['e2025'], $rossi));
    expect($altro)->toContain('Esercizio: Esercizio 2025 | (dal 01/01/2025 al 31/12/2025)')
        ->toContain('MOVIMENTI CONTABILI ESERCIZIO 2025');
});

/**
 * La stampa della pagina, di serie: le righe e le cifre di prima, divise per esercizio. Il titolo dice gli esercizi; la riga d'apertura dice che il saldo
 * iniziale è riportato dal 2025 (nascosto); in fondo al blocco «Saldo a oggi».
 */
const ECS_PAGINA_SOSTITUZIONI = [
    'Esercizio: Esercizio 2026 | (dal 01/01/2026 al 31/12/2026) | Stampato' => 'Esercizio: 2026 | Stampato',
    '01/01/2026 — Saldo iniziale esercizio — — € 0,00' => 'Esercizio 2026 · aperto Saldo iniziale 01/01/2026 — — — € 0,00 Riportato dall\'esercizio 2025',
    'Interno A (Int. A) SALDO FINALE TOTALE ADDEBITI' => 'Interno A (Int. A) Saldo a oggi € 1.060,00 SALDO FINALE TOTALE ADDEBITI',
];

/**
 * Il testo del PDF della pagina com'era prima dello spostamento (il codice fiscale e l'email della persona tolti: cambiano da una prova all'altra), con
 * l'esercizio della pagina che dalla 1.12.0-beta.14 è il più recente dei due aperti, il 2026 (Coda 646): le righe sono le stesse.
 */
const ECS_ATTESO = 'Via Verdi 12 Via Verdi 12, 20121 Milano (MI) C.F. ESTRATTO CONTO — ROSSI Esercizio: Esercizio 2026 | (dal 01/01/2026 al 31/12/2026) | Stampato il '
    . '20/05/2026 12:00 ANAGRAFICA UNITÀ IMMOBILIARI Rossi Int. A (proprietario · 100%) CF: [CF] ✉ [EMAIL] SALDO INIZIALE TOTALE ADDEBITI TOTALE VERSATO '
    . 'SALDO FINALE € 0,00 € 1.200,00 € 140,00 € 1.060,00 PAREGGIO RATE EMESSE E ADDEBITI INCASSI REGISTRATI DA VERSARE MOVIMENTI CONTABILI ESERCIZIO 2026 '
    . 'ADDEBITI PAGAMENTI DATA PROTOCOLLO DESCRIZIONE SALDO (DARE) (AVERE) 01/01/2026 — Saldo iniziale esercizio — — € 0,00 02/01/2026 SCR-2026-00001 '
    . 'Emissione Rata n.1 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 100,00 ▲ Quota Rata n.1 - Preventivo 2026 • Rata n.1 (Scad. 05/11/2025) PAGATA • '
    . 'Interno A (Int. A) 02/01/2026 SCR-2026-00002 Emissione Rata n.2 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 200,00 ▲ Quota Rata n.2 - Preventivo '
    . '2026 • Rata n.2 (Scad. 05/12/2025) PARZIALE • Interno A (Int. A) 02/01/2026 SCR-2026-00003 Emissione Rata n.3 - Preventivo 2026 Ordinaria 2026 € '
    . '100,00 — € 300,00 ▲ Quota Rata n.3 - Preventivo 2026 • Rata n.3 (Scad. 05/03/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00004 Emissione '
    . 'Rata n.4 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 400,00 ▲ Quota Rata n.4 - Preventivo 2026 • Rata n.4 (Scad. 05/04/2026) NON PAGATA • Interno A '
    . '(Int. A) 02/01/2026 SCR-2026-00005 Emissione Rata n.5 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 500,00 ▲ Quota Rata n.5 - Preventivo 2026 • Rata '
    . 'n.5 (Scad. 05/05/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00006 Emissione Rata n.6 - Preventivo 2026 Ordinaria 2026 € 100,00 — € '
    . '600,00 ▲ Quota Rata n.6 - Preventivo 2026 • Rata n.6 (Scad. 05/06/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00007 Emissione Rata n.7 - '
    . 'Preventivo 2026 Ordinaria 2026 € 100,00 — € 700,00 ▲ Quota Rata n.7 - Preventivo 2026 • Rata n.7 (Scad. 05/07/2026) NON PAGATA • Interno A (Int. A) '
    . '02/01/2026 SCR-2026-00008 Emissione Rata n.8 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 800,00 ▲ Quota Rata n.8 - Preventivo 2026 • Rata n.8 (Scad. '
    . '05/08/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00009 Emissione Rata n.9 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 900,00 ▲ Quota '
    . 'Rata n.9 - Preventivo 2026 • Rata n.9 (Scad. 05/09/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00010 Emissione Rata n.10 - Preventivo '
    . '2026 Ordinaria 2026 € 100,00 — € 1.000,00 ▲ Quota Rata n.10 - Preventivo 2026 • Rata n.10 (Scad. 05/10/2026) NON PAGATA • Interno A (Int. A) '
    . '02/01/2026 SCR-2026-00011 Emissione Rata n.11 - Preventivo 2026 Ordinaria 2026 € 100,00 — € 1.100,00 ▲ Quota Rata n.11 - Preventivo 2026 • Rata n.11 '
    . '(Scad. 05/11/2026) NON PAGATA • Interno A (Int. A) 02/01/2026 SCR-2026-00012 Emissione Rata n.12 - Preventivo 2026 Ordinaria 2026 € 100,00 — € '
    . '1.200,00 ▲ Quota Rata n.12 - Preventivo 2026 • Rata n.12 (Scad. 05/12/2026) NON PAGATA • Interno A (Int. A) Documento emesso il 20/05/2026 Pagina 1 di '
    . '2 Professione esercitata ai sensi della legge 14 gennaio 2013, n.4 Via Verdi 12 Via Verdi 12, 20121 Milano (MI) C.F. ADDEBITI PAGAMENTI DATA '
    . 'PROTOCOLLO DESCRIZIONE SALDO (DARE) (AVERE) 10/04/2026 INC-2026-00001 Bonifico Ordinaria 2026 — € 100,00 € 1.100,00 ▲ Incasso rata n.1 • A copertura '
    . 'Rata n.1 (Scad. 05/11/2025) • Interno A (Int. A) 10/04/2026 INC-2026-00001 Bonifico Ordinaria 2026 — € 40,00 € 1.060,00 ▲ Incasso rata n.2 • A '
    . 'copertura Rata n.2 (Scad. 05/12/2025) • Interno A (Int. A) SALDO FINALE TOTALE ADDEBITI TOTALE VERSATO € 1.060,00 € 1.200,00 € 140,00 DA VERSARE '
    . 'Documento redatto ai sensi dell\'art. 63 disp. att. c.c. (riscossione dei contributi condominiali). Il mancato pagamento entro la scadenza indicata '
    . 'può comportare gli interessi di mora al tasso del condominio (artt. 1224 e 1282 c.c.). Documento emesso il '
    . '20/05/2026 Pagina 2 di 2 Professione esercitata ai sensi della legge 14 gennaio 2013, n.4';

define('ECS_PAGINA', str_replace(array_keys(ECS_PAGINA_SOSTITUZIONI), array_values(ECS_PAGINA_SOSTITUZIONI), ECS_ATTESO));
