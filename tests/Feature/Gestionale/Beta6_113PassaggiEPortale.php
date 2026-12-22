<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario di {@see PassaggiNelConguaglio} con il portale acceso: la stessa persona letta dallo studio e dal portale, e i gesti che lo scenario non ha (il
 * saldo scritto a mano, le rate emesse «senza avvisi» e poi pubblicate). Tutto dalle rotte, come dal programma. Centesimi: positivo da pagare, negativo a credito.
 */

use App\Enums\Role;
use App\Models\Gestionale\PianoRate;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

final class PassaggiEPortale
{
    /** @var array<string, User> */
    private array $utenti = [];

    public function __construct(private TestCase $t, public PassaggiNelConguaglio $x)
    {
        ImpostazioniCondominio::updateOrCreate(['condominio_id' => $x->s->c->id], ['portale_mostra_situazione' => true]);
    }

    public function utente(string $chi): User
    {
        if (! isset($this->utenti[$chi])) {
            $u = User::factory()->create(['email_verified_at' => now()]);
            $u->assignRole(Role::UTENTE->value);
            $this->x->s->persona($chi)->forceFill(['user_id' => $u->id])->save();
            $this->utenti[$chi] = $u;
        }

        return $this->utenti[$chi];
    }

    public function studio(): TestCase
    {
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->x->s->admin);
    }

    public function riesce($r, string $che)
    {
        $errori = session('errors')?->getBag('default')?->getMessages() ?? [];
        $m = session('message') ?? session('success');
        $ko = $r->status() >= 400 || $errori !== [] || (is_array($m) && ($m['type'] ?? '') === 'error');
        session()->flush();
        if ($ko) {
            throw new RuntimeException("$che: {$r->status()} " . json_encode([$errori, $m], JSON_UNESCAPED_UNICODE) . mb_substr((string) $r->getContent(), 0, 600));
        }

        return $r;
    }

    /** «Saldi iniziali», «Aggiungi». */
    public function saldo(string $chi, string $unita, int $centesimi, string $gestione = 'Ordinaria', string $nota = 'Saldo a mano'): void
    {
        $this->riesce($this->studio()->post(route('admin.gestionale.saldi.store', [$this->x->s->c]), ['anagrafica_id' => $this->x->id($chi), 'immobile_id' => $this->x->s->unita[$unita]->id,
            'gestione_id' => $this->x->g($gestione), 'saldo_iniziale' => $centesimi, 'descrizione' => $nota]), "saldo di $chi");
    }

    public function pubblica(PianoRate $p, int $anno): void
    {
        $this->riesce($this->studio()->post(route('admin.gestionale.piani-rate.publish-silent', [$this->x->s->c, $this->x->anno($anno), $p])), 'pubblica');
    }

    public function pagina(string $rotta, string $chi, array $parametri = []): array
    {
        app()->forgetScopedInstances();

        return $this->t->actingAs($this->utente($chi))->get(route($rotta, $parametri))->assertOk()->viewData('page')['props'];
    }

    public function posizione(string $chi): array
    {
        return $this->pagina('user.posizione', $chi, ['condominio' => $this->x->s->c->id]);
    }

    /** Un incasso dal modulo. @param array<int, int> $quote id della quota => centesimi */
    public function incassa(string $chi, array $quote, string $data, array $altro = [], int $inPiu = 0, string $gestione = 'Ordinaria'): int
    {
        $e = fn (int $c) => number_format($c / 100, 2, '.', '');
        $this->riesce($this->studio()->post(route('admin.gestionale.movimenti-rate.store', [$this->x->s->c]), $altro + ['pagante_id' => $this->x->id($chi), 'cassa_id' => $this->x->s->cassa()->id,
            'data_pagamento' => $data, 'importo_totale' => $e(array_sum($quote) + $inPiu), 'descrizione' => 'Bonifico', 'eccedenza' => $e($inPiu), 'gestione_id' => $this->x->g($gestione),
            'dettaglio_pagamenti' => array_map(fn ($q, $c) => ['rata_id' => $q, 'importo' => $e($c)], array_keys($quote), array_values($quote))]), "incasso di $chi del $data");

        return (int) DB::table('scritture_contabili')->where('condominio_id', $this->x->s->c->id)->where('tipo_movimento', 'incasso_rata')->max('id');
    }

    /** Le quote ancora da pagare della persona in un piano, per numero della rata. @return array<int, int> id => centesimi */
    public function quote(PianoRate $p, string $chi, array $numeri): array
    {
        return DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $p->id)->whereIn('r.numero_rata', $numeri)->where('q.anagrafica_id', $this->x->id($chi))
            ->orderBy('r.numero_rata')->get(['q.id', 'q.importo', 'q.importo_pagato'])->mapWithKeys(fn ($q) => [(int) $q->id => (int) $q->importo - (int) $q->importo_pagato])->filter(fn ($c) => $c > 0)->all();
    }

    /** L'estratto conto dello studio: il saldo e le due schede. */
    public function estratto(string $chi): array
    {
        $s = $this->studio()->get(route('admin.gestionale.anagrafiche.estratto-conto', [$this->x->s->c, $this->x->s->persona($chi)]))->assertOk()->viewData('page')['props'];

        return ['saldo' => (int) $s['stats']['saldo_raw'], 'da_versare' => (int) $s['stats']['credito_da_versare_raw'], 'credito' => (int) $s['stats']['credito_disponibile_raw'], 'fuori' => (int) ($s['conguaglio_fuori_dal_saldo'] ?? 0)];
    }
}
