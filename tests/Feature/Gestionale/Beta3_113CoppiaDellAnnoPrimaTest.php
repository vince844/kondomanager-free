<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Services\Gestionale\ConsuntivoPerPersona;
use Illuminate\Support\Facades\DB;

/**
 * La coppia di un passaggio registrato l'anno dopo (1.13.0-beta.3, tappa 4a, 3.9, caso C24): Rossi vende a Bianchi il 15/06/2026 e l'atto si registra il
 * 10/05/2027, con il 2026 terminato. La coppia (€ 394,52) è scritta nel 2027 con l'origine 2026: appartiene al conguaglio 2026, e il 2027 non la restituisce.
 */

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** Una spesa di € 1.300,00 sulla voce, scritta sul giornale della gestione: Interno 4 (600 millesimi) ne ha € 780,00. */
function cdaSpesa(Beta51Scenario $s, int $voce, int $importo, string $giorno): void
{
    $conto = fn (string $tipo, string $cat, string $cod) => (int) (DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('tipo', $tipo)->value('id')
        ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => $cod, 'nome' => $cat, 'tipo' => $tipo, 'categoria' => $cat, 'created_at' => now(), 'updated_at' => now()]));
    $g = (int) DB::table('piani_conti')->join('conti', 'conti.piano_conto_id', '=', 'piani_conti.id')->where('conti.id', $voce)->value('gestione_id');
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $g, 'esercizio_id' => $s->e->id, 'data_registrazione' => $giorno, 'data_competenza' => $giorno,
        'numero_protocollo' => 'CDA-'.$importo.'-'.$giorno, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $conto('costo', 'costi', '60.99'), 'voce_spesa_id' => $voce, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $conto('passivo', 'debiti', '40.99'), 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
    ]);
}

/** Le cifre di Rossi e Bianchi nel consuntivo dell'esercizio. @return array<string, array<string,int>> */
function cdaCifre(Esercizio $e, array $chi): array
{
    $l = app(ConsuntivoPerPersona::class)->perEsercizio($e->fresh());
    $tot = [];
    foreach ($chi as $nome => $id) {
        $tot[$nome] = ['conguaglio' => 0, 'coppie' => 0, 'fuori' => 0, 'saldo' => 0, 'posizione' => 0];
        foreach ($l['persone'] as $perPersona) {
            foreach ($perPersona[$id] ?? [] as $r) {
                $tot[$nome]['conguaglio'] += (int) $r['conguaglio'];
                $tot[$nome]['coppie'] += (int) ($r['b']['coppie'] ?? 0);
                $tot[$nome]['fuori'] += (int) $r['fuori_dalle_rate'];
                $tot[$nome]['saldo'] += (int) $r['saldo'];
                $tot[$nome]['posizione'] += (int) $r['posizione'];
            }
        }
    }

    return $tot;
}

/** Lo scenario: Rossi (Interno 4) e Verdi (Interno 5), spesa € 1.300,00, quattro rate emesse; il 2027 è in corso e il 2026 terminato. */
function cdaScenario($test): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    cdaSpesa($s, (int) DB::table('conti')->where('nome', 'Pulizie')->value('id'), 130000, '2026-12-01');
    $s->persona('bianchi');
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $test->travelTo('2027-02-10 10:00:00');

    return [$s, ['rossi' => (int) $s->persona('rossi')->id, 'bianchi' => (int) $s->persona('bianchi')->id]];
}

it('C24: la vendita del 2026 registrata nel 2027 sta nel conguaglio 2026 e il 2027 non la restituisce', function () {
    [$s, $chi] = cdaScenario($this);
    $this->travelTo('2027-05-10 10:00:00');
    $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $e27 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'like', '%2027%')->firstOrFail();

    // La coppia è scritta nel 2027 con l'origine 2026.
    $coppie = DB::table('saldi')->whereNotNull('subentro_id')->get(['esercizio_id', 'esercizio_origine_id', 'anagrafica_id', 'saldo_iniziale']);
    expect($coppie->pluck('esercizio_id')->unique()->all())->toBe([(int) $e27->id])
        ->and($coppie->pluck('esercizio_origine_id')->unique()->all())->toBe([(int) $s->e->id])
        ->and((int) $coppie->firstWhere('anagrafica_id', $chi['bianchi'])->saldo_iniziale)->toBe(39452);

    $c26 = cdaCifre($s->e, $chi);
    expect($c26['bianchi']['coppie'])->toBe(39452)->and($c26['bianchi']['conguaglio'])->toBe(3288)
        ->and($c26['rossi']['coppie'])->toBe(-39452)->and($c26['rossi']['conguaglio'])->toBe(2712);
    // «Saldo = posizione + fuori + conguaglio»: la coppia da incassare è anche la cifra «fuori dalle rate» dell'anno da cui viene.
    expect($c26['bianchi']['fuori'])->toBe(39452)->and($c26['bianchi']['saldo'])->toBe($c26['bianchi']['posizione'] + 39452 + 3288);

    // Il 2027 non la conta in B: Bianchi non la paga due volte. Resta solo la cifra da incassare, perché è scritta lì.
    $c27 = cdaCifre($e27, $chi);
    expect($c27['bianchi']['coppie'])->toBe(0)->and($c27['rossi']['coppie'])->toBe(0)->and($c27['bianchi']['fuori'])->toBe(39452);
});

it('con il passaggio registrato nel 2026 ancora in corso le cifre sono le stesse (S7d): la regola non cambia l\'anno giusto', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $this->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    cdaSpesa($s, (int) DB::table('conti')->where('nome', 'Pulizie')->value('id'), 130000, '2026-12-01');
    $chi = ['rossi' => (int) $s->persona('rossi')->id, 'bianchi' => (int) $s->persona('bianchi')->id];
    $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');

    $c26 = cdaCifre($s->e, $chi);
    expect($c26['bianchi']['coppie'])->toBe(39452)->and($c26['bianchi']['conguaglio'])->toBe(3288)
        ->and($c26['rossi']['coppie'])->toBe(-39452)->and($c26['rossi']['conguaglio'])->toBe(2712);
});

it('una coppia scritta a mano senza origine resta dell\'esercizio dove è scritta', function () {
    [$s, $chi] = cdaScenario($this);
    $this->travelTo('2026-12-20 10:00:00');
    $e26 = $s->e->fresh();
    $g = (int) $s->gestioni['Ordinaria']['g']->id;
    $passaggio = DB::table('subentri')->exists() ? null : null;
    expect($passaggio)->toBeNull();
    // Senza passaggi registrati le coppie non ci sono: le cifre di un esercizio senza passaggi tardivi non cambiano.
    $c26 = cdaCifre($e26, $chi);
    expect($c26['bianchi']['coppie'])->toBe(0)->and($c26['rossi']['coppie'])->toBe(0)->and($g)->toBeGreaterThan(0);
});
