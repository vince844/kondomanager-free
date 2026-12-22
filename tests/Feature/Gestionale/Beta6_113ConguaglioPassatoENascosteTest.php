<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il conguaglio di un passaggio, dove due regole della 1.13.0-beta.6 si incontrano: le rate emesse «senza avvisi» che il portale non mostra (Coda 1218), il
 * conguaglio del defunto che passa agli eredi (Coda 1216) e il saldo scritto a mano che è già quel conguaglio (Coda 1227).
 *
 * Le cifre: il preventivo 2026 dà all'interno 1 € 675,30 in quattro rate (168,83 + 168,83 + 168,82 + 168,82). Con una spesa di € 1.400,00 la parte dell'interno 1
 * è € 787,85, e il conguaglio di chi ha pagato tutte le rate è 787,85 − 675,30 = € 112,55.
 *
 * Che cosa NON copre: le pagine a video e MySQL.
 */

use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\EventiRataCondomino;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiEPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->withoutVite();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** I saldi scritti a mano del condominio, tutti con la scelta «È già questo conguaglio». */
function b6cpGia(PassaggiNelConguaglio $x, string $scelta = 'gia'): array
{
    return Saldo::where('condominio_id', $x->s->c->id)->whereNull('chiusura_id')->whereNull('subentro_id')->where('saldo_iniziale', '!=', 0)->pluck('id')->mapWithKeys(fn ($i) => [(int) $i => $scelta])->all();
}

/** La pagina «Approva il 2026» con le scelte date: le carte dei saldi e la conferma. */
function b6cpPagina($t, PassaggiNelConguaglio $x, array $scelte = []): array
{
    app()->forgetScopedInstances();

    return $t->actingAs($x->s->admin)->get(route('admin.gestionale.esercizi.approvazione', [$x->s->c, $x->anno(2026)]) . '?' . http_build_query(['scelte' => json_encode($scelte
        + ['rate_non_pagate' => 'nel_saldo', 'rate_mai_emesse' => 'nel_conguaglio'])]))->assertOk()->viewData('page')['props'];
}

// --- Le rate che il portale non mostra ----------------------------------------------------------------------------------------------------

/*
 * Sarti ha pagato le rate 1 e 2 (337,66); la 3 e la 4 (337,64) sono emesse e non pubblicate. Vende dal 10/05/2026: 236 giorni su 365, 675,30 × 236/365 = 436,63 a
 * suo credito. Posizione 675,30 − 337,66 − 436,63 = −98,99.
 */
it('chi vende con delle rate non ancora pubblicate legge nel portale lo stesso credito dello studio', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p, [1, 2], true);
    $x->emette($p, [3, 4], false);
    $x->il('2026-04-15');
    $l->incassa('sarti', $l->quote($p, 'sarti', [1, 2]), '2026-04-15');
    $x->il('2026-06-20')->vendita('2026-05-10');

    $credito = fn () => $l->posizione('sarti')['palazzi'][0]['riepilogo']['credito_netto'];
    expect($l->estratto('sarti')['credito'])->toBe(9899)
        ->and($credito())->toBe(9899)
        ->and(collect($l->pagina('user.dashboard', 'sarti')['palazzi'])->first()['riepilogo']['credito_netto'])->toBe(9899);

    // L'estratto conto che scarica dal portale: il saldo è lo stesso, e la riga dice perché non è tutto il conguaglio.
    app()->forgetScopedInstances();
    $calcolo = new ReflectionMethod(EstrattoContoDellaPersona::class, 'calcolo');
    $nascoste = EventiRataCondomino::nascosteA($x->id('sarti'), (int) $x->s->c->id);
    [, $stats] = $calcolo->invoke(app(EstrattoContoDellaPersona::class), $x->s->c, $x->anno(2026), $x->s->persona('sarti'), null, $nascoste);
    expect($nascoste)->toHaveCount(2)
        ->and([$stats['saldo_raw'], $stats['credito_disponibile_raw'], $stats['credito_conguaglio_raw'], $stats['credito_conguaglio_non_emesse']])->toBe([-9899, 9899, -43663, '€ 337,64']);

    $l->pubblica($p, 2026);
    expect($credito())->toBe(9899);
});

/* Con tutte le rate nascoste e niente pagato Sarti deve 675,30 − 436,63 = 238,67, che il portale non mostra ancora: nessun credito, e niente da pagare. */
it('se le rate nascoste valgono più del conguaglio, il portale non dice un credito', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p, null, false);
    $x->il('2026-06-20')->vendita('2026-05-10');

    // Senza una rata che si vede il portale non ha un riquadro: nessuna cifra, e nessun credito.
    $r = $l->posizione('sarti')['palazzi'][0]['riepilogo'];
    expect($l->estratto('sarti')['saldo'])->toBe(23867)->and([$r['credito'] ?? 0, $r['da_pagare'] ?? 0])->toBe([0, 0]);
    $l->pubblica($p, 2026);
    $r = $l->posizione('sarti')['palazzi'][0]['riepilogo'];
    expect($r['da_pagare'] - $r['credito'])->toBe(23867);
});

// --- Il conguaglio scritto a mano e passato agli eredi --------------------------------------------------------------------------------------

/*
 * Il conguaglio di Sarti, 112,55, è scritto a mano nel 2027 come diceva la guida della 1.12.0. Sarti muore il 20/01/2027 e la successione, registrata il 10/02,
 * passa tutto agli eredi. «Approva il 2026» chiede del saldo, e con «È già questo conguaglio» i 112,55 si pagano una volta.
 */
it('il conguaglio scritto a mano e passato agli eredi si paga una volta, e l\'annullamento rimette tutto com\'era', function (array $eredi, bool $conIlPiano, bool $tuttoPagato, array $atteso) {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p, $tuttoPagato ? null : [1, 2, 3]);
    $x->incassa('fusi', $p);
    $x->fattura(2026, 140000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    expect($x->daConguagliare(2026, 'sarti'))->toBe(11255);
    $l->saldo('sarti', '1', 11255, 'Ordinaria', 'Conguaglio 2026');
    if ($conIlPiano) {
        $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'), [1]);
    }
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI, [], $eredi);
    $chi = ['sarti', ...array_keys($eredi)];
    expect($x->devono($chi))->toBe($atteso);
    $x->il('2027-02-20')->ferma(2026);

    // La domanda c'è anche quando Sarti non ha niente da riportare, con il conguaglio passato agli eredi.
    $pagina = b6cpPagina($this, $x);
    $carta = collect($pagina['decidere']['carte'])->firstWhere('chiave', 'saldo');
    expect([$carta['nome'], $carta['importo'], $carta['conguaglio'], $carta['differenza'], $carta['si_sostituisce']])->toBe([$x->s->persona('sarti')->nome, 11255, 11255, 0, false])
        ->and($carta['caso'])->toContain('passato agli eredi con la successione')
        ->and(collect($pagina['conferma']['mancano'])->pluck('chiave')->all())->toContain('saldi');

    $x->premeApprova(2026, ['saldi' => b6cpGia($x)]);
    expect($x->devono($chi))->toBe($atteso);
    // Il saldo contato non si cambia più da «Saldi iniziali», e le scritture della chiusura quadrano.
    expect(Saldo::whereKey(array_key_first(b6cpGia($x)))->first()->fraseContatoNelRiporto())->toContain('già contato nel conguaglio');
    $somme = RigaScrittura::whereHas('scrittura', fn ($q) => $q->where('condominio_id', $x->s->c->id))->selectRaw("sum(case when tipo_riga = 'dare' then importo else -importo end) as s")->value('s');
    expect((int) $somme)->toBe(0);

    // La «Stampa del riporto» dell'erede: la riga che la successione gli ha dato è il conguaglio del 2026, e la nota non dice il contrario.
    $c = \App\Models\Gestionale\ChiusuraEsercizio::valide()->where('esercizio_id', $x->anno(2026)->id)->sole();
    $righe = collect(\App\Services\Gestionale\Esercizi\StampaDelRiporto::dati($c, [$x->id('dolci')])[0]['nel_nuovo']['righe']);
    expect($righe->pluck('nota')->filter()->unique()->values()->all())->toBe([$conIlPiano ? 'viene dal passaggio, resta com\'è' : 'comprende il conguaglio del 2026, scritto a mano e passato con la successione'])
        ->and($righe->sum('importo'))->toBe((int) Saldo::where('esercizio_id', $x->anno(2027)->id)->where('anagrafica_id', $x->id('dolci'))->sum('saldo_iniziale'));

    $x->annullaApprovazione(2026);
    expect($x->devono($chi))->toBe($atteso);
})->with([
    'un erede, nessun piano del 2027' => [['dolci' => 100], false, true, ['sarti' => 0, 'dolci' => 11255]],
    'un erede, rata 1 del 2027 emessa' => [['dolci' => 100], true, true, ['sarti' => 0, 'dolci' => 78785]],
    'un erede, la rata 4 del 2026 non pagata' => [['dolci' => 100], true, false, ['sarti' => 0, 'dolci' => 95667]],
    // 112,55 a metà: 56,28 e 56,27.
    'due eredi a metà' => [['dolci' => 50, 'elmi' => 50], false, true, ['sarti' => 0, 'dolci' => 5628, 'elmi' => 5627]],
]);

/* «Tieni»: il saldo di 112,55 è un'altra cosa, e Dolci deve anche il conguaglio: 225,10. A mano 100,00 invece di 112,55: con «È già questo» il riporto è 12,55. */
it('«Tieni» lascia le due cifre, e con una cifra diversa «È già questo conguaglio» porta la differenza agli eredi', function (int $aMano, string $scelta, int $atteso, int $riporto) {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->incassa('fusi', $p);
    $x->fattura(2026, 140000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    $l->saldo('sarti', '1', $aMano, 'Ordinaria', 'Conguaglio 2026');
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI);
    $x->il('2027-02-20')->ferma(2026);
    $x->premeApprova(2026, ['saldi' => b6cpGia($x, $scelta)]);

    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => $atteso])
        ->and((int) Saldo::whereNotNull('chiusura_id')->where('anagrafica_id', $x->id('dolci'))->sum('saldo_iniziale'))->toBe($riporto);
})->with(['tieni' => [11255, 'tieni', 22510, 11255], 'già, 100,00 a mano' => [10000, 'gia', 11255, 1255]]);

/* Con una spesa di € 1.000,00 la parte dell'interno 1 è 562,75: il conguaglio è 562,75 − 675,30 = −112,55, un credito che passa agli eredi allo stesso modo. */
it('un credito scritto a mano e passato agli eredi resta un credito solo', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->incassa('fusi', $p);
    $x->fattura(2026, 100000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    expect($x->daConguagliare(2026, 'sarti'))->toBe(-11255);
    $l->saldo('sarti', '1', -11255, 'Ordinaria', 'Conguaglio 2026');
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => -11255]);
    $x->il('2027-02-20')->ferma(2026);
    expect(collect(b6cpPagina($this, $x)['decidere']['carte'])->firstWhere('chiave', 'saldo')['conguaglio'])->toBe(-11255);
    $x->premeApprova(2026, ['saldi' => b6cpGia($x)]);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => -11255]);
});

/*
 * Il saldo a nome di Sarti scritto dopo la successione: non è passato a nessuno. «È già questo conguaglio» lo lascia lì e l'unità paga una volta; «Sostituiscilo»
 * lo toglie, e il conguaglio è di Dolci.
 */
it('un saldo scritto a nome del defunto dopo la successione si conta una volta', function (string $scelta, array $atteso) {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->incassa('fusi', $p);
    $x->fattura(2026, 140000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI);
    $l->saldo('sarti', '1', 11255, 'Ordinaria', 'Conguaglio 2026');
    $x->il('2027-02-20')->ferma(2026);
    $x->premeApprova(2026, ['saldi' => b6cpGia($x, $scelta)]);

    expect($x->devono(['sarti', 'dolci']))->toBe($atteso);
})->with(['già' => ['gia', ['sarti' => 11255, 'dolci' => 0]], 'sostituisci' => ['sostituisci', ['sarti' => 0, 'dolci' => 11255]]]);

/** Sarti e Dolci hanno l'interno 1 a metà; le rate del 2026 (675,30) sono state chieste tutte a Sarti, e sono pagate. Il 2027 è aperto. */
function b6cpAMeta($t, int $spesa): array
{
    $x = PassaggiNelConguaglio::apre($t);
    $l = new PassaggiEPortale($t, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    DB::table('anagrafica_immobile')->where('immobile_id', $x->s->unita['1']->id)->where('anagrafica_id', $x->id('sarti'))->update(['quota' => 50]);
    $x->s->titolare('1', 'dolci', 'proprietario', 50);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->incassa('fusi', $p);
    $x->fattura(2026, $spesa, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);

    return [$x, $l];
}

/** Sarti muore il 20/01/2027 e la sua metà, con l'arretrato, va a Dolci; poi si ferma il 2026. */
function b6cpSartiADolci(PassaggiNelConguaglio $x): void
{
    $riga = (int) DB::table('anagrafica_immobile')->where('immobile_id', $x->s->unita['1']->id)->where('anagrafica_id', $x->id('sarti'))->value('id');
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI, ['quota' => 50, 'riga_uscente_id' => $riga], ['dolci' => 50]);
    $x->il('2027-02-20')->ferma(2026);
}

/** Le carte dei saldi scritti a mano: persona, saldo, conguaglio con cui si confronta. */
function b6cpCarte($t, PassaggiNelConguaglio $x, array $scelte = []): array
{
    return collect(b6cpPagina($t, $x, $scelte)['decidere']['carte'])->where('chiave', 'saldo')->map(fn (array $c) => [$c['nome'], $c['importo'], $c['conguaglio']])->sortBy(0)->values()->all();
}

/*
 * Con una spesa di 1.200,00 l'interno 1 paga 675,30, 337,65 a testa: il conguaglio di Sarti è 337,65 − 675,30 = −337,65, quello di Dolci +337,65. Dolci eredita, e il
 * suo conguaglio approvato è zero: la sua riga non è nel riporto, e il suo saldo scritto a mano si chiede lo stesso.
 */
it('chi eredita e aveva già il suo conguaglio scritto a mano non lo paga due volte, anche quando i due si annullano', function () {
    [$x, $l] = b6cpAMeta($this, 120000);
    $l->saldo('sarti', '1', -33765, 'Ordinaria', 'Conguaglio 2026');
    $l->saldo('dolci', '1', 33765, 'Ordinaria', 'Conguaglio 2026');
    b6cpSartiADolci($x);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 0])
        ->and(b6cpCarte($this, $x))->toBe([['Dolci', 33765, 33765], ['Sarti', -33765, -33765]]);

    foreach ([1, 2] as $giro) {
        $x->premeApprova(2026, ['saldi' => b6cpGia($x)]);
        expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 0]);
        $x->annullaApprovazione(2026);
        expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 0]);
        $x->il('2027-03-0' . $giro)->ferma(2026);
    }
    expect((int) RigaScrittura::whereHas('scrittura', fn ($q) => $q->where('condominio_id', $x->s->c->id))->selectRaw("sum(case when tipo_riga = 'dare' then importo else -importo end) as s")->value('s'))->toBe(0);
});

// Scritto a mano il solo conguaglio di Dolci: il confronto è con il suo conguaglio di adesso, che con l'eredità è zero.
it('se è scritto solo il conguaglio di chi eredita, la carta lo confronta con ciò che resta dopo l\'eredità', function () {
    [$x, $l] = b6cpAMeta($this, 120000);
    $l->saldo('dolci', '1', 33765, 'Ordinaria', 'Conguaglio 2026');
    b6cpSartiADolci($x);
    expect(b6cpCarte($this, $x))->toBe([['Dolci', 33765, 0]]);
    $x->premeApprova(2026, ['saldi' => b6cpGia($x)]);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 0]);
});

/*
 * Con 1.400,00 l'interno 1 paga 787,85: 393,93 e 393,92. Il conguaglio di uno è −281,37 (o −281,38), dell'altro 393,92 (o 393,91); insieme 112,55. La carta di Dolci
 * confronta il suo saldo con il suo conguaglio, e non con i 112,55 che comprendono quello ereditato, chiesto già nella carta di Sarti.
 */
it('la carta di chi eredita confronta il suo saldo con il suo conguaglio, e ogni scelta dà la sua cifra', function (string $scelta, bool $insieme) {
    [$x, $l] = b6cpAMeta($this, 140000);
    [$a, $b] = [$x->daConguagliare(2026, 'sarti'), $x->daConguagliare(2026, 'dolci')];
    expect($a + $b)->toBe(11255);
    $l->saldo('sarti', '1', $a, 'Ordinaria', 'Conguaglio 2026');
    $l->saldo('dolci', '1', $b, 'Ordinaria', 'Conguaglio 2026');
    b6cpSartiADolci($x);
    expect(b6cpCarte($this, $x))->toBe([['Dolci', $b, $b], ['Sarti', $a, $a]])
        // La risposta sulla carta di Sarti non cambia il confronto in quella di Dolci.
        ->and(b6cpCarte($this, $x, ['saldi' => array_slice(b6cpGia($x), 0, 1, true)]))->toBe([['Dolci', $b, $b], ['Sarti', $a, $a]]);

    $suoi = Saldo::where('condominio_id', $x->s->c->id)->whereNull('chiusura_id')->whereNull('subentro_id')->pluck('id', 'anagrafica_id');
    $x->premeApprova(2026, ['saldi' => [(int) $suoi[$x->id('sarti')] => 'gia', (int) $suoi[$x->id('dolci')] => $scelta]]);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => $insieme ? 11255 + $b : 11255]);
    $x->annullaApprovazione(2026);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 11255]);
})->with(['è già questo' => ['gia', false], 'sostituiscilo' => ['sostituisci', false], 'tieni, è un\'altra cosa' => ['tieni', true]]);

/* La successione registrata dopo la versione approvata, e Dolci che muore a sua volta: i 112,55 finiscono a Elmi, una volta. */
it('vale anche se la successione è dopo la versione, e se l\'erede muore a sua volta', function (bool $dopoLaVersione) {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->incassa('fusi', $p);
    $x->fattura(2026, 140000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    $l->saldo('sarti', '1', 11255, 'Ordinaria', 'Conguaglio 2026');
    if ($dopoLaVersione) {
        $x->il('2027-02-01')->ferma(2026);
    }
    $x->il('2027-02-10')->successione('2027-01-20', Subentro::ARRETRATO_AGLI_EREDI);
    $x->il('2027-02-15')->successione('2027-02-05', Subentro::ARRETRATO_AGLI_EREDI, [], ['elmi' => 100]);
    if (! $dopoLaVersione) {
        $x->il('2027-02-20')->ferma(2026);
    }
    $x->il('2027-02-25')->premeApprova(2026, ['saldi' => b6cpGia($x)]);

    expect($x->devono(['sarti', 'dolci', 'elmi']))->toBe(['sarti' => 0, 'dolci' => 0, 'elmi' => 11255]);
})->with(['successioni prima della versione' => false, 'successioni dopo la versione' => true]);

// --- Il conguaglio preso da un piano che si ricalcola ancora ---------------------------------------------------------------------------------

/*
 * Il 2026 è approvato: Sarti deve 112,55, e il piano del 2027 approvato li ha già presi, senza rate emesse. Muore il 25/02/2027, tutto a Dolci. Preventivo 2027
 * 675,30: 55 giorni a Sarti, 675,30 × 55/365 = 101,76; a Dolci 573,54 + 112,55 = 686,09, in qualunque ordine si faccia il piano.
 */
it('il conguaglio passa all\'erede anche se un piano non ancora emesso l\'ha già preso', function (bool $pianoPrima) {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 140000);
    $l = new PassaggiEPortale($this, $x);
    $letto = ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto il passaggio del 25 febbraio'];
    $p = $pianoPrima ? $x->piano(2027, 'Rate 2027', '2027-03-10') : null;
    $x->il('2027-03-01')->successione('2027-02-25', Subentro::ARRETRATO_AGLI_EREDI);
    expect($x->anteprima['rate']['arretrato']['totale'])->toBe(11255);
    if ($p) {
        $l->riesce($l->studio()->from('/x')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x->s->c, $x->anno(2027), $p]), $letto), 'ricalcola');
    } else {
        $p = $x->piano(2027, 'Rate 2027', '2027-03-10', 4, $letto);
    }
    $x->emette($p, null, true);

    expect([$l->estratto('sarti')['saldo'], $l->estratto('dolci')['saldo']])->toBe([10176, 68609]);
})->with(['il piano dopo la successione' => false, 'il piano approvato prima, nessuna rata emessa' => true]);

/* Con la rata 1 emessa il piano non si ricalcola più, e i 112,55 sono nelle sue quote: l'arretrato li legge da lì, una volta sola. */
it('un conguaglio già in una rata emessa si legge dalla rata, non anche dal saldo', function () {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 140000);
    $l = new PassaggiEPortale($this, $x);
    $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'), null, true);
    expect($l->estratto('sarti')['saldo'])->toBe(78785);
    $x->il('2027-03-01')->successione('2027-02-25', Subentro::ARRETRATO_AGLI_EREDI);

    expect([$l->estratto('sarti')['saldo'], $l->estratto('dolci')['saldo']])->toBe([0, 78785]);
});
