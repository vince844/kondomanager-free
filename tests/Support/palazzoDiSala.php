<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il palazzo di Sala, per ciò che il condòmino legge nel portale mentre lo studio lavora sulle sue rate (1.13.0-beta.6, Code 1218, 1219 e 1221): Moro ha
 * l'interno 1 (271.43 millesimi), Sala l'interno 2 (388.17) e il box 3 (340.40); «Pulizie» € 2.345,67 in quattro rate mensili dal 31/03/2026. Le rate di Sala
 * fanno € 427,25 le prime tre e € 427,24 la quarta; la prima è € 227,63 per l'interno 2 e € 199,62 per il box. Il condominio e le unità nascono dai modelli;
 * piani, emissioni, incassi, «Rimetti in ordine», «Pubblica» e segnalazioni dalle rotte, come dal programma. Cifre in centesimi.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\Incassi\OrdineDelleDate;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__ . '/../Feature/Gestionale/Beta51PianoRateScenario.php';

final class PalazzoDiSala
{
    public Beta51Scenario $s;

    public PianoRate $p;

    /** @var array<string, User> */
    private array $utenti = [];

    public function __construct(private TestCase $t)
    {
        $this->il('2026-01-08');
        $this->s = Beta51Scenario::nuovo($t);
        $this->s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
        app(\App\Services\CondominioService::class)->ensureDefaultConti($this->s->c);
        ImpostazioniCondominio::updateOrCreate(['condominio_id' => $this->s->c->id], ['portale_mostra_situazione' => true]);
        $this->s->tabella('Proprietà', ['1' => 271.43, '2' => 388.17, '3' => 340.40])->titolare('1', 'moro')->titolare('2', 'sala')->titolare('3', 'sala')
            ->gestione('Ordinaria')->voce('Ordinaria', 'Pulizie', 234567, ['Proprietà' => 100]);
        $this->p = $this->piano('Preventivo 2026', '2026-03-31');
    }

    public function il(string $giorno): self
    {
        $this->t->travelTo("$giorno 11:00:00");

        return $this;
    }

    public function id(string $chi): int
    {
        return (int) $this->s->persona($chi)->id;
    }

    private function studio(): TestCase
    {
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->s->admin);
    }

    /** La risposta di una rotta che deve riuscire: senza errori e senza un messaggio d'errore. */
    private function riesce($r, string $che)
    {
        $errori = session('errors')?->getBag('default')?->getMessages() ?? [];
        $messaggio = session('message') ?? session('success');
        $ko = $r->status() >= 400 || $errori !== [] || (is_array($messaggio) && ($messaggio['type'] ?? '') === 'error');
        session()->flush();
        if ($ko) {
            throw new RuntimeException("$che: {$r->status()} " . json_encode([$errori, $messaggio], JSON_UNESCAPED_UNICODE));
        }

        return $r;
    }

    public function piano(string $nome, string $prima, int $rate = 4): PianoRate
    {
        $g = $this->s->gestioni['Ordinaria']['g']->id;
        $this->riesce($this->studio()->post(route('admin.gestionale.esercizi.piani-rate.store', [$this->s->c, $this->s->e]), ['tipo' => 'ordinario', 'gestione_id' => $g, 'nome' => $nome,
            'metodo_distribuzione' => 'prima_rata', 'numero_rate' => $rate, 'giorno_scadenza' => (int) substr($prima, 8), 'data_prima_scadenza' => $prima, 'genera_subito' => 1]), "crea «{$nome}»");
        $p = PianoRate::where('condominio_id', $this->s->c->id)->where('nome', $nome)->sole();
        $this->riesce($this->studio()->put(route('admin.gestionale.piani-rate.update-stato', [$this->s->c, $this->s->e, $p]), ['approvato' => true, 'data_delibera_assemblea' => now()->toDateString()]), "approva «{$nome}»");

        return $p->fresh();
    }

    /** @param list<int> $numeri */
    public function emette(array $numeri, bool $visibili = true): void
    {
        $ids = DB::table('rate')->where('piano_rate_id', $this->p->id)->whereIn('numero_rata', $numeri)->orderBy('numero_rata')->pluck('id')->all();
        $this->riesce($this->studio()->post(route('admin.gestionale.piani-rate.emetti', [$this->s->c, $this->p]),
            ['rate_ids' => $ids, 'data_emissione' => now()->toDateString(), 'invia_notifiche' => $visibili]), 'emette ' . implode(', ', $numeri));
    }

    /** «Annulla emissione», una rata alla volta. @param list<int> $numeri */
    public function annullaLEmissione(array $numeri): void
    {
        foreach (DB::table('rate')->where('piano_rate_id', $this->p->id)->whereIn('numero_rata', $numeri)->orderBy('numero_rata')->pluck('id') as $id) {
            $this->riesce($this->studio()->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$this->s->c, $this->p, $id])), "annulla l'emissione della rata {$id}");
        }
    }

    /** «Pubblica» delle rate emesse senza avvisi. */
    public function pubblica(): void
    {
        $this->riesce($this->studio()->post(route('admin.gestionale.piani-rate.publish-silent', [$this->s->c, $this->s->e, $this->p])), 'pubblica');
    }

    /** La quota della persona su una rata, la prima: quella che il modulo dell'incasso manda. */
    public function quota(int $numero, string $chi = 'sala'): int
    {
        return (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $this->p->id)->where('r.numero_rata', $numero)
            ->where('q.anagrafica_id', $this->id($chi))->orderBy('q.id')->value('q.id');
    }

    public function resta(int $numero, string $chi = 'sala'): int
    {
        return (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $this->p->id)->where('r.numero_rata', $numero)
            ->where('q.anagrafica_id', $this->id($chi))->selectRaw('SUM(q.importo - q.importo_pagato) as t')->value('t');
    }

    /** Un incasso dal modulo. @param array<int, int> $rate numero della rata => centesimi */
    public function incassa(array $rate, string $data, array $altro = [], int $inPiu = 0, string $chi = 'sala'): void
    {
        $e = fn (int $c) => number_format($c / 100, 2, '.', '');
        $this->riesce($this->studio()->post(route('admin.gestionale.movimenti-rate.store', [$this->s->c]), $altro + ['pagante_id' => $this->id($chi), 'cassa_id' => $this->s->cassa()->id,
            'data_pagamento' => $data, 'importo_totale' => $e(array_sum($rate) + $inPiu), 'descrizione' => 'Bonifico', 'eccedenza' => $e($inPiu), 'gestione_id' => $this->s->gestioni['Ordinaria']['g']->id,
            'dettaglio_pagamenti' => array_map(fn ($n, $c) => ['rata_id' => $this->quota($n, $chi), 'importo' => $e($c)], array_keys($rate), array_values($rate))]), "incasso del $data");
    }

    /** Storna l'ultimo incasso della persona. */
    public function storna(): void
    {
        $id = (int) DB::table('scritture_contabili')->where('condominio_id', $this->s->c->id)->where('tipo_movimento', 'incasso_rata')->max('id');
        $this->riesce($this->studio()->post(route('admin.gestionale.movimenti-rate.storno', [$this->s->c, $id]), ['natura_storno' => 'versamento_tornato']), 'storna');
    }

    public function rimetteInOrdine(string $chi = 'sala'): void
    {
        app()->forgetScopedInstances();
        $caso = collect(app(OrdineDelleDate::class)->daControllare((int) $this->s->c->id))->firstOrFail(fn ($c) => (int) $c['persona']['id'] === $this->id($chi));
        $this->riesce($this->studio()->post(route('admin.gestionale.movimenti-rate.rimetti-in-ordine', [$this->s->c]), ['anagrafica_id' => $this->id($chi), 'impronta' => $caso['impronta']]), 'rimetti in ordine');
    }

    public function utente(string $chi = 'sala'): User
    {
        if (! isset($this->utenti[$chi])) {
            $u = User::factory()->create(['email_verified_at' => now()]);
            $u->assignRole(Role::UTENTE->value);
            $this->s->persona($chi)->forceFill(['user_id' => $u->id])->save();
            $this->utenti[$chi] = $u;
        }

        return $this->utenti[$chi];
    }

    /** Le props di una pagina del portale. */
    public function pagina(string $rotta, string $chi = 'sala', array $parametri = []): array
    {
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->utente($chi))->get(route($rotta, $parametri))->assertOk()->viewData('page')['props'];
    }

    public function posizione(string $chi = 'sala'): array
    {
        return $this->pagina('user.posizione', $chi, ['condominio' => $this->s->c->id]);
    }

    /** Il bonifico del palazzo della pagina. */
    public function bonifico(string $chi = 'sala'): array
    {
        return collect($this->posizione($chi)['posizione']['bonifici'])->firstWhere('chiave', 'palazzo');
    }

    /** [deve, da versare adesso, in verifica]: il da pagare meno il credito, la cifra del bollettino, i bonifici che la pagina dice in verifica. */
    public function cifre(string $chi = 'sala'): array
    {
        $p = $this->posizione($chi);
        $r = $p['palazzi'][0]['riepilogo'];
        $adesso = $p['posizione']['da_pagare_adesso'];

        return [$r['da_pagare'] - $r['credito'], $adesso['cifra'], array_sum(array_column($adesso['in_verifica'], 'importo'))];
    }

    /** Le rate del bollettino: «Rata 3» => [resto, segnalazione, già segnalato, da versare]. */
    public function rate(string $chi = 'sala'): array
    {
        return collect($this->bonifico($chi)['rate'])->mapWithKeys(fn ($r) => [$r['nome'] => [$r['residuo'], $r['segnalazione'], $r['gia_segnalato'] ?? 0, $r['da_versare']]])->all();
    }

    /** Le voci «Da fare per te» della Casa che chiedono denaro: il titolo e l'importo. */
    public function casa(string $chi = 'sala'): array
    {
        return collect($this->pagina('user.dashboard', $chi)['da_fare'])->where('tipo', 'rata')->map(fn ($d) => [$d['titolo'], $d['importo']])->values()->all();
    }

    /** «Ho fatto il bonifico» sulle rate di serie (o su quelle date, per numero), con la cifra della pagina. Rende la risposta. */
    public function provaASegnalare(?array $numeri = null, string $chi = 'sala')
    {
        $rate = collect($this->bonifico($chi)['rate'])->filter(fn ($r) => $numeri === null ? $r['di_serie'] : in_array($r['nome'], array_map(fn ($n) => "Rata $n", $numeri), true));
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->utente($chi))->post(route('user.posizione.bonifico'), ['condominio' => $this->s->c->id, 'promemoria' => $rate->pluck('chiave')->values()->all(),
            'importo' => (int) $rate->sum('da_versare')]);
    }

    /** Come sopra, e deve riuscire. Rende il compito dello studio. */
    public function segnala(?array $numeri = null, string $chi = 'sala'): Evento
    {
        $this->riesce($this->provaASegnalare($numeri, $chi), 'segnala il bonifico');

        return Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->firstOrFail();
    }

    /** «Fatto» o «Non serve» sul compito, dalla casella dello studio. */
    public function risponde(Evento $compito, string $tipo, ?string $motivo = null): void
    {
        $this->riesce($this->studio()->from(route('admin.inbox'))->post(route('admin.inbox.risposta', $compito), array_filter(['tipo' => $tipo, 'motivo' => $motivo])), $tipo);
    }

    public function promemoria(int $numero, string $chi = 'sala'): Evento
    {
        $rata = (int) DB::table('rate')->where('piano_rate_id', $this->p->id)->where('numero_rata', $numero)->value('id');

        return EventiRataCondomino::delleRate([$rata])->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $this->id($chi)))->firstOrFail();
    }
}
