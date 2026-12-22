<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1115: la testa della scheda «Conguaglio» filtrata su una persona segue la riga della persona nel prospetto «chiusura e apertura», nei casi in cui
 * l'approvata, la cifra portata e il conto di oggi non sono la stessa cifra. Le scene sono quelle della chiusura (`Beta3_113ChiusuraCasiTest`,
 * `Beta3_113ChiusuraFuoriOrdineTest`):
 *
 * - A: dopo la versione un addebito chiede a Bianchi € 50,00 dei suoi € 220,00: nel 2027 ne passano € 170,00;
 * - B: la versione dà a Verdi, inquilino senza rate, € 80,00; al clic la scelta è «la paga il proprietario», e gli € 80,00 vanno a Bianchi;
 * - C: la stessa, al clic «Due importi» con € 50,00 a Verdi;
 * - D: la riga senza cifra, rimasta fuori, poi portata con «Riporta il conguaglio»;
 * - E: la gestione cambiata dopo la versione, righe fuori, poi «Riporta il conguaglio»;
 * - la sola rata rimasta fuori, le righe fuori portate nel 2028, l'esercizio a cavallo;
 * - la testa letta accanto ai saldi scritti e alle colonne della stampa del prospetto.
 *
 * Cifre in centesimi. Prefisso `tdr`.
 */

use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use App\Services\Gestionale\Esercizi\RiportoDellaChiusura;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';
require_once __DIR__ . '/RendicontoViaRomaScenario.php';
require_once __DIR__ . '/AddebitiInOgniCombinazioneScenario.php';
require_once __DIR__ . '/Beta51PianoRateScenario.php';
require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

const TDR_PAGATO = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]];

/** La testa della scheda «Conguaglio» del 2026 filtrata su una persona. */
function tdrTesta($test, array $s, string $chi): ?array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id, 'solo' => 'p' . $s['persone'][$chi]->id]))
        ->assertOk()->viewData('page')['props']['testa_del_riporto'];
}

/** La riga di una persona nel prospetto «chiusura e apertura» del 2026. */
function tdrRiga(array $s, string $nome): array
{
    return collect(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe'])->firstWhere('nome', $nome);
}

/** Lo scenario con i nomi che `cpcSpesaPersonale` e `aocAddebita` si aspettano (come `chcComeVerdi`). */
function tdrComeVerdi(array $s): array
{
    return ['unita' => $s['immobili'], 'crediti' => \App\Models\Gestionale\ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'crediti_condomini')->firstOrFail(),
        'giornale' => ['debiti_fornitori' => $s['giornale']['debiti']] + $s['giornale']] + $s;
}

/** A: la spesa di € 120,00 dell'unità di Bianchi nella versione; dopo, un addebito gliene chiede € 50,00. Tutte le rate pagate. */
function tdrChiestoDopo($test): array
{
    $s = chiCaso($test, ['pagate' => TDR_PAGATO, 'prima_di_terminare' => fn ($s) => cpcSpesaPersonale(tdrComeVerdi($s), '1', 12000, '2026-11-10')]);
    $riga = (int) DB::table('righe_fattura')->where('importo_imponibile', 12000)->value('id');
    $test->travelTo('2027-02-20 10:00:00');
    aocAddebita($test, tdrComeVerdi($s), [['chi' => 'bianchi', 'unita' => '1', 'euro' => '50,00', 'natura' => 'contributo', 'riga_fattura_id' => $riga, 'scadenza' => '2027-03-31']])->assertCreated();

    return $s;
}

/** B e C: l'acqua da € 160,00 è tutta degli inquilini; nell'interno 1 c'è Verdi, senza rate, e la versione gli chiede € 80,00 («All'inquilino», come C9). */
function tdrInquilinoSenzaRate($test): array
{
    $s = chiCaso($test, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $acqua = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
        $tabella = DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $acqua->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $verdi = bstPersona($s['c'], 'verdi', 951);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
            'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
        bstSpesa($s, $s['e'], 16000, '2026-12-10', null, $acqua);
    }]);
    $s['persone']['verdi'] = \App\Models\Anagrafica::where('nome', 'Verdi')->latest('id')->first();
    SceltaInquilinoSenzaRate::create(tdrScelta($s, SceltaInquilinoSenzaRate::AL_CONDOMINIO) + ['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id]);
    $s['versione'] = cdpVersione($s['e26']->fresh());

    return $s;
}

function tdrScelta(array $s, string $scelta, ?int $importo = null): array
{
    return ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo];
}

/** Una riga della versione approvata resa «senza cifra» (come `chfSenzaCifra`). */
function tdrSenzaCifra(array $s, int $persona): void
{
    $v = \App\Models\Gestionale\RendicontoVersione::findOrFail($s['versione']->id);
    $cifre = $v->cifre;
    foreach ($cifre['conguaglio']['righe'] as $i => $r) {
        if ((int) $r['anagrafica_id'] === $persona) {
            $cifre['conguaglio']['righe'][$i]['conguaglio'] = null;
            $cifre['conguaglio']['righe'][$i]['non_disponibile'] = 'Il passaggio non ha la cifra.';
        }
    }
    DB::table('rendiconto_versioni')->where('id', $v->id)->update(['cifre' => json_encode($cifre)]);
}

/** Un PdfService che si ricorda la vista e i dati di ogni stampa. */
function tdrSpia(): object
{
    $spia = new class extends \App\Services\PDF\PdfService
    {
        /** @var list<array{0: string, 1: array<string,mixed>}> */
        public array $stampe = [];

        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            $this->stampe[] = [$view, $data];

            return parent::generate($view, $data, $config);
        }
    };
    app()->instance(\App\Services\PDF\PdfService::class, $spia);

    return $spia;
}

/** Il testo di una vista, senza i tag e con gli spazi uniti. */
function tdrTesto(string $vista, array $dati): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</td>', '</th>', '</p>'], ' ', view($vista, $dati)->render())), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Il testo della stampa da sola del prospetto, con tutti i condòmini. */
function tdrStampa($test, array $s): string
{
    $spia = tdrSpia();
    $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.rendiconto.prospetto.stampa', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id, 'righe' => 'tutti']))->assertOk();
    [$vista, $dati] = end($spia->stampe);

    return tdrTesto($vista, $dati);
}

/**
 * Le colonne di una persona lette dalla tabella stampata: [non torna, Approvata, Nel 2027, Oggi, la causa sotto la riga]. La tabella va dall'intestazione
 * alla riga «Chi deve»; la causa è il testo fino alla riga dopo (un'unità, un nome e il ruolo o una cifra) o alla fine della tabella.
 *
 * @return array{0: bool, 1: string, 2: string, 3: string, 4: string}
 */
function tdrColonne(string $testo, string $nome): array
{
    $inizio = strpos($testo, 'Unità Condòmino Ruolo');
    $tabella = substr($testo, $inizio, strpos($testo, 'Chi deve (') - $inizio);
    $euro = '(−? ?€ [\d.]+,\d\d)';
    expect(preg_match('/\b' . $nome . '( non torna)? .*? ' . $euro . ' ' . $euro . ' ' . $euro . ' (.*?)(?= (?:\S+ ){0,2}(?:Bianchi|Rossi|Verdi|Gialli|Galli|Neri)(?: non torna)? (?:proprietario|inquilino|−? ?€)|$)/u', $tabella, $m))->toBe(1);

    return [$m[1] !== '', $m[2], $m[3], $m[4], trim($m[5])];
}

describe('A: chiesto dopo la versione', function () {
    it('la testa dice la cifra passata, poi l\'approvata con il perché della riga; in giallo, come la riga', function () {
        $s = tdrChiestoDopo($this);
        chiApprova($this, $s, ['rate_non_pagate' => 'restano']);

        expect(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: € 170,00. L\'approvato è € 220,00: dopo la versione approvata sono stati chiesti € 50,00 con un '
            . 'piano o un addebito; nel 2027 si porta il resto.', 'torna' => false])
            ->and(tdrTesta($this, $s, 'rossi'))->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato.', 'torna' => true]);
        $riga = tdrRiga($s, 'Bianchi');
        expect([$riga['approvato'], $riga['portato'], $riga['oggi'], $riga['torna']])->toBe([22000, 17000, 17000, false]);
    });
});

describe('B e C: la scelta dell\'inquilino senza rate cambiata al clic', function () {
    it('B, «la paga il proprietario»: gli € 80,00 passano da Verdi a Bianchi, tutti e due tornano, nel prospetto, nella stampa e nella testa', function () {
        $s = tdrInquilinoSenzaRate($this);
        chiApprova($this, $s, ['inquilini' => [tdrScelta($s, SceltaInquilinoSenzaRate::RIMBORSA)]]);
        $passano = 'Con la scelta «Al proprietario, che si fa rimborsare» del clic, € 80,00 passano da Verdi a Bianchi.';

        $prospetto = ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini'];
        $righe = collect($prospetto['righe'])->keyBy('nome');
        expect($prospetto['non_tornano'])->toBe(0)
            ->and([$righe['Bianchi']['approvato'], $righe['Bianchi']['attesa'], $righe['Bianchi']['portato'], $righe['Bianchi']['oggi'], $righe['Bianchi']['torna'], $righe['Bianchi']['causa']])
            ->toBe([10000, 18000, 18000, 18000, true, $passano])
            ->and([$righe['Verdi']['approvato'], $righe['Verdi']['attesa'], $righe['Verdi']['portato'], $righe['Verdi']['oggi'], $righe['Verdi']['torna'], $righe['Verdi']['causa']])
            ->toBe([8000, 0, 0, 0, true, $passano]);
        $stampa = tdrStampa($this, $s);
        expect($stampa)->toContain('3 condòmini: 3 tornano, 0 no.')->and(tdrColonne($stampa, 'Bianchi'))->toBe([false, '€ 100,00', '€ 180,00', '€ 180,00', $passano])
            ->and(tdrColonne($stampa, 'Verdi'))->toBe([false, '€ 80,00', '€ 0,00', '€ 0,00', $passano]);

        expect(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: € 180,00. ' . $passano, 'torna' => true])
            ->and(tdrTesta($this, $s, 'verdi'))->toBe(['frase' => 'Riportato nel 2027: € 0,00. ' . $passano, 'torna' => true]);
    });

    it('B nel riepilogo della chiusura, con lo stesso parziale: nessuno «non torna»', function () {
        $s = tdrInquilinoSenzaRate($this);
        $spia = tdrSpia();
        $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]),
            ['scelte' => chiScelte(['inquilini' => [tdrScelta($s, SceltaInquilinoSenzaRate::RIMBORSA)]])])->assertSessionHasNoErrors();
        $riepilogo = collect($spia->stampe)->first(fn (array $st) => $st[0] === 'pdf.gestionale.riepilogo_chiusura');
        expect($riepilogo)->not->toBeNull();

        $testo = tdrTesto('pdf.gestionale.riepilogo_chiusura', $riepilogo[1]);
        expect($testo)->toContain('3 condòmini: 3 tornano, 0 no.')->and(tdrColonne($testo, 'Bianchi')[0])->toBeFalse()->and(tdrColonne($testo, 'Verdi')[0])->toBeFalse()
            ->and(tdrColonne($testo, 'Verdi')[4])->toBe('Con la scelta «Al proprietario, che si fa rimborsare» del clic, € 80,00 passano da Verdi a Bianchi.');
    });

    it('C, «Due importi» con € 50,00 a Verdi: al posto di «l\'approvato» la frase della scelta', function () {
        $s = tdrInquilinoSenzaRate($this);
        chiApprova($this, $s, ['inquilini' => [tdrScelta($s, SceltaInquilinoSenzaRate::DUE_IMPORTI, 5000)]]);
        $passano = 'Con la scelta «Due importi» del clic, € 30,00 passano da Verdi a Bianchi.';

        expect(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: € 130,00. ' . $passano, 'torna' => true])
            ->and(tdrTesta($this, $s, 'verdi'))->toBe(['frase' => 'Riportato nel 2027: € 50,00. ' . $passano, 'torna' => true]);
    });
});

describe('le righe rimaste fuori', function () {
    it('D: la riga senza cifra, nessuna cifra riportata e «Riporta il conguaglio»; portata, la cifra di quel giorno con il perché della riga', function () {
        $s = chiCaso($this, ['versione' => false, 'prima_di_terminare' => function (array $s) {
            $s['persone']['gialli'] = bstPersona($s['c'], 'gialli', 952);
            $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['2']]), [
                'tipo' => 'vendita', 'riga_uscente_id' => DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['2']->id)->value('id'), 'anagrafica_entrante_id' => $s['persone']['gialli']->id,
                'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-07-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 7',
                'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure', 'rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato nel rogito del 01/07/2026',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }]);
        $s['persone']['gialli'] = \App\Models\Anagrafica::where('nome', 'Gialli')->latest('id')->first();
        $passaggio = \App\Models\Gestionale\Subentro::latest('id')->first();
        $registro = $passaggio->registro;
        DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode(array_diff_key($registro, ['regolato_fuori' => true]))]);
        cdpVersione($s['e26']->fresh());
        $chiusura = chiApprova($this, $s);
        $fuori = collect($chiusura->fresh()->righe['fuori'])->firstWhere('nome', 'Rossi');

        expect(tdrTesta($this, $s, 'rossi'))->toBe(['frase' => 'Non riportato: la riga di «' . $s['g']->nome . '» è rimasta fuori dal riporto. ' . $fuori['frase']
            . ' Si porta con «Riporta il conguaglio».', 'torna' => false])
            ->and($fuori['frase'])->not->toBe('')->and(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato.', 'torna' => true]);

        DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode($registro)]);
        $this->travelTo('2027-03-05 10:00:00');
        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
        $riga = tdrRiga($s, 'Rossi');
        expect(tdrTesta($this, $s, 'rossi'))->toBe(['frase' => 'Riportato nel 2027: ' . \App\Helpers\MoneyHelper::format($riga['portato']) . '. L\'approvato è € 0,00: '
            . 'nel 2027 c\'è una cifra diversa da quella approvata; il riporto non è quello della versione.', 'torna' => false])
            ->and($riga['portato'])->toBe((int) Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone']['rossi']->id)->sum('saldo_iniziale'))->and($riga['torna'])->toBeFalse();
    });

    it('E: la gestione cambiata dopo la versione, prima e dopo «Riporta il conguaglio»', function () {
        $s = bstCaso($this, ['stagione' => ['2026-03-01', '2027-09-30'], 'rate' => 2, 'prima_scadenza' => '2026-04-15', 'preventivo' => 600000]);
        DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
        DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-02-20']);
        $s['g'] = $s['g']->fresh();
        $s['piano'] = $s['piano']->fresh();
        $this->travelTo('2026-11-10 10:00:00');
        lcdEmetti($this, $s, [1], '2026-11-10');
        bstSpesa($s, $s['e26'], 800000, '2026-11-20');
        $s = chiTermina($this, $s);
        DB::table('gestioni')->where('id', $s['g']->id)->update(['data_fine' => '2026-12-31']);
        $chiusura = chiApprova($this, $s);
        $frase = collect($chiusura->fresh()->righe['fuori'])->firstWhere('nome', 'Bianchi')['frase'];

        expect($frase)->toStartWith('Dopo la versione la gestione «Facciata» è cambiata')
            ->and(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Non riportato: la riga di «Facciata» è rimasta fuori dal riporto. ' . $frase . ' Si porta con «Riporta il conguaglio».', 'torna' => false]);

        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['gestioni' => [$s['g']->id => RiportoDellaChiusura::SULLA_SUA_GESTIONE]]), $this->user);
        $riga = tdrRiga($s, 'Bianchi');
        expect(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: ' . \App\Helpers\MoneyHelper::format($riga['portato']) . '. L\'approvato è '
            . \App\Helpers\MoneyHelper::format($riga['approvato']) . ': nel 2027 c\'è una cifra diversa da quella approvata; il riporto non è quello della versione.', 'torna' => false])
            ->and($riga['portato'])->not->toBe($riga['approvato']);
    });

    it('la sola rata rimasta fuori: il conguaglio dell\'inquilino è riportato, la cifra resta, con la frase della rata, in giallo', function () {
        $s = chiRataDellInquilino($this);
        tdrSenzaCifra($s, $s['persone']['galli']->id);
        $chiusura = chiApprova($this, $s);
        $fuori = collect($chiusura->fresh()->righe['fuori'])->firstWhere('nome', 'Verdi');
        $riga = tdrRiga($s, 'Verdi');

        expect($fuori['perche'])->toBe(RiportoDellaChiusura::PROPRIETARIO_FUORI)
            ->and(tdrTesta($this, $s, 'verdi')['frase'])->toEndWith('. ' . $fuori['frase'] . ' Si porta con «Riporta il conguaglio».')
            ->toStartWith('Riportato nel 2027: ' . \App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::euroConMeno($riga['portato']))
            ->and(tdrTesta($this, $s, 'verdi')['torna'])->toBeFalse();
    });

    it('le righe fuori portate quando il 2027 è terminato: «Riportato nel 2028», e il perché dice il 2028', function () {
        $s = chiCaso($this);
        tdrSenzaCifra($s, $s['persone']['rossi']->id);
        chiApprova($this, $s);
        $e28 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
        \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g'], $e28);
        DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
        $this->travelTo('2028-02-10 10:00:00');
        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);

        expect(Saldo::where('esercizio_id', $e28->id)->where('anagrafica_id', $s['persone']['rossi']->id)->sum('saldo_iniziale'))->toEqual(10000)
            ->and(tdrTesta($this, $s, 'rossi'))->toBe(['frase' => 'Riportato nel 2028: € 100,00. L\'approvato è € 0,00: nel 2028 c\'è una cifra diversa da quella approvata; '
                . 'il riporto non è quello della versione.', 'torna' => false])
            ->and(tdrTesta($this, $s, 'bianchi'))->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato.', 'torna' => true]);
    });
});

it('l\'esercizio a cavallo: «Nel 2026/2027» nel prospetto e nella stampa, il perché con «nell\'«Esercizio …»», mai «Nel dell\'»', function () {
    $s = chiCaso($this, ['anni' => [['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30']], 'giorno' => '2026-09-20']);
    bstSpesa($s, $s['e26'], 2480, '2026-09-25');
    chiApprova($this, $s);
    $prospetto = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $rossi = collect($prospetto['condomini']['righe'])->firstWhere('nome', 'Rossi');

    expect([$prospetto['da']['anno'], $prospetto['a']['anno']])->toBe(['2025/2026', '2026/2027'])
        ->and($rossi['causa'])->toBe('Nell\'«Esercizio 2026/2027» passa la cifra approvata. I € 12,40 in più di oggi restano nell\'«Esercizio 2025/2026»: sono registrazioni fatte dopo '
            . 'la versione approvata.');
    $stampa = tdrStampa($this, $s);
    expect($stampa)->toContain('Approvata Nel 2026/2027 Oggi')->toContain($rossi['causa'])->toContain('letto dal 2025/2026')->not->toContain('Nel dell\'')->not->toContain('dal dell\'')
        ->and(tdrTesta($this, $s, 'rossi'))->toBe(['frase' => 'Riportato nel 2026/2027: € 100,00, l\'approvato. Il conto di oggi dà € 112,40, € 12,40 in più.', 'torna' => false]);
});

it('la testa accanto ai saldi scritti e alle colonne della stampa: la cifra riportata, l\'approvata e il giallo sono quelli', function (string $scena) {
    if ($scena === 'A') {
        $s = tdrChiestoDopo($this);
        chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    } else {
        $s = tdrInquilinoSenzaRate($this);
        chiApprova($this, $s, ['rate_non_pagate' => 'restano', 'inquilini' => [$scena === 'B' ? tdrScelta($s, SceltaInquilinoSenzaRate::RIMBORSA) : tdrScelta($s, SceltaInquilinoSenzaRate::DUE_IMPORTI, 5000)]]);
    }
    $stampa = tdrStampa($this, $s);
    $euro = fn (int $c) => \App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::euroConMeno($c);

    foreach (array_keys($s['persone']) as $chi) {
        $testa = tdrTesta($this, $s, $chi);
        if ($testa === null) {
            continue;
        }
        $nome = ucfirst($chi);
        [$nonTorna, $approvata, $nel2027, $oggi, $causa] = tdrColonne($stampa, $nome);
        // Con le rate pagate o rimaste sulle rate, il saldo scritto nel 2027 è la cifra riportata.
        $scritto = (int) Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone'][$chi]->id)->sum('saldo_iniziale');
        expect($testa['frase'])->toStartWith('Riportato nel 2027: ' . $euro($scritto))->toStartWith('Riportato nel 2027: ' . $nel2027)
            ->and($testa['torna'])->toBe(! $nonTorna);
        if ($nel2027 !== $approvata && ! str_contains($causa, 'Con la scelta')) {
            expect($testa['frase'])->toContain('L\'approvato è ' . $approvata . ': ');
        }
        if ($nel2027 === $oggi) {
            expect($testa['frase'])->not->toContain('Il conto di oggi');
        }
        if ($causa !== '' && str_contains($causa, 'Con la scelta')) {
            expect($testa['frase'])->toContain($causa);
        }
    }
})->with(['A', 'B', 'C']);
