<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\RuoloAnagraficaImmobile;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Coda 1030: l'usufrutto nato con le rate già emesse, nel consuntivo. Chi registra l'usufrutto (o vende la nuda proprietà e lo tiene) sceglie «l'ordinaria
 * all'usufruttuario» (art. 1004 c.c.): il programma sposta le voci dal «Proprietario» all'«Usufruttuario», ma non quelle che un piano approvato o emesso blocca.
 * Su quel piano la scelta la applica il conguaglio del passaggio; il consuntivo dello stesso anno la applica qui, dividendo la parte «Proprietario» della voce
 * come se fosse «Usufruttuario», per la sola unità del passaggio. Prima leggeva la voce rimasta sul «Proprietario», dava la spesa al nudo proprietario e
 * disfaceva il passaggio.
 *
 * **Dove vale.** Nelle gestioni ordinarie, nell'esercizio (o nella stagione) di un piano che il passaggio ha preso nel conguaglio
 * (`PianoRate::presoNelConguaglioDa`), sulle voci che quel piano comprende o che nessun piano comprende. Dove il piano è nato dopo il passaggio decide la
 * voce com'è scritta, come nel piano. Decide la voce anche dove il passaggio l'ha spostata, o l'ha tenuta sul «Proprietario» togliendo la spunta.
 *
 * **Tutte le righe d'usufrutto dell'unità nel periodo** devono venire da un passaggio con quella scelta, come per la spesa di una sola unità
 * (`CalcoloQuoteService::ordinariaAllUsufruttuario`): con un usufrutto scritto a mano, o «come dice ogni voce», decide la voce.
 *
 * I giorni prima dell'usufrutto, e quelli dopo la sua fine, vanno al proprietario con la catena di sempre (usufruttuario, poi proprietario).
 */
final class UsufruttoDelPassaggio
{
    /** @var array<string, bool> `unità|voce` => la voce la comprendono solo piani nati dopo il passaggio */
    private array $diUnAltroPiano = [];

    /**
     * @param array<int, array{piani: array<int, true>, voci: array<string, true>}> $unita i piani presi dal passaggio e le voci che il passaggio ha già deciso
     *                                                                                     (`voce|tabella`)
     * @param array<int, list<int>> $pianiPerVoce i piani dell'esercizio che hanno la voce fra i capitoli
     * @param list<int> $globali i piani dell'esercizio senza capitoli, che comprendono tutte le voci
     * @param array<int, ?int> $padri voce => voce padre
     */
    private function __construct(private readonly array $unita, private readonly array $pianiPerVoce, private readonly array $globali, private readonly array $padri) {}

    /**
     * Null quando non c'è niente da applicare: quasi sempre, e allora il motore divide con le voci come sono scritte.
     *
     * @param array{dal: string, al: string}|null $stagione il periodo della stagione, se la gestione è una stagione su più esercizi
     */
    public static function nelConsuntivo(Gestione $gestione, Esercizio $esercizio, ?array $stagione = null): ?self
    {
        $dal = $stagione['dal'] ?? substr((string) $esercizio->data_inizio, 0, 10);
        $al = $stagione['al'] ?? substr((string) $esercizio->data_fine, 0, 10);
        $passaggi = Subentro::where('condominio_id', $gestione->condominio_id)->whereDate('decorrenza', '<=', $al)
            ->where(fn ($q) => $q->where(fn ($u) => $u->where('tipo_passaggio', 'usufrutto')->where('tipologia', RuoloAnagraficaImmobile::USUFRUTTUARIO->value))
                ->orWhere(fn ($r) => $r->where('tipo_passaggio', 'vendita')->where('registro->sottotipo', Subentro::RISERVA_USUFRUTTO)))
            ->with('padre')->orderBy('id')->get()->reject(fn (Subentro $s) => $s->ordinariaComeLaVoce());
        if ($passaggi->isEmpty()) {
            return null;
        }

        $esercizi = $stagione === null ? [(int) $esercizio->id]
            : Esercizio::where('condominio_id', $gestione->condominio_id)->whereDate('data_inizio', '<=', $al)->whereDate('data_fine', '>=', $dal)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $competenza = app(CompetenzaDelPiano::class);
        $piani = PianoRate::where('gestione_id', $gestione->id)->delRiparto()->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => in_array((int) ($competenza->esercizioDelPiano($p)?->id ?? 0), $esercizi, true))->values();

        $unita = [];
        foreach ($passaggi as $s) {
            $capo = $s->capo();
            $presi = $piani->filter(fn (PianoRate $p) => $p->presoNelConguaglioDa($capo))->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($presi === [] || ! self::soloPassaggiConLaLegge((int) $s->immobile_id, $dal, $al)) {
                continue;
            }
            $iid = (int) $s->immobile_id;
            $unita[$iid]['piani'] = ($unita[$iid]['piani'] ?? []) + array_fill_keys($presi, true);
            $unita[$iid]['voci'] = ($unita[$iid]['voci'] ?? []) + self::vociDecise($capo);
        }
        if ($unita === []) {
            return null;
        }

        $capitoli = DB::table('piano_rate_capitoli')->whereIn('piano_rate_id', $piani->pluck('id')->all())->get(['piano_rate_id', 'conto_id']);

        return new self($unita,
            $capitoli->groupBy('conto_id')->map(fn (Collection $g) => $g->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all())->all(),
            $piani->pluck('id')->map(fn ($id) => (int) $id)->diff($capitoli->pluck('piano_rate_id')->map(fn ($id) => (int) $id))->values()->all(),
            DB::table('conti')->where('piano_conto_id', $gestione->pianoConto?->id)->pluck('parent_id', 'id')->all());
    }

    /** Su quest'unità la parte «Proprietario» della voce va all'usufruttuario? */
    public function vale(int $immobileId, int $contoId, int $tabellaId): bool
    {
        return isset($this->unita[$immobileId]) && ! isset($this->unita[$immobileId]['voci'][$contoId . '|' . $tabellaId])
            && ! ($this->diUnAltroPiano[$immobileId . '|' . $contoId] ??= $this->diUnAltroPiano($immobileId, $contoId));
    }

    /**
     * Le unità dove vale per una voce su una tabella: chi riusa i pesi di una voce per un'altra le confronta.
     *
     * @return list<int>
     */
    public function unita(int $contoId, int $tabellaId): array
    {
        return array_values(array_filter(array_keys($this->unita), fn (int $iid) => $this->vale($iid, $contoId, $tabellaId)));
    }

    /**
     * Le parti di una voce con il «Proprietario» all'«Usufruttuario», sommate, come le scriverebbe lo spostamento (`VociDaSpostare::sposta`).
     *
     * @param Collection<int, object> $ripartizioni
     * @return Collection<int, object>
     */
    public static function allUsufruttuario(Collection $ripartizioni): Collection
    {
        $parti = [];
        foreach ($ripartizioni as $r) {
            $soggetto = (string) $r->soggetto === RuoloAnagraficaImmobile::PROPRIETARIO->value ? RuoloAnagraficaImmobile::USUFRUTTUARIO->value : (string) $r->soggetto;
            $parti[$soggetto] = ($parti[$soggetto] ?? 0.0) + (float) $r->percentuale;
        }

        return collect($parti)->map(fn (float $percentuale, string $soggetto) => (object) ['soggetto' => $soggetto, 'percentuale' => $percentuale])->values();
    }

    /** La voce la comprendono solo piani che il passaggio non ha preso: sono nati dopo, e la dividono com'è scritta. */
    private function diUnAltroPiano(int $immobileId, int $contoId): bool
    {
        $visti = [];
        for ($id = $contoId; $id !== 0 && ! isset($visti[$id]); $id = (int) ($this->padri[$id] ?? 0)) {
            $visti[$id] = true;
            if (isset($this->pianiPerVoce[$id])) {
                return array_intersect_key(array_fill_keys($this->pianiPerVoce[$id], true), $this->unita[$immobileId]['piani']) === [];
            }
        }

        return $this->globali !== [] && array_intersect_key(array_fill_keys($this->globali, true), $this->unita[$immobileId]['piani']) === [];
    }

    /**
     * Le voci che il passaggio ha già deciso, spostandole o tenendole sul «Proprietario»: lì vale la voce com'è scritta.
     *
     * @return array<string, true> `voce|tabella`
     */
    private static function vociDecise(Subentro $capo): array
    {
        $ids = [...array_map('intval', (array) ($capo->registro['voci_tenute'] ?? [])), ...array_map(fn ($v) => (int) ($v['id'] ?? 0), (array) ($capo->registro['voci_spostate'] ?? []))];

        return $ids === [] ? [] : DB::table('conto_tabella_millesimale')->whereIn('id', $ids)->get(['conto_id', 'tabella_id'])
            ->mapWithKeys(fn ($r) => [(int) $r->conto_id . '|' . (int) $r->tabella_id => true])->all();
    }

    /** Ogni riga d'usufrutto dell'unità nel periodo è nata da un passaggio che ha dato l'ordinaria all'usufruttuario. */
    private static function soloPassaggiConLaLegge(int $immobileId, string $dal, string $al): bool
    {
        return DB::table('anagrafica_immobile')->where('immobile_id', $immobileId)->where('tipologia', RuoloAnagraficaImmobile::USUFRUTTUARIO->value)->where('attivo', true)
            ->where(fn ($q) => $q->whereNull('data_inizio')->orWhereDate('data_inizio', '<=', $al))->where(fn ($q) => $q->whereNull('data_fine')->orWhereDate('data_fine', '>=', $dal))
            ->pluck('id')->every(function ($id) use ($immobileId) {
                $origine = Subentro::origineDellUsufrutto((int) $id, $immobileId);

                return $origine !== null && ! $origine->ordinariaComeLaVoce();
            });
    }
}
