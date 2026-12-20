<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Esporta» dell'elenco dei fornitori (decisione 1466): tutto l'elenco con i filtri della pagina (`admin.fornitori.esporta-elenco`) e i fornitori
 * scelti nella barra (`admin.fornitori.esporta-in-blocco`), in Excel, in CSV e in stampa.
 *
 * - Tutto l'elenco è la query della pagina (`CardElencoFornitori::elenco`): stesse righe e stesso ordine che la pagina mostra, pagina dopo pagina.
 * - L'elenco dei fornitori non ha un perimetro per utente: la pagina e l'esportazione partono dalla stessa base
 *   (`CardElencoFornitori::baseVisibile`), e la prova lo dimostra stringendola. Senza «Visualizza anagrafiche» la rotta risponde 403.
 * - L'Excel scrive ogni cella come testo: la partita IVA «01234567890» resta intera, «=1+1» resta testo.
 * - Il CSV dei fornitori scelti è quello di prima; la stampa ha le colonne scelte e il foglio chiesto; una colonna che l'elenco non ha è un 422.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaFornitore;
use App\Models\Fornitore;
use App\Models\User;
use App\Services\Fornitori\CardElencoFornitori;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__ . '/../../Support/esportazioniDegliElenchi.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-12-17 10:00:00');

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $this->idraulico = CategoriaFornitore::create(['name' => 'Idraulico']);
    $this->elettricista = CategoriaFornitore::create(['name' => 'Elettricista']);

    // Dodici fornitori: due pagine da dieci. L'indirizzo va al contrario della ragione sociale; categorie alternate; uno su quattro senza P.IVA né CF.
    foreach (range(1, 12) as $i) {
        Fornitore::create([
            'ragione_sociale' => sprintf('Fornitore %02d', $i), 'indirizzo' => sprintf('Via Fornitori %02d', 13 - $i),
            'categoria_id' => $i % 2 === 0 ? $this->idraulico->id : $this->elettricista->id,
            'partita_iva' => $i % 4 === 0 ? null : sprintf('0%010d', $i),
        ]);
    }
    $this->rossi = Fornitore::create([
        'ragione_sociale' => 'Idraulica Rossi', 'partita_iva' => '01234567890', 'codice_fiscale' => '01234567890', 'categoria_id' => $this->idraulico->id,
        'indirizzo' => 'Via Roma 1', 'cap' => '00184', 'comune' => 'Roma', 'provincia' => 'RM', 'email' => 'rossi@esempio.it', 'pec' => 'rossi@pec.esempio.it',
        'telefono' => '0612345678', 'cellulare' => '=1+1',
    ]);
    $this->bianchi = Fornitore::create(['ragione_sociale' => 'Bianchi Impianti', 'partita_iva' => '09876543210', 'comune' => 'Milano', 'provincia' => 'MI']);
});

function eefScarica($test, array $parametri, ?User $chi = null)
{
    return $test->actingAs($chi ?? $test->admin)->get(route('admin.fornitori.esporta-elenco', $parametri));
}

it('tutto l\'elenco segue la pagina: stesse righe e stesso ordine, su tutte le pagine', function (Closure $filtri) {
    $filtri = $filtri->call($this);
    [$pagina, $totale] = esportazioneElencoDellaPagina($this, $this->admin, 'admin.fornitori.index', 'fornitori', 'ragione_sociale', $filtri);

    $csv = esportazioneCsv(eefScarica($this, [...$filtri, 'formato' => 'csv'])->assertOk()->streamedContent());
    $foglio = esportazioneRigheDelFoglio(esportazioneFoglio(eefScarica($this, [...$filtri, 'formato' => 'xlsx'])->assertOk()->streamedContent()));

    expect($pagina)->not->toBeEmpty()
        ->and(count($pagina))->toBe($totale)
        ->and(array_column(array_slice($csv, 1), 0))->toBe($pagina)
        ->and(array_column(array_slice($foglio, 1), 0))->toBe($pagina);
})->with([
    'senza filtri' => fn () => [],
    'ricerca, categoria e ordine per indirizzo al contrario' => fn () => ['ragione_sociale' => 'Fornitore', 'categoria_id' => [$this->idraulico->id], 'sort' => 'indirizzo', 'direction' => 'desc'],
    '«Senza P.IVA né codice fiscale» e ordine per categoria' => fn () => ['filtri' => ['senza_piva_cf'], 'sort' => 'categoria', 'direction' => 'asc'],
]);

it('la pagina e l\'esportazione partono dalla stessa base: stretta la base, si stringono tutte e due, anche le righe scelte', function () {
    $visibili = [$this->rossi->id, $this->bianchi->id];
    $this->app->instance(CardElencoFornitori::class, new class($visibili) extends CardElencoFornitori
    {
        public function __construct(private array $ids) {}

        public function baseVisibile(User $user): Builder
        {
            return Fornitore::query()->whereIn('fornitori.id', $this->ids);
        }
    });

    [$pagina] = esportazioneElencoDellaPagina($this, $this->admin, 'admin.fornitori.index', 'fornitori', 'ragione_sociale', []);
    $nomi = array_column(array_slice(esportazioneCsv(eefScarica($this, ['formato' => 'csv'])->assertOk()->streamedContent()), 1), 0);
    expect($pagina)->toBe(['Bianchi Impianti', 'Idraulica Rossi'])
        ->and($nomi)->toBe($pagina);

    $altro = Fornitore::query()->where('ragione_sociale', 'Fornitore 01')->value('id');
    $scelte = esportazioneCsv($this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => [$altro, $this->rossi->id]]))->assertOk()->streamedContent());
    expect(array_column(array_slice($scelte, 1), 0))->toBe(['Idraulica Rossi']);
});

it('senza «Visualizza anagrafiche» la rotta risponde 403, in ogni formato', function (string $formato) {
    RuoloSpatie::findOrCreate('Solo pannello', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value]);
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole('Solo pannello');

    eefScarica($this, ['formato' => $formato], $chi->fresh())->assertForbidden();
})->with(['xlsx', 'csv', 'pdf']);

it('l\'Excel scrive ogni cella come testo: la partita IVA «01234567890» resta intera, «=1+1» non diventa una formula', function () {
    $risposta = eefScarica($this, ['formato' => 'xlsx', 'ragione_sociale' => 'Rossi'])->assertOk();
    expect($risposta->headers->get('content-disposition'))->toContain('fornitori-2026-12-17.xlsx');

    $foglio = esportazioneFoglio($risposta->streamedContent());
    expect(esportazioneRigheDelFoglio($foglio))->toBe([
        ['Ragione sociale', 'Partita IVA', 'Codice fiscale', 'Categoria', 'Indirizzo', 'Email', 'PEC', 'Telefono', 'Cellulare'],
        ['Idraulica Rossi', '01234567890', '01234567890', 'Idraulico', 'Via Roma 1, 00184 Roma (RM)', 'rossi@esempio.it', 'rossi@pec.esempio.it', '0612345678', '=1+1'],
    ]);
    expect($foglio->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('B2')->getValue())->toBe('01234567890')
        ->and($foglio->getCell('I2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('I2')->isFormula())->toBeFalse()
        ->and($foglio->getStyle('I2')->getQuotePrefix())->toBeTrue()
        ->and($foglio->getCell('H2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getFreezePane())->toBe('A2')
        ->and($foglio->getAutoFilter()->getRange())->toBe('A1:I2');
});

it('il CSV dei fornitori scelti è quello di prima: stesso file, stessi byte, con «formato=csv» o senza', function () {
    $ids = [$this->rossi->id, $this->bianchi->id];
    $prima = $this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => $ids]))->assertOk();
    $csv = $this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => $ids, 'formato' => 'csv']))->assertOk();

    expect($prima->headers->get('content-disposition'))->toBe('attachment; filename=fornitori.csv')
        ->and($csv->streamedContent())->toBe($prima->streamedContent())
        ->and($prima->streamedContent())->toBe("\xEF\xBB\xBF"
            . "\"Ragione sociale\";\"Partita IVA\";\"Codice fiscale\";Categoria;Indirizzo;Email;PEC;Telefono;Cellulare\n"
            . "\"Bianchi Impianti\";09876543210;;;\"Milano (MI)\";;;;\n"
            . "\"Idraulica Rossi\";01234567890;01234567890;Idraulico;\"Via Roma 1, 00184 Roma (RM)\";rossi@esempio.it;rossi@pec.esempio.it;0612345678;'=1+1\n");
});

it('la stampa ha le colonne scelte e non le altre, il nome sempre, e il foglio chiesto', function () {
    if (! esportazioneStrumentiPdf()) {
        $this->markTestSkipped('pdftotext o pdfinfo non ci sono su questo computer.');
    }

    $pdf = eefScarica($this, [
        'formato' => 'pdf', 'colonne' => ['partita_iva', 'categoria'], 'foglio' => 'orizzontale',
        'categoria_id' => [$this->idraulico->id], 'filtri' => ['senza_contatti'], 'card' => CardElencoFornitori::CARD_SENZA_IBAN,
    ])->assertOk();
    $testo = esportazioneTestoPdf($pdf->getContent());
    expect($testo)->toContain('Fornitori', '6 fornitori', 'Filtro: Senza IBAN', 'Categoria: Idraulico', 'Filtri: Senza contatti', 'Ordine: Ragione sociale (A–Z)')
        ->toContain('Ragione sociale', 'Partita IVA', 'Fornitore 02', '00000000002')
        ->not->toContain('Telefono', 'Cellulare', 'PEC', 'Via Fornitori', 'Idraulica Rossi')
        ->and(esportazioneMisuraPdf($pdf->getContent()))->toStartWith('841.');

    // Solo la ragione sociale, che c'è sempre: una colonna, il foglio si sceglie verticale.
    $una = eefScarica($this, ['formato' => 'pdf', 'colonne' => ['ragione_sociale']])->assertOk()->getContent();
    expect(esportazioneTestoPdf($una))->toContain('14 fornitori', 'Bianchi Impianti')->not->toContain('Partita IVA')
        ->and(esportazioneMisuraPdf($una))->toStartWith('595.');
});

it('una colonna che l\'elenco non ha, un formato che non c\'è o un foglio sconosciuto rispondono 422', function (string $rotta, array $parametri, string $errore) {
    $parametri = $rotta === 'admin.fornitori.esporta-in-blocco' ? [...$parametri, 'ids' => [$this->rossi->id]] : $parametri;

    $this->actingAs($this->admin)->getJson(route($rotta, $parametri))->assertStatus(422)->assertJsonValidationErrors($errore);
})->with([
    'tutto l\'elenco, una colonna in più' => ['admin.fornitori.esporta-elenco', ['formato' => 'pdf', 'colonne' => ['ragione_sociale', 'iban_principale']], 'colonne.1'],
    'tutto l\'elenco, un formato che non c\'è' => ['admin.fornitori.esporta-elenco', ['formato' => 'ods'], 'formato'],
    'le scelte, una colonna in più' => ['admin.fornitori.esporta-in-blocco', ['formato' => 'pdf', 'colonne' => ['note']], 'colonne.0'],
]);

it('senza «Visualizza anagrafiche» anche le righe scelte rispondono 403, in ogni formato', function (string $formato) {
    RuoloSpatie::findOrCreate('Solo pannello', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value]);
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole('Solo pannello');

    $this->actingAs($chi->fresh())->get(route('admin.fornitori.esporta-in-blocco', ['ids' => [$this->rossi->id], 'formato' => $formato]))->assertForbidden();
})->with(['xlsx', 'csv', 'pdf']);
