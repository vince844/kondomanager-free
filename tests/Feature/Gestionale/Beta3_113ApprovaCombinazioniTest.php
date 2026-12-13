<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * Le combinazioni di «Approva il 2026» sul caso A, come il condominio 290 (1.13.0-beta.3, tappa 5): «Aspetta il riparto» e «Riporta» per ognuna delle scelte
 * dell'inquilino senza rate, delle rate mai emesse, della gestione che il 2027 non ha e delle rate non pagate: 1 + 4 × 2 × 2 × 2 = 33. Il verbale non dice il riparto.
 * Le cifre sono scritte a mano in {@see apcAttese()}; i gesti sono le rotte della pagina. Per ogni combinazione: i saldi di ognuno per gestione, le rate, il
 * giornale, «Rifai le scelte» e «Annulla» che rimettono tutto com'era, e una seconda approvazione con altre scelte che dà le cifre di quelle.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('«Riporta»: i saldi, le rate, il giornale; «Rifai le scelte» e «Annulla» rimettono tutto com\'era; una seconda approvazione dà le cifre di altre scelte', function (array $c) {
    $s = apcCasoA($this, ['emetti_tetto' => $c['mai_emesse'] === 'adesso']);
    apcControllaPrima($s, $c);
    $prima = chiFoto($s);

    apcApprova($this, $s, apcScelte($s, $c));
    apcControlla($s, $c);

    // «Rifai le scelte»: l'esercizio torna terminato, le righe e le rate sono quelle di prima, il giornale pure.
    apcGesto($this, $s, 'rifai')->assertSessionHasNoErrors()->assertRedirect();
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->latest('id')->value('stato'))->toBe(ChiusuraEsercizio::ANNULLATA);
    apcControllaPrima($s, $c);
    expect(gdcNonTorna((int) $s['c']->id))->toBe([]);

    // Un'altra strada, con altre scelte: le cifre sono quelle di quelle scelte, non di prima.
    $altra = apcAltra($c);
    apcApprova($this, $s, apcScelte($s, $altra));
    apcControlla($s, $altra);

    // «Annulla»: di nuovo com'era, anche per le scelte dell'inquilino e per le gestioni agganciate.
    apcGesto($this, $s, 'annulla', ['motivo' => ChiusuraEsercizio::ERRORE_MATERIALE, 'nota' => ''])->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect(chiFoto($s))->toEqual($prima);
    apcControllaPrima($s, $c);
    expect(gdcNonTorna((int) $s['c']->id))->toBe([])->and(RendicontoVersione::find($s['versione']->id)->stato)->not->toBe(RendicontoVersione::APPROVATA);
})->with(fn () => apcCombinazioni());

/** Le tabelle che «Aspetta il riparto» non deve toccare: le righe del riporto, le rate, le scelte e le gestioni. */
function apcSenzaRiporto(array $foto): array
{
    return array_intersect_key($foto, array_flip(['saldi', 'rate_quote', 'scelte_inquilino_senza_rate', 'esercizio_gestione', 'conti', 'fotografie_del_preventivo']));
}

it('«Aspetta il riparto»: l\'esercizio è approvato e nessuna cifra si muove; poi «Registra l\'approvazione del riparto» e «Riporta il conguaglio» danno le cifre di «Riporta»', function () {
    $c = ['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'nel_saldo'];
    $s = apcCasoA($this);
    $prima = chiFoto($s);

    apcApprova($this, $s, apcScelte($s, ['riparto' => 'aspetta'] + $c));
    $chiusura = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->sole();
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and($chiusura->nuovo_esercizio_id)->toBeNull()->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and(apcSenzaRiporto(chiFoto($s)))->toEqual(apcSenzaRiporto($prima))->and(Saldo::count())->toBe(0);
    // Nessuna cifra nel giornale: Rossi deve la sola quarta rata, e il tetto non ha ancora la sua seconda.
    expect(apcDevePrima($s, $c))->toBe(['rossi' => 24000, 'bianchi' => 0, 'galli' => 0, 'verdi' => 0]);
    foreach (apcDevePrima($s, $c) as $chi => $deve) {
        expect(apcDeveNelGiornale($s, $chi))->toBe($deve);
    }
    expect(gdcNonTorna((int) $s['c']->id))->toBe([]);

    // Il riparto si approva in un'altra riunione; poi il conguaglio si riporta con le scelte di «Riporta».
    apcGesto($this, $s, 'riparto', ['data_delibera' => '2027-02-10', 'numero_verbale' => '3'])->assertSessionHasNoErrors();
    expect(RendicontoVersione::find($s['versione']->id)->riparto_approvato)->toBeTrue();
    apcApprova($this, $s, apcScelte($s, $c));
    apcControlla($s, $c);

    apcGesto($this, $s, 'rifai')->assertSessionHasNoErrors()->assertRedirect();
    expect(chiFoto($s))->toEqual($prima);
    apcControllaPrima($s, $c);
});

it('«Aspetta il riparto» e poi «Riporta il conguaglio» senza registrare il riparto: con «il verbale non lo dice» si può, e le cifre sono quelle di «Riporta»', function () {
    $c = ['riparto' => 'riporta', 'inquilino' => 'due', 'mai_emesse' => 'adesso', 'gestione' => 'sua', 'non_pagate' => 'restano'];
    $s = apcCasoA($this, ['emetti_tetto' => true]);
    $prima = chiFoto($s);

    apcApprova($this, $s, apcScelte($s, ['riparto' => 'aspetta'] + $c));
    expect(ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->sole()->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and(Saldo::count())->toBe(0);
    apcApprova($this, $s, apcScelte($s, $c));
    apcControlla($s, $c);

    apcGesto($this, $s, 'annulla', ['motivo' => ChiusuraEsercizio::FATTO_SOPRAVVENUTO, 'nota' => 'prova'])->assertSessionHasNoErrors();
    expect(chiFoto($s))->toEqual($prima);
    apcControllaPrima($s, $c);
});

it('senza le scelte «Approva» si ferma, dice quali mancano e non scrive niente', function (string $emessa) {
    $s = apcCasoA($this, ['emetti_tetto' => $emessa === 'adesso']);
    $prima = chiFoto($s);
    apcGesto($this, $s, '', ['scelte' => []])->assertSessionHasErrors(['rifiuto', 'motivo_del_rifiuto']);
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
    // Una scelta alla volta: finché ne manca una il clic si ferma, e quando ci sono tutte passa.
    $c = ['riparto' => 'riporta', 'inquilino' => 'condominio', 'mai_emesse' => $emessa, 'gestione' => 'sua', 'non_pagate' => 'nel_saldo'];
    $tutte = apcScelte($s, $c);
    // La scelta dell'inquilino manca solo se non ce n'è una salvata: quella della versione vale come mandata.
    foreach (array_keys(array_diff_key($tutte, ['inquilini' => 1] + ($emessa === 'adesso' ? ['rate_mai_emesse' => 1] : []))) as $manca) {
        apcGesto($this, $s, '', ['scelte' => array_diff_key($tutte, [$manca => 1])])->assertSessionHasErrors('rifiuto');
        expect(chiFoto($s))->toEqual($prima, "senza «{$manca}» il clic non scrive")->and(ChiusuraEsercizio::count())->toBe(0);
    }
    \App\Models\Gestionale\SceltaInquilinoSenzaRate::query()->delete();
    apcGesto($this, $s, '', ['scelte' => array_diff_key($tutte, ['inquilini' => 1])])->assertSessionHasErrors('rifiuto');
    expect(session('errors')->first('rifiuto'))->toContain('Verdi')->and(ChiusuraEsercizio::count())->toBe(0);
    apcApprova($this, $s, $tutte);
    apcControlla($s, $c);
})->with(['rate mai emesse da confermare' => ['conguaglio'], 'rate mai emesse già emesse' => ['adesso']]);

it('un pagamento a metà prima del clic: le rate non pagate portano solo ciò che resta, e «Rifai le scelte» rimette il versato com\'era', function (string $nonPagate) {
    // Dopo la versione e prima del clic Rossi versa € 100,00 della sua quarta rata (€ 240,00), e Bianchi € 400,00 della seconda del tetto già emessa (€ 900,00).
    $s = apcCasoA($this, ['emetti_tetto' => true]);
    $tetto = ['g' => $s['tetto']['g'], 'piano' => $s['tetto']['piano']] + $s;
    lcdIncassa($this, $s, 'rossi', [lcdQuota($s, 'rossi', 4) => 10000], '2027-02-10');
    lcdIncassa($this, $tetto, 'bianchi', [lcdQuota($tetto, 'bianchi', 2) => 40000], '2027-02-10');
    $prima = chiFoto($s);
    $nelSaldo = $nonPagate === 'nel_saldo';
    $c = ['riparto' => 'riporta', 'inquilino' => 'condominio', 'mai_emesse' => 'adesso', 'gestione' => 'sua', 'non_pagate' => $nonPagate];

    apcApprova($this, $s, apcScelte($s, $c));
    // Conguagli come negli altri casi (Rossi € 224,00 e € 96,00, Bianchi € 168,00 e € 72,00); in più: di Rossi € 140,00 (€ 240,00 − € 100,00), di Bianchi € 500,00 (€ 900,00 − € 400,00),
    // di Rossi € 1.200,00 e di Galli € 900,00 per la seconda rata intera.
    expect(apcSaldi($s, 'rossi'))->toBe(['ord' => 22400 + ($nelSaldo ? 14000 : 0), 'tetto' => 9600 + ($nelSaldo ? 120000 : 0)])
        ->and(apcSaldi($s, 'bianchi'))->toBe(['ord' => 16800, 'tetto' => 7200 + ($nelSaldo ? 50000 : 0)])
        ->and(apcSaldi($s, 'galli'))->toBe(['ord' => 7800, 'tetto' => 7200 + ($nelSaldo ? 90000 : 0)])
        ->and(chiResta($s, 'rossi', 4))->toBe($nelSaldo ? 0 : 14000)->and(apcRestaSuRata($s, $s['tetto']['piano'], 'bianchi', 2))->toBe($nelSaldo ? 0 : 50000);
    // Il versato: chi ha pagato la metà ha ancora quel versato più ciò che la chiusura ha portato.
    $q = \App\Models\Gestionale\RataQuote::findOrFail(lcdQuota($tetto, 'bianchi', 2));
    expect([(int) $q->importo, (int) $q->importo_pagato, (int) $q->riportato])->toBe($nelSaldo ? [90000, 90000, 50000] : [90000, 40000, 0]);
    // Il giornale: Rossi deve i conguagli € 320,00, il resto della quarta € 140,00 e la seconda del tetto € 1.200,00; Bianchi € 240,00, € 500,00 della seconda.
    expect(apcDeveNelGiornale($s, 'rossi'))->toBe(22400 + 9600 + 14000 + 120000)->and(apcDeveNelGiornale($s, 'bianchi'))->toBe(16800 + 7200 + 50000)->and(gdcNonTorna((int) $s['c']->id))->toBe([]);

    apcGesto($this, $s, 'rifai')->assertSessionHasNoErrors()->assertRedirect();
    expect(chiFoto($s))->toEqual($prima)->and(apcDeveNelGiornale($s, 'rossi'))->toBe(14000 + 120000)->and(apcDeveNelGiornale($s, 'bianchi'))->toBe(50000);
})->with(['restano' => ['restano'], 'nel saldo' => ['nel_saldo']]);
