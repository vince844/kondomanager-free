<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario dei passaggi letti nel conguaglio di più anni (Code 1215, 1216, 1217 e 1030): via delle Magnolie, interno 1 di Sarti (562,75 millesimi) e
 * interno 2 di Fusi (437,25), «Servizi» con il preventivo di € 1.200,00. Il condominio, le unità e i titolari nascono dai modelli; piani, incassi, fatture,
 * passaggi e «Approva il …» dalle rotte, come dal programma. Cifre in centesimi: positivo da pagare, negativo a credito.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__ . '/Beta51PianoRateScenario.php';

final class PassaggiNelConguaglio
{
    public Beta51Scenario $s;

    /** @var array<int, Esercizio> anno => esercizio */
    public array $e = [];

    /** @var array<string, mixed> l'ultima anteprima di un passaggio */
    public array $anteprima = [];

    private int $fatture = 0;

    private ?int $fornitore = null;

    public function __construct(private TestCase $t) {}

    public static function apre(TestCase $t, string $il = '2026-01-07'): self
    {
        $x = new self($t);
        $x->il($il);
        $x->s = Beta51Scenario::nuovo($t);
        $x->e[2026] = $x->s->e;
        $x->s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
        app(\App\Services\CondominioService::class)->ensureDefaultConti($x->s->c);
        $x->s->tabella('Proprietà', ['1' => 562.75, '2' => 437.25])->titolare('1', 'sarti')->titolare('2', 'fusi')->gestione('Ordinaria')
            ->voce('Ordinaria', 'Servizi', 120000, ['Proprietà' => 100]);

        return $x;
    }

    /**
     * Il 2026 approvato e il 2027 aperto: le rate del 2026 emesse e pagate da Sarti e Fusi, la spesa data, «Approva il 2026» del 20/02/2027. Sull'interno 1
     * le rate fanno € 675,30; con la spesa di € 1.400,00 la parte di Sarti è € 787,85 e il conguaglio € 112,55, con € 1.200,00 non c'è conguaglio.
     */
    public static function conIl2026Approvato(TestCase $t, int $spesa): self
    {
        $x = self::apre($t);
        $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
        $x->emette($p);
        $x->il('2026-06-12');
        $x->incassa('sarti', $p);
        $x->incassa('fusi', $p);
        $x->fattura(2026, $spesa, '2026-06-12');
        $x->il('2027-01-15');
        $x->apri(2027);
        $x->il('2027-02-20');
        $x->approva(2026);

        return $x;
    }

    public function il(string $giorno): self
    {
        $this->t->travelTo("$giorno 11:00:00");

        return $this;
    }

    private function io(): TestCase
    {
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->s->admin);
    }

    public function id(string $chi): int
    {
        return (int) $this->s->persona($chi)->id;
    }

    public function g(string $gestione = 'Ordinaria'): int
    {
        return (int) $this->s->gestioni[$gestione]['g']->id;
    }

    public function anno(int $a): Esercizio
    {
        return $this->e[$a]->fresh();
    }

    /** La risposta di una rotta, che deve riuscire: senza errori di validazione e senza un messaggio d'errore. */
    private function riesce($r, string $che)
    {
        $errori = session('errors')?->getBag('default')?->getMessages() ?? [];
        $messaggio = session('message') ?? session('success');
        $ko = $r->status() >= 400 || $errori !== [] || (is_array($messaggio) && ($messaggio['type'] ?? '') === 'error');
        session()->flush();
        if ($ko) {
            throw new RuntimeException("$che: " . $r->status() . ' ' . json_encode($errori, JSON_UNESCAPED_UNICODE) . ' '
                . json_encode($messaggio, JSON_UNESCAPED_UNICODE) . ' ' . mb_substr((string) $r->getContent(), 0, $r->status() >= 400 ? 800 : 0));
        }

        return $r;
    }

    public function piano(int $anno, string $nome, string $prima, int $rate = 4, array $extra = []): PianoRate
    {
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.piani-rate.store', [$this->s->c, $this->anno($anno)]), $extra + ['tipo' => 'ordinario', 'gestione_id' => $this->g(),
            'nome' => $nome, 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => $rate, 'giorno_scadenza' => (int) substr($prima, 8), 'data_prima_scadenza' => $prima, 'genera_subito' => 1]), "crea «{$nome}»");
        $p = PianoRate::where('condominio_id', $this->s->c->id)->where('nome', $nome)->sole();
        $this->riesce($this->io()->put(route('admin.gestionale.piani-rate.update-stato', [$this->s->c, $this->anno($anno), $p]), ['approvato' => true, 'data_delibera_assemblea' => now()->toDateString()]), "approva «{$nome}»");

        return $p->fresh();
    }

    /** @param list<int>|null $numeri le rate da emettere; null, tutte */
    public function emette(PianoRate $p, ?array $numeri = null, bool $visibili = false): void
    {
        $ids = DB::table('rate')->where('piano_rate_id', $p->id)->where('stato', '!=', 'emessa')->when($numeri, fn ($q) => $q->whereIn('numero_rata', $numeri))->pluck('id')->all();
        $this->riesce($this->io()->post(route('admin.gestionale.piani-rate.emetti', [$this->s->c, $p]), ['rate_ids' => $ids, 'data_emissione' => now()->toDateString(), 'invia_notifiche' => $visibili]), "emette {$p->nome}");
    }

    /** Un incasso di tutte le quote della persona nel piano. */
    public function incassa(string $chi, PianoRate $p, ?array $numeri = null): int
    {
        $righe = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $p->id)->when($numeri, fn ($q) => $q->whereIn('r.numero_rata', $numeri))
            ->where('q.anagrafica_id', $this->id($chi))->where('q.importo', '>', 0)->pluck('q.importo', 'q.id')->all();
        $totale = (int) array_sum($righe);
        $this->riesce($this->io()->post(route('admin.gestionale.movimenti-rate.store', [$this->s->c]), ['pagante_id' => $this->id($chi), 'cassa_id' => $this->s->cassa()->id, 'data_pagamento' => now()->toDateString(),
            'importo_totale' => Beta51Scenario::euro($totale), 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $this->g(),
            'dettaglio_pagamenti' => array_map(fn ($id, $c) => ['rata_id' => $id, 'importo' => Beta51Scenario::euro((int) $c)], array_keys($righe), array_values($righe))]), "incasso di $chi");

        return $totale;
    }

    public function fattura(int $anno, int $centesimi, string $il, string $voce = 'Servizi', string $gestione = 'Ordinaria'): void
    {
        $this->fornitore ??= (int) DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Servizi Magnolia Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100,
            'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
        $this->riesce($this->io()->post(route('admin.gestionale.fatture.store', [$this->s->c]), ['fornitore_id' => $this->fornitore, 'esercizio_id' => $this->e[$anno]->id, 'gestione_id' => $this->g($gestione),
            'tipo_documento' => 'fattura', 'numero_documento' => 'M-' . $this->s->c->id . '-' . ++$this->fatture, 'data_documento' => $il, 'data_scadenza' => $il, 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'sforo_motivato',
            'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => ['strada' => 'rendiconto', 'motivazione' => 'Spesa oltre il preventivo', 'strategia_rientro' => 'conguaglio_fine_anno', 'importo_sforo' => max(0, $centesimi - (int) $this->s->voci[$voce]['importo'])]],
            'righe' => [['descrizione' => $voce, 'importo_imponibile' => $centesimi / 100, 'aliquota_iva' => 0, 'conto_id' => $this->s->voci[$voce]['conto']->id, 'is_sopravvenienza' => false]]]), "fattura $centesimi");
    }

    public function apri(int $anno): void
    {
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.apertura.store', [$this->s->c]), ['nome' => "Esercizio $anno", 'data_inizio' => "$anno-01-01", 'data_fine' => "$anno-12-31", 'gestioni' => [], 'piani' => [],
            'preventivo' => 'importi', 'ritorno' => null]), "apri il $anno");
        $this->e[$anno] = Esercizio::where('condominio_id', $this->s->c->id)->where('nome', "Esercizio $anno")->sole();
    }

    public function approva(int $anno, array $scelte = []): void
    {
        $this->ferma($anno);
        $this->premeApprova($anno, $scelte);
    }

    /** La versione del rendiconto, con l'approvazione dell'assemblea. */
    public function ferma(int $anno): void
    {
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.rendiconto.versioni.store', [$this->s->c, $this->anno($anno)]), []), "ferma il rendiconto $anno");
        $v = RendicontoVersione::where('esercizio_id', $this->e[$anno]->id)->latest('numero')->firstOrFail();
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.rendiconto.versioni.approva', [$this->s->c, $this->anno($anno), $v->id]), ['data_delibera' => now()->toDateString(), 'riparto_approvato' => '1']), "l'assemblea approva il $anno");
    }

    /** «Approva il …»: il conguaglio della versione approvata diventa il saldo dell'anno dopo. */
    public function premeApprova(int $anno, array $scelte = []): void
    {
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.approvazione.store', [$this->s->c, $this->anno($anno)]), ['scelte' => $scelte + ['rate_non_pagate' => 'nel_saldo', 'rate_mai_emesse' => 'nel_conguaglio']]), "Approva il $anno");
        expect($this->anno($anno)->stato)->toBe(Esercizio::APPROVATO);
    }

    public function annullaApprovazione(int $anno): void
    {
        $this->riesce($this->io()->post(route('admin.gestionale.esercizi.approvazione.annulla', [$this->s->c, $this->anno($anno)]), ['motivo' => \App\Models\Gestionale\ChiusuraEsercizio::ERRORE_MATERIALE]), "annulla l'approvazione $anno");
    }

    /** «Registra un passaggio»: l'anteprima e la registrazione, sulla riga in vigore dell'unità. */
    public function passaggio(array $dati, string $unita = '1'): Subentro
    {
        $riga = DB::table('anagrafica_immobile')->where('immobile_id', $this->s->unita[$unita]->id)->whereNull('data_fine')->orderByDesc('id')->first();
        $dati += ['riga_uscente_id' => (int) $riga->id, 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => false, 'estremi_titolo' => 'Atto del notaio', 'pertinenze' => []];
        $r = $this->io()->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$this->s->c, $this->s->unita[$unita]]), $dati);
        if ($r->status() !== 200) {
            throw new RuntimeException('Anteprima: ' . mb_substr((string) $r->getContent(), 0, 900));
        }
        $this->anteprima = $r->json();
        if ($this->anteprima['cancello']['richiesto'] ?? false) {
            $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto il pannello'];
        }
        if (($this->anteprima['ordinaria']['impronta'] ?? null) !== null) {
            $dati += ['ordinaria_impronta' => $this->anteprima['ordinaria']['impronta']];
        }
        $this->riesce($this->io()->postJson(route('admin.gestionale.immobili.passaggi.store', [$this->s->c, $this->s->unita[$unita]]), $dati), 'registra il passaggio');

        return Subentro::where('immobile_id', $this->s->unita[$unita]->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
    }

    public function vendita(string $il, array $piu = []): Subentro
    {
        return $this->passaggio($piu + ['tipo' => 'vendita', 'decorrenza' => $il, 'anagrafica_entrante_id' => $this->id('dolci')]);
    }

    /** @param array<string, int> $eredi nome => quota; il primo è l'erede di riferimento */
    public function successione(string $il, string $arretrato, array $piu = [], array $eredi = ['dolci' => 100]): Subentro
    {
        return $this->passaggio($piu + ['tipo' => 'successione', 'decorrenza' => $il, 'arretrato' => $arretrato, 'erede_di_riferimento' => $this->id((string) array_key_first($eredi)),
            'eredi' => array_map(fn (string $chi, int $quota) => ['anagrafica_id' => $this->id($chi), 'quota' => $quota], array_keys($eredi), array_values($eredi))]
            + ($arretrato === Subentro::ARRETRATO_AL_DEFUNTO ? ['conguaglio' => Subentro::SCRIVI_IL_CONGUAGLIO] : []));
    }

    public function annullaConguaglio(Subentro $p): void
    {
        $this->riesce($this->io()->deleteJson(route('admin.gestionale.immobili.passaggi.annulla-conguaglio', [$this->s->c, $p->immobile_id, $p]), ['nota_annullamento_conguaglio' => 'Regolato fra le parti']), 'annulla il conguaglio');
    }

    /** La riga del conguaglio di un anno su un'unità: spese, rate, conguaglio e saldo; null se la persona non ha una riga. */
    public function conguaglio(int $anno, string $chi, string $unita = '1', string $gestione = 'Ordinaria'): ?array
    {
        app()->forgetScopedInstances();
        $righe = app(ConguaglioDelRendiconto::class)->leggi($this->anno($anno), [], true)['persone'][$this->g($gestione)][$this->id($chi)] ?? [];

        return $righe[(int) $this->s->unita[$unita]->id] ?? null;
    }

    /** Il solo conguaglio della riga; 0 se la persona non ha una riga. */
    public function daConguagliare(int $anno, string $chi, string $unita = '1', string $gestione = 'Ordinaria'): ?int
    {
        $riga = $this->conguaglio($anno, $chi, $unita, $gestione);

        return $riga === null ? 0 : $riga['conguaglio'];
    }

    /** Quanto deve la persona su un'unità, dalle tabelle: i saldi non ancora in un piano più il non pagato delle rate (una quota riportata è già piena). */
    public function deve(string $chi, string $unita = '1'): int
    {
        $iid = (int) $this->s->unita[$unita]->id;

        return (int) DB::table('saldi')->where('condominio_id', $this->s->c->id)->where('immobile_id', $iid)->where('anagrafica_id', $this->id($chi))->where('is_applicato', false)->sum('saldo_iniziale')
            + (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->where('p.condominio_id', $this->s->c->id)
                ->where('q.anagrafica_id', $this->id($chi))->where('q.immobile_id', $iid)->get(['q.importo', 'q.importo_pagato'])->sum(fn ($q) => (int) $q->importo - (int) $q->importo_pagato);
    }

    /** @return array<string, int> quanto deve ognuno sull'unità */
    public function devono(array $chi, string $unita = '1'): array
    {
        return collect($chi)->mapWithKeys(fn (string $c) => [$c => $this->deve($c, $unita)])->all();
    }

    /** Le quote di un piano della persona sull'unità. */
    public function quota(PianoRate $p, string $chi, string $unita = '1'): int
    {
        return (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $p->id)->where('q.anagrafica_id', $this->id($chi))
            ->where('q.immobile_id', $this->s->unita[$unita]->id)->sum('q.importo');
    }

    /** I saldi dell'unità scritti da «Approva il …» nel suo anno dopo, per persona. */
    public function riportati(int $anno, string $chi, string $unita = '1'): int
    {
        return (int) DB::table('saldi')->where('condominio_id', $this->s->c->id)->where('esercizio_id', $this->e[$anno + 1]->id)->whereNotNull('chiusura_id')
            ->where('immobile_id', $this->s->unita[$unita]->id)->where('anagrafica_id', $this->id($chi))->sum('saldo_iniziale');
    }

    /** Il 2027 finito e approvato: si apre il 2028 e si preme «Approva il 2027». */
    public function chiudeIl(int $anno, array $scelte = []): self
    {
        $this->il(($anno + 1) . '-01-12')->apri($anno + 1);
        $this->il(($anno + 1) . '-02-18')->approva($anno, $scelte);

        return $this;
    }
}
