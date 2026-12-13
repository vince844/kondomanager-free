<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Http\Controllers\Gestionale\Esercizi\ApprovazioneEsercizioController;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\Esercizi\StampeDellaChiusura;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * Le stampe della chiusura sul caso A (tre proprietari, un inquilino senza rate, una straordinaria che il nuovo esercizio non ha): per alcune combinazioni di
 * scelte, ogni pagina della stampa del riporto ha il «Passa» che il clic ha scritto, e il riepilogo dice le scelte fatte.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('caso A: ogni pagina ha il saldo scritto, l\'inquilino ha la sua, e il riepilogo dice le scelte', function (array $c) {
    $s = apcCasoA($this, ['emetti_tetto' => $c['mai_emesse'] === 'adesso']);
    $scelte = apcScelte($s, $c);
    $alClic = StampeDellaChiusura::alClic($s['c'], $s['e26']->fresh(), ApprovazioneDellEsercizio::MODO_APPROVA, ApprovazioneEsercizioController::scelteMandate($scelte));
    apcApprova($this, $s, $scelte);
    $chiusura = ChiusuraEsercizio::dellEsercizio($s['e26']->id);

    $tipi = array_column((array) $chiusura->fresh()->righe['stampe'], 'tipo');
    expect($tipi)->toContain('riepilogo')->toContain('riporto');
    $persone = StampaDelRiporto::persone($chiusura, 'tutte');
    expect(count(StampaDelRiporto::dati($chiusura, $persone)))->toBe(count($persone));
    foreach (StampaDelRiporto::dati($chiusura, $persone) as $v) {
        expect($v['passa'])->toBe((int) Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $v['anagrafica_id'])->sum('saldo_iniziale'), $v['nome']);
        $ultima = $v['sezioni'] === [] ? null : end($v['sezioni'])['righe'];
        expect($ultima === null || end($ultima)['testo'] === '= Passa nel 2027')->toBeTrue();
        // Il conto si rifà come lo rifà un condòmino: ogni riga «=» è la somma delle righe sopra, con il segno che la riga scrive.
        foreach ($v['sezioni'] as $z) {
            $conto = null;
            foreach ($z['righe'] as $r) {
                if (str_starts_with($r['testo'], '= ')) {
                    if ($conto !== null) {
                        expect($conto)->toBe((int) $r['importo'], $v['nome'] . ', ' . $z['titolo'] . ': ' . $r['testo']);
                    }
                    $conto = (int) $r['importo'];

                    continue;
                }
                if (str_starts_with($r['testo'], '− ') || str_starts_with($r['testo'], '+ ')) {
                    expect((int) $r['importo'])->toBeGreaterThanOrEqual(0, $v['nome'] . ': ' . $r['testo']);
                }
                $conto = ($conto ?? 0) + (str_starts_with($r['testo'], '− ') ? -1 : 1) * (int) $r['importo'];
            }
        }
    }
    // Verdi, l'inquilino senza rate, ha la sua pagina con il ruolo, quando la scelta gli lascia qualcosa; quando il condominio chiede a lui, la pagina dice
    // la sua parte delle spese e che le rate erano a nome del proprietario.
    $verdi = collect(StampaDelRiporto::dati($chiusura, $persone))->firstWhere('nome', 'Verdi');
    if (in_array($c['inquilino'], ['condominio', 'due'], true)) {
        expect($verdi)->not->toBeNull()->and($verdi['sezioni'][0]['ruolo'])->toBe('inquilino');
        // Con «Due importi» le due pagine dicono la parte concordata, quella del proprietario e quella dell'inquilino.
        if ($c['inquilino'] === 'due') {
            $galli = collect(StampaDelRiporto::dati($chiusura, $persone))->firstWhere('nome', 'Galli');
            expect(collect(array_column($galli['sezioni'][0]['righe'], 'testo'))->contains(fn ($t) => str_contains($t, 'Verdi (inquilino)') && str_ends_with($t, ', come concordato')))->toBeTrue()
                ->and(collect(array_column($verdi['sezioni'][0]['righe'], 'testo'))->contains(fn ($t) => str_ends_with($t, ', come concordato')))->toBeTrue();
            // Il prospetto non le segna «non torna»: lo spostamento è la scelta del clic, e la frase lo dice a tutte e due.
            $prospetto = collect(\App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe']);
            foreach (['Galli', 'Verdi'] as $nome) {
                $riga = $prospetto->firstWhere('nome', $nome);
                expect($riga['torna'])->toBeTrue($nome . ': ' . $riga['causa'])->and($riga['causa'])->toStartWith('Con la scelta «Due importi» del clic, € 40,00 passano da Verdi a Galli.');
            }
        }
    } elseif ($verdi !== null && $verdi['sezioni'] !== []) {
        expect($verdi['sezioni'][0]['ruolo'])->toBe('inquilino');
    }

    $riep = StampeDellaChiusura::dati($chiusura->fresh(), $alClic)['r'];
    $passi = array_column($riep['scelte']['righe'], 'passo');
    expect($passi)->toContain('Inquilino senza rate')->toContain('Rate non pagate')->and($riep['passa']['totale'])->toBe((int) array_sum(array_column($chiusura->righe['persone'], 'totale')));
    $nonPagate = collect($riep['scelte']['righe'])->firstWhere('passo', 'Rate non pagate');
    expect($nonPagate['scelta'])->toBe($c['non_pagate'] === 'restano' ? '«Restano sulle rate»' : '«Vanno nel saldo»');
})->with([
    'rimborsa · restano' => [['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'restano']],
    'condominio · nel saldo' => [['riparto' => 'riporta', 'inquilino' => 'condominio', 'mai_emesse' => 'conguaglio', 'gestione' => 'sua', 'non_pagate' => 'nel_saldo']],
    'due importi · nel saldo' => [['riparto' => 'riporta', 'inquilino' => 'due', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'nel_saldo']],
    'fra loro · restano' => [['riparto' => 'riporta', 'inquilino' => 'fra_loro', 'mai_emesse' => 'adesso', 'gestione' => 'sua', 'non_pagate' => 'restano']],
]);
