<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: al clic dell'apertura passano nel nuovo esercizio le registrazioni del vecchio datate nel periodo del nuovo (decisione 1126), a catene
 * intere: la fattura con la sua scrittura di competenza, la delega F24 con il versamento, lo storno con l'originale e le figlie.
 *
 * Il caso, in piccolo (Via Bianchi il 20/02/2027, il 2026 ancora in corso): un incasso di € 300,00 del 15/01/2027, una fattura di € 500,00 del 20/01/2027
 * pagata il 05/02/2027, un F24 versato il 16/02/2027, e lo storno del 12/01/2027 di un incasso del 20/12/2026 (una catena con le date miste: resta tutta nel
 * 2026). Restano anche la fattura di gennaio con il costo di dicembre, una registrazione di una gestione che non passa, l'emissione di una rata e tutto se il
 * rendiconto del 2026 è presentato.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\Esercizi\RegistrazioniDelNuovoPeriodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/Beta2_113SpostamentoAiuti.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF: sul disco finto.
beforeEach(fn () => Storage::fake('local'));


it('il caso: al clic passano l\'incasso, la fattura con la sua competenza e il pagamento, l\'F24 con il versamento; lo storno con le date miste resta tutto', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);

    spocClic($this, $s)->assertSessionHasNoErrors();

    $nuovo = (int) spocNuovo($s)->id;
    $vecchio = (int) $s->e->id;
    expect(spocDove([$d['incasso'], $d['fattura_scrittura'], $d['pagamento'], $d['f24_scrittura']]))->toBe([
        $d['incasso'] => $nuovo, $d['fattura_scrittura'] => $nuovo, $d['pagamento'] => $nuovo, $d['f24_scrittura'] => $nuovo])
        ->and(spocDove([$d['spesa_2026'], $d['incasso_dicembre'], $d['storno'], $d['costo_dicembre']]))->toBe([
            $d['spesa_2026'] => $vecchio, $d['incasso_dicembre'] => $vecchio, $d['storno'] => $vecchio, $d['costo_dicembre'] => $vecchio])
        // La fattura segue la sua competenza; la delega, il suo versamento. La fattura di gennaio con il costo di dicembre resta (1103).
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura'])->value('esercizio_id'))->toBe($nuovo)
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura_dicembre'])->value('esercizio_id'))->toBe($vecchio)
        ->and((int) DB::table('deleghe_f24')->where('id', $d['delega'])->value('esercizio_id'))->toBe($nuovo)
        // Le righe, i collegamenti e il protocollo non cambiano.
        ->and(DB::table('righe_scritture')->where('scrittura_id', $d['incasso'])->count())->toBe(2)
        ->and(DB::table('fattura_scrittura')->where('fattura_passiva_id', $d['fattura'])->count())->toBe(2)
        ->and(DB::table('scritture_contabili')->where('id', $d['incasso'])->value('numero_protocollo'))->toStartWith('SPOC-');
});

it('l\'anteprima: «Al clic passano nel 2027: 4 registrazioni (€ 1.340,00)», e quelle che restano dicono perché', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);

    $props = spocPagina($this, $s);

    expect(spocControllo($props, 'oltre_il_confine_passano'))->toMatchArray(['livello' => 'per_sapere', 'frase' => 'Al clic passano nel 2027: 4 registrazioni (€ 1.340,00)'])
        ->and(spocControllo($props, 'oltre_il_confine'))->toMatchArray(['livello' => 'da_guardare',
            'frase' => '2 registrazioni datate nel 2027 e scritte nel 2026 (€ 170,00)', 'dettaglio' => 'Restano nel 2026 con la registrazione a cui sono legate. Una fattura con il costo maturato nel 2026 resta nel suo anno'])
        ->and(collect(spocControllo($props, 'oltre_il_confine')['righe'])->pluck('frase')->implode(' | '))
        ->toContain('Storno dell\'incasso di dicembre: € 100,00')->toContain('una catena passa intera o resta intera');
});

it('la pagina porta le catene con la loro gestione: per tipo, con le cifre, e il perché di chi resta', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);
    spocScrittura($s, (int) $s->e->id, '2027-01-25', 20000, 'incasso_rata', 'Ascensore', causale: 'Incasso sull\'ascensore');

    $sp = spocPagina($this, $s)['spostamento'];
    $gruppi = collect($sp['gruppi']);
    $perTipo = fn ($gruppi) => $gruppi->flatMap(fn ($g) => $g['righe'])->groupBy('tipo')->map(fn ($r) => [$r->sum('numero'), $r->sum('importo')])->all();
    $libero = fn ($g) => $g['prima'] === null && ! $g['storno'] && $g['piani'] === [] && $g['maturato'] === null && $g['dal'] >= '2027-01-01';

    // I gruppi di chi passa con l'ordinaria: incasso, fattura, pagamento, F24, ognuno con la data di ogni registrazione.
    $sempre = $gruppi->filter(fn ($g) => $libero($g) && $g['gestioni'] === [(int) $s->gestioni['Ordinaria']['g']->id]);
    expect($perTipo($sempre))->toBe(['incasso' => [1, 30000], 'fattura' => [1, 50000], 'pagamento' => [1, 50000], 'f24' => [1, 4000]])
        ->and($sempre->flatMap(fn ($g) => $g['righe'])->pluck('data')->sort()->values()->all())->toBe(['2027-01-15', '2027-01-20', '2027-02-05', '2027-02-16'])
        // L'ascensore è un gruppo suo: la pagina lo conta solo se la gestione è spuntata.
        ->and($gruppi->first(fn ($g) => $libero($g) && $g['gestioni'] === [(int) $s->gestioni['Ascensore']['g']->id]))->not->toBeNull()
        ->and($gruppi->first(fn ($g) => $g['dal'] === '2026-12-20')['righe'][0]['tipo'])->toBe('storno')
        ->and($sp['gestioni'])->toBe([(int) $s->gestioni['Ordinaria']['g']->id => 'Ordinaria', (int) $s->gestioni['Ascensore']['g']->id => 'Ascensore'])
        ->and($sp['sigillato'])->toBeFalse();
});

it('una gestione non spuntata: le sue registrazioni restano e l\'anteprima dice «spunta «Ascensore» al passo 3»; spuntata, passano', function () {
    $s = spocScenario($this);
    $ascensore = spocScrittura($s, (int) $s->e->id, '2027-01-25', 20000, 'incasso_rata', 'Ascensore', causale: 'Incasso sull\'ascensore');
    $ordinaria = spocScrittura($s, (int) $s->e->id, '2027-01-26', 10000, 'incasso_rata', causale: 'Incasso ordinario');

    $restano = spocControllo(spocPagina($this, $s), 'oltre_il_confine');
    expect($restano['frase'])->toBe('1 registrazione datata nel 2027 e scritta nel 2026 (€ 200,00)')
        ->and($restano['righe'][0]['frase'])->toContain('spunta «Ascensore» al passo 3 per portarle');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spocDove([$ascensore, $ordinaria]))->toBe([$ascensore => (int) $s->e->id, $ordinaria => (int) spocNuovo($s)->id]);
});

it('con la gestione spuntata passa anche la sua registrazione', function () {
    $s = spocScenario($this);
    $ascensore = spocScrittura($s, (int) $s->e->id, '2027-01-25', 20000, 'incasso_rata', 'Ascensore', causale: 'Incasso sull\'ascensore');

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();

    expect(spocDove([$ascensore]))->toBe([$ascensore => (int) spocNuovo($s)->id]);
});

it('una catena con una gestione che non passa resta intera, anche se la sua fattura è sull\'ordinaria', function () {
    $s = spocScenario($this);
    $competenza = spocScrittura($s, (int) $s->e->id, '2027-01-20', 50000, 'fattura_acquisto');
    $fattura = spocFattura($s, (int) $s->e->id, '2027-01-20', 50000, [$competenza], (int) $s->gestioni['Ascensore']['g']->id);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$competenza]))->toBe([$competenza => (int) $s->e->id])
        ->and((int) DB::table('fatture_passive')->where('id', $fattura)->value('esercizio_id'))->toBe((int) $s->e->id);
});

it('un\'emissione di una rata resta nel vecchio, con le sue figlie: segue il suo piano', function () {
    $s = spocScenario($this);
    $emissione = spocScrittura($s, (int) $s->e->id, '2027-01-31', 100000, 'emissione_rata');
    $figlia = spocScrittura($s, (int) $s->e->id, '2027-02-03', 1000, 'emissione_rata', padre: $emissione);

    $props = spocPagina($this, $s);
    expect(spocControllo($props, 'oltre_il_confine_passano'))->toBeNull()
        ->and(spocControllo($props, 'oltre_il_confine')['righe'][0]['frase'])->toContain('seguono il loro piano');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spocDove([$emissione, $figlia]))->toBe([$emissione => (int) $s->e->id, $figlia => (int) $s->e->id]);
});

it('una catena che tocca un altro esercizio non si sposta', function () {
    $s = spocScenario($this);
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $originale = spocScrittura($s, (int) $e2025->id, '2027-01-10', 10000, 'incasso_rata');
    $storno = spocScrittura($s, (int) $s->e->id, '2027-01-12', 10000, 'rettifica', padre: $originale);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$originale, $storno]))->toBe([$originale => (int) $e2025->id, $storno => (int) $s->e->id]);
});

it('con una versione del rendiconto presentata o approvata nel 2026 non passa niente, e l\'anteprima lo dice', function (string $stato) {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => $stato, 'forma' => 3, 'cifre' => '{}',
        'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $props = spocPagina($this, $s);
    expect(spocControllo($props, 'oltre_il_confine_passano'))->toBeNull()
        ->and($props['spostamento']['sigillato'])->toBeTrue()
        ->and(spocControllo($props, 'oltre_il_confine')['frase'])->toStartWith('6 registrazioni datate nel 2027')
        ->and(spocControllo($props, 'oltre_il_confine')['righe'][0]['frase'])->toContain('il rendiconto del 2026 è presentato o approvato');

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(DB::table('scritture_contabili')->where('esercizio_id', spocNuovo($s)->id)->count())->toBe(0)
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id);
})->with([RendicontoVersione::PRESENTATA, RendicontoVersione::APPROVATA]);

it('una versione del rendiconto sostituita non ferma lo spostamento', function () {
    $s = spocScenario($this);
    $incasso = spocScrittura($s, (int) $s->e->id, '2027-01-15', 30000, 'incasso_rata');
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => RendicontoVersione::SOSTITUITA, 'forma' => 3,
        'cifre' => '{}', 'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$incasso]))->toBe([$incasso => (int) spocNuovo($s)->id]);
});

it('il doppio invio: il secondo clic risponde «già aperto» e niente si sposta due volte', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);

    spocClic($this, $s)->assertSessionHasNoErrors();
    $dopoIlPrimo = DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all();
    $righe = DB::table('registro_modifiche')->count();

    spocClic($this, $s)->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));

    expect(DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all())->toBe($dopoIlPrimo)
        ->and(DB::table('registro_modifiche')->count())->toBe($righe)
        ->and(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(2)
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura'])->value('esercizio_id'))->toBe((int) spocNuovo($s)->id);
});

it('l\'interruzione: se il riepilogo non si scrive, la transazione torna indietro e le registrazioni restano nel 2026', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);
    $prima = DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all();
    \App\Models\Documento::created(fn () => throw new \RuntimeException('La riga del documento non si scrive'));

    spocClic($this, $s)->assertSessionHasErrors(['apertura']);

    expect(DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all())->toBe($prima)
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id)
        ->and((int) DB::table('deleghe_f24')->where('id', $d['delega'])->value('esercizio_id'))->toBe((int) $s->e->id)
        ->and(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(1)
        ->and(DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->count())->toBe(0);
});

it('il servizio chiamato due volte sullo stesso uscente e lo stesso nuovo non trova niente da spostare', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);
    spocClic($this, $s)->assertSessionHasNoErrors();
    $prima = DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all();

    $esito = app(RegistrazioniDelNuovoPeriodo::class)->sposta($s->c, $s->e->fresh(), spocNuovo($s));

    expect($esito['numero'])->toBe(0)
        ->and(DB::table('scritture_contabili')->orderBy('id')->pluck('esercizio_id', 'id')->all())->toBe($prima);
});

it('il registro: una riga sola per il clic, con quante registrazioni sono passate e gli id toccati per tabella', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);

    spocClic($this, $s)->assertSessionHasNoErrors();

    $righe = DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->get();
    expect($righe)->toHaveCount(1);
    $riga = $righe->first();
    $lotto = json_decode((string) $riga->lotto, true);
    expect($riga->riepilogo)->toBe('Esercizio 2027 aperto; Esercizio 2026 terminato; 4 registrazioni passate nel 2027')
        ->and($lotto['spostamento']['conteggi'])->toBe(['f24' => 1, 'fattura' => 1, 'incasso' => 1, 'pagamento' => 1])
        ->and($lotto['spostamento']['id']['scritture_contabili'])->toBe([$d['incasso'], $d['fattura_scrittura'], $d['pagamento'], $d['f24_scrittura']])
        ->and($lotto['spostamento']['id']['fatture_passive'])->toBe([$d['fattura']])
        ->and($lotto['spostamento']['id']['deleghe_f24'])->toBe([$d['delega']])
        ->and($lotto['spostamento']['da'])->toBe((int) $s->e->id)
        ->and($lotto['spostamento']['a'])->toBe((int) spocNuovo($s)->id);
});

it('senza niente da spostare il registro dice com\'è sempre: nessuna frase in più e nessun «spostamento» nel lotto', function () {
    $s = spocScenario($this);

    spocClic($this, $s)->assertSessionHasNoErrors();

    $riga = DB::table('registro_modifiche')->where('riepilogo', 'Esercizio 2027 aperto; Esercizio 2026 terminato')->sole();
    expect(json_decode((string) $riga->lotto, true))->not->toHaveKey('spostamento');
});

it('il nuovo esercizio non si elimina finché ha registrazioni: restano al loro posto', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);
    spocClic($this, $s)->assertSessionHasNoErrors();
    $nuovo = spocNuovo($s);

    // Ancora in corso: non si elimina. Terminato, ha le registrazioni: nemmeno.
    $this->actingAs($s->admin)->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $nuovo]));
    expect(Esercizio::whereKey($nuovo->id)->exists())->toBeTrue();
    DB::table('esercizi')->where('id', $nuovo->id)->update(['stato' => Esercizio::TERMINATO]);
    $this->actingAs($s->admin)->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $nuovo]));

    expect(Esercizio::whereKey($nuovo->id)->exists())->toBeTrue()
        ->and(DB::table('scritture_contabili')->where('esercizio_id', $nuovo->id)->count())->toBe(4)
        ->and(spocDove([$d['incasso']]))->toBe([$d['incasso'] => (int) $nuovo->id]);
});

it('il pagamento con lo storno registrato nel vecchio: il suo esercizio dello storno passa al nuovo con la sua scrittura', function () {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Ditta Storno', 'soggetto_ritenuta' => false, 'modalita_pagamento_default' => 'bonifico',
        'created_at' => now(), 'updated_at' => now()]);
    $scrittura = spocScrittura($s, $e, '2027-01-18', 50000, 'storno_pagamento_fornitore');
    $conto = (int) DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('codice', 'SPOC-D')->value('id');
    $pagamento = DB::table('pagamenti_fornitori')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'scrittura_contabile_id' => $scrittura,
        'condominio_id' => $s->c->id, 'fornitore_id' => $fornitore, 'conto_corrente_id' => $conto, 'importo_lordo' => 50000, 'importo_netto' => 50000,
        'metodo_pagamento' => 'bonifico', 'data_pagamento' => '2027-01-18', 'stato' => 'stornato', 'storno_cross_esercizio' => true, 'esercizio_storno_id' => $e,
        'created_at' => now(), 'updated_at' => now()]);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$scrittura]))->toBe([$scrittura => (int) spocNuovo($s)->id])
        ->and((int) DB::table('pagamenti_fornitori')->where('id', $pagamento)->value('esercizio_storno_id'))->toBe((int) spocNuovo($s)->id);
});

it('la delega con il suo storno: le due deleghe e le due scritture passano insieme, o restano insieme', function () {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $versamento = spocScrittura($s, $e, '2027-02-16', 4000, 'pagamento_f24');
    $delega = spocDelega($s, $e, '2027-02-16', $versamento);
    $storno = spocScrittura($s, $e, '2027-02-18', 4000, 'storno_pagamento_f24', padre: $versamento);
    $delegaStorno = spocDelega($s, $e, '2027-02-18', $storno, padre: $delega);
    // Un'altra delega con il versamento di dicembre e lo storno a febbraio: date miste, restano tutte e due.
    $dicembre = spocScrittura($s, $e, '2026-12-16', 3000, 'pagamento_f24');
    $delegaDicembre = spocDelega($s, $e, '2026-12-16', $dicembre);
    $stornoDicembre = spocScrittura($s, $e, '2027-02-18', 3000, 'storno_pagamento_f24', padre: $dicembre);
    $delegaStornoDicembre = spocDelega($s, $e, '2027-02-18', $stornoDicembre, padre: $delegaDicembre);

    spocClic($this, $s)->assertSessionHasNoErrors();

    $nuovo = (int) spocNuovo($s)->id;
    expect(spocDove([$versamento, $storno, $dicembre, $stornoDicembre]))->toBe([$versamento => $nuovo, $storno => $nuovo, $dicembre => $e, $stornoDicembre => $e])
        ->and(DB::table('deleghe_f24')->whereIn('id', [$delega, $delegaStorno, $delegaDicembre, $delegaStornoDicembre])->orderBy('id')->pluck('esercizio_id', 'id')->map(fn ($x) => (int) $x)->all())
        ->toBe([$delega => $nuovo, $delegaStorno => $nuovo, $delegaDicembre => $e, $delegaStornoDicembre => $e]);
});

it('nessuna scrittura datata nel nuovo periodo resta nel vecchio con la sua fattura nel nuovo, né il contrario', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);
    spocClic($this, $s)->assertSessionHasNoErrors();

    $nuovo = (int) spocNuovo($s)->id;
    // Per ogni fattura legata a una competenza: stesso esercizio. Per ogni delega con il versamento: stesso esercizio.
    $storte = DB::table('fattura_scrittura as fs')->join('fatture_passive as f', 'f.id', '=', 'fs.fattura_passiva_id')->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
        ->where('fs.tipo', 'competenza')->whereColumn('f.esercizio_id', '<>', 'sc.esercizio_id')->count();
    $storteF24 = DB::table('deleghe_f24 as d')->join('scritture_contabili as sc', 'sc.id', '=', 'd.scrittura_contabile_id')->whereColumn('d.esercizio_id', '<>', 'sc.esercizio_id')->count();
    expect($storte)->toBe(0)->and($storteF24)->toBe(0)
        ->and(DB::table('scritture_contabili')->where('esercizio_id', $s->e->id)->where('data_competenza', '>=', '2027-01-01')->where('data_competenza', '<=', '2027-12-31')->count())->toBe(2);
});

// --- I casi di denaro: nel dubbio la catena resta intera nel vecchio, con il suo motivo ---------------------------------------------------

/** Una fattura stornata a gennaio: la nota di credito di gennaio e la fattura di dicembre, legate come le lega lo storno (`dati_extra` dell'una e dell'altra). */
function spocFatturaStornata(Beta51Scenario $s, array $legami): array
{
    $e = (int) $s->e->id;
    $d = ['originale_scrittura' => spocScrittura($s, $e, '2026-12-10', 20000, 'fattura_acquisto', causale: 'Fattura di dicembre')];
    $d['originale'] = spocFattura($s, $e, '2026-12-10', 20000, [$d['originale_scrittura']]);
    $d['nota_scrittura'] = spocScrittura($s, $e, '2027-01-12', 20000, 'fattura_acquisto', causale: 'Nota di credito di gennaio');
    $d['nota'] = spocFattura($s, $e, '2027-01-12', 20000, [$d['nota_scrittura']], campi: ['tipo_documento' => 'nota_credito',
        'dati_extra' => in_array('nota', $legami, true) ? json_encode(['audit_trail' => ['evento' => 'storno_fattura', 'fattura_originale_id' => $d['originale']]]) : null]);
    if (in_array('originale', $legami, true)) {
        DB::table('fatture_passive')->where('id', $d['originale'])->update(['dati_extra' => json_encode(['is_stornata' => true, 'stornata_da_id' => $d['nota']])]);
    }

    return $d;
}

it('lo storno di una fattura: la nota di gennaio resta con la fattura di dicembre che storna, in tutti e due i legami', function (array $legami) {
    $s = spocScenario($this);
    $d = spocFatturaStornata($s, $legami);

    $restano = spocControllo(spocPagina($this, $s), 'oltre_il_confine');
    expect($restano['righe'][0]['frase'])->toContain('Nota di credito di gennaio: € 200,00')->toContain('una catena passa intera o resta intera');

    spocClic($this, $s)->assertSessionHasNoErrors();

    $vecchio = (int) $s->e->id;
    expect(spocDove([$d['originale_scrittura'], $d['nota_scrittura']]))->toBe([$d['originale_scrittura'] => $vecchio, $d['nota_scrittura'] => $vecchio])
        ->and(DB::table('fatture_passive')->whereIn('id', [$d['originale'], $d['nota']])->pluck('esercizio_id')->map(fn ($e) => (int) $e)->unique()->all())->toBe([$vecchio]);
})->with([
    'tutti e due i legami' => [['nota', 'originale']],
    'solo quello della nota' => [['nota']],
    'solo quello della fattura stornata' => [['originale']],
]);

it('la nota di credito collegata alla fattura che rettifica resta con lei, letta dall\'una e dall\'altra parte', function (string $dicembre, string $gennaio) {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $sc = [$dicembre => spocScrittura($s, $e, '2026-12-10', 20000, 'fattura_acquisto', causale: 'Documento di dicembre'),
        $gennaio => spocScrittura($s, $e, '2027-01-12', 8000, 'fattura_acquisto', causale: 'Documento di gennaio')];
    $fattura = spocFattura($s, $e, $dicembre === 'fattura' ? '2026-12-10' : '2027-01-12', $dicembre === 'fattura' ? 20000 : 8000, [$sc['fattura']]);
    $nota = spocFattura($s, $e, $dicembre === 'nota' ? '2026-12-10' : '2027-01-12', $dicembre === 'nota' ? 20000 : 8000, [$sc['nota']],
        campi: ['tipo_documento' => 'nota_credito', 'fattura_rettificata_id' => $fattura]);

    $righe = collect(spocControllo(spocPagina($this, $s), 'oltre_il_confine')['righe'])->pluck('frase')->implode(' | ');
    expect($righe)->toContain('Documento di gennaio')->toContain('una catena passa intera o resta intera');

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(array_values(array_unique(spocDove(array_values($sc)))))->toBe([$e])
        ->and(DB::table('fatture_passive')->whereIn('id', [$fattura, $nota])->pluck('esercizio_id')->map(fn ($x) => (int) $x)->unique()->values()->all())->toBe([$e]);
})->with([
    'la nota di gennaio della fattura di dicembre' => ['fattura', 'nota'],
    'la fattura di gennaio con la nota datata dicembre' => ['nota', 'fattura'],
]);

it('il costo maturato: la fattura di gennaio con la competenza a dicembre resta nel vecchio, con la sua scrittura datata come il documento', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);

    $righe = spocControllo(spocPagina($this, $s), 'oltre_il_confine')['righe'];
    expect(collect($righe)->pluck('frase')->implode(' | '))->toContain('Costo maturato a dicembre: € 70,00 (il costo è maturato nel 2026)');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spocDove([$d['costo_dicembre']]))->toBe([$d['costo_dicembre'] => (int) $s->e->id])
        ->and((int) DB::table('fatture_passive')->where('id', $d['fattura_dicembre'])->value('esercizio_id'))->toBe((int) $s->e->id);
});

it('un costo maturato dal 01/12/2026 al 31/12/2026 resta, uno che comincia nel 2027 passa', function () {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $resta = spocScrittura($s, $e, '2027-01-20', 3000, 'fattura_acquisto', causale: 'Maturato a dicembre');
    spocFattura($s, $e, '2027-01-20', 3000, [$resta], campi: ['competenza_dal' => '2026-12-01', 'competenza_al' => '2026-12-31']);
    $passa = spocScrittura($s, $e, '2027-01-21', 4000, 'fattura_acquisto', causale: 'Maturato a gennaio');
    spocFattura($s, $e, '2027-01-21', 4000, [$passa], campi: ['competenza_dal' => '2027-01-01', 'competenza_al' => '2027-01-31']);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$resta, $passa]))->toBe([$resta => $e, $passa => (int) spocNuovo($s)->id]);
});

it('una fattura dentro un piano rate resta con il suo piano', function () {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $scrittura = spocScrittura($s, $e, '2027-01-20', 45000, 'fattura_acquisto', 'Ascensore', causale: 'Fattura del piano');
    $fattura = spocFattura($s, $e, '2027-01-20', 45000, [$scrittura], (int) $s->gestioni['Ascensore']['g']->id);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s->gestioni['Ascensore']['g']->id, 'condominio_id' => $s->c->id, 'esercizio_id' => $e,
        'nome' => 'Ascensore straordinario', 'stato' => 'bozza', 'tipo' => 'straordinario', 'numero_rate' => 1, 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $piano->id, 'fattura_passiva_id' => $fattura, 'importo_collegato' => 45000, 'created_at' => now(), 'updated_at' => now()]);

    // Con l'«Ascensore» spuntata la gestione c'è: a tenere la fattura nel vecchio è il piano.
    $riga = spocControllo(spocPagina($this, $s), 'oltre_il_confine')['righe'][0]['frase'];
    expect($riga)->toContain('Fattura del piano: € 450,00')->toContain('segue il suo piano rate');

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();
    expect(spocDove([$scrittura]))->toBe([$scrittura => $e])
        ->and((int) DB::table('fatture_passive')->where('id', $fattura)->value('esercizio_id'))->toBe($e);
});

it('lo storno di un incasso o di un rimborso resta con la sua emissione: il movimento e la rettifica non passano', function (string $tipo) {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $incasso = spocScrittura($s, $e, '2027-01-10', 10000, $tipo, causale: 'Incasso di gennaio');
    $rettifica = spocScrittura($s, $e, '2027-01-12', 10000, 'rettifica', padre: $incasso, causale: 'Storno dell\'incasso di gennaio');
    $libero = spocScrittura($s, $e, '2027-01-14', 5000, 'incasso_rata', causale: 'Incasso libero');

    $frase = collect(spocControllo(spocPagina($this, $s), 'oltre_il_confine')['righe'])->pluck('frase')->implode(' | ');
    expect($frase)->toContain('lo storno di un incasso o di un rimborso resta con la sua emissione');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spocDove([$incasso, $rettifica, $libero]))->toBe([$incasso => $e, $rettifica => $e, $libero => (int) spocNuovo($s)->id]);
})->with(['l\'incasso di una rata' => ['incasso_rata'], 'il rimborso di un credito' => ['rimborso_condomino']]);

it('il consiglio segue il motivo: l\'emissione si sposta con il suo piano, le catene legate restano, la gestione si spunta solo se c\'è al passo 3', function () {
    $s = spocScenario($this);
    $d = spocViaBianchi($s);
    spocScrittura($s, (int) $s->e->id, '2027-01-25', 20000, 'incasso_rata', 'Ascensore', causale: 'Incasso sull\'ascensore');
    spocScrittura($s, (int) $s->e->id, '2027-01-26', 15000, 'emissione_rata', causale: 'Emissione di gennaio');

    $c = spocControllo(spocPagina($this, $s), 'oltre_il_confine');
    expect($c['dettaglio'])->toContain('Passano solo con il loro piano rate: al passo 5 vedi quali piani passano e perché')->not->toContain('si spostano con il loro piano rate')
        ->toContain('Restano nel 2026 con la registrazione a cui sono legate')
        ->toContain('Spunta la gestione al passo 3 per portarle nel 2027')
        ->not->toContain('Si stornano e si rifanno');
});

it('il consiglio di un rendiconto presentato lo dice: le cifre del 2026 non cambiano', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => RendicontoVersione::PRESENTATA, 'forma' => 3,
        'cifre' => '{}', 'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $c = spocControllo(spocPagina($this, $s), 'oltre_il_confine');
    expect($c['dettaglio'])->toContain('Il rendiconto del 2026 è presentato o approvato');
});

it('la pagina manda per ogni gruppo le date più vecchia e più nuova della catena e le righe con la loro data, e le gestioni già agganciate al nuovo', function () {
    $s = spocScenario($this);
    spocViaBianchi($s);
    $gruppi = collect(spocPagina($this, $s)['spostamento']['gruppi']);

    $miste = $gruppi->first(fn ($g) => $g['prima'] === null && $g['dal'] === '2026-12-20');
    expect($miste['al'])->toBe('2027-01-12')
        ->and(collect($miste['righe'])->pluck('data')->all())->toBe(['2027-01-12'])
        ->and(spocPagina($this, $s)['spostamento']['agganciate'])->toBe([]);

    $ascensore = (int) $s->gestioni['Ascensore']['g']->id;
    $nuovo = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'descrizione' => 'Anno 2027',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO]);
    $nuovo->gestioni()->attach($ascensore, ['attiva' => true]);
    expect(spocPagina($this, $s)['spostamento']['agganciate'])->toBe([$ascensore]);
});

it('il registro dice solo le fatture e le deleghe davvero spostate: una fattura di un altro esercizio con la sua competenza passata non c\'è', function () {
    $s = spocScenario($this);
    $e = (int) $s->e->id;
    $altro = (int) Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => Esercizio::APPROVATO])->id;
    $scrittura = spocScrittura($s, $e, '2027-01-20', 9000, 'fattura_acquisto', causale: 'Fattura registrata altrove');
    $fattura = spocFattura($s, $altro, '2027-01-20', 9000, [$scrittura]);

    spocClic($this, $s)->assertSessionHasNoErrors();

    $riga = DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->latest('id')->first();
    $lotto = json_decode((string) $riga->lotto, true);
    expect($lotto['spostamento']['id']['fatture_passive'] ?? [])->toBe([])
        ->and((int) DB::table('fatture_passive')->where('id', $fattura)->value('esercizio_id'))->toBe($altro);
});
