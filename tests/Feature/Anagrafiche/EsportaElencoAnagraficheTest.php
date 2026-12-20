<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Esporta» dell'elenco delle anagrafiche (decisione 1466): tutto l'elenco con i filtri della pagina (`admin.anagrafiche.esporta-elenco`) e le
 * persone scelte nella barra (`admin.anagrafiche.esporta-in-blocco`), in Excel, in CSV e in stampa.
 *
 * - Tutto l'elenco è la query della pagina (`CardElencoAnagrafiche::elenco`): stesse righe e stesso ordine che la pagina mostra, pagina dopo pagina.
 * - Il perimetro e il permesso sono quelli della pagina: chi vede un condominio solo non esporta le persone degli altri; senza «Visualizza
 *   anagrafiche» la rotta risponde 403.
 * - L'Excel scrive ogni cella come testo: un codice fiscale che comincia con 0 resta intero, «=1+1» resta testo.
 * - Il CSV delle persone scelte è quello di prima, con il nome di prima.
 * - La stampa ha le colonne scelte e non le altre, il nome sempre, e il foglio chiesto; una colonna che l'elenco non ha è un errore (422).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use App\Services\Anagrafiche\CardElencoAnagrafiche;
use Database\Seeders\RolesAndPermissionsSeeder;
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

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);

    // Dodici persone in Aurora: due pagine da dieci. L'indirizzo va al contrario del nome, così l'ordine per indirizzo è un altro.
    foreach (range(1, 12) as $i) {
        Anagrafica::create(['nome' => sprintf('Persona %02d', $i), 'indirizzo' => sprintf('Via Aurora %02d', 13 - $i), 'email' => "persona{$i}@esempio.it"])
            ->condomini()->attach($this->aurora->id);
    }
    $this->ada = Anagrafica::create([
        'nome' => 'Ada Conti', 'indirizzo' => '=1+1', 'codice_fiscale' => '01234567890', 'email' => 'ada@esempio.it',
        'pec' => 'ada@pec.esempio.it', 'telefono' => '0612345678', 'cellulare' => '3331234567',
    ]);
    $this->ada->condomini()->attach([$this->aurora->id, $this->platani->id]);
    $this->zeno = Anagrafica::create(['nome' => 'Zeno Platani', 'indirizzo' => 'Via Platani 1']);
    $this->zeno->condomini()->attach($this->platani->id);
    $this->ugo = Anagrafica::create(['nome' => 'Ugo Senzacasa', 'indirizzo' => 'Via Nessuna 1']);
});

function eeaScarica($test, array $parametri, ?User $chi = null)
{
    return $test->actingAs($chi ?? $test->admin)->get(route('admin.anagrafiche.esporta-elenco', $parametri));
}

it('tutto l\'elenco segue la pagina: stesse righe e stesso ordine, su tutte le pagine', function (Closure $filtri) {
    $filtri = $filtri->call($this);
    [$pagina, $totale] = esportazioneElencoDellaPagina($this, $this->admin, 'admin.anagrafiche.index', 'anagrafiche', 'nome', $filtri);

    $csv = esportazioneCsv(eeaScarica($this, [...$filtri, 'formato' => 'csv'])->assertOk()->streamedContent());
    $foglio = esportazioneRigheDelFoglio(esportazioneFoglio(eeaScarica($this, [...$filtri, 'formato' => 'xlsx'])->assertOk()->streamedContent()));

    expect($pagina)->not->toBeEmpty()
        ->and(count($pagina))->toBe($totale)
        ->and(array_column(array_slice($csv, 1), 0))->toBe($pagina)
        ->and(array_column(array_slice($foglio, 1), 0))->toBe($pagina);
})->with([
    'senza filtri' => fn () => [],
    'ricerca, condominio e ordine per indirizzo al contrario' => fn () => ['nome' => 'Persona', 'condominio_id' => [$this->aurora->id], 'sort' => 'indirizzo', 'direction' => 'desc'],
    'Platani e la card «Senza accesso al portale»' => fn () => ['condominio_id' => [$this->platani->id], 'filtro' => CardElencoAnagrafiche::FILTRO_SENZA_PORTALE],
]);

it('il perimetro: chi vede solo Aurora non esporta le persone degli altri, nemmeno chiedendo Platani', function () {
    $this->app->instance(CardElencoAnagrafiche::class, new class([$this->aurora->id]) extends CardElencoAnagrafiche
    {
        public function __construct(private array $ids) {}

        public function condominiVisibili(User $user): ?array
        {
            return $this->ids;
        }
    });

    $nomi = array_column(array_slice(esportazioneCsv(eeaScarica($this, ['formato' => 'csv'])->assertOk()->streamedContent()), 1), 0);
    expect($nomi)->toContain('Ada Conti', 'Persona 12')->not->toContain('Zeno Platani', 'Ugo Senzacasa')->toHaveCount(13);

    $soloPlatani = esportazioneCsv(eeaScarica($this, ['formato' => 'csv', 'condominio_id' => [$this->platani->id]])->assertOk()->streamedContent());
    expect($soloPlatani)->toHaveCount(1);

    // Le persone scelte passano dallo stesso perimetro: Zeno è solo in Platani e resta fuori, in CSV come in Excel.
    $scelte = esportazioneCsv($this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->zeno->id, $this->ada->id]]))->assertOk()->streamedContent());
    $foglio = esportazioneRigheDelFoglio(esportazioneFoglio($this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->zeno->id, $this->ada->id], 'formato' => 'xlsx']))->assertOk()->streamedContent()));
    expect(array_column(array_slice($scelte, 1), 0))->toBe(['Ada Conti'])
        ->and(array_column(array_slice($foglio, 1), 0))->toBe(['Ada Conti']);
});

it('senza «Visualizza anagrafiche» la rotta risponde 403, in ogni formato', function (string $formato) {
    RuoloSpatie::findOrCreate('Solo pannello', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value]);
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole('Solo pannello');

    eeaScarica($this, ['formato' => $formato], $chi->fresh())->assertForbidden();
    $this->actingAs($chi->fresh())->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->ada->id], 'formato' => $formato]))->assertForbidden();
})->with(['xlsx', 'csv', 'pdf']);

it('l\'Excel scrive ogni cella come testo: il codice fiscale con lo 0 resta intero, «=1+1» non diventa una formula', function () {
    $risposta = eeaScarica($this, ['formato' => 'xlsx', 'nome' => 'Ada'])->assertOk();
    expect($risposta->headers->get('content-disposition'))->toContain('anagrafiche-2026-12-17.xlsx')
        ->and($risposta->headers->get('content-type'))->toContain('spreadsheetml');

    $foglio = esportazioneFoglio($risposta->streamedContent());
    expect(esportazioneRigheDelFoglio($foglio))->toBe([
        ['Nome', 'Codice fiscale', 'Indirizzo', 'Email', 'PEC', 'Telefono', 'Cellulare', 'Condomini'],
        ['Ada Conti', '01234567890', '=1+1', 'ada@esempio.it', 'ada@pec.esempio.it', '0612345678', '3331234567', 'Aurora, Platani'],
    ]);
    expect($foglio->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('C2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($foglio->getCell('C2')->isFormula())->toBeFalse()
        ->and($foglio->getStyle('C2')->getQuotePrefix())->toBeTrue()
        ->and($foglio->getStyle('A1')->getFont()->getBold())->toBeTrue()
        ->and($foglio->getStyle('A1')->getFill()->getStartColor()->getRGB())->toBe('EEF2F7')
        ->and($foglio->getFreezePane())->toBe('A2')
        ->and($foglio->getAutoFilter()->getRange())->toBe('A1:H2');
});

it('il CSV delle persone scelte è quello di prima: stesso file, stessi byte, con «formato=csv» o senza', function () {
    $prima = $this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->zeno->id, $this->ada->id]]))->assertOk();
    $csv = $this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->zeno->id, $this->ada->id], 'formato' => 'csv']))->assertOk();

    expect($prima->headers->get('content-disposition'))->toBe('attachment; filename=anagrafiche.csv')
        ->and($csv->headers->get('content-disposition'))->toBe('attachment; filename=anagrafiche.csv')
        ->and($csv->streamedContent())->toBe($prima->streamedContent())
        ->and($prima->streamedContent())->toBe("\xEF\xBB\xBF"
            . "Nome;\"Codice fiscale\";Indirizzo;Email;PEC;Telefono;Cellulare;Condomini\n"
            . "\"Ada Conti\";01234567890;'=1+1;ada@esempio.it;ada@pec.esempio.it;0612345678;3331234567;\"Aurora, Platani\"\n"
            . "\"Zeno Platani\";;\"Via Platani 1\";;;;;Platani\n");
});

it('la stampa ha le colonne scelte e non le altre, il nome sempre, e il foglio chiesto', function () {
    if (! esportazioneStrumentiPdf()) {
        $this->markTestSkipped('pdftotext o pdfinfo non ci sono su questo computer.');
    }

    // Il nome non è fra le scelte: c'è lo stesso. Due colonne e il foglio verticale.
    $pdf = eeaScarica($this, ['formato' => 'pdf', 'colonne' => ['codice_fiscale', 'email'], 'foglio' => 'verticale', 'nome' => 'Ada'])->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain('anagrafiche-2026-12-17.pdf');
    $testo = esportazioneTestoPdf($pdf->getContent());
    expect($testo)->toContain('Anagrafiche', '1 anagrafica', 'Condominio: Tutti i condomini', 'Ordine: Nome (A–Z)', 'Cerca: «Ada»')
        ->toContain('Nome', 'Codice fiscale', 'Email', 'Ada Conti', '01234567890', 'ada@esempio.it')
        ->not->toContain('Telefono', 'Cellulare', 'PEC', '0612345678', 'ada@pec.esempio.it')
        ->and(esportazioneMisuraPdf($pdf->getContent()))->toStartWith('595.')->toContain('x 841.');

    // Senza colonne scelte: tutte; più di quattro e nessun foglio scelto, orizzontale.
    $tutte = eeaScarica($this, ['formato' => 'pdf', 'nome' => 'Ada'])->assertOk()->getContent();
    expect(esportazioneTestoPdf($tutte))->toContain('Telefono', 'Cellulare', 'PEC', '0612345678')
        ->and(esportazioneMisuraPdf($tutte))->toStartWith('841.')->toContain('x 595.');

    // Le persone scelte: «2 anagrafiche scelte», senza i filtri della pagina.
    $scelte = $this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->ada->id, $this->zeno->id], 'formato' => 'pdf', 'colonne' => ['email']]))->assertOk()->getContent();
    expect(esportazioneTestoPdf($scelte))->toContain('2 anagrafiche scelte', 'Ada Conti', 'Zeno Platani')->not->toContain('Cerca:')
        ->and(esportazioneMisuraPdf($scelte))->toStartWith('595.');
});

it('una colonna che l\'elenco non ha, un formato che non c\'è o un foglio sconosciuto rispondono 422', function (string $rotta, array $parametri, string $errore) {
    $parametri = $rotta === 'admin.anagrafiche.esporta-in-blocco' ? [...$parametri, 'ids' => [$this->ada->id]] : $parametri;

    $this->actingAs($this->admin)->getJson(route($rotta, $parametri))->assertStatus(422)->assertJsonValidationErrors($errore);
})->with([
    'tutto l\'elenco, una colonna in più' => ['admin.anagrafiche.esporta-elenco', ['formato' => 'pdf', 'colonne' => ['nome', 'password']], 'colonne.1'],
    'tutto l\'elenco, senza formato' => ['admin.anagrafiche.esporta-elenco', [], 'formato'],
    'tutto l\'elenco, foglio sconosciuto' => ['admin.anagrafiche.esporta-elenco', ['formato' => 'pdf', 'foglio' => 'A3'], 'foglio'],
    'le scelte, una colonna in più' => ['admin.anagrafiche.esporta-in-blocco', ['formato' => 'pdf', 'colonne' => ['codice_fiscale', 'iban']], 'colonne.1'],
    'le scelte, un formato che non c\'è' => ['admin.anagrafiche.esporta-in-blocco', ['formato' => 'docx'], 'formato'],
]);

it('la testa della stampa non dice «Condominio:» se il condominio del filtro non c\'è più, e le scelte senza righe hanno una frase loro', function () {
    if (! esportazioneStrumentiPdf()) {
        $this->markTestSkipped('pdftotext o pdfinfo non ci sono su questo computer.');
    }

    // Un condominio che non esiste (cancellato): nessun nome torna, e il pezzo «Condominio:» non c'è, invece di restare vuoto.
    $testa = esportazioneTestoPdf(eeaScarica($this, ['formato' => 'pdf', 'condominio_id' => [999999]])->assertOk()->getContent());
    expect($testa)->toContain('Ordine: Nome (A–Z)')->not->toContain('Condominio:');

    // Le righe scelte non hanno filtri: se non c'è più nessuna, la frase non parla di filtri.
    $scelte = $this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [999999], 'formato' => 'pdf']))->assertOk()->getContent();
    expect(esportazioneTestoPdf($scelte))->toContain('Nessuna delle righe scelte c\'è ancora.')->not->toContain('con questi filtri');
});
