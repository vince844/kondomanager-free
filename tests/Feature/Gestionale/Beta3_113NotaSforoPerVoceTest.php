<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1274 (2) e (3): la nota sintetica del rendiconto dice un fatto per ogni voce ordinaria oltre il preventivo («si approva con il
 * rendiconto»), e lo legge dalle voci (speso contro preventivo), non dalle fatture: la strada scelta alla registrazione serve alla nota scritta e al badge.
 *
 * Che cosa non copre: la pagina della nota a video; le righe di «Approva il …» (le legge da `VociOltreIlPreventivo` l'altra costruzione).
 */

use App\Events\Gestionale\FatturaRegistrata;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Gestionale\Esercizi\VociOltreIlPreventivo;
use App\Services\Gestionale\FattiDellaNota;
use App\Services\Gestionale\NotaSinteticaDelRendiconto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/SpesaNonPrevistaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([FatturaRegistrata::class]);
});

/** Il condominio con due voci ordinarie: «Pulizia scale» a € 2.400,00 e «Giardino» a € 1.000,00. */
function nsvScena($test): array
{
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    be52Unita($s, 'C', 'bice', $s['tabella'], 500.0);
    $s['pc'] = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'nome' => 'Piano dei conti']);
    $s['pulizia'] = be52Voce($test, $s, $s['pc'], 'Pulizia scale', 'spesa', '2.400,00');
    $s['giardino'] = be52Voce($test, $s, $s['pc'], 'Giardino', 'spesa', '1.000,00');
    $s['fornitore'] = be52Fornitore();

    return $s;
}

function nsvFattura($test, array $s, int $contoId, float $euro, ?array $override, string $num)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $contoId, $euro, [
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => $override],
    ], $num))->assertSessionHasNoErrors();
}

function nsvRendiconto(string $nota, int $sforo): array
{
    return ['strada' => 'rendiconto', 'motivazione' => $nota, 'importo_sforo' => $sforo, 'strategia_rientro' => 'conguaglio_fine_anno', 'timestamp' => '2026-03-10T10:00:00Z'];
}

/** @return array{fatti: array<string,array>, non: array<string,string>, riepilogo: array} */
function nsvNota(array $s): array
{
    $letture = app(NotaSinteticaDelRendiconto::class)->letture($s['c'], $s['e']);
    $f = app(FattiDellaNota::class)->perEsercizio($s['c'], $s['e'], $letture);

    return ['fatti' => array_column($f['fatti'], null, 'chiave'), 'non' => array_column($f['non_proposti'], 'perche', 'chiave'), 'riepilogo' => $letture['controlli']['riepilogo']];
}

function nsvFrase(array $fatto): string
{
    return str_replace(FattiDellaNota::SPAZIO, ' ', $fatto['frase']);
}

it('una voce oltre il preventivo con la strada del rendiconto e la nota: il fatto con la frase esatta e la nota', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2520.00, nsvRendiconto('aumento ISTAT', 12000), 'FT-1');

    $n = nsvNota($s);
    $chiave = 'Q10:'.$s['pulizia']->id;
    expect($n['fatti'])->toHaveKey($chiave)->and($n['non'])->not->toHaveKey('Q10')
        ->and(nsvFrase($n['fatti'][$chiave]))->toBe('La voce «Pulizia scale» ha superato di € 120,00 il preventivo; si approva con il rendiconto. Nota: aumento ISTAT.')
        ->and($n['fatti'][$chiave]['parte'])->toBe('questioni')->and($n['fatti'][$chiave]['voto'])->toBeNull()->and($n['fatti'][$chiave]['scheda'])->toBe('riepilogo');
});

it('due voci oltre il preventivo: due fatti, ognuno con la sua chiave e la sua cifra; più note della stessa voce unite con «; »', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2520.00, nsvRendiconto('aumento ISTAT', 12000), 'FT-1');
    nsvFattura($this, $s, $s['pulizia']->id, 100.00, nsvRendiconto('turno in più', 10000), 'FT-2');
    nsvFattura($this, $s, $s['giardino']->id, 1050.00, nsvRendiconto('', 5000), 'FT-3');

    $n = nsvNota($s);
    $q10 = array_filter(array_keys($n['fatti']), fn ($k) => str_starts_with($k, 'Q10:'));
    expect($q10)->toHaveCount(2)
        ->and(nsvFrase($n['fatti']['Q10:'.$s['pulizia']->id]))->toBe('La voce «Pulizia scale» ha superato di € 220,00 il preventivo; si approva con il rendiconto. Nota: aumento ISTAT; turno in più.')
        ->and(nsvFrase($n['fatti']['Q10:'.$s['giardino']->id]))->toBe('La voce «Giardino» ha superato di € 50,00 il preventivo; si approva con il rendiconto.');
});

it('la bolletta corretta in modifica oltre il preventivo, senza strada: il fatto c\'è lo stesso, senza nota', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2300.00, null, 'FT-1');
    expect(nsvNota($s)['fatti'])->not->toHaveKey('Q10:'.$s['pulizia']->id);

    $ft = FatturaPassiva::where('numero_documento', 'FT-1')->sole();
    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, [be52Riga($s['pulizia']->id, 2520.00)]))
        ->assertSessionHasNoErrors();

    $n = nsvNota($s);
    expect(nsvFrase($n['fatti']['Q10:'.$s['pulizia']->id]))->toBe('La voce «Pulizia scale» ha superato di € 120,00 il preventivo; si approva con il rendiconto.');
});

it('la fattura stornata non conta: resta la registrata di nuovo, con la sua nota', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2520.00, nsvRendiconto('aumento ISTAT', 12000), 'FT-1');
    $ft = FatturaPassiva::where('numero_documento', 'FT-1')->sole();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $ft->id]))->assertSessionHasNoErrors();

    // Stornata e nessuna registrata di nuovo: la voce rientra nel preventivo, nessun fatto.
    $n = nsvNota($s);
    expect($n['fatti'])->not->toHaveKey('Q10:'.$s['pulizia']->id)->and($n['non']['Q10'])->toBe('Nessuna voce ordinaria ha superato il preventivo.');

    nsvFattura($this, $s, $s['pulizia']->id, 2450.00, nsvRendiconto('aumento ISTAT 2', 5000), 'FT-1bis');
    expect(nsvFrase(nsvNota($s)['fatti']['Q10:'.$s['pulizia']->id]))->toBe('La voce «Pulizia scale» ha superato di € 50,00 il preventivo; si approva con il rendiconto. Nota: aumento ISTAT 2.');
});

it('nessuna voce oltre il preventivo: la frase d\'assenza', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2400.00, null, 'FT-1');

    $n = nsvNota($s);
    expect(array_filter(array_keys($n['fatti']), fn ($k) => str_starts_with($k, 'Q10')))->toBe([])
        ->and($n['non']['Q10'])->toBe('Nessuna voce ordinaria ha superato il preventivo.');
});

it('la voce nata da «Fuori preventivo» (spesa urgente) non è un fatto nuovo: si ratifica, resta Q5; la lettura la esclude', function () {
    $r = snpScenario($this);
    $s = $r['s'];
    $pc = $s->gestioni['Ordinaria 2026']['pc'];
    $finestra = ['nome_voce' => 'Riparazione colonna', 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'show_advanced_percentages' => false, 'origine_decisionale' => 'gestione_corrente', 'data_assemblea' => '',
        'strategia_rientro' => 'conguaglio_fine_anno', 'fondo_patrimoniale_id' => null, 'motivazione_urgenza' => 'Colonna di scarico rotta, allagamento in corso',
        'tipo_ripartizione' => 'millesimale', 'is_ordinario' => true, 'richiede_copertura' => true, 'motivazione_sforo' => 'Colonna di scarico rotta, allagamento in corso'];
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-URG',
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'log_legale_sopravvenienza' => $finestra, 'override_budget' => ['motivazione' => $finestra['motivazione_urgenza'],
            'importo_sforo' => 30000, 'timestamp' => '2026-10-20T10:00:00.000Z', 'strategia_rientro' => 'conguaglio_fine_anno', 'fondo_patrimoniale_id' => null]],
        'righe' => [['descrizione' => 'Riparazione colonna', 'importo_imponibile' => 300.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true]],
    ])->assertSessionHasNoErrors();

    $letture = app(NotaSinteticaDelRendiconto::class)->letture($s->c, $s->e);
    $f = app(FattiDellaNota::class)->perEsercizio($s->c, $s->e, $letture);
    $chiavi = array_column($f['fatti'], 'chiave');
    expect(VociOltreIlPreventivo::da($letture['controlli']['riepilogo']))->toBe([])
        ->and($chiavi)->toContain('Q5')
        ->and(array_filter($chiavi, fn ($k) => str_starts_with($k, 'Q10')))->toBe([]);
});

it('la riga di «Approva il …» legge le stesse voci della nota, sullo stesso riepilogo', function () {
    $s = nsvScena($this);
    nsvFattura($this, $s, $s['pulizia']->id, 2520.00, nsvRendiconto('aumento ISTAT', 12000), 'FT-1');
    nsvFattura($this, $s, $s['giardino']->id, 1050.00, null, 'FT-2');
    $riepilogo = nsvNota($s)['riepilogo'];

    $voci = VociOltreIlPreventivo::da($riepilogo);
    // `sforo()` legge solo il riepilogo: € 120,00 + € 50,00 = € 170,00, la stessa somma delle due voci.
    $riga = (new ReflectionMethod(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::class, 'sforo'))
        ->invoke((new ReflectionClass(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::class))->newInstanceWithoutConstructor(), $riepilogo);

    expect($voci)->toHaveCount(2)
        ->and(array_column($voci, 'oltre'))->toBe([12000, 5000])
        ->and($riga['frase'])->toBe('2 voci ordinarie hanno superato il preventivo di € 170,00.');
});
