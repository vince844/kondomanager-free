<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\LaVoceSale;
use App\Services\Gestionale\PianoDellaDifferenza;
use App\Services\Gestionale\SpesaPerVoceService;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Riprendi dalle spese del 2025» (1.13.0-beta.3, tappa 7, Coda 962, decisioni 1351 (4) e 1352 (1)): il preventivo dell'esercizio in corso a partire dalle
 * spese registrate nell'esercizio prima, con una percentuale per tutte le voci e un ritocco a mano per ognuna. Per ogni voce di spesa il preventivo dell'anno
 * prima (la fotografia, `ImportoDellaVoce`), le spese dell'anno prima (la cifra del «Consuntivo» di quella pagina, `SpesaPerVoceService::perTipo`) e il
 * preventivo nuovo, che si cambia o si lascia com'è. Una voce senza spese resta com'è. Restano fuori le voci tecniche, le entrate e le straordinarie.
 *
 * Il preventivo nuovo non scende mai sotto ciò che i piani dell'esercizio chiedono già alla voce (`LaVoceSale::perLeVoci`, la copia del piano, stesso conto
 * del blocco elastico di `ContoController::update`); una voce che un piano tiene in un modo che alzarla cambierebbe (attraverso un capitolo, senza cifra,
 * il piano delle fatture a € 0) resta ferma. Chi ha già le rate emesse non le vede cambiare: la differenza si chiede dopo con un piano sulle rate che
 * mancano (`PianoDellaDifferenza`). Il salvataggio è **un gesto solo** nel registro delle modifiche, con prima e dopo per voce e la nota facoltativa.
 */
final class RiprendiDalleSpese
{
    /**
     * La proposta di una voce: le spese dell'anno prima per la percentuale, in centesimi, arrotondata al centesimo (mezzo in su). `$puntiBase` è la
     * percentuale per cento, cioè in centesimi di punto: 2 % sono 200, 2,5 % sono 250. Una voce senza spese non ha proposta.
     */
    public static function proposta(int $spese, int $puntiBase): int
    {
        return intdiv($spese * (10000 + $puntiBase) + 5000, 10000);
    }

    /** L'esercizio prima, quello della gestione che finisce prima dell'inizio di questo. */
    public static function esercizioPrima(Esercizio $esercizio, int $gestioneId): ?Esercizio
    {
        if ($esercizio->data_inizio === null) {
            return null;
        }

        return Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->whereKeyNot($esercizio->id)
            ->whereDate('data_fine', '<', $esercizio->data_inizio->toDateString())
            ->whereIn('id', DB::table('esercizio_gestione')->where('gestione_id', $gestioneId)->select('esercizio_id'))
            ->orderByDesc('data_inizio')->first();
    }

    /**
     * La voce di spesa che compare nella finestra: foglia, di spesa, non tecnica e non scritta con il meno.
     *
     * @param  \Illuminate\Support\Collection<int, Conto>  $conti  tutte le voci del piano dei conti per id
     */
    private static function ammessa(Conto $voce, $conti): bool
    {
        if ($voce->is_capitolo || $conti->contains(fn (Conto $c) => (int) $c->parent_id === (int) $voce->id)
            || Conto::segnoDelTipo((string) $voce->tipo) <= 0 || Conto::eSpesaNegativa((string) $voce->tipo, (int) $voce->importo)) {
            return false;
        }

        return ! AperturaDellEsercizio::tecnica($voce, $conti);
    }

    /** Se la funzione si applica: ordinaria, esercizio in corso, non una stagione, con un esercizio prima. Null altrimenti. */
    private static function prima(Esercizio $esercizio, PianoConto $pianoConto): ?Esercizio
    {
        $gestione = $pianoConto->gestione;
        if ($gestione === null || $gestione->tipo !== 'ordinaria' || ! $esercizio->inCorso() || StagioneDelPiano::dellaGestione($gestione, $esercizio) !== null) {
            return null;
        }

        return self::esercizioPrima($esercizio, (int) $gestione->id);
    }

    /**
     * Quanto chiedono già i piani dell'esercizio a ogni voce, e se la voce può cambiare: [voce => [minimo, fissa, emesse]].
     * `fissa`: un piano la tiene in un modo che alzarla cambierebbe; `emesse`: sta in un piano con delle rate già emesse (il lucchetto).
     *
     * @param  list<int>  $ids
     * @return array<int, array{minimo: int, fissa: bool, emesse: bool}>
     */
    private static function dalleRate(array $ids): array
    {
        $blocchi = Conto::pianiCheBloccanoLaVoce($ids);
        $sale = LaVoceSale::perLeVoci($ids, $blocchi);
        $conEmesse = DB::table('rate')->whereIn('stato', ['emessa', 'chiusa'])->whereIn('piano_rate_id', collect($blocchi)->flatten(1)->pluck('id')->unique()->values()->all() ?: [0])
            ->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        // Il minimo di ogni voce, anche di quelle che nessun piano blocca: il blocco elastico guarda le righe di tutti i piani, bozze comprese.
        $righe = DB::table('piano_rate_capitoli')->whereIn('conto_id', $ids ?: [0])->get(['conto_id', 'piano_rate_id', 'importo'])->groupBy('conto_id');
        $fuori = ImportoDellaVoce::pianiFuoriDalBlocco($righe->flatten(1)->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $importi = DB::table('conti')->whereIn('id', $ids ?: [0])->pluck('importo', 'id');
        $esito = [];
        foreach ($ids as $id) {
            $sue = ($righe[$id] ?? collect())->reject(fn ($r) => in_array((int) $r->piano_rate_id, $fuori, true));
            $minimo = (int) $sue->sum(fn ($r) => $r->importo !== null ? abs((int) $r->importo) : abs((int) $importi[$id]));
            $tenuta = isset($sale[$id]);
            $esito[$id] = [
                'minimo' => $minimo,
                'fissa' => $tenuta && ! $sale[$id]['sale'],
                'emesse' => $tenuta && collect($sale[$id]['piani'])->contains(fn (array $p) => in_array($p['id'], $conEmesse, true)),
            ];
        }

        return $esito;
    }

    /**
     * La finestra, o null se la funzione non si applica (e il pulsante non compare).
     *
     * @return array{anno_prima: string, anno: string, voci: list<array<string, mixed>>, piani: list<array{nome: string, emesse: int, totale: int}>, non_emesse: int,
     *     totale_attuale: int, href: string}|null
     */
    public static function pagina(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): ?array
    {
        $prima = self::prima($esercizio, $pianoConto);
        if ($prima === null) {
            return null;
        }
        $conti = Conto::query()->where('piano_conto_id', $pianoConto->id)->orderBy('id')->get()->keyBy('id');
        $ammesse = $conti->filter(fn (Conto $v) => self::ammessa($v, $conti));
        if ($ammesse->isEmpty()) {
            return null;
        }
        $ids = $ammesse->keys()->map(fn ($id) => (int) $id)->all();
        $servizio = app(SpesaPerVoceService::class);
        $spese = $servizio->perTipo($servizio->perEsercizio($prima, $ids), $prima)['spese'];
        if (array_sum(array_map(fn ($c) => max(0, (int) $c), $spese)) <= 0) {
            return null;
        }
        $preventivoPrima = ImportoDellaVoce::delleVoci($ammesse->values(), $prima);
        $oggi = ImportoDellaVoce::delleVoci($ammesse->values(), $esercizio);
        $rate = self::dalleRate($ids);

        $righe = [];
        $capitoli = [];
        foreach ($ammesse as $id => $voce) {
            $speso = max(0, (int) ($spese[$id] ?? 0));
            $catena = [];
            for ($p = $voce->parent_id === null ? null : ($conti[(int) $voce->parent_id] ?? null), $g = 0; $p !== null && $g < 10;
                $p = $p->parent_id === null ? null : ($conti[(int) $p->parent_id] ?? null), $g++) {
                array_unshift($catena, (string) $p->nome);
            }
            $capitolo = $catena === [] ? null : implode(' › ', $catena);
            $riga = [
                'id' => (int) $id,
                'nome' => (string) $voce->nome,
                'capitolo' => $capitolo,
                'preventivo_prima' => abs((int) ($preventivoPrima[$id] ?? 0)),
                'spese_prima' => $speso,
                'attuale' => abs((int) ($oggi[$id] ?? 0)),
                'minimo' => $rate[$id]['minimo'],
                'fissa' => $rate[$id]['fissa'],
                'lucchetto' => $rate[$id]['emesse'],
                'proposta' => 0,
            ];
            // Senza spese la voce resta com'è; una voce ferma pure; sotto ciò che le rate chiedono non si va.
            $riga['proposta'] = $riga['fissa'] || $speso <= 0 ? $riga['attuale'] : max(self::proposta($speso, 0), $riga['minimo']);
            $righe[] = $riga;
            if ($capitolo !== null) {
                $capitoli[$capitolo] = true;
            }
        }
        // I capitoli come titolo del gruppo, prima; poi le voci senza capitolo; ognuno per nome.
        usort($righe, fn (array $a, array $b) => [$a['capitolo'] === null ? 1 : 0, (string) $a['capitolo'], $a['nome']] <=> [$b['capitolo'] === null ? 1 : 0, (string) $b['capitolo'], $b['nome']]);

        // I piani con le rate emesse (il riquadro «Le voci con le rate già emesse»): quelli che tengono una voce della finestra.
        $competenza = app(CompetenzaDelPiano::class);
        $tenuti = collect(Conto::pianiCheBloccanoLaVoce($ids))->flatten(1)->pluck('id')->unique()->values()->all();
        $piani = [];
        $nonEmesse = 0;
        foreach (PianoRate::query()->whereIn('id', $tenuti ?: [0])->orderBy('id')->get() as $piano) {
            if ((int) ($competenza->esercizioDelPiano($piano)?->id ?? 0) !== (int) $esercizio->id) {
                continue;
            }
            $stati = DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('stato');
            $emesse = $stati->filter(fn ($s) => in_array($s, ['emessa', 'chiusa'], true))->count();
            if ($emesse === 0) {
                continue;
            }
            $piani[] = ['nome' => (string) $piano->nome, 'emesse' => $emesse, 'totale' => $stati->count()];
            $nonEmesse += $stati->filter(fn ($s) => $s === 'bozza')->count();
        }

        return [
            'anno_prima' => PianoDellaDifferenza::anno($prima),
            'anno' => PianoDellaDifferenza::anno($esercizio),
            'voci' => $righe,
            'piani' => $piani,
            'non_emesse' => $nonEmesse,
            'totale_attuale' => (int) array_sum(array_column($righe, 'attuale')),
            'href' => route('admin.gestionale.esercizi.piani-conti.riprendi-dalle-spese', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id, 'pianoConto' => $pianoConto->id], false),
        ];
    }

    /** Il pulsante della card: l'anno prima, o null se la funzione non si applica. Leggero: niente cifre per voce. */
    public static function anno(Esercizio $esercizio, PianoConto $pianoConto): ?string
    {
        $prima = self::prima($esercizio, $pianoConto);
        if ($prima === null) {
            return null;
        }
        $conti = Conto::query()->where('piano_conto_id', $pianoConto->id)->get()->keyBy('id');
        $ids = $conti->filter(fn (Conto $v) => self::ammessa($v, $conti))->keys()->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return null;
        }
        $servizio = app(SpesaPerVoceService::class);
        $spese = $servizio->perTipo($servizio->perEsercizio($prima, $ids), $prima)['spese'];

        return array_sum(array_map(fn ($c) => max(0, (int) $c), $spese)) > 0 ? PianoDellaDifferenza::anno($prima) : null;
    }

    /**
     * Scrive i preventivi nuovi in una transazione, con un gesto solo nel registro. Il server ricontrolla tutto: le voci sono quelle della finestra,
     * mai sotto ciò che i piani chiedono, mai una voce ferma cambiata.
     *
     * @param  array<int|string, mixed>  $importi  voce => centesimi
     * @return array{prima: int, dopo: int, cambiate: int}
     * @throws ValidationException
     */
    public static function applica(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, array $importi, ?string $nota): array
    {
        $finestra = self::pagina($condominio, $esercizio, $pianoConto);
        if ($finestra === null) {
            throw ValidationException::withMessages(['importi' => 'Il preventivo non si riprende dalle spese: manca l\'esercizio prima, o le sue spese.']);
        }
        $voci = collect($finestra['voci'])->keyBy('id');
        $nuovi = [];
        foreach ($importi as $id => $cents) {
            $voce = $voci[(int) $id] ?? null;
            if ($voce === null) {
                throw ValidationException::withMessages(['importi' => 'Una delle voci non è un preventivo da riprendere: ricarica la pagina.']);
            }
            if (! is_int($cents) && ! (is_string($cents) && ctype_digit($cents))) {
                throw ValidationException::withMessages(["importi.{$id}" => 'Scrivi una cifra per «' . $voce['nome'] . '».']);
            }
            $cents = (int) $cents;
            if ($cents < 0) {
                throw ValidationException::withMessages(["importi.{$id}" => 'La cifra di «' . $voce['nome'] . '» non può essere negativa.']);
            }
            if ($voce['fissa'] && $cents !== $voce['attuale']) {
                throw ValidationException::withMessages(["importi.{$id}" => '«' . $voce['nome'] . '» resta com\'è: un piano la tiene con la sua cifra.']);
            }
            if ($cents < $voce['minimo']) {
                throw ValidationException::withMessages(["importi.{$id}" => '«' . $voce['nome'] . '» non scende sotto ' . MoneyHelper::format($voce['minimo']) . ', quanto chiedono le rate.']);
            }
            if ($cents !== $voce['attuale']) {
                $nuovi[(int) $id] = $cents;
            }
        }
        if ($nuovi === []) {
            throw ValidationException::withMessages(['importi' => 'Nessuna voce cambia: il preventivo resta com\'è.']);
        }

        $prima = (int) $finestra['totale_attuale'];
        $dopo = $prima + (int) array_sum(array_map(fn ($cents, $id) => $cents - $voci[$id]['attuale'], $nuovi, array_keys($nuovi)));
        $anno = $finestra['anno'];
        $annoPrima = $finestra['anno_prima'];
        $gesto = Gesto::sulModello($pianoConto)->azione('modificata')
            ->riepilogo('Preventivo del ' . $anno . ' ripreso dalle spese del ' . $annoPrima . ': ' . MoneyHelper::format($prima) . ' → ' . MoneyHelper::format($dopo)
                . ' (' . count($nuovi) . (count($nuovi) === 1 ? ' voce' : ' voci') . ')')
            ->perche($nota);
        foreach ($nuovi as $id => $cents) {
            $voce = $voci[$id];
            $gesto->campo('importo_' . $id, ($voce['capitolo'] !== null ? $voce['capitolo'] . ' › ' : '') . $voce['nome'], MoneyHelper::format($voce['attuale']), MoneyHelper::format($cents), $voce['attuale'], $cents);
        }
        RegistroModifiche::durante($gesto, function () use ($nuovi) {
            foreach (Conto::query()->whereIn('id', array_keys($nuovi))->orderBy('id')->get() as $voce) {
                $voce->update(['importo' => $nuovi[(int) $voce->id]]);
            }
        });

        return ['prima' => $prima, 'dopo' => $dopo, 'cambiate' => count($nuovi)];
    }
}
