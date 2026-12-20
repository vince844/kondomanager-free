<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * # Lo ZIP degli allegati scelti scarica solo ciò che chi lo chiede vede (1.13.0-beta.5, tappa 4)
 *
 * La pagina nuova manda gli id scelti (`ids[]`, al massimo 1000). Gli id passano dal perimetro della pagina
 * (`AllegatoService::queryPerPagina`) e lo ZIP ricontrolla `RegoleAllegati::puoVedere` per ognuno: un id che chi guarda
 * non vede non entra, anche se lo scrive a mano. Id che non sono numeri sono un errore; più di 1000 anche.
 */

use App\Http\Requests\Allegati\AllegatiIndexRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    Carbon::setTestNow('2026-12-03 10:00:00');
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->collaboratore = algUtente([$this->aurora->id, $this->borea->id], 'Carla Neri', 'collaboratore');
    $s = algSegnalazione($this->aurora, $this->mario);
    $this->pubblicato = algAllegatoSalvato($s, $this->mario, 'pubblicato.jpg');
    // In attesa e di un altro: il collaboratore non approva, quindi non lo vede.
    $this->inAttesa = algAllegatoSalvato($s, $this->mario, 'in-attesa.jpg', approvato: false);
});

afterEach(function () {
    Carbon::setTestNow();
});

function azsVoci($risposta): array
{
    $zip = new ZipArchive();
    expect($zip->open($risposta->baseResponse->getFile()->getPathname()))->toBeTrue();
    $voci = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nome = $zip->getNameIndex($i);
        if (! str_ends_with($nome, '/') && $nome !== 'elenco.csv') {
            $voci[] = basename($nome);
        }
    }
    $zip->close();

    return $voci;
}

test('un id che chi guarda non vede non entra nello ZIP, anche scritto a mano', function () {
    $risposta = $this->actingAs($this->collaboratore)
        ->get(route('admin.allegati.zip', ['ids' => [$this->pubblicato, $this->inAttesa]]))
        ->assertOk();

    expect(azsVoci($risposta))->toBe(['pubblicato.jpg']);

    // L'amministratore, che approva, li vede tutti e due.
    $dellAdmin = $this->actingAs($this->admin)->get(route('admin.allegati.zip', ['ids' => [$this->pubblicato, $this->inAttesa]]))->assertOk();
    expect(azsVoci($dellAdmin))->toEqualCanonicalizing(['pubblicato.jpg', 'in-attesa.jpg']);
});

test('solo id che chi guarda non vede: lo ZIP non ha nessun file', function () {
    $risposta = $this->actingAs($this->collaboratore)->get(route('admin.allegati.zip', ['ids' => [$this->inAttesa]]))->assertOk();

    expect(azsVoci($risposta))->toBe([]);
});

test('id che non sono numeri sono un errore', function (array $ids) {
    $this->actingAs($this->admin)->get(route('admin.allegati.zip', ['ids' => $ids]))
        ->assertRedirect(route('admin.allegati.index'))
        ->assertSessionHasErrors();
})->with([
    'un testo' => [['uno']],
    'lo zero' => [[0]],
]);

test('più di 1000 id sono un errore della regola', function () {
    // Dall'indirizzo PHP ne legge al massimo 1000 (`max_input_vars` di serie): la regola è la seconda barriera, e si prova da sola.
    $regole = (new AllegatiIndexRequest)->rules();

    expect(Validator::make(['ids' => range(1, 1001)], $regole)->errors()->has('ids'))->toBeTrue()
        ->and(Validator::make(['ids' => range(1, 1000)], $regole)->errors()->has('ids'))->toBeFalse();
});
