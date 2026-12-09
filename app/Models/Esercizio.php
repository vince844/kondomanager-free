<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Traits\RisolveIFigliDelleRotte;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\RegistraLeModifiche;

class Esercizio extends Model
{
    use RegistraLeModifiche;

    use RisolveIFigliDelleRotte;

    use HasFactory;

    protected $table = 'esercizi';

    /**
     * I quattro momenti dell'esercizio (decisione 1081), i valori di `esercizi.stato`. **`aperto` è «in corso»**: il nome nel database resta quello di prima,
     * perché lo leggono `apertoPiuRecente` e decine di file (cascata T-03); a video è «In corso». Terminato: il periodo è finito e il rendiconto non è
     * approvato, riceve ancora ciò che è datato nel suo periodo. Approvato e bloccato: non si scrive più, una rettifica va nell'anno in corso (decisione 1096).
     * Nella 1.13.0-beta.2 approvato e bloccato nascono solo dai dati di prima (un «chiuso» a mano diventa terminato o bloccato, decisione 1118), ma ogni
     * guardia li tratta già tutti e due (decisione 1112). Un terminato non sta mai prima di un approvato o di un bloccato (decisione 1120): per questo
     * «scrivibile» è in corso o terminato, senza eccezioni. Fuori da questo modello nessuno confronta lo stato con una stringa: si usano i predicati qui sotto.
     */
    public const IN_CORSO = 'aperto';

    public const TERMINATO = 'terminato';

    public const APPROVATO = 'approvato';

    public const BLOCCATO = 'bloccato';

    /** I momenti in cui l'esercizio riceve registrazioni: in corso e terminato. */
    public const SCRIVIBILI = [self::IN_CORSO, self::TERMINATO];

    /** I momenti in cui l'esercizio non riceve più niente: approvato e bloccato. */
    public const CHIUSI_ALLA_SCRITTURA = [self::APPROVATO, self::BLOCCATO];

    protected $fillable = [
        'condominio_id',
        'nome',
        'descrizione',
        'data_inizio',
        'data_fine',
        'stato',
        'note', 
    ];

    protected $casts = [
        'data_inizio' => 'date',
        'data_fine'   => 'date',
    ];

    public function condominio()
    {
        return $this->belongsTo(Condominio::class);
    }

    public function gestioni()
    {
        return $this->belongsToMany(Gestione::class, 'esercizio_gestione')
            ->withPivot(['attiva', 'data_inizio', 'data_fine'])
            ->withTimestamps();
    }

    /**
     * I piani dei conti di questo esercizio.
     *
     * ⚠️ **Non è un `hasMany`, e non per scelta stilistica:** `piani_conti` non ha `esercizio_id`.
     * Il legame passa dalle gestioni — `piani_conti.gestione_id`, e `esercizi` ↔ `gestioni` è a sua
     * volta molti-a-molti attraverso il pivot `esercizio_gestione`. Sono due salti, e nessuna delle
     * relazioni di serie li fa entrambi.
     *
     * Si usa quindi un `belongsToMany` sul pivot in cui la **chiave del figlio non è `id`** ma
     * `gestione_id`: la giunzione diventa `esercizio_gestione.gestione_id = piani_conti.gestione_id`,
     * che è esattamente il legame vero. Verificato il 22/08/2026 sui dati reali: l'esercizio 29
     * restituisce 1 piano dei conti su 4 in archivio.
     *
     * Serve allo scoped binding di `/esercizi/{esercizio}/piani-conti/{pianoConto}`: senza, quella
     * rotta accetterebbe il piano dei conti di un altro condominio.
     */
    public function pianiConti(): BelongsToMany
    {
        return $this->belongsToMany(
            PianoConto::class, 'esercizio_gestione', 'esercizio_id', 'gestione_id', 'id', 'gestione_id'
        );
    }

    /** I piani rate di questo esercizio. Stesso doppio salto di `pianiConti()`, stesso perché. */
    public function pianiRate(): BelongsToMany
    {
        return $this->belongsToMany(
            PianoRate::class, 'esercizio_gestione', 'esercizio_id', 'gestione_id', 'id', 'gestione_id'
        );
    }

    /**
     * I conti contabili del condominio di questo esercizio — cioè i conti su cui il mastrino
     * (D21) si apre da `/esercizi/{esercizio}/conti/{contoContabile}/movimenti`.
     *
     * Il piano contabile è per condominio, non per esercizio: la relazione lega i due per
     * `condominio_id`, che è esattamente il vincolo che lo scoped binding deve far valere —
     * il conto di un altro condominio non si apre da qui, e risponde 404 senza una guardia
     * scritta a mano nel controller.
     */
    public function contiContabili(): HasMany
    {
        return $this->hasMany(ContoContabile::class, 'condominio_id', 'condominio_id');
    }

    /**
     * L'esercizio aperto del condominio: con più d'uno aperto, **il più recente** (la data di inizio più tarda; a pari data, l'ultimo scritto).
     * È la regola sola del prodotto per «l'esercizio aperto» (Coda 646, decisione 707 (4)): `HasEsercizio::esercizioApertoPiuRecente()` la
     * chiama, e qui la trova chi non usa quel trait (le azioni, i servizi, i controller fuori dal gestionale), senza chiamare un metodo statico
     * sul trait.
     */
    public static function apertoPiuRecente(int $condominioId): ?self
    {
        return self::query()
            ->where('condominio_id', $condominioId)
            ->where('stato', 'aperto')
            ->orderByDesc('data_inizio')
            ->orderByDesc('id')
            ->first();
    }

    /** L'esercizio in corso: al più uno per condominio (decisioni 1081, 1093); rate, Wallet, saldi nuovi ed emissioni stanno solo qui. */
    public function inCorso(): bool
    {
        return $this->stato === self::IN_CORSO;
    }

    /** Il periodo è finito e il rendiconto non è approvato: riceve ancora ciò che è datato nel suo periodo (decisione 1081). */
    public function terminato(): bool
    {
        return $this->stato === self::TERMINATO;
    }

    /** Riceve registrazioni: in corso o terminato. */
    public function scrivibile(): bool
    {
        return self::statoScrivibile($this->stato);
    }

    /** Non riceve più niente: approvato o bloccato (decisioni 1096, 1112). È la domanda delle guardie che fino alla 1.13.0-beta.1 confrontavano lo stato con «chiuso». */
    public function chiusoAllaScrittura(): bool
    {
        return self::statoChiusoAllaScrittura($this->stato);
    }

    /** Lo stesso predicato per uno stato letto con una query (`DB::table('esercizi')->value('stato')`, una colonna di una join). */
    public static function statoScrivibile(?string $stato): bool
    {
        return in_array($stato, self::SCRIVIBILI, true);
    }

    /**
     * Lo stesso predicato per uno stato letto con una query; `null` (nessun esercizio) non è chiuso. Chiuso è ogni stato che non è scrivibile, non solo
     * approvato e bloccato: un `chiuso` rimasto (il codice che gira prima della migrazione dei quattro momenti, o una migrazione fermata a metà) resta
     * chiuso come era, invece di tornare scrivibile senza dirlo (scettico della tappa 1, M7).
     */
    public static function statoChiusoAllaScrittura(?string $stato): bool
    {
        return $stato !== null && ! in_array($stato, self::SCRIVIBILI, true);
    }

    /** Lo stato come lo dicono le frasi: «in corso», «terminato», «approvato», «bloccato» (un `chiuso` rimasto resta «chiuso»). */
    public static function statoInParole(?string $stato): string
    {
        return $stato === self::IN_CORSO ? 'in corso' : (string) $stato;
    }

    /** Il nome e lo stato, per le frasi: «Esercizio 2026», bloccato. */
    public function nomeEStato(): string
    {
        return '«' . $this->nome . '», ' . self::statoInParole($this->stato);
    }

    /**
     * L'esercizio approvato o bloccato del condominio che contiene il giorno, estremi compresi, se c'è (1.13.0-beta.2, tappa 2, parte B): la domanda dei
     * punti che riscrivono qualcosa di un periodo che non cambia più (la titolarità, decisione 1130; i saldi e i piani, 1105 e 1117). Le date si
     * confrontano in PHP, come in `EsercizioDellaData`: su SQLite una data scritta con l'ora confrontata come testo sarebbe dopo.
     */
    public static function chiusoAllaData(int $condominioId, string|\DateTimeInterface|null $giorno): ?self
    {
        if ($giorno === null || $giorno === '') {
            return null;
        }
        $g = $giorno instanceof \DateTimeInterface ? $giorno->format('Y-m-d') : substr((string) $giorno, 0, 10);

        return self::query()->where('condominio_id', $condominioId)->whereNotIn('stato', self::SCRIVIBILI)->get()
            ->filter(fn (self $e) => $e->data_inizio->toDateString() <= $g && $g <= $e->data_fine->toDateString())
            ->sortBy(fn (self $e) => $e->data_inizio->toDateString())->first();
    }

    /**
     * Le rotte annidate sotto questo modello, e la relazione che porta a ciascun figlio.
     *
     * Vedi il blocco in testa a `App\Traits\RisolveIFigliDelleRotte` per il perché serve: Laravel
     * deriverebbe il nome con una pluralizzazione inglese, e su nomi italiani sbaglia sempre.
     *
     * @return array<string, string>
     */
    protected function relazioniDeiFigliNelleRotte(): array
    {
        return [
            'gestione'   => 'gestioni',
            'pianoConto' => 'pianiConti',
            'pianoRate'  => 'pianiRate',
            'contoContabile' => 'contiContabili',
        ];
    }

}
