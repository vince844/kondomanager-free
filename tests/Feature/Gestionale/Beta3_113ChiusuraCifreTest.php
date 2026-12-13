<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il riporto della chiusura, caso per caso con le sue cifre (1.13.0-beta.3, tappa 4a): i casi C1–C30 della specifica. I piani, le emissioni e gli incassi sono
 * quelli delle rotte vere.
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RataQuote;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\RiportoDellaChiusura;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

// Dopo ogni prova il giornale torna con i saldi e con le letture per persona (tappa 4b).
afterEach(fn () => gdcControllaTutto());

it('C1: «restano sulle rate»: il conguaglio va nel saldo, e la rata resta da pagare', function () {
    $s = chiCaso($this);
    expect(chiDeve($s, 'bianchi') + 10000)->toBe(30000);
    chiApprova($this, $s, ['rate_non_pagate' => ChiusuraEsercizio::RESTANO]);

    expect(chiSaldi($s, 'bianchi'))->toBe([10000])->and(chiSaldi($s, 'rossi'))->toBe([10000])->and(chiResta($s, 'bianchi', 4))->toBe(20000)->and(chiDeve($s, 'bianchi'))->toBe(30000)
        ->and($s['e26']->fresh()->stato)->toBe('approvato')->and(RataQuote::whereNotNull('chiusura_id')->count())->toBe(0);
    $saldo = Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->first();
    expect($saldo->descrizione)->toBe('Dal 2026: conguaglio € 100,00')->and($saldo->origine)->toBe('automatico')->and((int) $saldo->esercizio_origine_id)->toBe((int) $s['e26']->id)
        ->and($saldo->origine_dichiarata)->toBe('esercizio')->and((bool) $saldo->is_applicato)->toBeFalse()->and((int) $saldo->gestione_id)->toBe((int) $s['g']->id);
});

it('C2: «nel saldo»: la rata va a zero e il saldo dice da che cosa è fatto', function () {
    $s = chiCaso($this);
    $chiusura = chiApprova($this, $s);

    expect(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiResta($s, 'bianchi', 4))->toBe(0)->and(chiDeve($s, 'bianchi'))->toBe(30000)
        ->and(Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->value('descrizione'))->toBe('Dal 2026: conguaglio € 100,00, rate non pagate € 200,00');
    $q = RataQuote::find(lcdQuota($s, 'bianchi', 4));
    expect((int) $q->riportato)->toBe(20000)->and((int) $q->importo_pagato)->toBe(30000)->and((int) $q->chiusura_id)->toBe((int) $chiusura->id)->and($q->stato)->toBe('pagata')
        ->and($q->riportata_il->toDateString())->toBe('2027-02-10')
        ->and($chiusura->rate_non_pagate)->toBe('nel_saldo')->and($chiusura->rate_mai_emesse)->toBeNull()->and($chiusura->stato)->toBe('approvata')->and($chiusura->righe['persone'])->toHaveCount(2);
});

it('C3 e C4: la rata mai emessa torna nel conguaglio, meno l\'acconto già versato', function (int $acconto, int $atteso) {
    $pagate = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000] + ($acconto > 0 ? [4 => $acconto] : []), 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]];
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => $pagate]);
    expect(chiResta($s, 'bianchi', 4))->toBe(30000 - $acconto);
    chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([$atteso])->and(chiResta($s, 'bianchi', 4))->toBe(0)->and(chiDeve($s, 'bianchi'))->toBe($atteso)
        ->and(Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->value('descrizione'))->toContain('rate mai emesse');
})->with(['senza acconto' => [0, 40000], 'con un acconto di € 100,00' => [10000, 30000]]);

it('C3: senza la conferma delle rate mai emesse il clic si ferma', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => []]);
    expect(fn () => chiApprova($this, $s, ['rate_mai_emesse' => null]))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Ci sono rate mai emesse per € 600,00');
    expect(Saldo::count())->toBe(0)->and(ChiusuraEsercizio::count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe('terminato');
});

it('un versato che non torna con gli incassi ferma il clic, e non resta scritto niente', function () {
    $s = chiCaso($this);
    DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 4))->update(['importo_pagato' => 5000]);
    $prima = chiFoto($s);
    expect(fn () => chiApprova($this, $s))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'ha un versato di € 50,00 che non torna con i suoi incassi');
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0);
});

it('C5: il conguaglio a credito è un saldo negativo', function () {
    $s = chiCaso($this, ['spesa' => 230000, 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]]);
    chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([-5000])->and(chiDeve($s, 'bianchi'))->toBe(-5000);
});

it('C6: il conguaglio a credito copre la rata non pagata: nessuna riga da zero, e la rata è segnata', function () {
    $s = chiCaso($this, ['spesa' => 200000]);
    $chiusura = chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([])->and(chiResta($s, 'bianchi', 4))->toBe(0)->and(chiSaldi($s, 'rossi'))->toBe([-20000])
        ->and(collect($chiusura->righe['persone'])->firstWhere('nome', 'Bianchi'))->toMatchArray(['totale' => 0, 'saldo_id' => null, 'conguaglio' => -20000, 'non_pagate' => 20000]);
});

it('C7: il saldo scritto a mano si tiene o si sostituisce, riga per riga', function (string $scelta, array $attesi, int $deve) {
    $s = chiCaso($this);
    $mano = Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['1']->id, 'saldo_iniziale' => -5000, 'origine' => 'manuale', 'is_applicato' => false]);
    expect(fn () => chiApprova($this, $s, ['rate_non_pagate' => 'restano']))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'c\'è già un saldo scritto a mano per Bianchi (− € 50,00)');
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano', 'saldi' => [$mano->id => $scelta]]);
    expect(chiSaldi($s, 'bianchi'))->toBe($attesi)->and(chiDeve($s, 'bianchi'))->toBe($deve)->and($chiusura->tolto['saldi'])->toHaveCount($scelta === 'sostituisci' ? 1 : 0);
})->with(['tienili tutti e due' => ['tieni', [-5000, 10000], 25000], 'sostituisci' => ['sostituisci', [10000], 30000]]);

it('C8: la rata dell\'inquilino va ai proprietari del giorno della scadenza, con scritto di chi era', function () {
    $s = chiRataDellInquilino($this);
    $quota = $s['quota'];
    $letto = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $conguagli = fn (string $chi) => (int) ($letto['persone'][$s['g']->id][$s['persone'][$chi]->id][$s['immobili']['1']->id]['conguaglio'] ?? 0);
    $inquilini = collect($letto['gestioni'][$s['g']->id]['conduttori_senza_rate'] ?? [])->flatMap(fn ($x) => array_keys($x))->all();
    expect($inquilini)->toBe([]);
    chiApprova($this, $s);

    $righe = collect(ChiusuraEsercizio::latest('id')->first()->righe['persone'])->keyBy('nome');
    expect($righe['Galli']['non_pagate'])->toBe(9000)->and($righe['Neri']['non_pagate'])->toBe(6000)->and($righe['Galli']['descrizione'])->toContain('rate non pagate di Verdi € 90,00')
        ->and(array_sum(chiSaldi($s, 'galli')))->toBe($conguagli('galli') + 9000)->and(array_sum(chiSaldi($s, 'neri')))->toBe($conguagli('neri') + 6000)
        ->and((int) RataQuote::find($quota)->riportato)->toBe(15000)->and((int) RataQuote::find($quota)->anagrafica_id)->toBe((int) $s['persone']['verdi']->id);
});

it('C11: la spesa di una sola unità si porta una volta, e il nuovo esercizio non la chiede di nuovo', function () {
    $s = chiCaso($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]],
        'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    $chiusura = chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([22000])->and(collect($chiusura->righe['persone'])->firstWhere('nome', 'Bianchi')['personali'][0]['importo'])->toBe(12000);
    $this->travelTo('2027-12-31 10:00:00');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'bianchi')['personali'])->toBe(0);
});

it('C17: con il riparto «no» niente si riporta; poi il riparto si approva e il conguaglio si riporta', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), [], $this->user);
    expect($chiusura->stato)->toBe('riporto_rinviato')->and(Saldo::count())->toBe(0)->and(RataQuote::whereNotNull('chiusura_id')->count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe('approvato');
    expect(fn () => ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'L\'assemblea non ha ancora approvato il riparto');
    expect(fn () => ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'non è ancora riportato');

    $this->travelTo('2027-05-20 10:00:00');
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-05-18', 'numero_verbale' => '12'], $this->user);
    $chiusura = ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    expect($chiusura->stato)->toBe('approvata')->and(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiResta($s, 'bianchi', 4))->toBe(0)->and($s['e26']->fresh()->stato)->toBe('approvato')
        ->and(ChiusuraEsercizio::count())->toBe(1)->and($chiusura->versione->fresh()->numero_verbale_riparto)->toBe('12');
});

it('C18: lo storno dopo il clic riapre la rata per ciò che è tornato indietro, e il riporto resta', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    lcdStorna($this, $s, $s['incassi']['bianchi'][4]);
    expect(chiResta($s, 'bianchi', 4))->toBe(10000)->and(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiDeve($s, 'bianchi'))->toBe(40000);
});

it('C19: la gestione che il nuovo esercizio non ha: con l\'ordinaria o sulla sua, lo sceglie l\'amministratore', function (string $scelta) {
    $s = chiCaso($this, ['agganciata' => false]);
    expect(fn () => chiApprova($this, $s))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Il 2027 non ha «Ordinaria 2026»');
    $chiusura = chiApprova($this, $s, ['gestioni' => [$s['g']->id => $scelta]]);
    $saldo = Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->first();
    $agganciata = DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id)->exists();
    expect((int) $saldo->saldo_iniziale)->toBe(30000)->and((int) $saldo->gestione_id)->toBe((int) ($scelta === 'ordinaria' ? $s['ordinaria27']->id : $s['g']->id))->and($agganciata)->toBe($scelta === 'sua')
        ->and($saldo->descrizione)->toBe($scelta === 'ordinaria' ? 'Dal 2026, Ordinaria 2026: conguaglio € 100,00, rate non pagate € 200,00' : 'Dal 2026: conguaglio € 100,00, rate non pagate € 200,00')
        ->and($chiusura->tolto['gestioni'])->toHaveCount($scelta === 'sua' ? 1 : 0);
})->with(['con l\'ordinaria' => ['ordinaria'], 'sulla sua gestione' => ['sua']]);

it('C20 e C28: la rata in un accordo di rientro resta sulla rata o va nel saldo, e allora l\'accordo si chiude', function (int $coperti, string $scelta, int $saldo, int $resta) {
    $s = chiCaso($this);
    $accordo = chiAccordo($s, 'bianchi', 4, $coperti === 20000 ? null : $coperti);
    expect(fn () => chiApprova($this, $s))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Scegli che cosa fare delle rate in un accordo di rientro: Bianchi');
    chiApprova($this, $s, ['accordi' => [$accordo => $scelta]]);
    $dopo = DB::table('accordi_rientro')->find($accordo);
    expect(chiSaldi($s, 'bianchi'))->toBe([$saldo])->and(chiResta($s, 'bianchi', 4))->toBe($resta)->and(chiDeve($s, 'bianchi'))->toBe(30000)->and($dopo->chiuso_il === null)->toBe($scelta === 'restano')
        ->and($dopo->nota_chiusura)->toBe($scelta === 'restano' ? null : 'Rate portate nel 2027 con la chiusura del 2026');
})->with(['tutta, resta' => [20000, 'restano', 10000, 20000], 'tutta, nel saldo' => [20000, 'nel_saldo', 30000, 0], 'una parte, resta' => [10000, 'restano', 20000, 10000], 'una parte, nel saldo' => [10000, 'nel_saldo', 30000, 0]]);

it('con «restano sulle rate» dell\'anno gli accordi non si chiedono', function () {
    $s = chiCaso($this);
    chiAccordo($s, 'bianchi', 4, null);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chiSaldi($s, 'bianchi'))->toBe([10000])->and(chiResta($s, 'bianchi', 4))->toBe(20000);
});

it('l\'anteprima non scrive niente e dice le stesse cifre del clic', function () {
    $s = chiCaso($this);
    $prima = chiFoto($s);
    $r = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh());
    expect($r->mancano)->toHaveCount(1)->and($r->mancano[0]['chiave'])->toBe('rate_non_pagate')->and($r->totali['da_decidere_non_pagate'])->toBe(20000);
    $r = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());
    expect($r)->toBeInstanceOf(RiportoDellaChiusura::class)->and($r->siPuoScrivere())->toBeTrue()->and($r->torna())->toBeTrue()
        ->and($r->totali)->toMatchArray(['conguaglio' => 20000, 'non_pagate' => 20000, 'riporto' => 40000])->and(chiFoto($s))->toEqual($prima);
});

it('andata e ritorno: «Annulla» e «Rifai le scelte» rimettono tutto riga per riga, e il clic rifatto dà le stesse cifre', function (string $caso) {
    $cifre = fn ($s) => $caso === 'C8' ? [chiSaldi($s, 'galli'), chiSaldi($s, 'neri'), (int) RataQuote::find($s['quota'])->riportato]
        : [chiSaldi($s, 'bianchi'), chiSaldi($s, 'rossi'), chiResta($s, 'bianchi', 4), chiDeve($s, 'bianchi')];
    $s = match ($caso) {
        'C3' => chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 10000]]]),
        'C6' => chiCaso($this, ['spesa' => 200000]),
        'C8' => chiRataDellInquilino($this),
        'C19' => chiCaso($this, ['agganciata' => false]),
        default => chiCaso($this),
    };
    $altre = [];
    if ($caso === 'C7b') {
        $altre['saldi'] = [Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
            'immobile_id' => $s['immobili']['1']->id, 'saldo_iniziale' => -5000, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Acconto'])->id => 'sostituisci'];
        $this->travelTo('2027-02-11 10:00:00');
    }
    if ($caso === 'C19') {
        $altre['gestioni'] = [$s['g']->id => 'sua'];
    }
    if ($caso === 'C20') {
        $altre['accordi'] = [chiAccordo($s, 'bianchi', 4, null) => 'nel_saldo'];
    }
    chiAndataERitorno($this, $s, $altre, $cifre);
})->with(['C2', 'C3', 'C6', 'C7b', 'C8', 'C19', 'C20']);
