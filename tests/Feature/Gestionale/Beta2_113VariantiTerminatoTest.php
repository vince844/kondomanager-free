<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2 (A7) — le varianti «terminato» delle 30 guardie del gruppo C della tabella stato × azione (M4 del referto della tappa 1).
 * Ogni guardia legge il predicato «chiuso alla scrittura» (approvato o bloccato, decisione 1081), e gli storni il servizio della data
 * (`EsercizioDellaData::perLoStorno`): con l'esercizio terminato passano come con l'in corso, salvo le regole dei punti.
 *
 * La prova legge il codice per tutte e trenta, file per file, e prova il comportamento dove la guardia si raggiunge da un modello o da un servizio:
 * la fattura (`FatturaPassiva.php:320`, `FatturaPassivaService.php:1122`) e lo storno della regolazione (`StornaRegolazioneImmediataAction.php:68`).
 * Lo storno dell'incasso delle rate nel terminato è in `Beta2_113GuardieChiusoAllaScritturaTest`, quello dell'incasso da terzi in `IncassoDaTerziTest`,
 * quello della fattura (G19) e del pagamento (G22) in `Beta2_113PuntiDelGiornaleTest`.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\FatturaPassivaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

/**
 * Le 30 righe del gruppo C, per file: il predicato che la guardia legge, quante volte almeno, e le righe della tabella (alla base della tappa 1).
 * Gli storni (le ultime quattro) non leggono più lo stato dell'originale: chiedono al servizio della data (1.13.0-beta.2, M1 e G13).
 */
const BVT_GUARDIE = [
    'app/Models/Gestionale/FatturaPassiva.php' => ['ChiusoAllaScrittura', 1, ':320'],
    'app/Services/Gestionale/FatturaPassivaService.php' => ['ChiusoAllaScrittura', 1, ':1122'],
    'app/Services/Gestionale/PagamentoFornitoreService.php' => ['ChiusoAllaScrittura', 2, ':565, :2006, :2027'],
    'app/Http/Requests/Gestionale/Movimenti/UpdatePagamentoFornitoreRequest.php' => ['ChiusoAllaScrittura', 1, ':143'],
    'app/Http/Controllers/Gestionale/Movimenti/PagamentoFornitoreController.php' => ['ChiusoAllaScrittura', 1, ':664'],
    'app/Models/Gestionale/Cassa.php' => ['ChiusoAllaScrittura', 1, ':162'],
    'app/Http/Controllers/Gestionale/Casse/CassaController.php' => ['ChiusoAllaScrittura', 1, ':365'],
    'app/Actions/Cassa/RegistraAperturaCassaAction.php' => ['ChiusoAllaScrittura', 1, ':156'],
    'app/Http/Controllers/Gestionale/Movimenti/RendicontoConguaglioController.php' => ['ChiusoAllaScrittura', 1, ':124'],
    'app/Http/Controllers/Gestionale/PianiConti/Conti/LettureDiFineAnnoController.php' => ['ChiusoAllaScrittura', 2, ':37, :54'],
    'app/Services/Gestionale/LettureDiFineAnno.php' => ['ChiusoAllaScrittura', 1, ':274'],
    'app/Http/Controllers/Gestionale/PianiRate/PianoRateController.php' => ['ChiusoAllaScrittura', 1, ':1535, :1544'],
    'app/Services/Gestionale/FattureToccateDallaModifica.php' => ['ChiusoAllaScrittura', 3, ':215, :226, :258'],
    'app/Services/Subentro/SpeseAssegnateNelPassaggio.php' => ['ChiusoAllaScrittura', 1, ':142'],
    'app/Services/Gestionale/CommissioniSenzaVoce.php' => ['ChiusoAllaScrittura', 1, ':164'],
    'app/Services/Gestionale/InvioDeiFogli.php' => ['ChiusoAllaScrittura', 3, ':180, :313, :550'],
    'app/Services/Gestionale/ConguaglioDelRendiconto.php' => ['ChiusoAllaScrittura', 1, ':800'],
    'app/Services/Subentro/FermataDopoScrivi.php' => ['ChiusoAllaScrittura', 1, ':2699'],
    'app/Actions/Gestionale/Movimenti/StornaGirocontoAction.php' => ['EsercizioDellaData::perLoStorno', 1, ':76'],
    'app/Actions/Gestionale/Movimenti/StornaIncassoDaTerziAction.php' => ['EsercizioDellaData::perLoStorno', 1, ':71'],
    'app/Actions/Gestionale/Movimenti/StornaRegolazioneImmediataAction.php' => ['EsercizioDellaData::perLoStorno', 1, ':68'],
    'app/Actions/Gestionale/Movimenti/StornoIncassoRateAction.php' => ['EsercizioDellaData::perLoStorno', 1, ':212'],
];

it('il predicato delle guardie: il terminato riceve registrazioni come l\'in corso, l\'approvato e il bloccato no', function () {
    expect(collect(['aperto', 'terminato', 'approvato', 'bloccato'])->mapWithKeys(fn ($s) => [$s => Esercizio::statoChiusoAllaScrittura($s)])->all())
        ->toBe(['aperto' => false, 'terminato' => false, 'approvato' => true, 'bloccato' => true]);
});

it('ognuna delle 30 guardie del gruppo C legge il predicato, o per gli storni il servizio della data: nessuna confronta più lo stato a mano', function () {
    $mancano = [];
    foreach (BVT_GUARDIE as $file => [$predicato, $quante, $righe]) {
        $codice = (string) file_get_contents(base_path($file));
        if (preg_match_all('/'.preg_quote($predicato, '/').'/i', $codice) < $quante) {
            $mancano[] = "{$file} {$righe}";
        }
    }

    expect($mancano)->toBe([])
        ->and(array_sum(array_map(fn (array $g) => count(explode(',', $g[2])), BVT_GUARDIE)))->toBe(30);
});

it('la fattura di un esercizio terminato si elimina e si modifica come quella dell\'in corso; in un approvato o bloccato no (FatturaPassiva:320, FatturaPassivaService:1122)', function (string $stato, bool $bloccata) {
    $ctx = setupContabile();
    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = $ctx;
    $fattura = (new FatturaPassivaService())->registraFattura(datiBase([$condominio, $esercizio, $gestione, $fornitore], [
        'righe' => [['descrizione' => 'Manutenzione ascensore', 'importo_imponibile' => 1000, 'aliquota_iva' => 22, 'conto_id' => $capitolo->id, 'is_sopravvenienza' => false]],
    ]), $condominio->id);
    DB::table('esercizi')->where('id', $esercizio->id)->update(['stato' => $stato]);

    $elimina = $fattura->fresh()->motivoBloccoEliminazione();
    $modifica = app(FatturaPassivaService::class)->motivoBloccoModifica($fattura->fresh());
    if ($bloccata) {
        expect($elimina)->toContain("appartiene all'esercizio «{$esercizio->nome}», {$stato}")->and($modifica)->toContain("La fattura appartiene a un esercizio {$stato}");
    } else {
        expect($elimina)->toBeNull()->and($modifica)->toBeNull();
    }
})->with([
    'in corso' => ['aperto', false],
    'terminato' => ['terminato', false],
    'approvato' => ['approvato', true],
    'bloccato' => ['bloccato', true],
]);

it('lo storno di una regolazione del 20/12/2026 fatto il 15/01/2027: con il 2026 terminato resta nel 2026 alla sua data, come con l\'in corso; con il 2026 bloccato va nel 2027 al suo primo giorno (StornaRegolazioneImmediataAction:68)', function (string $stato, string $nel, string $data) {
    $this->user = be52Utente();
    $s = vrmScenario($this);
    vrmGiorno($this, '2026-12-20');
    $this->actingAs($this->user)->post(route('admin.gestionale.regolazioni-immediate.store', [$s['c']]), [
        'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'conto_id' => $s['bancarie']->id, 'cassa_id' => $s['cassa']->id, 'fornitore_id' => null,
        'data_operazione' => '2026-12-20', 'causale' => 'Bolli di dicembre', 'importo' => 12.00,
    ])->assertSessionHasNoErrors();
    $regolazione = (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('causale', 'Bolli di dicembre')->value('id');
    $e2027 = apriIl2027($s['c']->id, $s['g']->id, $s['e']->id, $stato);
    vrmGiorno($this, '2027-01-15');

    $this->actingAs($this->user)->post(route('admin.gestionale.regolazioni-immediate.storno', [$s['c'], $regolazione]), ['motivo' => 'Addebito annullato dalla banca'])
        ->assertSessionHasNoErrors();

    $storno = DB::table('scritture_contabili')->where('scrittura_padre_id', $regolazione)->first();
    expect($storno)->not->toBeNull()
        ->and((int) $storno->esercizio_id)->toBe($nel === '2026' ? (int) $s['e']->id : (int) $e2027->id)
        ->and(substr((string) $storno->data_competenza, 0, 10))->toBe($data);
})->with([
    'terminato' => ['terminato', '2026', '2026-12-20'],
    'bloccato' => ['bloccato', '2027', '2027-01-01'],
]);
