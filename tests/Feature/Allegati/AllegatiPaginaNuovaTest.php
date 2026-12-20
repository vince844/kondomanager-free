<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * La pagina «Allegati» dello studio con la grafica nuova (decisione 940): la ricerca, le card «Da approvare» e «Questo
 * mese», il menu «Filtri» con i suoi numeri, lo spazio, i collegamenti dell'Action inbox, lo ZIP dei soli scelti e le
 * righe per pagina del menu (Coda 938).
 */

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    Carbon::setTestNow('2026-12-03 10:00:00');
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->segnalazione = algSegnalazione($this->aurora, $this->mario);
    $this->comunicazione = algComunicazione([$this->aurora, $this->borea], $this->admin);

    // Dal portale, da approvare, una foto di questo mese.
    $this->foto = algAllegatoSalvato($this->segnalazione, $this->mario, 'foto-ingresso.jpg', approvato: false);
    // Dello studio, pubblicato, un PDF di questo mese.
    $this->preventivo = algAllegatoSalvato($this->segnalazione, $this->admin, 'preventivo.pdf');
    // Dello studio, pubblicato, un foglio di calcolo di più di 5 MB del mese scorso.
    $this->spese = algAllegatoSalvato($this->comunicazione, $this->admin, 'spese.jpg');
    DB::table('documenti')->where('id', $this->spese)->update([
        'name' => 'spese.xlsx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'file_size' => 6_000_000,
        'created_at' => '2026-11-10 09:00:00',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function apnPagina($test, array $parametri = []): array
{
    return $test->actingAs($test->admin)->get(route('admin.allegati.index', $parametri))->assertOk()->viewData('page')['props'];
}

function apnIds(array $props): array
{
    return collect($props['allegati']['data'])->pluck('id')->sort()->values()->all();
}

test('le linguette, le card, i numeri del menu «Filtri» e lo spazio contano tutto ciò che chi guarda vede, senza i filtri', function () {
    $props = apnPagina($this, ['stato' => 'pubblicato', 'card' => 'questo_mese', 'filtri' => ['pdf'], 'cerca' => 'preventivo']);

    // «Pubblicati» è una linguetta (decisione 971): esce dal menu e ha il suo numero accanto a «Da approvare».
    expect($props['conteggi_card'])->toBe(['tutti' => 3, 'pubblicati' => 2, 'da_approvare' => 1, 'questo_mese' => 2])
        ->and($props['conteggi_filtri'])->toBe([
            'segnalazioni' => 2, 'comunicazioni' => 1,
            'immagini' => 1, 'pdf' => 1, 'altri_file' => 1,
            'studio' => 2, 'portale' => 1,
            'pesanti' => 1,
        ]);

    $byte = (int) DB::table('documenti')->whereIn('id', [$this->foto, $this->preventivo, $this->spese])->sum('file_size');
    expect($props['spazio'])->toBe(['byte' => $byte, 'allegati' => 3]);

    // Una comunicazione a due condomini conta in tutti e due.
    expect($props['allegati_per_condominio'])->toBe([$this->aurora->id => 3, $this->borea->id => 1]);
});

test('una linguetta alla volta, che vale con la card e il menu; le voci di un gruppo si sommano, i gruppi diversi valgono insieme', function () {
    expect(apnIds(apnPagina($this, ['stato' => 'in_attesa'])))->toBe([$this->foto])
        ->and(apnIds(apnPagina($this, ['stato' => 'pubblicato'])))->toBe([$this->preventivo, $this->spese])
        ->and(apnIds(apnPagina($this, ['stato' => 'pubblicato', 'card' => 'questo_mese'])))->toBe([$this->preventivo])
        ->and(apnIds(apnPagina($this, ['card' => 'questo_mese'])))->toBe([$this->foto, $this->preventivo])
        ->and(apnIds(apnPagina($this, ['card' => 'questo_mese', 'filtri' => ['studio']])))->toBe([$this->preventivo])
        ->and(apnIds(apnPagina($this, ['filtri' => ['immagini', 'pdf']])))->toBe([$this->foto, $this->preventivo])
        ->and(apnIds(apnPagina($this, ['filtri' => ['segnalazioni', 'pdf']])))->toBe([$this->preventivo])
        ->and(apnIds(apnPagina($this, ['filtri' => ['altri_file']])))->toBe([$this->spese])
        ->and(apnIds(apnPagina($this, ['filtri' => ['pesanti', 'comunicazioni']])))->toBe([$this->spese])
        ->and(apnIds(apnPagina($this, ['filtri' => ['portale']])))->toBe([$this->foto]);
});

test('la ricerca trova il nome del file, l\'oggetto dell\'elemento e chi l\'ha caricato; «%» si cerca com\'è', function () {
    expect(apnIds(apnPagina($this, ['cerca' => 'preventivo'])))->toBe([$this->preventivo])
        ->and(apnIds(apnPagina($this, ['cerca' => 'tetto'])))->toBe([$this->spese])
        ->and(apnIds(apnPagina($this, ['cerca' => 'Mario'])))->toBe([$this->foto])
        ->and(apnIds(apnPagina($this, ['cerca' => '%'])))->toBe([]);

    expect(apnPagina($this, ['cerca' => 'tetto'])['filtri']['cerca'])->toBe('tetto');
});

test('il collegamento dell\'Action inbox apre la linguetta «Da approvare» sull\'elemento; quelli di prima diventano linguetta, voci e ricerca', function () {
    $props = apnPagina($this, ['stato' => 'in_attesa', 'tipo' => 'segnalazioni', 'elemento' => $this->segnalazione->id]);

    expect($props['filtri'])->toMatchArray([
        'stato' => 'in_attesa',
        'card' => '',
        'filtri' => [],
        'tipo' => 'segnalazioni',
        'elemento' => $this->segnalazione->id,
        'elemento_nome' => 'Il cancello non chiude',
    ])->and(apnIds($props))->toBe([$this->foto]);

    $diPrima = apnPagina($this, ['stato' => 'pubblicato', 'tipo' => 'comunicazioni', 'autore' => 'Studio']);
    expect($diPrima['filtri'])->toMatchArray(['stato' => 'pubblicato', 'card' => '', 'filtri' => ['comunicazioni'], 'tipo' => '', 'cerca' => 'Studio'])
        ->and(apnIds($diPrima))->toBe([$this->spese]);

    // I segnalibri della pagina di prima (decisione 940): la card «Da approvare» e la voce «Pubblicati» diventano la linguetta.
    $card = apnPagina($this, ['card' => 'da_approvare']);
    expect($card['filtri'])->toMatchArray(['stato' => 'in_attesa', 'card' => ''])
        ->and(apnIds($card))->toBe([$this->foto]);
    $voce = apnPagina($this, ['filtri' => ['pubblicati', 'pdf']]);
    expect($voce['filtri'])->toMatchArray(['stato' => 'pubblicato', 'filtri' => ['pdf']])
        ->and(apnIds($voce))->toBe([$this->preventivo]);
});

test('lo ZIP con gli allegati scelti scarica solo quelli', function () {
    $risposta = $this->actingAs($this->admin)->get(route('admin.allegati.zip', ['ids' => [$this->preventivo]]))->assertOk();
    expect($risposta->baseResponse)->toBeInstanceOf(BinaryFileResponse::class);

    $zip = new ZipArchive();
    expect($zip->open($risposta->baseResponse->getFile()->getPathname()))->toBeTrue();
    $voci = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $voci[] = $zip->getNameIndex($i);
    }
    $zip->close();

    expect(array_values(array_filter($voci, fn ($v) => ! str_ends_with($v, '/') && $v !== 'elenco.csv')))
        ->toBe(['Condominio Aurora/Segnalazioni/2026-12-03 Il cancello non chiude/preventivo.pdf']);
});

test('ogni valore del menu delle righe per pagina tiene i filtri (Coda 938); uno fuori menu no', function () {
    foreach (config('pagination.consentite') as $righe) {
        $props = apnPagina($this, ['filtri' => ['segnalazioni'], 'per_page' => $righe]);
        expect($props['filtri']['filtri'])->toBe(['segnalazioni'])
            ->and($props['allegati']['per_page'])->toBe($righe);
    }

    $this->actingAs($this->admin)->get(route('admin.allegati.index', ['per_page' => 1_000_000]))
        ->assertRedirect(route('admin.allegati.index'))
        ->assertSessionHasErrors('per_page');
});
