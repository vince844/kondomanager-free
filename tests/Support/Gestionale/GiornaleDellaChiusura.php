<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I controlli sul giornale della chiusura (1.13.0-beta.3, tappa 4b): valgono dopo ogni gesto, su qualunque scenario. NON contiene nessun it() o test.
 */

use App\Actions\PianoRate\GenerateRateQuotesAction;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\PosizioniDeiCondomini;
use Illuminate\Support\Facades\DB;

/** DARE − AVERE di un conto (il suo ruolo), con i filtri dati: persona, immobile, esercizio, gestione, `chiusura` (sì o no), `fino` (la data). */
function gdcConto(int $condominioId, string $ruolo, array $f = []): int
{
    return (int) DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')
        ->whereNull('sc.deleted_at')->where('sc.condominio_id', $condominioId)->where('cc.ruolo', $ruolo)
        ->when(array_key_exists('persona', $f), fn ($q) => $f['persona'] === null ? $q->whereNull('r.anagrafica_id') : $q->where('r.anagrafica_id', $f['persona']))
        ->when(isset($f['immobile']), fn ($q) => $q->where('r.immobile_id', $f['immobile']))
        ->when(isset($f['esercizio']), fn ($q) => $q->where('sc.esercizio_id', $f['esercizio']))
        ->when(isset($f['gestione']), fn ($q) => $q->where('sc.gestione_id', $f['gestione']))
        ->when(isset($f['chiusura']), fn ($q) => $f['chiusura'] ? $q->whereNotNull('sc.chiusura_id') : $q->whereNull('sc.chiusura_id'))
        ->when(isset($f['fino']), fn ($q) => $q->where('sc.data_competenza', '<=', $f['fino'] . ' 23:59:59'))
        ->sum(DB::raw("CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END"));
}

/** [quanto deve nel giornale, quanto ha da avere fra i riporti con il suo nome]. */
function gdcPersona(array $s, string $chi): array
{
    $f = ['persona' => (int) $s['persone'][$chi]->id];

    return [gdcConto((int) $s['c']->id, 'crediti_condomini', $f), -gdcConto((int) $s['c']->id, 'passate_gestioni', $f)];
}

/** Le righe delle scritture di chiusura, leggibili: [causale, data, [conto, persona, centesimi con il segno]]. */
function gdcScritture(int $condominioId): array
{
    return DB::table('scritture_contabili as sc')->whereNull('sc.deleted_at')->whereNotNull('sc.chiusura_id')->where('sc.condominio_id', $condominioId)->orderBy('sc.id')->get()
        ->map(fn ($s) => ['tipo' => $s->tipo_movimento, 'causale' => $s->causale, 'data' => substr((string) $s->data_competenza, 0, 10), 'esercizio' => (int) $s->esercizio_id,
            'righe' => DB::table('righe_scritture as r')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')->leftJoin('anagrafiche as a', 'a.id', '=', 'r.anagrafica_id')->where('r.scrittura_id', $s->id)->orderBy('r.id')
                ->get(['cc.ruolo', 'a.nome', 'r.tipo_riga', 'r.importo'])->map(fn ($r) => [$r->ruolo, $r->nome, $r->tipo_riga === 'dare' ? (int) $r->importo : -(int) $r->importo])->all()])->all();
}

/** Il saldo di ogni conto del condominio, per conto, persona e unità, senza le righe a zero. */
function gdcSaldi(int $condominioId): array
{
    return DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->whereNull('sc.deleted_at')->where('sc.condominio_id', $condominioId)
        ->groupBy('r.conto_contabile_id', 'r.anagrafica_id', 'r.immobile_id', 'sc.esercizio_id', 'sc.gestione_id')
        ->select('r.conto_contabile_id as conto', 'r.anagrafica_id', 'r.immobile_id', 'sc.esercizio_id', 'sc.gestione_id')
        ->selectRaw("SUM(CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END) as saldo")->get()->filter(fn ($r) => (int) $r->saldo !== 0)
        ->mapWithKeys(fn ($r) => [implode('|', [$r->conto, $r->anagrafica_id, $r->immobile_id, $r->esercizio_id, $r->gestione_id]) => (int) $r->saldo])->sortKeys()->all();
}

/**
 * I controlli su un condominio, ognuno con la strada diversa da quella del programma. Rende ciò che non torna, a parole; vuoto se torna tutto.
 *
 * 1. Ogni scrittura di chiusura è in pareggio.
 * 2. Le letture per persona non vedono le scritture di chiusura: con e senza, sono uguali.
 * 3. Per ogni persona e unità il giornale è ciò che la lettura per persona dice, più i conguagli a debito nei saldi del nuovo esercizio che nessuna rata
 *    emessa ha ancora preso (controllo 8.18).
 * 4. «Crediti = posizioni + spese anticipate», in ogni esercizio.
 */
function gdcNonTorna(int $condominioId): array
{
    $no = [];
    $chiusure = DB::table('scritture_contabili')->where('condominio_id', $condominioId)->whereNull('deleted_at')->whereNotNull('chiusura_id')->pluck('id');
    foreach ($chiusure as $id) {
        $somma = (int) DB::table('righe_scritture')->where('scrittura_id', $id)->sum(DB::raw("CASE WHEN tipo_riga = 'dare' THEN importo ELSE -importo END"));
        if ($somma !== 0) {
            $no[] = "la scrittura {$id} non è in pareggio: {$somma}";
        }
    }

    $oggi = now()->toDateString();
    $persone = DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->where('sc.condominio_id', $condominioId)->whereNotNull('r.anagrafica_id')->distinct()->pluck('r.anagrafica_id')->sort()->values();
    $condominio = Condominio::findOrFail($condominioId);
    $leggi = function () use ($condominioId, $persone, $oggi, $condominio) {
        $tutto = ['debiti' => app(LetturaDebiti::class)->perCondominio($condominioId, $oggi)];
        foreach (Esercizio::where('condominio_id', $condominioId)->orderBy('id')->get() as $e) {
            foreach ($persone as $p) {
                $tutto['estratto conto ' . $e->nome][$p] = app(EstrattoContoDellaPersona::class)->ledger($condominio, $e, \App\Models\Anagrafica::findOrFail($p));
            }
        }

        return json_decode(json_encode($tutto), true);
    };
    $con = $leggi();
    DB::beginTransaction();
    DB::table('scritture_contabili')->whereIn('id', $chiusure)->update(['deleted_at' => now()]);
    $senza = $leggi();
    DB::rollBack();
    foreach ($con as $quale => $sue) {
        foreach ($sue as $p => $v) {
            if ($v !== ($senza[$quale][$p] ?? null)) {
                $no[] = "{$quale} della persona {$p}: con le scritture di chiusura non è uguale a senza";
            }
        }
    }

    // Il conguaglio nei saldi che nessuna rata emessa ha preso: si contano i saldi, non il giornale.
    $inAttesa = [];
    foreach (DB::table('saldi as x')->join('chiusure_degli_esercizi as ch', 'ch.id', '=', 'x.chiusura_id')->where('x.condominio_id', $condominioId)->where('ch.stato', '<>', 'annullata')->where('x.saldo_iniziale', '>', 0)->get(['x.*']) as $x) {
        $resta = (int) $x->saldo_iniziale;
        if ($x->piano_rate_id !== null) {
            $metodo = DB::table('piani_rate')->where('id', $x->piano_rate_id)->value('metodo_distribuzione');
            // La rata zero che non ha quote, perché i saldi di ognuno si compensano, non si emette: il conguaglio va con la prima che ne ha.
            $rate = DB::table('rate')->where('piano_rate_id', $x->piano_rate_id)->orderBy('numero_rata')->get(['id', 'numero_rata'])->filter(fn ($r) => DB::table('rate_quote')->where('rata_id', $r->id)->exists())->values();
            $vere = $rate->where('numero_rata', '>', 0)->count();
            foreach ($rate as $i => $r) {
                $parte = match ($metodo) {
                    'tutte_rate' => $r->numero_rata > 0 ? GenerateRateQuotesAction::fettina((int) $x->saldo_iniziale, $vere, (int) $r->numero_rata) : 0,
                    default => $i === 0 ? (int) $x->saldo_iniziale : 0,
                };
                $sue = DB::table('rate_quote')->where('rata_id', $r->id)->where('anagrafica_id', $x->anagrafica_id)->where('immobile_id', $x->immobile_id)->get();
                // È passato alla rata: emessa con la quota della persona, o senza una sua quota se la somma era zero; o la quota mai emessa è andata in una chiusura dopo.
                $emessa = DB::table('rate_quote')->where('rata_id', $r->id)->whereNotNull('scrittura_contabile_id')->exists();
                // Oppure la rata è rimasta in bozza, perché il suo credito era già usato, e il conguaglio è passato senza un'emissione.
                $senzaEmissione = DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->whereNull('sc.deleted_at')->whereNotNull('sc.chiusura_id')->whereNull('sc.scrittura_padre_id')
                    ->where('r.riferimento_type', \App\Models\Gestionale\Rata::class)->where('r.riferimento_id', $r->id)->where('r.anagrafica_id', $x->anagrafica_id)->where('r.immobile_id', $x->immobile_id)
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 'sc.id')->whereNull('st.deleted_at'))->exists();
                if ($senzaEmissione || ($sue->isEmpty() ? $emessa : $sue->contains(fn ($q) => $q->scrittura_contabile_id !== null || $q->chiusura_id !== null))) {
                    $resta -= $parte;
                }
            }
        }
        $k = $x->anagrafica_id . '|' . (int) $x->immobile_id;
        $inAttesa[$k] = ($inAttesa[$k] ?? 0) + $resta;
    }
    $giornale = [];
    foreach (DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')->whereNull('sc.deleted_at')
        ->where('sc.condominio_id', $condominioId)->where('cc.ruolo', 'crediti_condomini')->whereNotNull('r.anagrafica_id')->where('sc.data_competenza', '<=', $oggi . ' 23:59:59')
        ->groupBy('r.anagrafica_id', 'r.immobile_id')->select('r.anagrafica_id', 'r.immobile_id')->selectRaw("SUM(CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END) as n")->get() as $r) {
        $giornale[$r->anagrafica_id . '|' . (int) $r->immobile_id] = (int) $r->n;
    }
    $letti = [];
    foreach (app(LetturaDebiti::class)->perCondominio($condominioId, $oggi) as $p => $l) {
        foreach ($l['rate'] as $r) {
            $k = $p . '|' . (int) $r['immobile_id'];
            $letti[$k] = ($letti[$k] ?? 0) + $r['residuo'] - $r['credito'];
        }
        foreach ($l['non_emesse'] as $r) {
            $k = $p . '|' . (int) $r['immobile_id'];
            $letti[$k] = ($letti[$k] ?? 0) + $r['saldo'];
        }
    }
    foreach (array_unique([...array_keys($giornale), ...array_keys($letti), ...array_keys($inAttesa)]) as $k) {
        $nel = $giornale[$k] ?? 0;
        $atteso = ($letti[$k] ?? 0) + ($inAttesa[$k] ?? 0);
        if ($nel !== $atteso) {
            $no[] = "persona|unità {$k}: nel giornale {$nel}, letture " . ($letti[$k] ?? 0) . ' più conguagli senza una rata ' . ($inAttesa[$k] ?? 0);
        }
    }

    foreach (Esercizio::where('condominio_id', $condominioId)->where('data_inizio', '<=', $oggi)->orderBy('id')->get() as $e) {
        $riga = app(PosizioniDeiCondomini::class)->posizioni($condominio, $e)['riga_crediti'];
        if ($riga['differenza'] !== 0) {
            $no[] = "{$e->nome}: crediti {$riga['crediti']}, posizioni {$riga['posizioni']}, spese anticipate {$riga['spese_anticipate']}";
        }
    }

    return $no;
}

/** I controlli su tutti i condomini della prova che hanno una chiusura: dopo ogni prova della chiusura. */
function gdcControllaTutto(): void
{
    foreach (DB::table('chiusure_degli_esercizi')->distinct()->pluck('condominio_id') as $c) {
        expect(gdcNonTorna((int) $c))->toBe([]);
    }
}
