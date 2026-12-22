<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.4, Coda 1096: dopo «Blocca» le righe del riporto non dicono più di toglierle con «Annulla l'approvazione» o «Rifai le scelte», che con l'anno
 * bloccato si rifiutano, ma la strada che resta: un saldo scritto a mano nell'esercizio in corso. Lo stesso per il rifiuto di un'altra approvazione.
 * Cifre in centesimi; segno positivo = debito.
 *
 * Anche con il 2026 approvato e il 2027, l'anno della riga, bloccato: «Annulla l'approvazione» del 2026 chiede di annullare prima quella del 2027, che
 * non si annulla più. E il rifiuto di un piano che prova a dividere la riga dice la stessa strada.
 *
 * Non copre: le altre frasi della chiusura dopo «Blocca» che restano da rileggere (scritte nel verbale della beta).
 */

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Esercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\VersioniDelRendiconto;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Il 2026 approvato, con una riga del riporto di € 300,00 per Bianchi nell'ordinaria del 2027, in corso. */
function rdbCaso($test): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $chiusura = cdpChiusura($s['e26'], $s['e27']);
    $saldo = cdpSaldo($chiusura, (int) $s['ordinaria']->id, (int) $s['persone']['bianchi']->id, (int) $s['immobili']['B']->id, 30000);

    return $s + ['chiusura' => $chiusura, 'saldo' => $saldo];
}

it('approvato, la frase dice «Annulla l\'approvazione» e «Rifai le scelte»; dopo «Blocca» dice che la riga non si toglie più e che si corregge con un saldo scritto a mano', function () {
    $s = rdbCaso($this);
    expect($s['saldo']->fresh()->fraseDelRiporto())->toBe('Questa riga viene dalla chiusura del 2026: si toglie con «Annulla l\'approvazione» o «Rifai le scelte».');

    ChiusuraDellEsercizio::blocca($s['c'], $s['e26'], $this->user);
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::BLOCCATO);

    $frase = $s['saldo']->fresh()->fraseDelRiporto();
    expect($frase)->toBe('Questa riga viene dalla chiusura del 2026, che è bloccato: non si toglie più, e una correzione si fa con un saldo scritto a mano nell\'esercizio in corso. ' . \App\Models\Saldo::FRASE_DOVE_VA_IL_SALDO)
        ->not->toContain('Annulla')->not->toContain('Rifai');

    // La frase non indica un gesto che si rifiuta: «Annulla l'approvazione» e «Rifai le scelte» con l'anno bloccato.
    expect(fn () => ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), \App\Models\Gestionale\ChiusuraEsercizio::FATTO_SOPRAVVENUTO, null, $this->user))
        ->toThrow(ChiusuraRifiutataException::class)
        ->and(fn () => ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user))->toThrow(ChiusuraRifiutataException::class);

    // I rifiuti di Modifica, Sblocca ed Elimina portano la frase nuova.
    $this->actingAs($this->user)->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $s['saldo']]))->assertSessionHasErrors(['saldo' => $frase]);
    $this->actingAs($this->user)->post(route('admin.gestionale.saldi.sblocca', [$s['c'], $s['saldo']]))->assertSessionHasErrors(['saldo' => $frase]);
    expect((int) Saldo::find($s['saldo']->id)->saldo_iniziale)->toBe(30000);
});

it('dopo «Blocca» la strada c\'è davvero: un saldo scritto a mano nell\'esercizio in corso, sulla stessa persona, unità e gestione, accanto alla riga del riporto', function () {
    $s = rdbCaso($this);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e26'], $this->user);

    $this->actingAs($this->user)->from('/saldi')->post(route('admin.gestionale.saldi.store', [$s['c']]), [
        'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['B']->id, 'gestione_id' => $s['ordinaria']->id, 'saldo_iniziale' => -5000,
    ])->assertSessionHasNoErrors();

    $scritto = Saldo::where('esercizio_id', $s['e27']->id)->whereNull('chiusura_id')->where('anagrafica_id', $s['persone']['bianchi']->id)->sole();
    expect((int) $scritto->saldo_iniziale)->toBe(-5000)
        ->and((int) Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone']['bianchi']->id)->where('gestione_id', $s['ordinaria']->id)->sum('saldo_iniziale'))->toBe(25000);
});

it('la pagina dei saldi mostra la frase nuova sotto il lucchetto della riga, anche se l\'esercizio d\'origine arriva con alcune colonne', function () {
    $s = rdbCaso($this);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e26'], $this->user);

    $saldo = Saldo::with('esercizioOrigine:id,nome,data_inizio,data_fine')->find($s['saldo']->id);
    expect($saldo->fraseDelRiporto())->toContain('che è bloccato: non si toglie più');

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.saldi.index', [$s['c']]))->assertOk()->viewData('page')['props'];
    $righe = collect($props['immobili'])->flatMap(fn ($i) => $i['saldi'])->where('id', $s['saldo']->id)->values();
    expect($righe)->toHaveCount(1)->and($righe[0]['frase_del_riporto'])->toContain('che è bloccato: non si toglie più');
});

it('un\'altra approvazione del rendiconto di un anno bloccato: la frase non indica più «Annulla l\'approvazione»', function () {
    $s = rdbCaso($this);
    expect(VersioniDelRendiconto::fraseDelRiportoGiaScritto((int) $s['e26']->id))->toBe('Il conguaglio del 2026 è già nel 2027: prima «Annulla l\'approvazione».');

    ChiusuraDellEsercizio::blocca($s['c'], $s['e26'], $this->user);
    expect(VersioniDelRendiconto::fraseDelRiportoGiaScritto((int) $s['e26']->id))
        ->toBe('Il conguaglio del 2026 è già nel 2027, e il 2026 è bloccato: un\'altra approvazione non si registra più. Una correzione si registra nell\'esercizio in corso.');
});

it('il 2026 approvato e il 2027, dove sta la riga, bloccato: la frase non manda ad annullare, e il rifiuto dell\'annullamento non chiede un gesto che si rifiuta', function () {
    $s = rdbCaso($this);
    // Il 2027 bloccato senza la sua chiusura: basta lo stato, è quello che guardano la frase e la guardia.
    Esercizio::whereKey($s['e27']->id)->update(['stato' => Esercizio::BLOCCATO]);

    expect($s['saldo']->fresh()->fraseDelRiporto())
        ->toBe('Questa riga viene dalla chiusura del 2026 ed è nel 2027, che è bloccato: non si toglie più, e una correzione si fa con un saldo scritto a mano nell\'esercizio in corso. ' . \App\Models\Saldo::FRASE_DOVE_VA_IL_SALDO);

    try {
        ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), \App\Models\Gestionale\ChiusuraEsercizio::FATTO_SOPRAVVENUTO, null, $this->user);
        $this->fail('L\'annullamento doveva rifiutarsi.');
    } catch (ChiusuraRifiutataException $e) {
        expect($e->getMessage())->toBe('Il 2027 è già bloccato: il suo rendiconto parte da questo riporto, e la sua approvazione non si annulla più. Una correzione si registra nell\'esercizio in corso.')
            ->not->toContain('Annulla prima');
    }

    // Con il 2027 soltanto approvato la frase di prima resta: lì «Annulla prima l'approvazione del 2027» è una strada vera.
    Esercizio::whereKey($s['e27']->id)->update(['stato' => Esercizio::APPROVATO]);
    expect(fn () => ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), \App\Models\Gestionale\ChiusuraEsercizio::FATTO_SOPRAVVENUTO, null, $this->user))
        ->toThrow(ChiusuraRifiutataException::class, 'Il 2027 è già approvato: il suo rendiconto parte da questo riporto. Annulla prima l\'approvazione del 2027.');
    expect($s['saldo']->fresh()->fraseDelRiporto())->toBe('Questa riga viene dalla chiusura del 2026: si toglie con «Annulla l\'approvazione» o «Rifai le scelte».');
});

it('un piano che prova a dividere a mano la riga del riporto: il rifiuto dice la stessa strada della riga, prima e dopo «Blocca»', function () {
    $s = rdbCaso($this);
    $richiesta = new \App\Http\Requests\Gestionale\PianoRate\CreatePianoRateRequest();
    $richiesta->setRouteResolver(fn () => new class($s['c']) {
        public function __construct(private $condominio) {}

        public function parameter($chiave, $predefinito = null) { return $chiave === 'condominio' ? $this->condominio : $predefinito; }
    });
    $errore = fn (): string => \Illuminate\Support\Facades\Validator::make(
        ['saldi_config' => [['saldo_id' => $s['saldo']->id]]],
        ['saldi_config.*.saldo_id' => $richiesta->rules()['saldi_config.*.saldo_id']]
    )->errors()->first('saldi_config.0.saldo_id');

    expect($errore())->toBe('Il piano prende com\'è la riga del riporto, senza dividerla a mano. Questa riga viene dalla chiusura del 2026: si toglie con «Annulla l\'approvazione» o «Rifai le scelte».');

    ChiusuraDellEsercizio::blocca($s['c'], $s['e26'], $this->user);
    expect($errore())->toBe('Il piano prende com\'è la riga del riporto, senza dividerla a mano. Questa riga viene dalla chiusura del 2026, che è bloccato: non si toglie più, e una correzione si fa con un saldo scritto a mano nell\'esercizio in corso. ' . \App\Models\Saldo::FRASE_DOVE_VA_IL_SALDO);
});
