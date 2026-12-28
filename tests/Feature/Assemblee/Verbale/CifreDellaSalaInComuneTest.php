<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Assemblee\ParteDelVerbale;
use App\Services\Assemblee\Verbale\CifreDellaSala;
use App\Services\Assemblee\Verbale\StrutturaDelVerbale;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/VerbaleDiViaRoma12.php';

/**
 * Gli avvisi delle cifre nella forma che la pagina riceve (Code 1402 e 1403). I casi di `tests/Fixtures/verbale/cifre_della_sala.json` li legge anche
 * `AvvisoDelleCifre.test.ts`, che li dà alla pagina: qui il server li manda uguali, lì «Rimetti» rimette quella cifra. Prima le due parti contavano le cifre
 * in due modi, e ognuna aveva le sue prove verdi.
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi();
    Storage::fake(app(\App\Services\Documenti\ArchivioDocumenti::class)->nomeDisco());
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** @return array<string, mixed> */
function cdcFileInComune(): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/verbale/cifre_della_sala.json')), true, flags: JSON_THROW_ON_ERROR);
}

/** Il verbale di Via Roma 12 con la parte del voto del punto 4 cambiata da `$cambia` (null la toglie), e gli avvisi del server. */
function cdcAvvisi($test, callable $cambia): array
{
    [$s, $a, , $v] = VerbaleDiViaRoma12::salaChiusa($test);
    $verbale = VerbaleDiViaRoma12::genera($test, $s, $a);
    $doc = (array) ParteDelVerbale::query()->where('verbale_id', $verbale->id)->where('parte', 'intero')->value('documento');
    $chiave = 'voto:' . $v[4];
    $doc['content'] = array_values(array_filter(array_map(fn ($n) => ($n['attrs']['chiave'] ?? null) === $chiave ? $cambia($n) : $n, $doc['content'])));
    ConvocazioneDiViaRoma12::oggi('2026-12-15 21:40');
    VerbaleDiViaRoma12::manda($test, $s, $a, [VerbaleDiViaRoma12::testo($verbale->id, 'intero', $doc, '2026-12-15 21:14', 1)]);

    return [$s, $a, $verbale->refresh(), $chiave, app(CifreDellaSala::class)->controlla($verbale->refresh())];
}

it('i casi in comune: la prima cifra diversa, la sua posizione e «Rimetti»', function () {
    $casi = cdcFileInComune()['casi'];
    expect(count($casi))->toBeGreaterThan(8);
    foreach ($casi as $caso) {
        $parte = ['type' => 'datiDellaSala', 'attrs' => ['chiave' => 'voto:12', 'originale' => ''], 'content' => array_map(fn (array $pezzi) => ['type' => 'paragraph',
            'content' => array_map(fn (int $i, string $t) => ['type' => 'text', 'text' => $t] + ($i % 2 ? ['marks' => [['type' => 'bold']]] : []), array_keys($pezzi), $pezzi)],
            $caso['nel_verbale'])];
        $adesso = StrutturaDelVerbale::datiDellaSala('voto:12', $caso['adesso']);
        expect(CifreDellaSala::laPrimaDiversa(StrutturaDelVerbale::testo($parte), StrutturaDelVerbale::testo($adesso)))->toBe($caso['avviso'], $caso['nome']);
        // Rimessa la cifra, l'avviso se ne va.
        if ($caso['dopo'] !== null) {
            expect(CifreDellaSala::laPrimaDiversa($caso['dopo'], StrutturaDelVerbale::testo($adesso)))->toBeNull($caso['nome']);
        }
    }
});

it('la cifra cambiata nel verbale vero: la posizione dell\'avviso è quella fra tutte le cifre della parte, da zero', function () {
    $prima = '';
    [, , $verbale, $chiave, $esito] = cdcAvvisi($this, function (array $n) use (&$prima) {
        $prima = StrutturaDelVerbale::testo($n);
        $n['content'] = json_decode(preg_replace('/343,75/', '343,70', json_encode($n['content'], JSON_UNESCAPED_UNICODE), 1), true);

        return $n;
    });
    $quale = array_search('343,75', CifreDellaSala::cifre($prima), true);
    expect($quale)->toBeInt()->and($quale)->toBeGreaterThan(0)
        ->and($esito['avvisi'])->toHaveCount(1)
        ->and($esito['avvisi'][0])->toMatchArray(['chiave' => $chiave, 'occorrenza' => $quale, 'nel_testo' => '343,70', 'adesso' => '343,75', 'rimetti' => 'Rimetti 343,75']);
});

it('una cifra in più nella parte: nessun «Rimetti», e «Aggiorna le parti segnate» toglie l\'avviso', function () {
    [$s, $a, $verbale, $chiave, $esito] = cdcAvvisi($this, function (array $n) {
        array_unshift($n['content'], StrutturaDelVerbale::paragrafo('Alla seconda chiamata, 12 presenti.'));

        return $n;
    });
    expect($esito['avvisi'])->toHaveCount(1)->and($esito['avvisi'][0])->toMatchArray(['chiave' => $chiave, 'occorrenza' => 0, 'nel_testo' => '12', 'rimetti' => null])
        ->and($esito['sala_cambiata'])->toBeNull();
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.verbale.aggiorna_sala', [$s->c, $a, $verbale]))->assertSessionHasNoErrors();
    expect(app(CifreDellaSala::class)->controlla($verbale->refresh())['avvisi'])->toBe([]);
});

it('un nome cambiato a mano, con la sala com\'era: l\'avviso leggero resta', function () {
    [, , , , $esito] = cdcAvvisi($this, function (array $n) {
        $n['content'] = json_decode(preg_replace('/Condomino/', 'Condomina', json_encode($n['content'], JSON_UNESCAPED_UNICODE), 1), true);

        return $n;
    });
    expect($esito['avvisi'])->toBe([])->and($esito['a_mano'])->toHaveCount(1)->and($esito['a_mano'][0]['punto'])->toBe(4);
});

it('la parte dei voti tolta, con la sala non cambiata: nessun «Rimetti», e «Aggiorna le parti segnate» la rimette', function () {
    [$s, $a, $verbale, $chiave, $esito] = cdcAvvisi($this, fn (array $n) => null);
    expect($esito['avvisi'])->toHaveCount(1)->and($esito['avvisi'][0])->toMatchArray(['chiave' => $chiave, 'punto' => 4, 'occorrenza' => null, 'nel_testo' => null,
        'adesso' => null, 'rimetti' => null, 'vai_al_voto' => null, 'frase' => 'Nel punto 4 manca la parte con i voti: «Aggiorna le parti segnate» la rimette.'])
        ->and($esito['sala_cambiata'])->toBeNull();
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.verbale.aggiorna_sala', [$s->c, $a, $verbale]))->assertSessionHasNoErrors();
    expect(app(CifreDellaSala::class)->controlla($verbale->refresh())['avvisi'])->toBe([]);
});

it('il voto corretto in sala dopo la generazione: l\'ora arriva già scritta, nessun «Rimetti» e nessun «cambiata a mano»', function () {
    [$s, $a, , $v] = VerbaleDiViaRoma12::salaChiusa($this);
    VerbaleDiViaRoma12::genera($this, $s, $a);
    ConvocazioneDiViaRoma12::oggi('2026-12-15 21:20');
    SalaDiViaRoma12::applica($this, $s, $a, SalaDiViaRoma12::gesto('voto', ['votazione_id' => $v[4], 'testa' => VerbaleDiViaRoma12::testa($v[4], 'Condomino 35'),
        'voto' => 'favorevole', 'perche' => 'Il presidente aveva letto male la mano alzata.'], '2026-12-15 21:19', 1));

    $this->actingAs($s->admin)->get(route('admin.gestionale.assemblee.verbale.pagina', [$s->c, $a]))->assertOk()
        ->assertInertia(fn ($p) => $p->where('verbale.verbale.sala_cambiata', cdcFileInComune()['sala_cambiata'])
            // Il voto è passato da un gruppo all'altro: una cifra alla volta non basta, e nessuno ha toccato il testo.
            ->where('verbale.verbale.cifre.0.punto', 4)->where('verbale.verbale.cifre.0.rimetti', null)->where('verbale.verbale.a_mano', [])->etc());
});
