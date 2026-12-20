<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Esporta» dell'elenco dei condomini (decisione 1466): tutto l'elenco con i filtri della pagina (`condomini.esporta-elenco`) e i condomini scelti
 * nella barra (`condomini.esporta-in-blocco`), in Excel, in CSV e in stampa.
 *
 * - Tutto l'elenco è la query della pagina (`CardElencoCondomini::elenco`): stesse righe e stesso ordine che la pagina mostra, pagina dopo pagina.
 * - Il perimetro è quello della pagina (`CardElencoCondomini::baseVisibile`); il permesso quello delle righe scelte: senza «Visualizza condomini»
 *   la rotta risponde 403, anche a chi passa il controllo del ruolo.
 * - L'Excel scrive ogni cella come testo; il CSV dei condomini scelti è quello di prima; la stampa ha le colonne scelte e il foglio chiesto.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Condominio;
use App\Models\User;
use App\Services\Condomini\CardElencoCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Spatie\Permission\Models\Role as RuoloSpatie;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__ . '/../../Support/esportazioniDegliElenchi.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-12-17 10:00:00');

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    // Dodici condomini: due pagine da dieci. L'indirizzo va al contrario del nome; uno su tre senza codice fiscale.
    foreach (range(1, 12) as $i) {
        Condominio::factory()->create([
            'nome' => sprintf('Condominio %02d', $i), 'indirizzo' => sprintf('Via Elenco %02d', 13 - $i),
            'codice_fiscale' => $i % 3 === 0 ? null : sprintf('9%010d', $i),
        ]);
    }
    $this->aurora = Condominio::factory()->create([
        'nome' => 'Aurora', 'codice_identificativo' => 'AUR', 'codice_fiscale' => '01234567890', 'indirizzo' => 'Via Aurora 1',
        'cap' => '00184', 'comune' => 'Roma', 'provincia' => 'RM', 'email' => '=1+1',
    ]);
    $this->betulle = Condominio::factory()->create(['nome' => 'Betulle', 'codice_identificativo' => 'BET', 'indirizzo' => 'Via Betulle 1', 'codice_fiscale' => '97000020151', 'email' => 'betulle@esempio.it']);
});

function eecScarica($test, array $parametri, ?User $chi = null)
{
    return $test->actingAs($chi ?? $test->admin)->get(route('condomini.esporta-elenco', $parametri));
}

it('tutto l\'elenco segue la pagina: stesse righe e stesso ordine, su tutte le pagine', function (array $filtri) {
    [$pagina, $totale] = esportazioneElencoDellaPagina($this, $this->admin, 'condomini.index', 'buildings', 'nome', $filtri);

    $csv = esportazioneCsv(eecScarica($this, [...$filtri, 'formato' => 'csv'])->assertOk()->streamedContent());
    $foglio = esportazioneRigheDelFoglio(esportazioneFoglio(eecScarica($this, [...$filtri, 'formato' => 'xlsx'])->assertOk()->streamedContent()));

    expect($pagina)->not->toBeEmpty()
        ->and(count($pagina))->toBe($totale)
        ->and(array_column(array_slice($csv, 1), 0))->toBe($pagina)
        ->and(array_column(array_slice($foglio, 1), 0))->toBe($pagina);
})->with([
    'senza filtri' => [[]],
    'ricerca e ordine per indirizzo al contrario' => [['nome' => 'Condominio', 'sort' => 'indirizzo', 'direction' => 'desc']],
    'la card «Senza codice fiscale»' => [['filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE]],
]);

it('il perimetro: chi vede due condomini esporta quei due, anche dalle righe scelte', function () {
    $visibili = [$this->aurora->id, $this->betulle->id];
    $this->app->instance(CardElencoCondomini::class, new class($visibili) extends CardElencoCondomini
    {
        public function __construct(private array $ids) {}

        public function baseVisibile(User $user): Builder
        {
            return Condominio::query()->whereIn('condomini.id', $this->ids);
        }
    });

    $nomi = array_column(array_slice(esportazioneCsv(eecScarica($this, ['formato' => 'csv'])->assertOk()->streamedContent()), 1), 0);
    expect($nomi)->toBe(['Aurora', 'Betulle']);

    $altro = Condominio::query()->where('nome', 'Condominio 01')->value('id');
    $scelte = esportazioneCsv($this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$altro, $this->aurora->id]]))->assertOk()->streamedContent());
    expect(array_column(array_slice($scelte, 1), 0))->toBe(['Aurora']);
});

it('senza «Visualizza condomini» la rotta risponde 403, in ogni formato, anche al collaboratore', function (string $formato) {
    RuoloSpatie::findByName(Role::COLLABORATORE->value, 'web')->revokePermissionTo(Permission::VIEW_CONDOMINI->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole(Role::COLLABORATORE->value);

    eecScarica($this, ['formato' => $formato], $chi->fresh())->assertForbidden();
    $this->actingAs($chi->fresh())->get(route('condomini.esporta-in-blocco', ['ids' => [$this->aurora->id], 'formato' => $formato]))->assertForbidden();
})->with(['xlsx', 'csv', 'pdf']);

it('l\'Excel scrive ogni cella come testo: il codice fiscale con lo 0 resta intero, «=1+1» non diventa una formula', function () {
    $risposta = eecScarica($this, ['formato' => 'xlsx', 'nome' => 'Aurora'])->assertOk();
    expect($risposta->headers->get('content-disposition'))->toContain('condomini-2026-12-17.xlsx');

    $foglio = esportazioneFoglio($risposta->streamedContent());
    expect(esportazioneRigheDelFoglio($foglio))->toBe([
        ['Nome', 'Codice', 'Codice fiscale', 'Indirizzo', 'Email', 'Persone'],
        ['Aurora', 'AUR', '01234567890', 'Via Aurora 1, 00184 Roma (RM)', '=1+1', '0'],
    ]);
    expect($foglio->getCell('C2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('E2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('E2')->isFormula())->toBeFalse()
        ->and($foglio->getStyle('E2')->getQuotePrefix())->toBeTrue()
        ->and($foglio->getCell('F2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getFreezePane())->toBe('A2')
        ->and($foglio->getAutoFilter()->getRange())->toBe('A1:F2');
});

it('il CSV dei condomini scelti è quello di prima: stesso file, stessi byte, con «formato=csv» o senza', function () {
    $ids = [$this->betulle->id, $this->aurora->id];
    $prima = $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => $ids]))->assertOk();
    $csv = $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => $ids, 'formato' => 'csv']))->assertOk();

    expect($prima->headers->get('content-disposition'))->toBe('attachment; filename=condomini.csv')
        ->and($csv->streamedContent())->toBe($prima->streamedContent())
        ->and($prima->streamedContent())->toBe("\xEF\xBB\xBF"
            . "Nome;Codice;\"Codice fiscale\";Indirizzo;Email;Persone\n"
            . "Aurora;AUR;01234567890;\"Via Aurora 1, 00184 Roma (RM)\";'=1+1;0\n"
            . "Betulle;BET;97000020151;\"Via Betulle 1\";betulle@esempio.it;0\n");
});

it('la stampa ha le colonne scelte e non le altre, il nome sempre, e il foglio chiesto', function () {
    if (! esportazioneStrumentiPdf()) {
        $this->markTestSkipped('pdftotext o pdfinfo non ci sono su questo computer.');
    }

    $pdf = eecScarica($this, ['formato' => 'pdf', 'colonne' => ['codice_fiscale'], 'filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE])->assertOk();
    expect($pdf->headers->get('content-disposition'))->toContain('condomini-2026-12-17.pdf');
    $testo = esportazioneTestoPdf($pdf->getContent());
    expect($testo)->toContain('Condomini', '4 condomini', 'Filtro: Senza codice fiscale', 'Ordine: Nome (A–Z)', 'Cerca: nessuna ricerca')
        ->toContain('Nome', 'Codice fiscale', 'Condominio 03', 'Condominio 12')
        ->not->toContain('Persone', 'Email', 'Indirizzo', 'Via Elenco', 'Aurora')
        ->and(esportazioneMisuraPdf($pdf->getContent()))->toStartWith('595.');

    $orizzontale = eecScarica($this, ['formato' => 'pdf', 'colonne' => ['codice_fiscale'], 'foglio' => 'orizzontale'])->assertOk()->getContent();
    expect(esportazioneMisuraPdf($orizzontale))->toStartWith('841.');

    $scelte = $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$this->aurora->id], 'formato' => 'pdf']))->assertOk()->getContent();
    expect(esportazioneTestoPdf($scelte))->toContain('1 condominio scelto', 'Aurora', 'Persone', 'Via Aurora 1')
        ->and(esportazioneMisuraPdf($scelte))->toStartWith('841.');
});

it('una colonna che l\'elenco non ha, un formato che non c\'è o un foglio sconosciuto rispondono 422', function (string $rotta, array $parametri, string $errore) {
    $parametri = $rotta === 'condomini.esporta-in-blocco' ? [...$parametri, 'ids' => [$this->aurora->id]] : $parametri;

    $this->actingAs($this->admin)->getJson(route($rotta, $parametri))->assertStatus(422)->assertJsonValidationErrors($errore);
})->with([
    'tutto l\'elenco, una colonna in più' => ['condomini.esporta-elenco', ['formato' => 'pdf', 'colonne' => ['iban']], 'colonne.0'],
    'tutto l\'elenco, senza formato' => ['condomini.esporta-elenco', [], 'formato'],
    'le scelte, una colonna in più' => ['condomini.esporta-in-blocco', ['formato' => 'pdf', 'colonne' => ['nome', 'saldo']], 'colonne.1'],
    'le scelte, un foglio sconosciuto' => ['condomini.esporta-in-blocco', ['formato' => 'pdf', 'foglio' => 'A3'], 'foglio'],
]);
