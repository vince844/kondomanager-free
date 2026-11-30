<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\F24;

use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\StatoPagamentoFornitore;
use App\Models\Gestionale\DelegaF24;
use App\Services\Gestionale\PagamentoFornitoreService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La ritenuta di una fattura si versa una volta.
 *
 * Un pagamento con la ritenuta, la sua delega F24 versata, poi lo storno del pagamento (il bonifico tornato indietro, la data sbagliata) e il
 * pagamento rifatto: l'Erario ha già la ritenuta della fattura, e il pagamento rifatto non la deve portare in una delega nuova. Questa classe lo
 * legge dai dati che ci sono, senza scrivere niente: vale anche per i pagamenti rifatti prima, e segue da sola lo storno del versamento.
 *
 * LA REGOLA, per ogni fattura con la ritenuta (ritenuta R, netto a pagare N):
 * - la quota di un pagamento è la ritenuta della quota pagata ({@see PagamentoFornitoreService::ritenutaDellaQuota()});
 * - un pagamento è **versato** quando la sua ritenuta sta in una delega con il versamento registrato e non stornato (alla data, se c'è una
 *   data), oppure in una delega versata fuori dal programma senza la scrittura (alla data del versamento): la parte versata per la fattura è la
 *   sua quota, mai oltre la cifra della riga della delega per quel pagamento;
 * - la **ritenuta versata** della fattura è la somma delle parti versate di tutti i suoi pagamenti, anche di quelli stornati, mai oltre R;
 * - la parte **riconoscibile** è la ritenuta versata (con quella dei pagamenti in una delega confermata, che si verserà) meno la parte che i
 *   pagamenti non stornati hanno già in una delega versata o confermata: i doppi versamenti fatti prima non danno altro credito;
 * - si riconosce ai pagamenti non stornati della fattura che non hanno la ritenuta in una delega versata o confermata, fino alla loro quota:
 *   prima a quelli registrati dopo lo storno del pagamento versato (il pagamento rifatto), poi agli altri, in ordine di registrazione.
 *
 * LA FATTURA È IL DOCUMENTO, non la riga: la fattura sbagliata già pagata si corregge stornando il pagamento e la fattura, registrandola di
 * nuovo e pagandola di nuovo. La fattura stornata (`chiave_storno` = il suo id) e la fattura viva (`chiave_storno` = 0) dello stesso
 * fornitore, condominio, numero e data sono lo stesso documento: si leggono insieme, sotto la viva, e il tetto è la ritenuta della viva. Una
 * fattura registrata di nuovo con un altro numero o un'altra data non si lega. Con `$alla` il legame è quello di quel giorno, e con le fatture date
 * la viva deve essere fra quelle ({@see fattureViveDelleStornate()}).
 */
final class RitenuteGiaVersateDelleFatture
{
    /**
     * La lettura del condominio. Con `$alla` (Y-m-d) i fatti datati entro quel giorno (il pagato alla data), senza i fatti di oggi.
     *
     * @param  list<int>|null  $fattureIds  le sole fatture da leggere; senza, tutte quelle del condominio
     * `versata` e `data_versata` sono per documento: la chiave è la fattura viva quando c'è una fattura stornata dello stesso documento.
     *
     * @return array{versata: array<int,int>, data_versata: array<int,?string>, riconosciuta: array<int,int>, dettaglio: array<int, list<array{fattura_id:int, numero:?string, fornitore:?string, importo:int, data_versamento:?string}>>,
     *     versata_in_piu: list<array{fattura_id:int, numero:?string, fornitore:?string, importo:int, ritenuta:int, versata:int, due_volte:bool, delega_id:int, data_versamento:?string}>}
     */
    public function leggi(int $condominioId, ?string $alla = null, ?array $fattureIds = null): array
    {
        $vuoto = ['versata' => [], 'data_versata' => [], 'riconosciuta' => [], 'dettaglio' => [], 'versata_in_piu' => []];
        if ($fattureIds === []) {
            return $vuoto;
        }
        $dopo = $alla === null ? null : CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');

        // Lo stesso documento: la fattura stornata si legge sotto la fattura viva con la stessa chiave.
        $vive = $this->fattureViveDelleStornate($condominioId, $dopo, $fattureIds);
        $vivaDi = array_map(fn (array $v) => $v['id'], $vive);
        if ($fattureIds !== null && $vivaDi !== []) {
            $fattureIds = array_values(array_unique([...$fattureIds, ...array_keys($vivaDi), ...array_values($vivaDi)]));
        }
        $documento = fn ($r) => $vivaDi[(int) $r->fattura_passiva_id] ?? (int) $r->fattura_passiva_id;

        $righe = DB::table('fattura_scrittura as fs')
            ->join('fatture_passive as fp', 'fp.id', '=', 'fs.fattura_passiva_id')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'fs.scrittura_contabile_id')->whereNull('sc.deleted_at'))
            ->join('pagamenti_fornitori as pf', 'pf.scrittura_contabile_id', '=', 'sc.id')
            ->leftJoin('fornitori as fo', 'fo.id', '=', 'fp.fornitore_id')
            ->where('sc.condominio_id', $condominioId)
            ->when($fattureIds !== null, fn ($q) => $q->whereIn('fs.fattura_passiva_id', $fattureIds))
            ->where('fs.tipo', 'pagamento')->where('fs.importo_allocato', '>', 0)
            ->where('fp.importo_ritenuta', '>', 0)->where('fp.netto_a_pagare', '>', 0)
            ->whereNull('pf.pagamento_padre_id')
            ->when($dopo !== null, fn ($q) => $q->where('sc.data_competenza', '<', $dopo))
            ->selectRaw('fs.fattura_passiva_id, fp.numero_documento, fp.importo_ritenuta, fp.netto_a_pagare, fo.ragione_sociale, pf.id as pagamento_id, pf.stato, sc.id as scrittura_id, SUM(fs.importo_allocato) as allocato')
            ->groupBy('fs.fattura_passiva_id', 'fp.numero_documento', 'fp.importo_ritenuta', 'fp.netto_a_pagare', 'fo.ragione_sociale', 'pf.id', 'pf.stato', 'sc.id')
            ->orderBy('fs.fattura_passiva_id')->orderBy('pf.id')
            ->get();
        if ($righe->isEmpty()) {
            return $vuoto;
        }
        $pagamentiIds = $righe->pluck('pagamento_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        // Stornato alla data: lo storno del pagamento datato entro il giorno; senza data, lo stato del pagamento.
        $stornati = $dopo === null
            ? $righe->filter(fn ($r) => $r->stato === StatoPagamentoFornitore::STORNATO->value)->pluck('pagamento_id')->map(fn ($id) => (int) $id)->flip()->all()
            : DB::table('scritture_contabili as st')->whereIn('st.scrittura_padre_id', $righe->pluck('scrittura_id')->unique()->all())
                ->where('st.tipo_movimento', 'storno_pagamento_fornitore')->whereNull('st.deleted_at')->where('st.data_competenza', '<', $dopo)
                ->pluck('st.scrittura_padre_id')->map(fn ($id) => (int) $id)->flip()->all();
        $stornato = fn ($r) => $dopo === null ? isset($stornati[(int) $r->pagamento_id]) : isset($stornati[(int) $r->scrittura_id]);

        // La ritenuta di ogni pagamento nelle deleghe versate (il versamento registrato, non stornato) e, senza data, in quelle confermate.
        // Una ritenuta segnata versata fuori dal programma senza l'uscita («È già nel programma») non ha la scrittura: conta versata finché la
        // delega è versata, dalla data del versamento.
        $versate = DB::table('riga_f24_pagamento as rp')
            ->join('righe_f24 as r', 'r.id', '=', 'rp.riga_f24_id')
            ->join('deleghe_f24 as d', 'd.id', '=', 'r.delega_f24_id')
            ->leftJoin('scritture_contabili as v', fn ($j) => $j->on('v.id', '=', 'd.scrittura_contabile_id')->whereNull('v.deleted_at'))
            ->whereIn('rp.pagamento_fornitore_id', $pagamentiIds)
            ->where(fn ($w) => $w
                ->where(fn ($conScrittura) => $conScrittura->whereNotNull('v.id')
                    ->when($dopo !== null, fn ($q) => $q->where('v.data_competenza', '<', $dopo))
                    ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 'v.id')
                        ->where('st.tipo_movimento', 'storno_pagamento_f24')->whereNull('st.deleted_at')
                        ->when($dopo !== null, fn ($s) => $s->where('st.data_competenza', '<', $dopo))))
                ->orWhere(fn ($fuori) => $fuori->whereNull('d.scrittura_contabile_id')
                    ->where('d.origine', DelegaF24::ORIGINE_FUORI)->where('d.stato', StatoDelegaF24::VERSATA->value)
                    ->when($dopo !== null, fn ($q) => $q->where('d.data_versamento', '<', $dopo))))
            ->orderBy('d.data_versamento')->orderBy('d.id')
            ->get(['rp.pagamento_fornitore_id', 'rp.importo', 'd.id as delega_id', 'd.data_versamento', 'v.data_competenza']);
        $versatoDi = [];
        $delegaDi = [];
        foreach ($versate as $v) {
            $versatoDi[(int) $v->pagamento_fornitore_id] = ($versatoDi[(int) $v->pagamento_fornitore_id] ?? 0) + (int) $v->importo;
            $delegaDi[(int) $v->pagamento_fornitore_id] ??= ['id' => (int) $v->delega_id, 'data' => substr((string) ($v->data_versamento ?? $v->data_competenza), 0, 10)];
        }
        $confermatoDi = $dopo !== null ? [] : DB::table('riga_f24_pagamento as rp')
            ->join('righe_f24 as r', 'r.id', '=', 'rp.riga_f24_id')
            ->join('deleghe_f24 as d', 'd.id', '=', 'r.delega_f24_id')
            ->whereIn('rp.pagamento_fornitore_id', $pagamentiIds)
            ->where('d.stato', StatoDelegaF24::CONFERMATA->value)
            ->groupBy('rp.pagamento_fornitore_id')
            ->selectRaw('rp.pagamento_fornitore_id, SUM(rp.importo) as importo')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->pagamento_fornitore_id => (int) $r->importo])->all();

        // Lo storno di ogni pagamento ha un pagamento figlio: i pagamenti registrati dopo hanno un id più alto (il pagamento rifatto).
        $figlioDi = DB::table('pagamenti_fornitori')->whereIn('pagamento_padre_id', $pagamentiIds)
            ->groupBy('pagamento_padre_id')->selectRaw('pagamento_padre_id, MAX(id) as figlio')
            ->pluck('figlio', 'pagamento_padre_id')->map(fn ($id) => (int) $id)->all();

        $esito = $vuoto;
        foreach ($righe->groupBy($documento) as $fatturaId => $pagamenti) {
            $fid = (int) $fatturaId;
            $prima = $pagamenti->first();
            $viva = collect($vive)->first(fn (array $v) => $v['id'] === $fid);
            $legata = $viva !== null && $pagamenti->contains(fn ($p) => (int) $p->fattura_passiva_id !== $fid);
            $ritenuta = $viva['ritenuta'] ?? (int) $prima->importo_ritenuta;
            $numero = $viva['numero'] ?? $prima->numero_documento;
            $fornitore = $viva['fornitore'] ?? $prima->ragione_sociale;
            $daStornati = 0;
            $delleStornate = null;
            $ultimaViva = null;
            $deiVivi = 0;
            $deiViviConfermati = 0;
            $soglia = 0;
            $candidati = [];
            foreach ($pagamenti as $p) {
                $id = (int) $p->pagamento_id;
                // La quota con la ritenuta e il netto della sua fattura: la stornata e la viva possono averli diversi.
                $quota = PagamentoFornitoreService::ritenutaDellaQuota((int) $p->importo_ritenuta, (int) $p->netto_a_pagare, (int) $p->allocato);
                if (($versatoDi[$id] ?? 0) > 0) {
                    $parte = min($quota, $versatoDi[$id]);
                    $versatoDi[$id] -= $parte;
                    if ($stornato($p)) {
                        $daStornati += $parte;
                        $delleStornate ??= $delegaDi[$id];
                        $soglia = max($soglia, $figlioDi[$id] ?? 0);
                    } else {
                        $deiVivi += $parte;
                        $ultimaViva = $delegaDi[$id];
                    }
                } elseif (! $stornato($p) && ($confermatoDi[$id] ?? 0) > 0) {
                    $parte = min($quota, $confermatoDi[$id]);
                    $confermatoDi[$id] -= $parte;
                    $deiViviConfermati += $parte;
                } elseif (! $stornato($p)) {
                    $candidati[] = [$id, $quota];
                }
            }

            $esito['versata'][$fid] = min($ritenuta, $daStornati + $deiVivi);
            $esito['data_versata'][$fid] = ($delleStornate ?? $ultimaViva)['data'] ?? null;
            // La ritenuta versata oltre quella del documento è un credito verso l'Erario: la stessa ritenuta versata più di una volta (prima di
            // questa regola), oppure la fattura registrata di nuovo con una ritenuta più bassa di quella versata con la fattura stornata.
            if ($daStornati + $deiVivi > $ritenuta && ($deiVivi > 0 || $legata)) {
                $delega = $ultimaViva ?? $delleStornate;
                $esito['versata_in_piu'][] = ['fattura_id' => $fid, 'numero' => $numero, 'fornitore' => $fornitore,
                    'importo' => $daStornati + $deiVivi - $ritenuta, 'ritenuta' => $ritenuta, 'versata' => $daStornati + $deiVivi, 'due_volte' => $deiVivi > 0,
                    'delega_id' => $delega['id'], 'data_versamento' => $delega['data']];
            }

            // Prima il pagamento registrato dopo lo storno del pagamento versato, poi gli altri: il riconoscimento va a quello rifatto.
            usort($candidati, fn (array $a, array $b) => [$a[0] > $soglia ? 0 : 1, $a[0]] <=> [$b[0] > $soglia ? 0 : 1, $b[0]]);

            $giaCoperta = $deiVivi + $deiViviConfermati;
            $riconoscibile = max(0, min($ritenuta, $daStornati + $giaCoperta) - $giaCoperta);
            foreach ($candidati as [$id, $quota]) {
                if ($riconoscibile <= 0) {
                    break;
                }
                $parte = min($quota, $riconoscibile);
                if ($parte <= 0) {
                    continue;
                }
                $riconoscibile -= $parte;
                $esito['riconosciuta'][$id] = ($esito['riconosciuta'][$id] ?? 0) + $parte;
                $esito['dettaglio'][$id][] = ['fattura_id' => $fid, 'numero' => $numero, 'fornitore' => $fornitore,
                    'importo' => $parte, 'data_versamento' => $delleStornate['data'] ?? null];
            }
        }

        return $esito;
    }

    /**
     * Per ogni fattura stornata la fattura viva dello stesso documento (fornitore, condominio, numero e data), con la ritenuta, il numero e il
     * fornitore della viva; solo le vive con la ritenuta.
     *
     * - **Viva alla data:** senza `$dopo` è la sorella con `chiave_storno` = 0 (l'indice unico `unique_ft_vivi` ne tiene una per chiave). Con `$dopo`
     *   è la sorella che a quella data non era ancora stornata (`chiave_storno` = 0, oppure stornata con la nota dello storno datata da `$dopo` in
     *   poi), la prima per id: con due storni di fila, a una data fra i due la prima stornata va alla seconda, non alla terza.
     * - Una stornata si lega solo se il suo storno è prima di `$dopo` (la data della nota dello storno): prima di quel giorno era viva da sé.
     * - Con `$fattureIds` la viva deve essere fra le fatture lette: il rendiconto di un esercizio che non ha la viva (registrata di nuovo
     *   nell'esercizio dopo) tiene la versata sulla stornata, e non cambia quando la fattura si registra di nuovo.
     *
     * @param  list<int>|null  $fattureIds
     * @return array<int, array{id:int, ritenuta:int, numero:?string, fornitore:?string}>
     */
    private function fattureViveDelleStornate(int $condominioId, ?string $dopo, ?array $fattureIds): array
    {
        $stornata = fn (string $t) => fn ($q) => $q->whereColumn("{$t}.chiave_storno", "{$t}.id")->where("{$t}.stato_pagamento", 'stornata');
        $coppie = DB::table('fatture_passive as s')
            ->join('fatture_passive as v', fn ($j) => $j->on('v.fornitore_id', '=', 's.fornitore_id')->on('v.condominio_id', '=', 's.condominio_id')
                ->on('v.numero_documento', '=', 's.numero_documento')->on('v.data_documento', '=', 's.data_documento')->on('v.id', '!=', 's.id'))
            ->leftJoin('fornitori as fo', 'fo.id', '=', 'v.fornitore_id')
            ->where('s.condominio_id', $condominioId)
            ->where($stornata('s'))
            ->where(fn ($w) => $dopo === null ? $w->where('v.chiave_storno', 0) : $w->where('v.chiave_storno', 0)->orWhere($stornata('v')))
            ->when($fattureIds !== null, fn ($q) => $q->whereIn('v.id', $fattureIds))
            ->orderBy('s.id')->orderBy('v.id')
            ->get(['s.id as stornata_id', 's.dati_extra', 'v.id as viva_id', 'v.chiave_storno as viva_chiave', 'v.dati_extra as viva_extra', 'v.importo_ritenuta',
                'v.netto_a_pagare', 'v.numero_documento', 'fo.ragione_sociale']);
        if ($coppie->isEmpty()) {
            return [];
        }

        // Stornata entro la data: la nota dello storno datata prima di `$dopo`; senza data, stornata e basta. Senza la nota da leggere (i dati più
        // vecchi), stornata.
        $stornataAllaData = fn (int $id) => true;
        if ($dopo !== null) {
            $notaDi = [];
            foreach ($coppie as $c) {
                foreach ([[(int) $c->stornata_id, $c->dati_extra], [(int) $c->viva_id, (int) $c->viva_chiave === 0 ? null : $c->viva_extra]] as [$id, $extra]) {
                    $extra = is_string($extra) ? json_decode($extra, true) : (array) ($extra ?? []);
                    if (is_array($extra) && ! empty($extra['stornata_da_id'])) {
                        $notaDi[$id] = (int) $extra['stornata_da_id'];
                    }
                }
            }
            $dataNota = $notaDi === [] ? [] : DB::table('fatture_passive')->whereIn('id', array_values($notaDi))->pluck('data_documento', 'id')->all();
            $stornataAllaData = fn (int $id) => ! isset($notaDi[$id], $dataNota[$notaDi[$id]]) || substr((string) $dataNota[$notaDi[$id]], 0, 10) < $dopo;
        }

        $esito = [];
        foreach ($coppie->groupBy('stornata_id') as $sid => $sorelle) {
            $sid = (int) $sid;
            if (! $stornataAllaData($sid)) {
                continue;
            }
            // La prima sorella per id che alla data era viva.
            $viva = $sorelle->first(fn ($c) => (int) $c->viva_chiave === 0 || ! $stornataAllaData((int) $c->viva_id));
            if ($viva === null || (int) $viva->importo_ritenuta <= 0 || (int) $viva->netto_a_pagare <= 0) {
                continue;
            }
            $esito[$sid] = ['id' => (int) $viva->viva_id, 'ritenuta' => (int) $viva->importo_ritenuta, 'numero' => $viva->numero_documento, 'fornitore' => $viva->ragione_sociale];
        }

        return $esito;
    }

    /**
     * La parte della ritenuta di un pagamento già versata con un pagamento stornato della stessa fattura (o della fattura stornata dello stesso
     * documento): zero se non ce n'è.
     */
    public function riconosciutaAlPagamento(int $condominioId, int $pagamentoId): int
    {
        return (int) ($this->leggi($condominioId)['riconosciuta'][$pagamentoId] ?? 0);
    }
}
