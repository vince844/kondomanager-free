<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Immobile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use App\Traits\ContaNelGesto;

/**
 * Quanto un'unità immobiliare ha GIÀ VERSATO verso una spesa o un fondo.
 *
 * È il ledger che permette al motore di riparto di chiedere solo il residuo:
 * senza di esso una fattura da €1.100 su un'opera già coperta per €1.000 verrebbe
 * ripartita per intero, richiedendo una seconda volta denaro già incassato.
 *
 * @see docs/fondo_accantonato_e_quadratura_sp.md §4
 */
class ContributoVersato extends Model
{
    use ContaNelGesto;

    protected $table = 'contributi_versati';

    protected $fillable = [
        'condominio_id',
        'target_type',
        'target_id',
        'immobile_id',
        'anagrafica_id',
        'esercizio_id',
        'importo_cents',
        'data_versamento',
        'a_chi',
        'nota',
        'natura',
        'origine',
        'descrizione',
        'liquidita_stato',
        'cassa_id',
    ];

    protected $casts = [
        'importo_cents' => 'integer',
        'esercizio_id'  => 'integer',
        'data_versamento' => 'date',
    ];

    /**
     * Il già versato che vale nei piani di un esercizio si divide fra tutti i piani della voce, di ogni esercizio: c'è almeno una riga senza
     * esercizio (decisione 183.1, «vuoto vuol dire tutti i piani della voce», il fondo lavori su più anni).
     */
    public const AMBITO_TUTTI_GLI_ESERCIZI = 'tutti';

    /** Il già versato che vale nei piani di un esercizio è tutto di quell'esercizio: si divide fra i soli piani di quell'esercizio. */
    public const AMBITO_ESERCIZIO = 'esercizio';

    /** Vincolo di destinazione deliberato (fondo speciale art. 1135, riserva). */
    public const NATURA_FONDO_VINCOLATO = 'fondo_vincolato';

    /** Riscosso e non speso, senza vincolo: conguagliabile. */
    public const NATURA_AVANZO = 'avanzo';

    /** I soldi sono ancora fermi: portati a giornale su una cassa/fondo esistente. */
    public const LIQUIDITA_REGISTRATA_IN_CASSA = 'registrata_in_cassa';

    /** I soldi sono già usciti come acconto al fornitore, prima di Kondomanager. */
    public const LIQUIDITA_GIA_SPESO_ACCONTO = 'gia_speso_acconto';

    /**
     * I soldi ci sono, sono in banca, **e il saldo di apertura della cassa li comprende già**.
     *
     * ⚠️ **Perché serviva un terzo stato, e non bastava un avviso.** Con i due soli stati
     * precedenti, chi apriva la cassa con il saldo dell'estratto conto — che è l'ordine di
     * lavoro corretto, ed è quello che la guida raccomanda — e poi dichiarava il già versato
     * come «ancora fermi» si ritrovava quei soldi contati **due volte**: una dentro l'apertura,
     * una nell'accantonamento. Misurato sul caso di prova: cassa a giornale € 5.000,00 contro
     * € 3.000,00 di estratto conto reale.
     *
     * Il sistema non può indovinare quale dei due ordini l'utente abbia seguito, ed entrambi
     * sono legittimi: se il già versato si dichiara **prima** di aprire la cassa, accreditare è
     * giusto. Questo stato dice esattamente l'altro caso, e **non produce alcuna scrittura**:
     * il vincolo resta registrato per il riparto, la liquidità è già a giornale da altrove.
     */
    public const LIQUIDITA_GIA_IN_APERTURA = 'gia_in_apertura';

    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }

    public function cassa(): BelongsTo
    {
        return $this->belongsTo(Cassa::class);
    }

    public function immobile(): BelongsTo
    {
        return $this->belongsTo(Immobile::class);
    }

    public function anagrafica(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class);
    }

    /**
     * Decisioni 1144 e 1139 (1.13.0-beta.2): l'indice unico è voce, unità, persona ed esercizio, e un NULL non collide in un UNIQUE. Le righe di
     * una persona per «Tutti gli esercizi» (esercizio vuoto) le protegge questo controllo, come prima le proteggeva l'indice: una riga «Tutti» è l'unica
     * della voce per quell'unità e quella persona, e una riga di un esercizio non sta accanto a una «Tutti», che vale anche lì. La pagina lo dice prima,
     * con la strada (`ContributoVersatoController::update`); qui è il fondo, per ogni scrittura. Le righe dell'unità senza persona restano del controller,
     * come dalla 1.11.0-beta.31 (lo schema non le ha mai distinte). Conta solo una riga nuova o una che cambia voce, unità, persona o esercizio: le righe già
     * salvate non si rileggono.
     */
    protected static function booted(): void
    {
        static::saving(function (self $versato): void {
            if ($versato->anagrafica_id === null
                || ($versato->exists && ! $versato->isDirty(['target_type', 'target_id', 'immobile_id', 'anagrafica_id', 'esercizio_id']))) {
                return;
            }
            $accanto = static::query()->where('target_type', $versato->target_type)->where('target_id', $versato->target_id)
                ->where('immobile_id', $versato->immobile_id)->where('anagrafica_id', $versato->anagrafica_id)
                ->when($versato->exists, fn (Builder $q) => $q->whereKeyNot($versato->getKey()))
                ->when($versato->esercizio_id !== null, fn (Builder $q) => $q->whereNull('esercizio_id'))
                ->exists();
            if ($accanto) {
                throw \Illuminate\Validation\ValidationException::withMessages(['gia_versato' => $versato->esercizio_id === null
                    ? 'Su questa voce e su questa unità c\'è già un versato di questa persona: una riga per «Tutti gli esercizi» è l\'unica. Correggi quella, o toglila prima.'
                    : 'Su questa voce e su questa unità c\'è già un versato di questa persona per «Tutti gli esercizi», che vale anche qui: correggi quello, o toglilo prima.']);
            }
        });
    }

    /** L'esercizio per cui vale (Coda 438): nullo, vale per tutti i piani della voce. */
    public function esercizio(): BelongsTo
    {
        return $this->belongsTo(Esercizio::class);
    }

    /**
     * Le righe che valgono nei piani di un esercizio (Coda 438, decisione 183.1): quelle di quell'esercizio e quelle senza esercizio, che valgono in
     * tutti i piani della voce: una riga «del 2026» vale solo nei piani del 2026. L'esercizio è quello che il programma legge per il piano (il salvato o
     * il dedotto, `CompetenzaDelPiano::esercizioDelPiano`); nullo, cioè un piano che non ha un esercizio nemmeno dedotto (la gestione senza esercizi), dà
     * le sole righe senza esercizio.
     */
    public function scopeValeNellEsercizio(Builder $query, ?int $esercizioId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('esercizio_id')
            ->when($esercizioId !== null, fn (Builder $q2) => $q2->orWhere('esercizio_id', $esercizioId)));
    }

    /**
     * Fra quali piani si divide il già versato di una voce che vale nei piani di un esercizio: `null` se nessuno vale lì; `AMBITO_TUTTI_GLI_ESERCIZI`
     * se c'è una riga senza esercizio (si divide fra tutti i piani della voce, di ogni esercizio: la guardia del motore conta tutti i piani e tutte
     * le fatture della voce); `AMBITO_ESERCIZIO` se sono tutte righe di quell'esercizio (contano i soli piani e le sole fatture di quell'esercizio).
     */
    public static function ambitoNellEsercizio(int $contoId, ?int $esercizioId): ?string
    {
        $righe = static::query()->where('target_type', Conto::class)->where('target_id', $contoId)->valeNellEsercizio($esercizioId);
        if (! (clone $righe)->exists()) {
            return null;
        }

        return (clone $righe)->whereNull('esercizio_id')->exists() ? self::AMBITO_TUTTI_GLI_ESERCIZI : self::AMBITO_ESERCIZIO;
    }

    /**
     * Totale già versato per ciascuna unità verso un target (voce di spesa o gestione).
     *
     * È la lettura **per unità** che il motore usa quando la riga non dice chi ha versato
     * (`anagrafica_id` nullo, com'è per tutto ciò che la pagina dei contributi ha registrato fin qui).
     *
     * @return Collection<int,int> mappa immobile_id => centesimi già versati
     */
    public static function perImmobile(string $targetType, int $targetId): Collection
    {
        return static::query()
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->selectRaw('immobile_id, SUM(importo_cents) as totale')
            ->groupBy('immobile_id')
            ->pluck('totale', 'immobile_id')
            ->map(fn ($v) => (int) $v);
    }

    /**
     * Il già versato verso un target, per unità **e per persona** (decisione 17 del progetto
     * `docs/subentro_e_competenza_temporale.md`, 1.11.0-beta.31).
     *
     * Chi ha versato lo dice `anagrafica_id`: dove c'è, la copertura sconta la quota **di quella
     * persona** — il venditore che ha anticipato € 500 per i lavori non regala lo sconto all'acquirente,
     * si regolano fra loro «per quanto pagato, salvo diverso accordo» (Cass. 11199/2021) — e dove manca
     * (le righe storiche, scritte per unità) resta della unità, come prima. La chiave nulla raccoglie
     * queste ultime.
     *
     * Solo le righe che valgono nei piani dell'esercizio dato (Coda 438, `valeNellEsercizio`): chi legge il già versato per un piano passa
     * l'esercizio del piano.
     *
     * @return array<int, array<int|string, int>> immobile_id => [anagrafica_id|'' => centesimi]
     */
    public static function perImmobileESoggetto(string $targetType, int $targetId, ?int $esercizioId): array
    {
        $righe = static::query()
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->valeNellEsercizio($esercizioId)
            ->selectRaw('immobile_id, anagrafica_id, data_versamento, a_chi, SUM(importo_cents) as totale')
            ->groupBy('immobile_id', 'anagrafica_id', 'data_versamento', 'a_chi')
            ->get();

        // Il versamento senza persona con il giorno va a chi era titolare quel giorno (`aChiVa`): il motore e chi legge per lui lo vedono a suo nome.
        $out = [];
        foreach ($righe as $r) {
            foreach (self::aChiVa((int) $r->totale, $r->anagrafica_id === null ? null : (int) $r->anagrafica_id, $r->data_versamento, (int) $r->immobile_id,
                $targetType === Conto::class ? $targetId : null, $r->a_chi, $esercizioId) as $chi => $cents) {
                $out[(int) $r->immobile_id][$chi] = ($out[(int) $r->immobile_id][$chi] ?? 0) + $cents;
            }
        }

        return $out;
    }

    /** I ruoli di diritto reale: chi può avere versato per l'unità. L'inquilino no. */
    public const RUOLI_DI_CHI_VERSA = ['proprietario', 'nuda_proprietario', 'usufruttuario'];

    /** «Metà per uno»: il versamento senza persona con il giorno si divide per le quote di quel giorno anche fra ruoli diversi. */
    public const A_CHI_QUOTE = 'quote';

    /**
     * A chi va una riga del già versato: alla sua persona se c'è; senza persona e con il giorno, a chi era titolare di diritto reale dell'unità quel
     * giorno, per le quote di quel giorno; senza giorno, o senza un titolare quel giorno, all'unità (chiave `''`), che il motore divide per giorni.
     *
     * Quando quel giorno i titolari hanno ruoli diversi (usufruttuario e nudo proprietario, anche in un'unità mista) e la riga non dice «metà per uno»
     * (`$aChi` nullo), il versamento va a chi paga la voce, come il motore divide la spesa (`perLaVoce`). È l'unico posto che lo decide: il motore,
     * `QuotaDellaChiamata`, il consuntivo per persona e il conguaglio del passaggio passano da qui.
     *
     * @return array<int|string, int> anagrafica_id|'' => centesimi
     */
    public static function aChiVa(int $importo, ?int $anagraficaId, mixed $giorno, int $immobileId, ?int $voceId = null, ?string $aChi = null, ?int $esercizioId = null): array
    {
        if ($anagraficaId !== null) {
            return [$anagraficaId => $importo];
        }
        $giorno = $giorno === null || $giorno === '' ? null : substr($giorno instanceof \DateTimeInterface ? $giorno->format('Y-m-d') : (string) $giorno, 0, 10);
        $righe = $giorno === null ? [] : self::titolariNelGiorno($immobileId, $giorno);
        if ($righe === []) {
            return ['' => $importo];
        }
        if ($aChi !== self::A_CHI_QUOTE && $voceId !== null && self::ruoliDiversi($righe)) {
            $parti = self::perLaVoce($importo, $righe, $voceId, $esercizioId);
            if ($parti !== []) {
                return $parti;
            }
        }

        return array_filter(\App\Helpers\MoneyHelper::ripartisciPerQuote($importo, self::quoteDi($righe)), fn (int $c) => $c !== 0) ?: ['' => $importo];
    }

    /**
     * Quel giorno i titolari hanno ruoli diversi? Il proprietario e il nudo proprietario sono la stessa parte del capitale: insieme a un usufruttuario
     * sì, fra loro soli no. Comproprietari con lo stesso ruolo: no.
     *
     * @param list<object{anagrafica_id:int, tipologia:string, quota:float}> $righe
     */
    public static function ruoliDiversi(array $righe): bool
    {
        return count(array_unique(array_map(fn (object $r) => $r->tipologia === 'usufruttuario' ? 'godimento' : 'capitale', $righe))) > 1;
    }

    /**
     * Il versamento come il motore divide la voce quel giorno: le percentuali della voce per ruolo (una tabella senza percentuali vale «Proprietario
     * 100 %», `RuoloDellaVoce::percentuali`), ogni ruolo al primo della sua catena che c'è (`RuoloAnagraficaImmobile::catenaRiparto`), insieme al suo
     * gemello nell'unità mista quando le loro quote fanno 100 (`gemelloNellUnita`), e fra più persone per le quote. Vuoto se la voce non ha tabelle.
     *
     * @param list<object{anagrafica_id:int, tipologia:string, quota:float}> $righe
     * @return array<int, int>
     */
    private static function perLaVoce(int $importo, array $righe, int $voceId, ?int $esercizioId = null): array
    {
        // Le percentuali della voce nell'esercizio dato (Coda 956): se quell'anno è fotografato, quelle di allora; il già versato di un anno terminato
        // si divide come quell'anno, non come la voce di oggi. Senza esercizio, o senza fotografia, quelle di oggi.
        $millesimi = null;
        if ($esercizioId !== null) {
            $gestione = \Illuminate\Support\Facades\DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->where('conti.id', $voceId)->value('piani_conti.gestione_id');
            $millesimi = \App\Services\Gestionale\MillesimiDellEsercizio::per($esercizioId, $gestione === null ? null : (int) $gestione);
        }
        $percentuali = \App\Services\Riparto\RuoloDellaVoce::percentuali($voceId, $millesimi);
        if ($percentuali === []) {
            return [];
        }
        $out = [];
        foreach (\App\Helpers\MoneyHelper::ripartisciPerQuote($importo, $percentuali) as $soggetto => $parte) {
            if ($parte === 0) {
                continue;
            }
            $di = [];
            foreach (\App\Enums\RuoloAnagraficaImmobile::catenaRiparto((string) $soggetto) as $ruolo) {
                $di = array_values(array_filter($righe, fn (object $r) => $r->tipologia === $ruolo->value));
                if ($di !== []) {
                    $gemello = \App\Enums\RuoloAnagraficaImmobile::gemelloNellUnita($ruolo->value);
                    $conGemello = $gemello === null ? [] : [...$di, ...array_values(array_filter($righe, fn (object $r) => $r->tipologia === $gemello->value))];
                    if (count($conGemello) > count($di) && abs(array_sum(array_map(fn (object $r) => $r->quota, $conGemello)) - 100.0) < 0.01) {
                        $di = $conGemello;
                    }
                    break;
                }
            }
            if ($di === []) {
                return [];
            }
            foreach (\App\Helpers\MoneyHelper::ripartisciPerQuote($parte, self::quoteDi($di)) as $chi => $cents) {
                $out[$chi] = ($out[$chi] ?? 0) + $cents;
            }
        }

        return array_filter($out, fn (int $c) => $c !== 0);
    }

    /**
     * @param list<object{anagrafica_id:int, tipologia:string, quota:float}> $righe
     * @return array<int, float> anagrafica_id => quota (le righe della stessa persona si sommano; tutte a zero: parti uguali)
     */
    private static function quoteDi(array $righe): array
    {
        $quote = [];
        foreach ($righe as $r) {
            $quote[$r->anagrafica_id] = ($quote[$r->anagrafica_id] ?? 0.0) + $r->quota;
        }
        if ($quote !== [] && array_sum($quote) <= 0) {
            $quote = array_map(fn () => 1.0, $quote);
        }

        return $quote;
    }

    /**
     * Chi era titolare di diritto reale dell'unità quel giorno, con la sua quota (le righe della stessa persona si sommano): la regola di chi è
     * titolare è di `RisolutoreTitolari`, la stessa del motore. Vuoto: nessuno quel giorno.
     *
     * @return array<int, float> anagrafica_id => quota
     */
    public static function chiNelGiorno(int $immobileId, string $giorno): array
    {
        return self::quoteDi(self::titolariNelGiorno($immobileId, $giorno));
    }

    /**
     * Le righe dei titolari di diritto reale dell'unità quel giorno, con il ruolo e la quota (una quota mancante vale 100, una negativa 0).
     *
     * @return list<object{anagrafica_id:int, tipologia:string, quota:float}>
     */
    public static function titolariNelGiorno(int $immobileId, string $giorno): array
    {
        return app(\App\Services\Riparto\RisolutoreTitolari::class)
            ->vincolaQuery(\Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('immobile_id', $immobileId)->whereIn('tipologia', self::RUOLI_DI_CHI_VERSA),
                \App\Support\PeriodoCompetenza::puntuale($giorno))
            ->orderBy('anagrafica_id')->get(['anagrafica_id', 'tipologia', 'quota'])
            ->map(fn ($r) => (object) ['anagrafica_id' => (int) $r->anagrafica_id, 'tipologia' => (string) $r->tipologia, 'quota' => max(0.0, (float) ($r->quota ?? 100))])
            ->values()->all();
    }
}
