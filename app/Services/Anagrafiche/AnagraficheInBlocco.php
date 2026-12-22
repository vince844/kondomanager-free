<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Anagrafiche;

use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Le azioni in blocco dell'elenco «Anagrafiche» dello studio (decisioni 941 e 943): un condominio aggiunto alle persone
 * scelte o tolto, e le righe del CSV.
 *
 * A ogni persona si applica la regola della scheda (`AnagraficaPolicy::update`, `view` per il CSV) e la «Storia» registra
 * il legame come quando si salva la scheda (`RegistroModifiche::legame`). Il risultato dice per chi si è fatto e per chi no,
 * con i nomi: il messaggio della pagina li scrive.
 */
class AnagraficheInBlocco
{
    public function __construct(private readonly CardElencoAnagrafiche $card) {}

    /**
     * I condomini che chi guarda può dare alle persone: quelli del suo perimetro, per nome.
     *
     * @return list<array{id: int, nome: string}>
     */
    public function condominiPerIlBlocco(User $user): array
    {
        $visibili = $this->card->condominiVisibili($user);

        return Condominio::query()
            ->when($visibili !== null, fn ($q) => $q->whereIn('id', $visibili))
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(fn (Condominio $c) => ['id' => (int) $c->id, 'nome' => (string) $c->nome])
            ->values()
            ->all();
    }

    /**
     * Le coppie persona–condominio con un'unità in corso oggi: una riga di titolarità attiva, senza fine o con fine da oggi
     * in poi, su un'unità di quel condominio. È la regola della card «Senza unità» (`CardElencoAnagrafiche::senzaUnita`)
     * vista dall'altra parte. «Oggi» è il giorno dello studio (`DateHelper::oggiUtente`), come nella card e nella regola della
     * scheda: fra mezzanotte e l'una di Roma (le due d'estate) `now()` è ancora il giorno prima.
     *
     * @param  list<int>  $anagraficaIds
     * @return list<array{anagrafica_id: int, condominio_id: int}>
     */
    public function unitaInCorso(array $anagraficaIds, ?int $condominioId = null, ?string $oggi = null): array
    {
        if ($anagraficaIds === []) {
            return [];
        }

        $dataOggi = $oggi ?? DateHelper::oggiUtente();

        return DB::table('anagrafica_immobile')
            ->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')
            ->whereIn('anagrafica_immobile.anagrafica_id', $anagraficaIds)
            ->when($condominioId !== null, fn ($q) => $q->where('immobili.condominio_id', $condominioId))
            ->where('anagrafica_immobile.attivo', true)
            ->where(fn ($w) => $w->whereNull('anagrafica_immobile.data_fine')->orWhere('anagrafica_immobile.data_fine', '>=', $dataOggi))
            ->distinct()
            ->get(['anagrafica_immobile.anagrafica_id', 'immobili.condominio_id'])
            ->map(fn ($r) => ['anagrafica_id' => (int) $r->anagrafica_id, 'condominio_id' => (int) $r->condominio_id])
            ->values()
            ->all();
    }

    /**
     * Le coppie persona–condominio dove la persona ha ancora quote, saldi o una titolarità non chiusa: la regola della scheda
     * (`DatiDellaPersonaNeiCondomini::condominiConDati`), la stessa che `togli` usa per dire «no». La finestra di «Togli da un
     * condominio» la riceve con le unità in corso e mette queste persone fra chi resta, «ha ancora quote o saldi in questo
     * condominio», prima che il server risponda (Coda 1125). Si leggono solo le persone che hanno almeno una riga nelle quote,
     * nelle titolarità o nei saldi: le altre non hanno niente che le tenga.
     *
     * @param  list<int>  $anagraficaIds
     * @return list<array{anagrafica_id: int, condominio_id: int}>
     */
    public function conDatiNeiCondomini(array $anagraficaIds): array
    {
        if ($anagraficaIds === []) {
            return [];
        }

        $candidate = DB::table('rate_quote')->whereIn('anagrafica_id', $anagraficaIds)->distinct()->pluck('anagrafica_id')
            ->merge(DB::table('anagrafica_immobile')->whereIn('anagrafica_id', $anagraficaIds)->distinct()->pluck('anagrafica_id'))
            ->merge(DB::table('saldi')->whereIn('anagrafica_id', $anagraficaIds)->distinct()->pluck('anagrafica_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $coppie = [];
        foreach (Anagrafica::query()->whereIn('id', $candidate)->orderBy('id')->get() as $anagrafica) {
            foreach (DatiDellaPersonaNeiCondomini::condominiConDati($anagrafica) as $condominioId) {
                $coppie[] = ['anagrafica_id' => (int) $anagrafica->id, 'condominio_id' => $condominioId];
            }
        }

        return $coppie;
    }

    /**
     * Il condominio alle persone scelte, senza togliere quelli che hanno: lo stesso `syncWithoutDetaching` del passaggio di
     * proprietà. Chi c'è già resta com'è.
     *
     * @param  list<int>  $ids
     * @return array{fatti: list<string>, gia: list<string>, rifiutati: int}
     */
    public function aggiungi(User $user, array $ids, Condominio $condominio): array
    {
        $this->nelPerimetro($user, $condominio);
        $esito = ['fatti' => [], 'gia' => [], 'rifiutati' => 0];

        foreach ($this->persone($user, $ids) as $anagrafica) {
            if ($anagrafica === null || Gate::forUser($user)->denies('update', $anagrafica)) {
                $esito['rifiutati']++;

                continue;
            }

            if ($anagrafica->condomini->contains('id', $condominio->id)) {
                $esito['gia'][] = (string) $anagrafica->nome;

                continue;
            }

            try {
                RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->syncWithoutDetaching([$condominio->id]));
                $esito['fatti'][] = (string) $anagrafica->nome;
            } catch (\Throwable $e) {
                Log::error("Errore in blocco (aggiungi condominio {$condominio->id}) sull'anagrafica ID {$anagrafica->id}: " . $e->getMessage());
                $esito['rifiutati']++;
            }
        }

        return $esito;
    }

    /**
     * Il condominio tolto alle persone scelte, solo a chi lì non ha unità in corso (decisione 943) e a chi la scheda della
     * persona lo lascerebbe togliere: la regola del core (`DatiDellaPersonaNeiCondomini::fraseDelCondominioConDati`), che
     * tiene chi ha ancora quote da pagare o crediti da usare, o saldi non ancora in un piano. Chi ha unità resta in
     * `restano`, chi ha quei dati in `con_dati`, ognuno con la sua frase. Le unità passano con un passaggio di proprietà.
     *
     * @param  list<int>  $ids
     * @return array{fatti: list<string>, restano: list<string>, con_dati: list<string>, fuori: list<string>, rifiutati: int}
     */
    public function togli(User $user, array $ids, Condominio $condominio): array
    {
        $this->nelPerimetro($user, $condominio);
        $esito = ['fatti' => [], 'restano' => [], 'con_dati' => [], 'fuori' => [], 'rifiutati' => 0];
        $persone = $this->persone($user, $ids);
        $conUnita = collect($this->unitaInCorso(array_values(array_filter(array_map(fn (?Anagrafica $a) => $a?->id, $persone))), (int) $condominio->id))
            ->pluck('anagrafica_id')
            ->flip();

        foreach ($persone as $anagrafica) {
            if ($anagrafica === null || Gate::forUser($user)->denies('update', $anagrafica)) {
                $esito['rifiutati']++;

                continue;
            }

            if (! $anagrafica->condomini->contains('id', $condominio->id)) {
                $esito['fuori'][] = (string) $anagrafica->nome;

                continue;
            }

            if ($conUnita->has($anagrafica->id)) {
                $esito['restano'][] = (string) $anagrafica->nome;

                continue;
            }

            if (DatiDellaPersonaNeiCondomini::fraseDelCondominioConDati($anagrafica, [(int) $condominio->id]) !== null) {
                $esito['con_dati'][] = (string) $anagrafica->nome;

                continue;
            }

            try {
                RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->detach([$condominio->id]));
                $esito['fatti'][] = (string) $anagrafica->nome;
            } catch (\Throwable $e) {
                Log::error("Errore in blocco (togli condominio {$condominio->id}) sull'anagrafica ID {$anagrafica->id}: " . $e->getMessage());
                $esito['rifiutati']++;
            }
        }

        return $esito;
    }

    /**
     * Le persone scelte da esportare (decisioni 943 e 1466): quelle che chi guarda può aprire, nell'ordine dell'elenco (per nome), con i
     * loro condomini. Le colonne e la regola contro le formule sono di `ColonneAnagrafiche` ed `EsportaElenco`.
     *
     * @param  list<int>  $ids
     * @return \Illuminate\Support\Collection<int, Anagrafica>
     */
    public function personeDaEsportare(User $user, array $ids): \Illuminate\Support\Collection
    {
        return collect($this->persone($user, $ids))
            ->filter(fn (?Anagrafica $a) => $a !== null && Gate::forUser($user)->allows('view', $a))
            ->sortBy(fn (Anagrafica $a) => mb_strtolower((string) $a->nome))
            ->values();
    }

    /**
     * Le persone scelte nel perimetro di chi guarda, nell'ordine degli `ids`; `null` dove l'id non c'è o è fuori.
     *
     * @param  list<int>  $ids
     * @return list<Anagrafica|null>
     */
    private function persone(User $user, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $trovate = $this->card->baseVisibile($this->card->condominiVisibili($user))
            ->with('condomini:id,nome')
            ->whereIn('anagrafiche.id', $ids)
            ->get()
            ->keyBy('id');

        return array_map(fn (int $id) => $trovate->get($id), $ids);
    }

    private function nelPerimetro(User $user, Condominio $condominio): void
    {
        $visibili = $this->card->condominiVisibili($user);
        if ($visibili !== null && ! in_array((int) $condominio->id, $visibili, true)) {
            throw new AuthorizationException();
        }
    }
}
