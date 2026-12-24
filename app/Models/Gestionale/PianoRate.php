<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Traits\RisolveIFigliDelleRotte;
use App\Enums\EventoTipo;
use App\Enums\StatoPianoRate;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestione;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Database\Factories\Gestionale\PianoRateFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Traits\RegistraLeModifiche;

/**
 * Modello PianoRate
 * * Rappresenta un piano di ripartizione e incasso delle spese (Rate) 
 * per una specifica Gestione (ordinaria o straordinaria) del Condominio.
 * Gestisce il flusso di approvazione legale e l'audit trail delle delibere.
 */
class PianoRate extends Model
{
    use RegistraLeModifiche;

    use RisolveIFigliDelleRotte;

    use HasFactory;

    protected $table = 'piani_rate';

    /**
     * I passaggi che hanno preso il piano, calcolati una volta sola dentro `conIPassaggiCalcolati()`; null fuori. Non è una cache
     * dell'istanza: chi emette rilegge lo stato dello stesso piano prima e dopo le scritture, e deve vederlo cambiare.
     *
     * @var list<Subentro>|null
     */
    private ?array $passaggiDelConguaglio = null;

    protected $fillable = [
        'gestione_id',
        'esercizio_id',
        'condominio_id',
        'nome',
        'descrizione',
        'metodo_distribuzione',
        'applica_saldi',
        'saldi_config',
        'numero_rate',
        'regole_rate',
        'giorno_scadenza',
        'data_prima_scadenza',
        'attivo',
        'note',
        'nota_scoperti',
        // `quote_non_assegnate` (Coda 414) non è qui di proposito: la scrive solo la generazione (`GeneratePianoRateAction`), mai una richiesta.
        'stato',
        // --- CAMPI DELIBERA E AUDIT ---
        'data_delibera_assemblea',
        'numero_verbale',
        'nota_approvazione',
        'approvato_da_user_id',
        'approvato_il',
        // --- FEATURE 2: PIANI STRAORDINARI ---
        'tipo',
        'tipo_autorizzazione',
        'motivazione_autorizzazione',
        // Coda 688: «Lavori ordinati il …», il giorno dei lavori urgenti su una gestione straordinaria (`GiornoDellUrgenza`).
        'giorno_dei_lavori',
    ];

    protected $casts = [
        'regole_rate' => 'array',
        'stato'                   => StatoPianoRate::class,
        // NULL = «parte dall'inizio della gestione, o dell'esercizio se viene dopo»: `dataPartenzaCalendario()`.
        'data_prima_scadenza'     => 'date',
        'data_delibera_assemblea' => 'date',      // Cast automatico a Carbon per formattazione agevole
        'giorno_dei_lavori'       => 'date',
        'approvato_il'            => 'datetime',  // Cast automatico a Carbon con orario
        'attivo'                  => 'boolean',
        // NULL = piani antecedenti alla beta.32, dove la scelta non veniva persistita.
        'applica_saldi'           => 'boolean',
        // Riparto manuale dei saldi solidali (Art. 63) deciso alla creazione.
        'saldi_config'            => 'array',
        // Coda 414: `{voci: [...], scarto_cents, registrate_il, registrate_da}`, o NULL se l'ultima generazione non aveva quote non
        // assegnate (o se il piano è stato generato prima della 1.11.0-beta.59).
        'quote_non_assegnate'     => 'array',
    ];

    /*
    |--------------------------------------------------------------------------
    | IL PIANO DEGLI ADDEBITI
    |--------------------------------------------------------------------------
    */

    /**
     * La natura del piano degli addebiti a singole persone (`piani_rate.natura`): uno per gestione ed esercizio, nato «approvato» senza delibera,
     * con una rata per addebito e una quota sola per rata. La colonna la scrive solo chi registra il primo addebito
     * ({@see \App\Services\Gestionale\Addebiti\AddebitiIndividuali}); i piani del riparto la hanno vuota.
     */
    public const NATURA_ADDEBITI = 'addebiti';

    /** Il piano degli addebiti non si genera, non si ricalcola, non si approva e non si modifica: la frase dei rifiuti. */
    public const FRASE_DEGLI_ADDEBITI = 'è il piano degli addebiti a singole persone: non si genera, non si ricalcola, non si approva e non si modifica. '
        . 'Ogni addebito si annulla dall\'estratto conto della persona.';

    public function eDegliAddebiti(): bool
    {
        return $this->natura === self::NATURA_ADDEBITI;
    }

    /**
     * Un piano di soli saldi iniziali: nessuna voce, i saldi che tiene, e le sue quote non chiedono altro che i saldi. Non è un piano «senza voci»: le voci non le
     * ha mai avute, non le prende, e non si ricalcola prima di crearne un altro. La sua rata chiede i saldi.
     */
    public function eDiSoliSaldi(): bool
    {
        if (\Illuminate\Support\Facades\DB::table('piano_rate_capitoli')->where('piano_rate_id', $this->id)->exists()
            || ! \App\Models\Saldo::query()->where('piano_rate_id', $this->id)->exists()) {
            return false;
        }
        $chiesto = (int) \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $this->id)
            ->sum('rate_quote.importo');

        return $chiesto === (int) \App\Models\Saldo::query()->where('piano_rate_id', $this->id)->sum('saldo_iniziale');
    }

    /**
     * Il nome di un addebito a una persona sola nelle stampe e negli elenchi: la sua causale con «— addebito». Il numero della rata nel piano degli addebiti
     * («Rata n.1», «rata 2») si confonderebbe con le rate del preventivo.
     */
    public static function nomeDellAddebito(string $causale): string
    {
        return trim($causale) . ' — addebito';
    }

    /**
     * Le causali degli addebiti fra le rate date: id della rata => causale. Le rate dei piani del riparto, e gli addebiti senza causale, non ci sono.
     *
     * @param  iterable<int|string|null>  $rateIds
     * @return array<int, string>
     */
    public static function causaliDegliAddebiti(iterable $rateIds): array
    {
        $ids = collect($rateIds)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('piani_rate.natura', self::NATURA_ADDEBITI)->whereIn('rate.id', $ids)->whereNotNull('rate.descrizione')->where('rate.descrizione', '!=', '')
            ->pluck('rate.descrizione', 'rate.id')->mapWithKeys(fn ($d, $id) => [(int) $id => (string) $d])->all();
    }

    /** Il rifiuto di un'azione che il piano degli addebiti non ammette, con il nome del piano; null per i piani del riparto. */
    public function rifiutoDegliAddebiti(): ?string
    {
        return $this->eDegliAddebiti() ? '«' . $this->nome . '» ' . self::FRASE_DEGLI_ADDEBITI : null;
    }

    /** I piani del riparto: senza il piano degli addebiti. */
    public function scopeDelRiparto($query)
    {
        return $query->where(fn ($q) => $q->whereNull($q->qualifyColumn('natura'))->orWhere($q->qualifyColumn('natura'), '!=', self::NATURA_ADDEBITI));
    }

    /**
     * Le rate del piano chiedono le voci dei suoi capitoli? Quelle di un piano straordinario no: chiedono le fatture collegate. Una voce rimasta fra i suoi
     * capitoli («Sincronizza» ce la metteva fino alla 1.13.0-beta.6) non la chiede nessuno, quindi è libera per gli altri piani dovunque si guardi: nella
     * copertura, nel selettore, in «Ricalcola», in «lascia vuoto». Il blocco dell'importo della voce (`Conto::pianiCheBloccanoLaVoce`) la tiene ancora.
     */
    public function chiedeLeVoci(): bool
    {
        return $this->tipo !== 'straordinario';
    }

    /** I piani le cui rate chiedono le voci dei loro capitoli: la regola di `chiedeLeVoci()`, per le letture nel database. */
    public function scopeCheChiedonoLeVoci($query)
    {
        return $query->where($query->qualifyColumn('tipo'), '!=', 'straordinario');
    }

    /** I piani degli addebiti. */
    public function scopeDegliAddebiti($query)
    {
        return $query->where($query->qualifyColumn('natura'), self::NATURA_ADDEBITI);
    }

    /*
    |--------------------------------------------------------------------------
    | SOGLIA DI IMMUTABILITÀ
    |--------------------------------------------------------------------------
    */

    /**
     * Il piano ha movimenti di denaro su almeno una quota: incassi, ma anche crediti già usati in
     * compensazione o rimborsati.
     *
     * Fino alla 1.11.0-beta.31 il filtro era `importo_pagato > 0`: una quota a credito consumata da uno
     * `storno_credito` o da un rimborso ha `importo_pagato` **negativo** e passava — il piano risultava
     * ricalcolabile, «Ricalcola» cancellava le quote (e la pivot in cascata) e il credito rinasceva intero
     * con il denaro già uscito o già compensato (B2, S6). La pivot `quota_scrittura` è la sola verità:
     * qualunque importo diverso da zero è un fatto contabile che il piano non può più riscrivere.
     */
    public function haIncassiRegistrati(): bool
    {
        return $this->rate()
            ->whereHas('rateQuote', fn ($q) => $q->where('importo_pagato', '!=', 0))
            ->exists();
    }

    /**
     * Almeno una quota è stata emessa in contabilità, cioè ha una scrittura collegata.
     */
    public function haRateEmesse(): bool
    {
        return $this->rate()
            ->whereHas('rateQuote', fn ($q) => $q->whereNotNull('scrittura_contabile_id'))
            ->exists();
    }

    /**
     * La soglia oltre la quale il piano — e i dati che lo alimentano — non si
     * correggono più, si stornano.
     *
     * Finché è false il sistema è già disposto a distruggere e riscrivere tutte
     * le quote (è quello che fa «Ricalcola»): non ha senso vietare la correzione
     * del saldo che le alimenta. Quando diventa true il numero è uscito dallo
     * studio — è stato emesso a giornale o incassato — e va rettificato, non riscritto.
     *
     * Tre ragioni dalla 1.11.0-beta.42: una quota a giornale, un movimento su una quota (decisione 34.1) e un conguaglio di
     * un passaggio non annullato (decisione 38). Il conguaglio di un passaggio prende questi piani e solo questi, il ricalcolo
     * li rifiuta: ogni quota la sistema uno solo dei due (decisione 21).
     */
    public function eImmutabile(): bool
    {
        return $this->haRateEmesse() || $this->haIncassiRegistrati() || $this->conguagliato();
    }

    /** La frase del piano di un esercizio terminato (decisione 1117). */
    public const FRASE_TERMINATO = 'si incassa e si emette, ma non si cambia';

    /**
     * Perché il piano non si cambia, per il suo esercizio, o null se è dell'in corso (decisione 1117; tabella stato × azione, righe P01–P04, X09):
     * sul piano di un anno terminato restano gli incassi, le emissioni (1100), i solleciti e gli accordi di rientro, che recuperano le rate non pagate;
     * non si cambiano lo stato, i capitoli e le righe, e non si elimina, perché è la base del rendiconto di quell'anno. In un anno approvato o bloccato
     * il piano non si cambia più. La chiedono i punti che cambiano un piano, prima di ogni altra regola.
     */
    public function fraseDellEsercizio(): ?string
    {
        $ragione = $this->ragioneDellEsercizio();

        return $ragione === null ? null : 'Il piano ' . $ragione . '.';
    }

    /**
     * Perché le quote del piano non cambiano: il suo esercizio, o il conguaglio di un'opera che «Approva» ha già portato nel nuovo esercizio contando questo
     * piano (Coda 1038). Eliminarlo, ricalcolarlo o togliergli una voce cambierebbe ciò che ha chiesto, e la differenza non la chiederebbe più nessuno. Lo
     * chiedono i punti che cambiano le quote; lo stato, l'emissione e gli incassi no, perché il piano deve potersi incassare.
     */
    public function fraseDelleQuoteFerme(): ?string
    {
        return self::frase($this->ragioneDelleQuoteFerme());
    }

    /** Solo il conguaglio già portato, non l'esercizio: il piano di un anno terminato si sposta ancora in quello in corso (riga P04). */
    public function fraseDelConguaglioPortato(): ?string
    {
        return self::frase($this->ragioneDelConguaglioPortato());
    }

    /** @param  array{ragione: string, rimedio: ?string}|null  $ragione */
    private static function frase(?array $ragione): ?string
    {
        return $ragione === null ? null : 'Il piano ' . $ragione['ragione'] . '.' . ($ragione['rimedio'] === null ? '' : ' ' . $ragione['rimedio'] . '.');
    }

    /** @return array{ragione: string, rimedio: ?string}|null */
    private function ragioneDelleQuoteFerme(): ?array
    {
        if (($ragione = $this->ragioneDellEsercizio()) !== null) {
            return ['ragione' => $ragione, 'rimedio' => null];
        }

        return $this->ragioneDelConguaglioPortato();
    }

    /** @return array{ragione: string, rimedio: string}|null */
    private function ragioneDelConguaglioPortato(): ?array
    {
        $chiusura = \App\Services\Gestionale\PianiDellOpera::chiLoHaPortato($this);
        if ($chiusura === null) {
            return null;
        }
        $detto = fn (?\App\Models\Esercizio $e, string $come) => $e === null ? ($come === 'nel' ? 'nel nuovo esercizio' : 'dell\'esercizio') : \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($e, $come);

        return ['ragione' => 'è nel conguaglio di «' . $this->gestione?->nome . '» ' . $detto($chiusura->esercizio, 'del') . ', già portato ' . $detto($chiusura->nuovoEsercizio, 'nel') . ': si emette e si incassa, ma le sue quote non cambiano più',
            'rimedio' => 'Per cambiarle annulla prima l\'approvazione ' . $detto($chiusura->esercizio, 'del')];
    }

    /** La stessa ragione senza soggetto, per il pulsante «Ricalcola» della pagina («il piano …»): un piano non in corso non si ricalcola (1122). */
    public function ragioneDellEsercizio(): ?string
    {
        $esercizio = app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($this);
        if ($esercizio === null || $esercizio->inCorso()) {
            return null;
        }

        return 'è dell\'esercizio ' . $esercizio->nomeEStato() . ': ' . ($esercizio->terminato() ? self::FRASE_TERMINATO : 'non si cambia più');
    }

    /**
     * Perché il piano non si riscrive più, una ragione per volta (punto 8 della ripresa del giro di verifica della .42): le frasi
     * dicono la ragione vera, non le tre insieme, e così sono anche una verifica dello stato del piano. `incasso` è un movimento su
     * una quota da pagare (un incasso, anche con la compensazione); `credito` un movimento su una quota a credito (un credito usato
     * o rimborsato).
     *
     * `riporto` (1.13.0-beta.3): una quota che la chiusura dell'esercizio ha portato nel nuovo, distinta dall'incasso.
     *
     * @return list<'scrittura'|'incasso'|'credito'|'riporto'|'conguaglio'>
     */
    public function ragioniDelFermo(): array
    {
        // 1.13.0-beta.3: `importo_pagato` comprende ciò che la chiusura dell'esercizio ha portato nel nuovo (`riportato`): un incasso è quello che resta
        // tolto il riportato, e il riporto è una ragione sua, con la sua frase. Il blocco è lo stesso, le parole no.
        $movimenti = \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate.piano_rate_id', $this->id)->whereRaw('rate_quote.importo_pagato - COALESCE(rate_quote.riportato, 0) != 0');
        $riportate = \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate.piano_rate_id', $this->id)->whereNotNull('rate_quote.chiusura_id');

        return array_values(array_filter([
            $this->haRateEmesse() ? 'scrittura' : null,
            (clone $movimenti)->where('rate_quote.importo', '>=', 0)->exists() ? 'incasso' : null,
            (clone $movimenti)->where('rate_quote.importo', '<', 0)->exists() ? 'credito' : null,
            $riportate->exists() ? 'riporto' : null,
            $this->conguagliato() ? 'conguaglio' : null,
        ]));
    }

    /**
     * «ha già quote a giornale», «ha un incasso su una sua quota», …: le ragioni di `ragioniDelFermo()` in parole, una per voce.
     * `$passaggiAParte` (verifica a video della .42): la ragione del conguaglio dice solo «di questo passaggio» / «di questi
     * passaggi», e i passaggi vanno in elenco subito dopo (`vociDeiPassaggi($this->passaggiDaAnnullare())`); in fila nella stessa
     * frase, con più passaggi, era un blocco. Il conguaglio, se c'è, è sempre l'ultima ragione.
     * `$delGruppo` (Coda 786): gli id dei passaggi gemelli già scritti nella prova dei passaggi registrati insieme.
     *
     * @param list<int> $delGruppo
     * @return list<string>
     */
    public function ragioniInParole(bool $passaggiAParte = false, array $delGruppo = []): array
    {
        return $delGruppo === [] ? $this->ragioniDelleParole($passaggiAParte) : $this->ragioniNelGruppo($passaggiAParte, $delGruppo);
    }

    /**
     * Coda 786 (decisione 705): nella prova a secco dei passaggi registrati insieme il secondo vede il primo già scritto, e il piano risultava «preso nel
     * conguaglio del passaggio Cecilia Angeli → …» come da un passaggio registrato prima. Non lo è: lo scriverà questo stesso atto. I passaggi gemelli
     * (`$delGruppo`, gli id di quelli già scritti nella prova) non fanno parte delle ragioni di prima; se hanno preso il piano, la frase lo dice leggendo il
     * gruppo: «è preso anche nel conguaglio della parte di Cecilia Angeli, qui sopra». Se a tenere fermo il piano prima del gruppo non c'era nessun'altra
     * ragione, resta solo quella: «è preso nel conguaglio della parte di …, qui sopra». Un passaggio vero di prima si nomina come sempre, e il gruppo si
     * aggiunge in coda alla sua ragione.
     *
     * @param list<int> $delGruppo
     * @return list<string>
     */
    private function ragioniNelGruppo(bool $passaggiAParte, array $delGruppo): array
    {
        $tutti = $this->passaggiCheLoHannoConguagliato();
        $isGemello = fn (Subentro $s) => in_array((int) $s->id, $delGruppo, true) || in_array((int) $s->subentro_padre_id, $delGruppo, true);
        $gemelli = array_values(array_filter($tutti, $isGemello));
        if ($gemelli === []) {
            return $this->ragioniDelleParole($passaggiAParte);
        }
        $prima = $this->passaggiDelConguaglio;
        $this->passaggiDelConguaglio = array_values(array_filter($tutti, fn (Subentro $s) => ! $isGemello($s)));
        try {
            $ragioni = $this->ragioniDelleParole($passaggiAParte);
        } finally {
            $this->passaggiDelConguaglio = $prima;
        }
        $nomi = array_values(array_unique(array_map(fn (Subentro $s) => (string) ($s->uscente?->nome ?? ($s->registro['nomi']['uscente'] ?? 'chi esce')), self::senzaPertinenze($gemelli))));
        $parte = (count($nomi) === 1 ? 'della parte di ' : 'delle parti di ') . (count($nomi) === 1 ? $nomi[0] : implode(', ', array_slice($nomi, 0, -1)) . ' e ' . end($nomi)) . ', qui sopra';
        $ultima = $ragioni === [] ? null : $ragioni[count($ragioni) - 1];
        if ($ultima !== null && str_contains($ultima, 'nel conguaglio')) {
            $ragioni[count($ragioni) - 1] = $ultima . ' e anche in quello ' . $parte;
        } elseif ($ultima !== null && str_contains($ultima, 'tenuto fermo')) {
            // Fase 1-bis della beta.14: «è tenuto fermo» non nomina nessun conguaglio, quindi «in quello» non avrebbe a che cosa riferirsi.
            $ragioni[count($ragioni) - 1] = $ultima . ' ed è preso anche nel conguaglio ' . $parte;
        } else {
            $ragioni[] = ($ragioni === [] ? 'è preso' : 'è preso anche') . ' nel conguaglio ' . $parte;
        }

        return $ragioni;
    }

    /** @return list<string> */
    private function ragioniDelleParole(bool $passaggiAParte): array
    {
        // Rilievo R11 della Fase 1-bis della .48: una successione con il conguaglio non scritto non ha preso il piano in nessun conguaglio,
        // lo tiene fermo (le bozze passate all'erede di riferimento). Con un passaggio così fra quelli da annullare, la frase vale per tutti.
        $nonScritti = $this->passaggiNonScritti();

        return array_map(fn (string $r) => match ($r) {
            'scrittura' => 'ha già quote a giornale',
            'incasso' => 'ha un incasso su una sua quota',
            'credito' => 'ha un credito usato o rimborsato su una sua quota',
            'riporto' => $this->fraseDelRiporto(),
            'conguaglio' => match (true) {
                $nonScritti && $passaggiAParte => count($this->passaggiDaAnnullare()) === 1 ? 'è tenuto fermo da questo passaggio' : 'è tenuto fermo da questi passaggi',
                $nonScritti => 'è tenuto fermo ' . (count($c = $this->passaggiDaAnnullare()) === 1 ? ($c[0]->successione() ? 'dalla ' : 'dal passaggio ') : 'dai passaggi ') . self::elencoPassaggi($c),
                default => $passaggiAParte
                ? (count($this->passaggiDaAnnullare()) === 1 ? 'è stato preso nel conguaglio di questo passaggio' : 'è stato preso nel conguaglio di questi passaggi')
                // Rilievo T7 del quarto giro: «nel conguaglio dell'estinzione dell'usufrutto di …», non «del passaggio estinzione»; lo
                // stesso per la successione (1.11.0-beta.44).
                : 'è stato preso nel conguaglio ' . (count($c = $this->passaggiDaAnnullare()) === 1
                    ? ($c[0]->tipo_passaggio === 'usufrutto' && $c[0]->tipologia === 'proprietario' ? 'dell\'' : ($c[0]->successione() ? 'della ' : 'del passaggio '))
                    : 'dei passaggi ') . self::elencoPassaggi($c),
            },
        }, $this->ragioniDelFermo());
    }

    /**
     * La ragione `riporto` in parole (1.13.0-beta.3): «ha una quota portata nel 2027 dalla chiusura dell'esercizio». Non è un incasso: la quota è stata
     * portata nel saldo o nel conguaglio del nuovo esercizio, e si riapre solo annullando l'approvazione.
     */
    public function fraseDelRiporto(): string
    {
        $quota = RataQuote::query()->whereNotNull('chiusura_id')->whereIn('rata_id', $this->rate()->select('rate.id'))->with('chiusura.nuovoEsercizio')->first();
        $dove = $quota?->riportataNel();

        return 'ha una quota portata ' . ($dove !== null ? 'nel ' . $dove : 'nel nuovo esercizio') . ' dalla chiusura dell\'esercizio';
    }

    /** Decisione 72: fra i passaggi che tengono fermo il piano c'è una successione con il conguaglio non scritto (rilievo R11). */
    private function passaggiNonScritti(): bool
    {
        return collect($this->passaggiDaAnnullare())->contains(fn (Subentro $p) => $p->conguaglioNonScritto());
    }

    /** «ha già quote a giornale» / «ha un incasso su una sua quota» / … : le ragioni di `ragioniDelFermo()` in una frase. Null se non è fermo. */
    public function fraseDelFermo(bool $passaggiAParte = false, array $delGruppo = []): ?string
    {
        $parti = $this->ragioniInParole($passaggiAParte, $delGruppo);
        if ($parti === []) {
            return null;
        }
        $ultima = array_pop($parti);

        // «ed è stato preso…», non «e è» (testo T1 del giro di verifica).
        return $parti === [] ? $ultima : implode(', ', $parti) . (str_starts_with($ultima, 'è') ? ' ed ' : ' e ') . $ultima;
    }

    /**
     * Rilievo V9 del giro di verifica: il rimedio di ogni ragione del fermo, in un posto solo per l'emissione, il Wallet e l'incasso.
     * `$inElenco`: per i passi numerati, senza il «poi» che serve solo quando i rimedi stanno in fila nella stessa frase.
     * `$finoAlRicalcolo` (con `$inElenco`): i passi arrivano fino al ricalcolo, e il movimento annullato si registra di nuovo in
     * un passo suo, l'ultimo — in un elenco numerato chi segue i passi si ferma all'ultimo, e il «lo registri di nuovo dopo» fra
     * parentesi nel primo restava indietro (revisione della verifica a video della .42).
     *
     * @return list<string>
     */
    public function rimediDelFermo(bool $inElenco = false, bool $finoAlRicalcolo = false): array
    {
        $ragioni = $this->ragioniDelFermo();
        $poi = $inElenco ? '' : 'poi ';
        $movimento = array_intersect($ragioni, ['incasso', 'credito']) !== [];
        // 1.13.0-beta.3: la quota riportata si riapre solo annullando l'approvazione dell'esercizio: viene prima di ogni altro rimedio.
        $riporto = in_array('riporto', $ragioni, true);

        // Rilievi T6 e W9 del giro sulle correzioni: nell'ordine che funziona — prima i movimenti (un'emissione con incassi non
        // si annulla), poi le emissioni, poi i passaggi, e la nuova registrazione dei passaggi quando non resta nessun'altra
        // ragione; con più passaggi si annullano tutti prima di registrarne di nuovo uno. Rilievo T-B del terzo giro: con un
        // passaggio registrato prima della .42 la guardia dell'annullamento dell'emissione vuole prima il passaggio (decisione
        // 49), e «dall'ultimo» è l'ordine di registrazione (decisione 83.1, 1.11.0-beta.50: prima era quello dello storico, per data).
        $passaggi = in_array('conguaglio', $ragioni, true) ? $this->passaggiDaAnnullare() : [];
        $uno = count($passaggi) === 1;
        $diPrima = $passaggi !== [] && in_array('scrittura', $ragioni, true) && collect($passaggi)->contains(fn (Subentro $s) => ! self::haIPianiPresi($s));
        $annullaPassaggi = $uno
            ? 'annulla quel passaggio dallo storico della sua unità («Passaggi registrati», dall\'ultimo)'
            : 'annulla tutti quei passaggi, ognuno dallo storico della sua unità («Passaggi registrati», dall\'ultimo)';
        $registraDiNuovo = $uno ? 'registralo di nuovo' : 'registrali di nuovo, quando sono annullati tutti';
        $fuori = $passaggi !== [] && ($f = $this->fraseRegolatoFuori()) !== null ? ' — ' . lcfirst(rtrim($f, '.')) : '';
        $emissioni = in_array('scrittura', $ragioni, true) ? 'annulla le emissioni dalla pagina del piano, se non hanno incassi' : null;

        // Rilievo T1 del quarto giro: con un passaggio di prima l'ordine che passa è uno solo — le emissioni venute dopo il passaggio
        // (l'annullamento del passaggio le vuole annullate), poi il passaggio, poi le altre emissioni (la guardia della 49 le
        // rifiuta finché il passaggio c'è), poi la nuova registrazione.
        return array_values(array_filter([
            $riporto ? 'annulla l\'approvazione dell\'esercizio, o rifai le scelte della chiusura' : null,
            $movimento ? match (true) {
                $finoAlRicalcolo => 'annulla quel movimento',
                $inElenco => 'annulla quel movimento (lo registri di nuovo dopo il ricalcolo)',
                default => 'annulla quel movimento (lo registri di nuovo dopo)',
            } : null,
            ...($diPrima
                ? [$uno ? 'annulla le emissioni venute dopo quel passaggio, se ce ne sono' : 'annulla le emissioni venute dopo quei passaggi, se ce ne sono',
                    $poi . $annullaPassaggi, $poi . 'annulla le altre emissioni dalla pagina del piano, se non hanno incassi', $registraDiNuovo . $fuori]
                : [$emissioni, $passaggi === [] ? null : $annullaPassaggi . ' e ' . $registraDiNuovo . $fuori]),
            $finoAlRicalcolo ? 'ricalcola il piano' : null,
            $finoAlRicalcolo && $movimento ? 'registra di nuovo quel movimento' : null,
        ]));
    }

    /**
     * Gli id dei piani con una quota a giornale o un movimento — le prime due ragioni di `eImmutabile()` —, come sottoquery
     * per le query che non passano dal Model. La terza ragione (decisione 38) non si scrive in SQL: chi deve sapere quali
     * piani non si riscrivono più usa `immutabiliFra()`. Lo stato «emessa» della rata non conta: fino alla beta.41
     * l'emissione lo scriveva anche su una rata senza scritture.
     */
    public static function idImmutabili(): \Illuminate\Database\Query\Builder
    {
        return \Illuminate\Support\Facades\DB::table('rate as r_imm')
            ->join('rate_quote as q_imm', 'q_imm.rata_id', '=', 'r_imm.id')
            ->where(fn ($q) => $q->whereNotNull('q_imm.scrittura_contabile_id')->orWhere('q_imm.importo_pagato', '!=', 0))
            ->select('r_imm.piano_rate_id');
    }

    /**
     * Fra i piani dati, quelli per cui `eImmutabile()` è vera, con tutte e tre le ragioni (decisioni 34.1 e 38).
     *
     * @param iterable<int|string> $pianoIds
     * @return list<int>
     */
    public static function immutabiliFra(iterable $pianoIds): array
    {
        $ids = array_values(array_unique(array_map('intval', is_array($pianoIds) ? $pianoIds : iterator_to_array($pianoIds, false))));
        if ($ids === []) {
            return [];
        }
        $giaFermi = self::idImmutabili()->whereIn('r_imm.piano_rate_id', $ids)->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        $resto = array_values(array_diff($ids, $giaFermi));
        $conguagliati = $resto === [] ? [] : self::whereIn('id', $resto)->get()->filter(fn (self $p) => $p->conguagliato())->map(fn (self $p) => (int) $p->id)->values()->all();

        return array_values(array_merge($giaFermi, $conguagliati));
    }

    /**
     * Decisioni 38, 42 e 43 (1.11.0-beta.42): un passaggio non annullato ha preso questo piano nel conguaglio. Il piano resta fermo
     * finché il passaggio non si annulla, anche con la rinuncia o con il conguaglio annullato («le parti hanno regolato fra loro»,
     * 43): ricalcolarlo rifarebbe per giorni ciò che quel conguaglio ha già regolato (rilievo R2: un incasso su una bozza, la
     * vendita, poi lo storno dell'incasso).
     */
    public function conguagliato(): bool
    {
        return $this->passaggiCheLoHannoConguagliato() !== [];
    }

    /** @return list<Subentro> i passaggi della decisione 38, nell'ordine in cui sono stati registrati */
    public function passaggiCheLoHannoConguagliato(): array
    {
        return $this->passaggiDelConguaglio
            ?? $this->passaggiSulleSueUnita()->filter(fn (Subentro $s) => $this->presoNelConguaglioDa($s))->values()->all();
    }

    /**
     * Esegue `$fa` con i passaggi del conguaglio calcolati una volta sola (revisione della verifica a video della .42: la prop
     * della pagina li rivalutava sette volte, ognuna con le query di ogni passaggio di prima). Fuori da `$fa` il piano torna a
     * calcolarli ogni volta.
     *
     * @template T
     * @param callable(self): T $fa
     * @return T
     */
    public function conIPassaggiCalcolati(callable $fa): mixed
    {
        if ($this->passaggiDelConguaglio !== null) {
            return $fa($this);
        }
        $this->passaggiDelConguaglio = $this->passaggiCheLoHannoConguagliato();
        try {
            return $fa($this);
        } finally {
            $this->passaggiDelConguaglio = null;
        }
    }

    /**
     * Perché il piano non si riscrive più e come si riapre, per l'avviso del pulsante «Ricalcola» della pagina del piano: le
     * ragioni (il conguaglio, se c'è, è l'ultima), i passaggi del conguaglio da mettere sotto l'ultima ragione e i rimedi in passi.
     * Null se il piano si riscrive.
     *
     * @return array{ragioni: list<string>, passaggi: list<string>, rimedi: list<string>}|null
     */
    public function fermoPerLaPagina(): ?array
    {
        // Il piano di un anno che non è in corso non si ricalcola, qualunque sia lo stato delle sue rate (decisioni 1117, 1122).
        if (($ferme = $this->ragioneDelleQuoteFerme()) !== null) {
            return ['ragioni' => [$ferme['ragione']], 'passaggi' => [], 'rimedi' => $ferme['rimedio'] === null ? [] : [lcfirst($ferme['rimedio'])]];
        }

        return $this->conIPassaggiCalcolati(function (self $piano) {
            $ragioni = $piano->ragioniInParole(passaggiAParte: true);

            return $ragioni === [] ? null : [
                'ragioni' => $ragioni,
                'passaggi' => in_array('conguaglio', $piano->ragioniDelFermo(), true) ? self::vociDeiPassaggi($piano->passaggiDaAnnullare()) : [],
                'rimedi' => $piano->rimediDelFermo(inElenco: true),
            ];
        });
    }

    /**
     * Il passo «riportalo in bozza ed eliminalo» delle frasi che mandano a eliminare il piano (Coda 313, decisione 160), quando un passaggio
     * di titolarità lo ha preso nel conguaglio — o null. Con un passaggio così il piano non si elimina finché il passaggio c'è
     * (decisione 38, `PianoRateController::destroy`), e con un passaggio di prima della 1.11.0-beta.42 neanche l'annullamento
     * dell'emissione passa (decisione 49, `EmissioneRateController::destroy`): la frase non promette quei passi, rimanda a quelli che il
     * pulsante «Ricalcola» elenca sulla pagina del piano (`rimediDelFermo`, `fermoPerLaPagina`), nell'ordine che passa e fino al piano riaperto.
     * Senza passaggi la strada è quella di sempre, e la dice chi chiama.
     */
    public function stradaDelPianoConguagliato(): ?string
    {
        $passaggi = $this->passaggiDaAnnullare();
        if ($passaggi === []) {
            return null;
        }

        return 'riapri il piano con i passi che il pulsante «Ricalcola» elenca sulla sua pagina ('
            . (count($passaggi) === 1 ? 'un passaggio di titolarità tiene fermo il piano, e finché c\'è non si elimina' : 'più passaggi di titolarità tengono fermo il piano, e finché ci sono non si elimina')
            . '), riportalo in bozza ed eliminalo';
    }

    /**
     * Per le frasi con più piani ({@see stradaDelPianoConguagliato()}): quali di quei piani un passaggio tiene fermo, e dove stanno i passi per
     * riaprirli — o null se nessuno.
     *
     * @param iterable<self|null> $piani
     */
    public static function fraseDeiPianiConguagliati(iterable $piani): ?string
    {
        $fermi = collect($piani)->filter(fn (?self $p) => $p !== null && $p->stradaDelPianoConguagliato() !== null)->values();
        if ($fermi->isEmpty()) {
            return null;
        }
        $uno = $fermi->count() === 1;
        $nomi = $fermi->map(fn (self $p) => '«' . $p->nome . '»');
        $unPassaggio = $fermi->flatMap(fn (self $p) => array_map(fn (Subentro $s) => $s->id, $p->passaggiDaAnnullare()))->unique()->count() === 1;

        return ($uno ? 'il piano rate ' . $nomi->first() : 'i piani rate ' . $nomi->slice(0, -1)->implode(', ') . ' e ' . $nomi->last())
            . ($uno ? ', tenuto fermo da un passaggio di titolarità, non si elimina finché il passaggio c\'è: i passi per riaprirlo sono sul pulsante «Ricalcola» della sua pagina'
                : ($unPassaggio ? ', tenuti fermi da un passaggio di titolarità, non si eliminano finché il passaggio c\'è' : ', tenuti fermi da passaggi di titolarità, non si eliminano finché i passaggi ci sono')
                    . ': i passi per riaprirli sono sul pulsante «Ricalcola» della pagina di ciascuno');
    }

    /**
     * Decisioni 38 e 43: il rifiuto di riscrivere un piano preso dal conguaglio di un passaggio — ricalcolo, eliminazione, rimozione
     * di una voce —, con i passaggi e la sola strada che lo riapre: annullare il passaggio, registrarlo di nuovo e poi `$passo`.
     * `$azione` è il soggetto della frase («Ricalcolarlo»). Null se nessun passaggio lo ha preso.
     */
    public function fraseConguagliato(string $azione, string $passo = 'ricalcola il piano'): ?string
    {
        $passaggi = $this->passaggiDaAnnullare();
        if ($passaggi === []) {
            return null;
        }
        // Rilievo W9 del giro sulle correzioni: con più passaggi si annullano tutti prima di registrarne di nuovo uno, perché finché
        // uno resta il piano è preso e la nuova registrazione lo riprende. T2: niente «chi è entrato pagherebbe due volte», che non
        // è vero quando il conguaglio a chi entra non ha dato niente.
        $fuori = ($f = $this->fraseRegolatoFuori()) !== null ? ' ' . $f : '';
        // Decisione 72 (1.11.0-beta.48): una successione con il conguaglio non scritto non ha regolato niente: ha lasciato la
        // posizione com'era, e il ricalcolo la rifarebbe per giorni.
        $nonScritti = count(array_filter($passaggi, fn (Subentro $p) => $p->conguaglioNonScritto()));
        // Rilievo R11 della Fase 1-bis della .48: il passaggio «non scritto» non ha preso il piano in un conguaglio, lo tiene fermo.
        if (count($passaggi) === 1) {
            return sprintf(($nonScritti === 1 ? 'Un passaggio di titolarità tiene fermo questo piano' : 'Un passaggio di titolarità ha preso questo piano nel conguaglio') . ': %s. %s rifarebbe per giorni %s. Per farlo, annulla quel passaggio dallo storico della sua unità («Passaggi registrati», dall\'ultimo), registralo di nuovo e poi %s.%s',
                self::elencoPassaggi($passaggi), $azione, $nonScritti === 1 ? 'la posizione che quel passaggio ha lasciato com\'era' : 'ciò che quel conguaglio ha già regolato', $passo, $fuori);
        }

        return sprintf(($nonScritti === 0 ? 'Più passaggi di titolarità hanno preso questo piano nel conguaglio' : 'Più passaggi di titolarità tengono fermo questo piano') . ': %s. %s rifarebbe per giorni %s. Per farlo, annulla tutti quei passaggi, ognuno dallo storico della sua unità («Passaggi registrati», dall\'ultimo); quando sono annullati tutti, registrali di nuovo e poi %s.%s',
            self::elencoPassaggi($passaggi), $azione, match (true) {
                $nonScritti === 0 => 'ciò che quei conguagli hanno già regolato',
                $nonScritti === count($passaggi) => 'le posizioni che quei passaggi hanno lasciato com\'erano',
                default => 'ciò che quei conguagli hanno già regolato e le posizioni lasciate com\'erano',
            }, $passo, $fuori);
    }

    /**
     * Coda 438, decisione 192.1: il rifiuto di ricalcolare — da «Ricalcola» o togliendo una voce — un piano che il programma non sa leggere sulla
     * gestione usata in più esercizi, con il fatto, il perché e la strada; o null. `$impossibile` apre la frase («Impossibile ricalcolare»).
     *
     * Due forme, che vengono dalle versioni più vecchie (la seconda anche da un piano creato senza generarlo quando le voci del suo esercizio erano già
     * tutte in altri piani):
     * - **senza l'esercizio salvato** (`esercizio_id` nullo: la generazione lo scrive dalla migrazione 9, la creazione dalla Coda 75) su una gestione
     *   agganciata a più esercizi. Ricalcolato, il piano prende l'esercizio della pagina da cui si ricalcola (`GeneratePianoRateAction`), e con lui il
     *   già versato che vale lì; la deduzione dalle date (`CompetenzaDelPiano::esercizioDelPiano`) sbaglia altri piani. Vale per ogni tipo di piano;
     * - **non straordinario con la riga delle voci vuota** (`piano_rate_capitoli` senza righe) mentre un altro piano della gestione che prende voci
     *   (non straordinario, non degli addebiti), in bozza o approvato come li legge la creazione, è di un altro esercizio. Dalla decisione 183.2 la
     *   riga vuota prende le voci che nessun piano del suo esercizio ha già, anche quelle del piano dell'altro esercizio, senza impegnarle per la creazione, il motore e la copertura dei piani dopo, e
     *   la guardia del già versato le conta comunque, anche senza voci associate, se sono della stessa gestione (Coda 489). Non si guarda quali voci prenderebbe: basta la riga vuota.
     *
     * Il controllo è uno per tutte e due le rotte che ricalcolano (`PianoRateGenerationController`, `PianoRateController::detachCapitolo`), come
     * `fraseConguagliato()`: sta qui perché le due rotte lo chiedono uguale, prima di ogni scrittura e dopo i rifiuti che ci sono già (incassi,
     * emissioni, il conguaglio di un passaggio), che fermano anche l'eliminazione e hanno il loro messaggio. La generazione e la creazione non
     * cambiano: un piano creato dalla pagina ha l'esercizio dalla creazione e la riga scritta. La strada è eliminarlo e crearlo di nuovo: dopo i
     * rifiuti di prima l'eliminazione chiede solo, per un piano approvato, di riportarlo in bozza (`PianoRateController::destroy`). In coda, ciò che
     * l'eliminazione perde e la creazione non riprende (`cioCheLaStradaPerde`). Lo chiedono anche le frasi che dicevano di ricalcolare prima, perché
     * dicano la strada al posto del ricalcolo: l'incasso e il rimborso (`fraseRicalcolaPrima`), l'emissione (`EmissioneRateController::fraseDaRicalcolare`)
     * e il cancello dell'inizio di una locazione (`AnteprimaPassaggio`).
     */
    public function fraseDaRifare(string $impossibile): ?string
    {
        // La gestione c'è sempre: `piani_rate.gestione_id` è obbligatoria, con la chiave esterna.
        $gestione = $this->gestione;
        $strada = fn (string $dove) => sprintf('Per rifarlo, %seliminalo dall\'elenco dei piani rate e crealo di nuovo dalla pagina dei piani rate %s, scegliendo %s.',
            $this->stato === StatoPianoRate::APPROVATO ? 'riportalo in bozza dalla sua pagina, ' : '', $dove, $this->tipo === 'straordinario' ? 'le fatture' : 'le voci');

        if ($this->esercizio_id === null) {
            $esercizi = $gestione->esercizi()->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->pluck('esercizi.nome');
            if ($esercizi->count() > 1) {
                return sprintf('%s: il piano rate «%s» non ha il suo esercizio salvato, e la gestione «%s» è usata in più esercizi (%s). Il programma non sa a quale di '
                    . 'questi appartiene il piano: ricalcolarlo, anche togliendo una voce, lo legherebbe all\'esercizio della pagina da cui lo fai, e se non è il suo il '
                    . 'piano perderebbe il già versato del suo esercizio o prenderebbe quello di un altro. %s',
                    $impossibile, $this->nome, $gestione->nome, self::traVirgolette($esercizi), $strada('del suo esercizio')) . $this->cioCheLaStradaPerde();
            }
        }

        // Il piano di soli saldi non prende voci, con o senza righe: il suo ricalcolo chiede i soli saldi, e non c'è niente da rifare.
        if ($this->tipo === 'straordinario' || \Illuminate\Support\Facades\DB::table('piano_rate_capitoli')->where('piano_rate_id', $this->id)->exists()
            || $this->eDiSoliSaldi()) {
            return null;
        }
        // L'esercizio che il programma legge per ogni piano della gestione; è nullo solo per una gestione senza esercizi, e allora lo è per tutti i suoi piani
        // (nessuna pagina stacca una gestione da un esercizio, e la creazione la vuole agganciata all'esercizio della pagina).
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $mio = $competenza->esercizioDelPiano($this);
        // Solo i piani che prendono voci (rilievo 1 del secondo scettico della tappa 1 della 1.12.0-beta.14): lo straordinario prende le fatture e il piano
        // degli addebiti le somme chieste a una persona, senza la riga delle voci; il piano di soli saldi non ne prende nessuna. Questo piano non può chiedere di nuovo le loro voci, e la guardia del già
        // versato non li conta (`CalcoloQuoteService::rifiutoDelGiaVersato`): con loro la ragione del rifiuto non c'è, e un «Spese fuori preventivo» o il
        // primo addebito individuale di un altro esercizio farebbero di un piano della 1.10 senza voci un piano da rifare, senza passare dal fermo della
        // creazione (decisione 691 (2)).
        $altri = self::where('gestione_id', $this->gestione_id)->where('id', '!=', $this->id)->delRiparto()
            ->whereIn('stato', [StatoPianoRate::BOZZA->value, StatoPianoRate::APPROVATO->value])->orderBy('id')->get()
            ->reject(fn (self $p) => $p->tipo === 'straordinario' || $p->eDiSoliSaldi())
            ->map(fn (self $p) => ['piano' => $p, 'esercizio' => $competenza->esercizioDelPiano($p)])
            ->filter(fn (array $x) => $x['esercizio']?->id !== $mio?->id)
            ->values();
        if ($altri->isEmpty()) {
            return null;
        }
        $uno = $altri->count() === 1;

        return sprintf('%s: il piano rate «%s» non ha voci associate, e la gestione «%s» %s: %s. Il programma non sa quali voci spettano a questo piano: ricalcolato senza '
            . 'voci prenderebbe tutte quelle che nessun piano del suo esercizio ha già, e potrebbe chiedere di nuovo quelle %s o togliere due volte il già versato. %s',
            $impossibile, $this->nome, $gestione->nome, $uno ? 'ha un piano in un altro esercizio' : 'ha piani in altri esercizi',
            self::elencoSemplice($altri->map(fn (array $x) => '«' . $x['piano']->nome . '» («' . $x['esercizio']->nome . '»)')),
            $uno ? 'del piano dell\'altro esercizio' : 'dei piani degli altri esercizi',
            $strada('dell\'esercizio «' . $mio?->nome . '»')) . $this->cioCheLaStradaPerde();
    }

    /**
     * La coda di `fraseDaRifare()`: la strada elimina il piano, e con lui
     * ciò che il piano tiene e la creazione non riprende da sola. Il riparto a mano di un saldo solidale (`saldi_config`, scritto solo alla
     * creazione e mostrato da nessuna pagina dopo) con le sue cifre, perché rifatto con il riparto proposto sposta denaro fra i comproprietari;
     * i tratti di competenza delle voci (`competenze_capitolo`, anche loro solo dalla creazione); gli spostamenti di «Sposta spesa». Il riparto e
     * i tratti si riscrivono nella creazione, gli spostamenti con «Sposta spesa» sul piano nuovo. Vuota se il piano non tiene niente di questo.
     *
     * Anche la scelta di a chi va il pregresso dell'unità (issue 58: `saldi_config` con `alla_data`, rilievo 9 dello scettico della tappa 1
     * della 1.12.0-beta.14), con la persona e il giorno come li dice la finestra: il piano nuovo torna alla regola finché non si sceglie di
     * nuovo. Una scelta che non vale più (`GenerateSaldiAction::scelteCheNonValgonoPiu()`) non si perde, perché già non si applica.
     */
    private function cioCheLaStradaPerde(): string
    {
        $parti = [];
        $saldiAction = app(\App\Actions\PianoRate\GenerateSaldiAction::class);
        $nonValgono = array_column($saldiAction->scelteCheNonValgonoPiu($this), 'saldo_id');
        foreach ((array) ($this->saldi_config ?? []) as $conf) {
            $saldo = \App\Models\Saldo::with('immobile')->find((int) ($conf['saldo_id'] ?? 0));
            $ripartizioni = collect($conf['ripartizioni'] ?? []);
            if ($saldo !== null && $ripartizioni->isEmpty() && ! empty($conf['alla_data']) && ! in_array((int) $saldo->id, $nonValgono, true)
                && $this->gestione !== null) {
                $scelta = collect($saldiAction->anteprimaSolidale($saldo, $this->gestione)['scelte'])->firstWhere('alla_data', substr((string) $conf['alla_data'], 0, 10));
                if ($scelta !== null) {
                    $parti[] = sprintf('a chi va il pregresso di %s (%s: la tua scelta, %s, %s)', $saldo->immobile?->nome ?? 'un\'unità',
                        \App\Helpers\MoneyHelper::format(abs((int) $saldo->saldo_iniziale)), self::elencoSemplice(array_column($scelta['quote'], 'nome')), $scelta['etichetta']);
                }
                continue;
            }
            if ($saldo === null || $ripartizioni->isEmpty()) {
                continue;
            }
            $nomi = \App\Models\Anagrafica::whereIn('id', $ripartizioni->pluck('anagrafica_id')->all())->pluck('nome', 'id');
            $righe = $ripartizioni->map(fn ($r) => ($nomi[(int) ($r['anagrafica_id'] ?? 0)] ?? 'un condòmino') . ' ' . \App\Helpers\MoneyHelper::format(abs((int) ($r['importo'] ?? 0))))->values()->all();
            $ultima = array_pop($righe);
            // Davanti a un nome che comincia per «e» l'italiano scrive «ed».
            $elenco = $righe === [] ? $ultima : implode(', ', $righe) . (preg_match('/^e/iu', $ultima) === 1 ? ' ed ' : ' e ') . $ultima;
            $parti[] = sprintf('il riparto a mano del saldo di %s (%s%s: %s)', $saldo->immobile?->nome ?? 'un\'unità',
                \App\Helpers\MoneyHelper::format(abs((int) $saldo->saldo_iniziale)), (int) $saldo->saldo_iniziale < 0 ? ' a credito' : '', $elenco);
        }
        if (\Illuminate\Support\Facades\DB::table('competenze_capitolo')->join('piano_rate_capitoli', 'piano_rate_capitoli.id', '=', 'competenze_capitolo.piano_rate_capitolo_id')
            ->where('piano_rate_capitoli.piano_rate_id', $this->id)->exists()) {
            $parti[] = 'i tratti di competenza delle voci';
        }
        if (\Illuminate\Support\Facades\DB::table('budget_movements')->where('piano_rate_id', $this->id)->exists()) {
            $parti[] = 'gli spostamenti fra le voci fatti con «Sposta spesa»';
        }

        return $parti === [] ? '' : sprintf(' Eliminandolo si perde anche ciò che il piano tiene e la creazione non riprende da sola: %s. Annotalo prima di eliminarlo e rimettilo nel piano nuovo.',
            self::elencoSemplice($parti));
    }

    /** «A» e «B»; «A», «B» e «C». */
    private static function traVirgolette(iterable $nomi): string
    {
        return self::elencoSemplice(collect($nomi)->map(fn ($n) => '«' . $n . '»'));
    }

    /** A e B; A, B e C. */
    private static function elencoSemplice(iterable $parti): string
    {
        $parti = collect($parti)->values()->all();

        return count($parti) > 1 ? implode(', ', array_slice($parti, 0, -1)) . ' e ' . $parti[count($parti) - 1] : ($parti[0] ?? '');
    }

    /**
     * Decisione 46 (rilievo W2): un passaggio che ha preso il piano con la rinuncia, o con il conguaglio poi annullato — le parti
     * hanno regolato fra loro. La strada della 43 rifà per giorni quella parte: il programma non la impedisce e non la compensa, lo
     * dice, con la cifra della gestione del piano quando il registro la conserva. Null se non c'è niente da dire.
     */
    public function fraseRegolatoFuori(): ?string
    {
        $parti = [];
        $nonScritti = [];
        foreach ($this->passaggiDaAnnullare() as $p) {
            if (! $p->conguaglioRinunciato() && ! $p->conguaglioAnnullato()) {
                continue;
            }
            if (is_array($p->registro['regolato_fuori'] ?? null)) {
                $cifra = $p->regolatoFuoriInParole((int) $this->gestione_id);
            } else {
                $cifra = 'il conguaglio del passaggio ' . self::elencoPassaggi([$p]);
            }
            if ($cifra === null) {
                continue;
            }
            // Decisione 72 (1.11.0-beta.48): il conguaglio non scritto della successione non è un accordo fra le parti. Dalla .50 anche
            // quello della locazione (decisione 77): la frase dice di quale passaggio è.
            if ($p->conguaglioNonScritto() && ! $p->conguaglioAnnullato()) {
                // Coda 245 (1.11.0-beta.55): con la regola del piano il ricalcolo addebita a ciascun conduttore la sua parte, per quota e per giorni.
                $nonScritti[$p->conguaglioInParole() . '|' . (($p->registro['conguaglio']['piano'] ?? []) !== [] ? $p->aChiVannoIGiorni() : 'a ciascuno i suoi giorni')][] = $cifra;
            } else {
                // R11 della Fase 1-bis della .50: alla fine senza un nuovo inquilino nessuno entra.
                $parti[$p->aChiVannoIGiorni()][] = $cifra;
            }
        }

        $frasi = [];
        foreach ($parti as $aChi => $cifre) {
            $frasi[] = sprintf('Le parti hanno già regolato fra loro %s: ricalcolando, il condominio addebita %s, e quell\'accordo va rifatto fra le parti.', implode('; ', $cifre), $aChi);
        }
        foreach ($nonScritti as $chiave => $cifre) {
            [$diChe, $aChi] = explode('|', (string) $chiave, 2);
            $frasi[] = sprintf('Il conguaglio %s non è stato scritto (%s): ricalcolando, il condominio addebita %s, e la posizione lasciata com\'era cambia.', $diChe, implode('; ', $cifre), $aChi);
        }

        return $frasi === [] ? null : implode(' ', $frasi);
    }

    /**
     * Decisione 42: il passaggio ha preso questo piano nel conguaglio. Dalla .42 lo dice il registro (`piani_presi`, scritto alla
     * registrazione, anche con la rinuncia). Per i passaggi di prima la regola di allora (39): le quote c'erano già, e il piano aveva
     * una scrittura entro l'ora del passaggio — oppure una rata «emessa» senza scrittura e la coppia del passaggio sulla sua gestione,
     * il criterio della .41, che prendeva solo quelle rate (`presoSoloInParteDa()`).
     */
    public function presoNelConguaglioDa(Subentro $s): bool
    {
        // Decisione 47: un passaggio senza conguaglio (inizio locazione, fine locazione senza nuovo inquilino né la scelta della .50) non
        // prende piani, anche quando è stato registrato prima della .42 e la sua ora cade dopo una scrittura.
        if (! $s->haUnConguaglio()) {
            return false;
        }
        if (self::haIPianiPresi($s)) {
            return in_array((int) $this->id, array_map('intval', $s->registro['piani_presi']), true);
        }

        return $s->created_at !== null && $this->quoteCeranoAl($s) && ($this->scritturaEntro($s->created_at) || $this->presoSoloInParteDa($s));
    }

    /**
     * Rilievo V3 e decisione 42: un passaggio della .41 che ha preso solo le rate «emesse» senza scrittura (la forma di DC5) e ha
     * lasciato le bozze al ricalcolo. Il piano è insieme fermo — ricalcolarlo sommerebbe la coppia al riparto per giorni — e da
     * seguire — emesso così, le bozze resterebbero a chi è uscito. Lo riapre solo l'annullamento del passaggio (43). Senza la coppia
     * (annullata) non c'è niente da sommare, e il passaggio non conta.
     */
    public function presoSoloInParteDa(Subentro $s): bool
    {
        if (self::haIPianiPresi($s) || $s->created_at === null || $this->scritturaEntro($s->created_at) || ! $this->quoteCeranoAl($s)) {
            return false;
        }

        return $this->rate()->where('stato', 'emessa')->whereNotExists(Rata::aGiornale('rate.id'))->exists()
            && $s->saldi()->where('gestione_id', $this->gestione_id)->when($this->esercizio_id !== null, fn ($q) => $q->where('esercizio_id', $this->esercizio_id))->exists();
    }

    /**
     * Il saldo è nelle quote di questo piano, assorbito alla generazione. Con `saldi.piano_rate_id` uguale al piano, quando c'è. I
     * saldi della 1.7.x e della 1.8.x non lo hanno: la colonna nasce vuota con la beta.32 della 1.10, e la migrazione del
     * 01/03/2026 ha lasciato `is_applicato` falso su tutti i saldi di allora. Per loro vale il saldo senza piano dello stesso
     * esercizio del piano, scritto prima delle sue quote: la 1.7.0 prendeva i saldi «manuali» per condominio ed esercizio. Mai le
     * coppie dei passaggi né i debiti verso i fornitori, e mai le righe legate a un passaggio (`passaggio_id`, Coda 711): nascono dalla
     * 1.11.0-beta.53 — le righe scritte dal Wallet per un passaggio, la coppia del versamento di un erede — e non sono mai saldi di prima
     * della 1.10. Liberata da un piano eliminato, la coppia di un erede nata prima delle quote di un altro piano con il riporto spariva
     * dall'estratto conto.
     *
     * Un criterio solo per il conguaglio di un passaggio (`ConguaglioPassaggio`, le quote senza composizione) e per il saldo
     * iniziale dell'estratto conto (DC3, 1.11.0-beta.49).
     *
     * @param object $saldo una riga di `saldi` (modello o riga grezza): piano_rate_id, esercizio_id, created_at, subentro_id, fornitore_id, passaggio_id
     * @param string|null $quoteNateIl quando sono nate le quote del piano (`MIN(rate_quote.created_at)`), null se non ne ha
     */
    public static function saldoAssorbito(object $saldo, int $pianoId, ?int $esercizioDelPiano, ?string $quoteNateIl): bool
    {
        if (($saldo->subentro_id ?? null) !== null || ($saldo->fornitore_id ?? null) !== null || ($saldo->passaggio_id ?? null) !== null) {
            return false;
        }
        if ($saldo->piano_rate_id !== null) {
            return (int) $saldo->piano_rate_id === $pianoId;
        }

        return $esercizioDelPiano !== null && (int) $saldo->esercizio_id === $esercizioDelPiano
            && $quoteNateIl !== null && (string) $saldo->created_at <= $quoteNateIl;
    }

    /** Decisione 42: dalla 1.11.0-beta.42 il registro del passaggio dice quali piani il suo conguaglio ha preso. */
    public static function haIPianiPresi(Subentro $s): bool
    {
        return is_array($s->registro['piani_presi'] ?? null);
    }

    /**
     * Le quote del piano c'erano già quando il passaggio è stato registrato: `registro.quota_max_id` (dalla beta.37), come la
     * fermata «ricostruzione» del conguaglio; per i passaggi di prima, l'ora. Un piano ricalcolato dopo il passaggio ha quote
     * nuove, e il passaggio non l'ha visto.
     */
    public function quoteCeranoAl(Subentro $s, ?int $primaQuota = null): bool
    {
        $primaQuota ??= (int) \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate.piano_rate_id', $this->id)->min('rate_quote.id');
        if ($primaQuota === 0) {
            return false;
        }
        if (isset($s->registro['quota_max_id'])) {
            return $primaQuota <= (int) $s->registro['quota_max_id'];
        }
        $creata = \Illuminate\Support\Facades\DB::table('rate_quote')->where('id', $primaQuota)->value('created_at');

        return $creata !== null && $s->created_at !== null && $s->created_at->greaterThanOrEqualTo(\Carbon\CarbonImmutable::parse($creata));
    }

    /**
     * Decisione 39, la regola della .41 per i passaggi senza `piani_presi`: una scrittura di emissione entro l'ora del passaggio. A
     * parità di secondo vale come prima: due richieste dell'amministratore non cadono nello stesso secondo, i test sì.
     */
    public function scritturaEntro(\DateTimeInterface $ora): bool
    {
        return \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $this->id)
            ->join('scritture_contabili as sc_al', 'sc_al.id', '=', 'rate_quote.scrittura_contabile_id')
            ->where('sc_al.created_at', '<=', \Carbon\CarbonImmutable::instance($ora)->toDateTimeString())->exists();
    }

    /** Decisione 42: i piani che alla registrazione di un passaggio su quest'unità non si riscrivevano più (`registro.piani_presi`). */
    public static function pianiPresiSullUnita(int $immobileId): array
    {
        return self::immutabiliFra(\Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate_quote.immobile_id', $immobileId)->distinct()->pluck('rate.piano_rate_id'));
    }

    /** I passaggi non annullati sulle unità del piano, nell'ordine in cui sono stati registrati. */
    private function passaggiSulleSueUnita(): \Illuminate\Support\Collection
    {
        $unita = \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate.piano_rate_id', $this->id)->distinct()->pluck('rate_quote.immobile_id')->filter()->all();

        return $unita === [] ? collect() : Subentro::with(['uscente', 'entrante', 'immobile', 'padre.uscente', 'padre.entrante', 'padre.immobile'])->whereIn('immobile_id', $unita)->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * «Ugo → Elsa, Interno 1, dal 1 maggio 2026; …». Rilievi T4, T5 e W9 del giro sulle correzioni: l'unità, perché lo storico
     * da cui si annulla è quello dell'unità del passaggio; niente parentesi, che finivano annidate nel cancello; il nome dal
     * registro quando l'anagrafica non c'è più, e l'estinzione detta per quello che è (non ha chi entra).
     *
     * @param list<Subentro> $passaggi
     */
    public static function elencoPassaggi(array $passaggi): string
    {
        return implode('; ', self::vociDeiPassaggi($passaggi));
    }

    /**
     * Le voci di `elencoPassaggi()` una per una, per i messaggi che le mettono in elenco (verifica a video della .42: in fila
     * nella stessa frase erano un blocco).
     *
     * @param list<Subentro> $passaggi
     * @return list<string>
     */
    public static function vociDeiPassaggi(array $passaggi): array
    {
        return collect($passaggi)->map(function (Subentro $s) {
            $esce = $s->uscente?->nome ?? ($s->registro['nomi']['uscente'] ?? null);
            $entra = $s->entrante?->nome ?? ($s->registro['nomi']['entrante'] ?? null);
            // Rilievo T-E del terzo giro: l'estinzione ha un `anagrafica_entrante_id` (il primo dei nudi), e la freccia nominava
            // uno solo di loro; si dice per quello che è, come lo storico.
            $chi = match (true) {
                $s->tipo_passaggio === 'usufrutto' && $s->tipologia === 'proprietario' => 'estinzione dell\'usufrutto di ' . ($esce ?? 'chi non è più titolare'),
                // La successione nomina come chi entra un erede solo (decisione 65): si dice per quello che è.
                $s->successione() => 'successione di ' . ($esce ?? 'chi non è più titolare'),
                $entra !== null => ($esce ?? 'chi non è più titolare') . ' → ' . $entra,
                default => $esce ?? 'chi non è più titolare',
            };

            return sprintf('%s, %s, dal %s', $chi, $s->immobile?->nome ?? 'un\'unità', \Carbon\CarbonImmutable::parse($s->decorrenza)->locale('it')->translatedFormat('j F Y'));
        })->values()->all();
    }

    /**
     * I passaggi da nominare nelle frasi e da annullare: quelli che hanno preso il piano, con ogni pertinenza portata al passaggio
     * della sua unità e senza doppioni (rilievo T4: la stessa vendita compariva due volte, per l'unità e per il box).
     *
     * @return list<Subentro>
     */
    public function passaggiDaAnnullare(): array
    {
        return self::senzaPertinenze($this->passaggiCheLoHannoConguagliato());
    }

    /**
     * Rilievi T4 e T-D: ogni pertinenza portata al passaggio della sua unità, senza doppioni, nell'ordine dato. Una regola sola
     * per tutte le frasi che contano o nominano passaggi.
     *
     * @param iterable<Subentro> $passaggi
     * @return list<Subentro>
     */
    public static function senzaPertinenze(iterable $passaggi): array
    {
        return collect($passaggi)->map(fn (Subentro $s) => $s->subentro_padre_id !== null ? ($s->padre ?? $s) : $s)->unique('id')->values()->all();
    }

    /**
     * «del passaggio di Ugo su Interno 1, dal 1 febbraio 2026» / «dei passaggi …»: i passaggi da seguire nelle frasi di rifiuto
     * dell'emissione, del ricalcolo e dell'incasso (decisioni 35 e 41).
     *
     * @param list<Subentro> $passaggi
     */
    public static function descriviPassaggi(array $passaggi): string
    {
        // Rilievo T-D del terzo giro: una vendita con il box sono due passaggi, padre e figlio; si nomina il padre, una volta sola.
        $passaggi = self::senzaPertinenze($passaggi);
        $elenco = collect($passaggi)->map(fn (Subentro $p) => sprintf('di %s su %s, dal %s', $p->uscente?->nome ?? 'chi non è più titolare',
            $p->immobile?->nome ?? 'un\'unità', \Carbon\CarbonImmutable::parse($p->decorrenza)->locale('it')->translatedFormat('j F Y')))->unique()->values();

        return $elenco->count() === 1 ? 'del passaggio ' . $elenco[0] : 'dei passaggi ' . $elenco->join('; ', '; e ');
    }

    /**
     * Decisione 41: il rifiuto di un incasso, di una compensazione o di un rimborso su una quota di questo piano, se il piano deve
     * ancora seguire un passaggio. Null se non ne ha. `$cosa` = [«un incasso», «l'incasso»].
     *
     * Dalla beta.51 i passaggi da seguire comprendono quelli annullati dopo il ricalcolo (`passaggiAnnullatiDaSeguire`): le quote del
     * piano hanno la titolarità di un passaggio che non c'è più, e un incasso su una di loro fermerebbe il ricalcolo prima che il piano
     * torni alla titolarità di prima. La frase degli attivi è quella di sempre; con attivi e annullati insieme è una sola, con due membri.
     *
     * @param array{0: string, 1: string} $cosa
     */
    public function fraseRicalcolaPrima(array $cosa = ['un incasso', 'l\'incasso']): ?string
    {
        $passaggi = $this->passaggiDaSeguire();
        if ($passaggi === []) {
            return null;
        }
        [$attivi, $annullati] = self::divisiPerStato($passaggi);
        $annullatiInParole = $annullati === [] ? '' : sprintf('con la titolarità %s, che poi %s', self::descriviPassaggi($annullati),
            count(self::senzaPertinenze($annullati)) === 1 ? 'è stato annullato' : 'sono stati annullati');
        // Coda 438, decisione 192.1: il piano che non si ricalcola più si rifà. La frase non chiede il
        // ricalcolo che la pagina rifiuta: dice che si rifiuta, perché, e la strada; il movimento si registra poi sul piano nuovo, nato dopo il passaggio.
        $daRifare = $this->fraseDaRifare('Oggi il ricalcolo si rifiuta');
        $fai = $daRifare === null ? 'Ricalcola' : 'Rifai';
        $dopo = $daRifare === null ? sprintf('Dopo il ricalcolo registra %s.', $cosa[1]) : sprintf('%s Dopo registra %s sul piano nuovo.', $daRifare, $cosa[1]);

        if ($annullati === []) {
            return sprintf('%s prima il piano «%s»: le sue quote sono state calcolate prima %s, e %s su una sua quota lo fermerebbe prima che ne tenga conto. %s',
                $fai, $this->nome, self::descriviPassaggi($attivi), $cosa[0], $dopo);
        }
        if ($attivi === []) {
            return sprintf('%s prima il piano «%s»: le sue quote sono state calcolate %s, e %s su una sua quota lo fermerebbe prima che torni alla titolarità di prima. %s',
                $fai, $this->nome, $annullatiInParole, $cosa[0], $dopo);
        }

        return sprintf('%s prima il piano «%s»: le sue quote sono state calcolate prima %s, e %s; %s su una sua quota lo fermerebbe prima che %s ne tenga conto e le riporti alla titolarità di prima. %s',
            $fai, $this->nome, self::descriviPassaggi($attivi), $annullatiInParole, $cosa[0], $daRifare === null ? 'il ricalcolo' : 'il piano nuovo', $dopo);
    }

    /**
     * Beta.51, §6.3: il rifiuto di un passaggio il cui conguaglio prenderebbe questo piano mentre il piano deve ancora seguire un passaggio
     * annullato. Le quote del piano hanno la titolarità di quel passaggio, e il conguaglio scriverebbe la coppia su quella base: il piano va
     * ricalcolato prima. Il piano che il conguaglio prende non si riscrive più, quindi il rifiuto dice anche perché il ricalcolo oggi si
     * rifiuta e la strada fino al ricalcolo (`rimediDelFermo`). In una frase sola: il rifiuto sta in un riquadro senza elenchi.
     *
     * @param list<Subentro> $annullati i passaggi annullati che il piano deve ancora seguire
     */
    public function fraseRicalcolaPrimaDelPassaggio(array $annullati): string
    {
        $frase = sprintf('Ricalcola prima il piano «%s», poi registra questo passaggio: le sue quote sono state calcolate con la titolarità %s, che poi %s, e il conguaglio di questo passaggio le prenderebbe così come sono, intestate a chi non è più titolare.',
            $this->nome, self::descriviPassaggi($annullati), count(self::senzaPertinenze($annullati)) === 1 ? 'è stato annullato' : 'sono stati annullati');

        return $frase . ($this->conIPassaggiCalcolati(fn (self $p) => ($fermo = $p->fraseDelFermo()) === null ? ''
            : sprintf(' Oggi il ricalcolo si rifiuta perché il piano %s. Per procedere: %s.', $fermo, implode('; ', $p->rimediDelFermo(inElenco: true, finoAlRicalcolo: true)))));
    }

    /**
     * Beta.51, §6.3: i passaggi da seguire divisi per stato, nell'ordine in cui `passaggiDaSeguire()` li dà: prima gli attivi, poi gli
     * annullati. @param list<Subentro> $passaggi  @return array{0: list<Subentro>, 1: list<Subentro>}
     */
    public static function divisiPerStato(array $passaggi): array
    {
        return [
            array_values(array_filter($passaggi, fn (Subentro $p) => ! $p->annullato())),
            array_values(array_filter($passaggi, fn (Subentro $p) => $p->annullato())),
        ];
    }

    /**
     * Beta.51, §6.3: che cosa farà il ricalcolo dei passaggi da seguire, per il rifiuto del ricalcolo quando il piano ha un movimento:
     * «terrà conto del passaggio di …» per gli attivi, «riporterà le quote alla titolarità di prima del passaggio di …, che è stato
     * annullato» per quelli annullati.
     *
     * @param list<Subentro> $passaggi
     */
    public static function dopoIlRicalcolo(array $passaggi): string
    {
        [$attivi, $annullati] = self::divisiPerStato($passaggi);
        $parti = [];
        if ($attivi !== []) {
            $parti[] = 'terrà conto ' . self::descriviPassaggi($attivi);
        }
        if ($annullati !== []) {
            $parti[] = sprintf('riporterà le quote alla titolarità di prima %s, che %s', self::descriviPassaggi($annullati),
                count(self::senzaPertinenze($annullati)) === 1 ? 'è stato annullato' : 'sono stati annullati');
        }

        return 'il ricalcolo ' . implode(', e ', $parti);
    }

    /**
     * Beta.51, §6.3: le persone a cui, emesso il piano com'è, andrebbero a giornale quote per un passaggio annullato: chi quel passaggio
     * aveva fatto entrare (`QuoteNateDopoIlPassaggio::entrati`) e che ha quote in questo piano, nell'ordine in cui il passaggio le nomina.
     * Senza nessuna, tutte quelle che il passaggio aveva fatto entrare. @param list<Subentro> $annullati  @return list<string>
     */
    public function nomiDiChiEntravaNegliAnnullati(array $annullati): array
    {
        $padri = self::senzaPertinenze($annullati);
        $ids = [];
        foreach ($padri as $padre) {
            $famiglia = collect([$padre])->merge(Subentro::conAnnullati()->where('subentro_padre_id', $padre->id)->orderBy('id')->get());
            $ids = array_merge($ids, $padre->destinatari() !== [] ? $padre->entranti() : \App\Services\Subentro\QuoteNateDopoIlPassaggio::entrati($famiglia));
        }
        $ids = array_values(array_unique($ids));
        $conQuote = \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $this->id)
            ->whereIn('rate_quote.anagrafica_id', $ids ?: [0])->distinct()->pluck('rate_quote.anagrafica_id')->map(fn ($id) => (int) $id)->all();
        $scelti = array_values(array_filter($ids, fn (int $id) => in_array($id, $conQuote, true))) ?: $ids;
        $nomi = \App\Models\Anagrafica::whereIn('id', $scelti ?: [0])->pluck('nome', 'id');

        return array_values(array_filter(array_map(fn (int $id) => $nomi->get($id), $scelti)));
    }

    /**
     * Decisioni 35, 41 e 42 (1.11.0-beta.42): i passaggi che il piano deve ancora seguire. Registrati quando le quote c'erano già, non
     * lo hanno preso nel conguaglio (`piani_presi`; per quelli di prima la regola di allora) e lo hanno lasciato al ricalcolo
     * (decisione 21). Vendita, usufrutto o successione, di chi ha ancora quote del piano sull'unità, con la decorrenza entro la
     * fine del suo esercizio; la locazione no (decisione 32: emettere senza ricalcolare vuol dire che paga l'inquilino uscito).
     * Vuoto se il piano ha già quote a giornale: i dati di prima della .42, dove le bozze rimaste si emettono come prima e il
     * conguaglio del passaggio dopo si ferma (decisioni 35 e 41).
     *
     * Dalla beta.51 (§6.3) seguono i passaggi attivi, e dopo di loro quelli **annullati dopo il ricalcolo**
     * (`passaggiAnnullatiDaSeguire`): un piano ricalcolato fra la registrazione e l'annullamento ha le quote con la titolarità di un
     * passaggio che non c'è più, e emesso così manderebbe a giornale le quote di chi non è più titolare. Chi legge questa lista e usa
     * l'uscente, il registro o il tipo deve distinguerli con `annullato()`.
     *
     * @return list<Subentro>
     */
    public function passaggiDaSeguire(): array
    {
        if ($this->haRateEmesse()) {
            return [];
        }
        $gruppi = \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $this->id)
            ->whereNotNull('rate_quote.anagrafica_id')
            ->groupBy('rate_quote.immobile_id', 'rate_quote.anagrafica_id')
            ->get(['rate_quote.immobile_id', 'rate_quote.anagrafica_id', \Illuminate\Support\Facades\DB::raw('MIN(rate_quote.id) as prima')]);
        if ($gruppi->isEmpty()) {
            return [];
        }
        $fine = $this->esercizio?->data_fine ?? $this->gestione?->data_fine;

        $attivi = Subentro::with(['uscente', 'immobile'])
            ->whereIn('immobile_id', $gruppi->pluck('immobile_id')->unique()->all())
            ->whereIn('anagrafica_uscente_id', $gruppi->pluck('anagrafica_id')->unique()->all())
            ->whereIn('tipo_passaggio', ['vendita', 'usufrutto', 'successione'])
            ->when($fine !== null, fn ($q) => $q->whereDate('decorrenza', '<=', \Carbon\CarbonImmutable::parse($fine)->toDateString()))
            ->orderBy('decorrenza')->orderBy('id')
            ->get()
            ->filter(function (Subentro $p) use ($gruppi) {
                $g = $gruppi->first(fn ($x) => (int) $x->immobile_id === (int) $p->immobile_id && (int) $x->anagrafica_id === (int) $p->anagrafica_uscente_id);

                // Decisione 42: non lo ha preso (o, per un passaggio della .41, lo ha preso solo in parte: rilievo V3).
                return $g !== null && $this->quoteCeranoAl($p, (int) $g->prima) && $p->created_at !== null
                    && (! $this->presoNelConguaglioDa($p) || $this->presoSoloInParteDa($p));
            })
            ->values()->all();

        return array_merge($attivi, $this->passaggiAnnullatiDaSeguire($gruppi->pluck('immobile_id')->unique()->all(), $fine));
    }

    /**
     * Beta.51, §6.3: i passaggi **annullati** che il piano deve ancora seguire. Vendita, usufrutto o successione annullati, portati al
     * passaggio padre (una vendita con il box è uno solo), con la decorrenza entro la fine dell'esercizio del piano, di cui il piano ha
     * quote nate dopo la registrazione e prima dell'annullamento che l'annullamento avrebbe cambiato: la regola è quella degli avvisi
     * dell'annullamento (`QuoteNateDopoIlPassaggio`), una sola per tutte e due. Le quote di un ricalcolo fatto dopo l'annullamento hanno
     * già la titolarità di prima e non contano: lo dice la chiave `annullamento.quota_max_id` del registro, in congiunzione con l'ora;
     * per gli annullamenti di prima della .51 vale la sola ora e nel dubbio la guardia scatta. La locazione resta fuori (decisione 32).
     * La chiama `passaggiDaSeguire()`, dopo il controllo delle rate a giornale, e l'estratto conto, per sapere se le quote dicono ancora di chi è il saldo
     * dell'unità (`GenerateSaldiAction::personeDelSaldoDellUnita()`, Coda 1246).
     *
     * @param list<int> $unitaDelPiano le unità che hanno quote nel piano
     * @return list<Subentro> i passaggi padre, ognuno con `annullato()` vero, nell'ordine in cui sono stati registrati
     */
    public function passaggiAnnullatiDaSeguire(array $unitaDelPiano, \DateTimeInterface|string|null $fine = null): array
    {
        $righe = Subentro::conAnnullati()->whereNotNull('annullato_il')->whereIn('immobile_id', $unitaDelPiano)
            ->whereIn('tipo_passaggio', ['vendita', 'usufrutto', 'successione'])->get(['id', 'subentro_padre_id']);
        if ($righe->isEmpty()) {
            return [];
        }
        $padri = Subentro::conAnnullati()->with(['uscente', 'entrante', 'immobile'])
            ->whereIn('id', $righe->map(fn ($r) => $r->subentro_padre_id ?? $r->id)->unique()->all())
            ->when($fine !== null, fn ($q) => $q->whereDate('decorrenza', '<=', \Carbon\CarbonImmutable::parse($fine)->toDateString()))
            ->orderBy('decorrenza')->orderBy('id')->get();
        if ($padri->isEmpty()) {
            return [];
        }
        $figli = Subentro::conAnnullati()->whereIn('subentro_padre_id', $padri->pluck('id')->all())->orderBy('id')->get()->groupBy('subentro_padre_id');

        return $padri->filter(fn (Subentro $padre) => is_array($padre->registro)
            && \App\Services\Subentro\QuoteNateDopoIlPassaggio::per($padre, collect([$padre])->merge($figli->get($padre->id, collect())), (int) $this->id)->isNotEmpty())
            ->values()->all();
    }

    /*
    |--------------------------------------------------------------------------
    | RELAZIONI
    |--------------------------------------------------------------------------
    */

    /**
     * Ottiene la Gestione (ordinaria/straordinaria) a cui appartiene questo piano.
     * Un piano rate non può esistere al di fuori di una gestione attiva.
     *
     * @return BelongsTo
     */
    /** L'esercizio con cui il piano è stato generato (B2, migrazione 9); nullo sui piani vecchi non travasati. */
    public function esercizio(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Esercizio::class, 'esercizio_id');
    }

    public function gestione(): BelongsTo
    {
        return $this->belongsTo(Gestione::class);
    }

    /**
     * Ottiene il Condominio proprietario di questo piano rate.
     *
     * @return BelongsTo
     */
    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }

    /**
     * Ottiene la configurazione di ricorrenza (es. mensile, bimestrale) 
     * associata alla generazione automatica delle scadenze di questo piano.
     *
     * @return HasOne
     */
    public function ricorrenza(): HasOne
    {
        return $this->hasOne(RicorrenzaRata::class);
    }

    /**
     * Il dettaglio del riparto di questo piano (1.11.0-beta.29): una riga per componente, scritta
     * alla generazione insieme alle quote. Vuoto per i piani generati prima della beta.29 — la
     * stampa allora ricalcola e lo dichiara.
     */
    public function righeRiparto(): HasMany
    {
        return $this->hasMany(RigaRiparto::class);
    }

    /**
     * Ottiene tutte le Rate fisiche (scadenze) generate da questo piano.
     * Ogni rata conterrà a sua volta le singole quote addebitate ai condòmini.
     *
     * @return HasMany
     */
    public function rate(): HasMany
    {
        return $this->hasMany(Rata::class);
    }

    /**
     * Ottiene lo storico dei movimenti di budget associati a questo piano.
     * Cruciale per la funzione "Sposta Spesa" e per tracciare i travasi
     * di fondi tra un capitolo e l'altro (Audit Log contabile).
     *
     * @return HasMany
     */
    public function budgetMovements(): HasMany
    {
        return $this->hasMany(BudgetMovement::class);
    }

    /**
     * Ottiene i capitoli di spesa (Conti) coperti da questo piano rate.
     * * CRUCIALE: Il metodo withPivot() carica i campi 'importo' e 'note' dalla 
     * tabella di collegamento. Questo permette al piano rate di coprire un 
     * capitolo anche solo parzialmente (es. finanzio solo 1.000€ su 5.000€ totali).
     *
     * @return BelongsToMany
     */
    public function capitoli(): BelongsToMany
    {
        // `id` nel pivot dalla 1.11.0-beta.31: la riga di `piano_rate_capitoli` è la chiave dei tratti di
        // competenza del capitolo (`competenze_capitolo.piano_rate_capitolo_id`, decisione 20).
        return $this->belongsToMany(Conto::class, 'piano_rate_capitoli', 'piano_rate_id', 'conto_id')
                    ->withPivot(['id', 'importo', 'note'])
                    ->withTimestamps();
    }

    /**
     * Ottiene l'amministratore (User) che ha verificato il verbale 
     * e approvato legalmente questo piano rate (Audit Trail).
     *
     * @return BelongsTo
     */
    public function approvatoDa(): BelongsTo
    { 
        return $this->belongsTo(User::class, 'approvato_da_user_id'); 
    }

    /**
     * Le fatture collegate a questo piano rate (solo per piani straordinari).
     */
    public function fatture(): BelongsToMany
    {
        return $this->belongsToMany(FatturaPassiva::class, 'piano_rate_fatture');
    }

    /**
     * Le fatture impreviste o ad personam associate a questo piano rate straordinario.
     */
    public function fattureStraordinarie(): BelongsToMany
    {
        return $this->belongsToMany(FatturaPassiva::class, 'piano_rate_fatture')
                    ->withPivot('importo_collegato')
                    ->withTimestamps();
    }

    /**
     * Coda 858: il compito dell'eccedenza del già versato resta quando il piano torna in bozza; se il piano si elimina non ha più niente da dire, e va
     * via con lui (prima lo toglieva la bozza, passaggio obbligato per eliminare un piano approvato).
     */
    protected static function booted(): void
    {
        static::deleted(function (self $piano) {
            Evento::where('meta->type', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value)->where('meta->context->piano_rate_id', $piano->id)->delete();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | FACTORIES
    |--------------------------------------------------------------------------
    */

    /**
     * Collega esplicitamente la Factory corretta per i test automatizzati.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    protected static function newFactory()
    {
        return PianoRateFactory::new();
    }

    /** @return array{modo: string, rata?: int} */
    public function regolaPregresso(string $segno): array
    {
        return $this->regole_rate['pregresso'][$segno] ?? ['modo' => $this->metodo_distribuzione];
    }

    /** Le scelte dei saldi degli anni prima con i nomi dei due menu del nuovo piano (`PianiRateNew.vue`, `sceltePregresso`), senza «(consigliata)». */
    public const PAROLE_PREGRESSO = ['rata_zero' => 'Rata 0 separata', 'prima_rata' => 'Prima rata', 'rata' => 'Una rata a scelta',
        'tutte_rate' => 'Tutte le rate in parti uguali', 'esaurimento' => 'A esaurimento'];

    /**
     * Le due regole dei saldi degli anni prima (PR 86, Coda 782) in parole, per il registro delle modifiche e per la scheda del piano: «Debiti pregressi:
     * «Una rata a scelta», la rata 3 · Crediti pregressi: «A esaurimento»». Null per un piano senza le due regole, che ha il solo metodo di una volta.
     *
     * @param  mixed  $regole  `regole_rate`, come array o come il JSON della colonna
     */
    public static function regolePregressoInParole(mixed $regole): ?string
    {
        $regole = is_string($regole) ? (json_decode($regole, true) ?: []) : (array) $regole;
        if (! is_array($regole['pregresso'] ?? null)) {
            return null;
        }
        $parti = [];
        foreach (['debiti' => 'Debiti pregressi', 'crediti' => 'Crediti pregressi'] as $segno => $nome) {
            $regola = (array) ($regole['pregresso'][$segno] ?? []);
            $modo = (string) ($regola['modo'] ?? 'rata_zero');
            $parti[] = $nome . ': «' . (self::PAROLE_PREGRESSO[$modo] ?? $modo) . '»' . ($modo === 'rata' ? ', la rata ' . (int) ($regola['rata'] ?? 0) : '');
        }

        return implode(' · ', $parti);
    }

    /**
     * La data da cui parte il calendario delle rate.
     *
     * È `data_prima_scadenza` se l'amministratore l'ha scelta, altrimenti l'inizio della gestione, o quello dell'esercizio del piano se viene dopo
     * (1.13.0-beta.6, Coda 1235, decisione 1697). La gestione ordinaria resta la stessa di anno in anno: con «Apri il 2027» continua a cominciare il
     * 01/01/2026, e un piano del 2027 nasceva con le rate del 2026. Una gestione che comincia dopo l'esercizio (il riscaldamento da ottobre) comanda ancora lei.
     *
     * `NULL` in colonna non è un dato mancante: **è la scelta di seguire la gestione e l'esercizio**. Un piano che non ha una data propria si sposta se
     * uno dei due si sposta, e chi lo vuole fermo mette una data. È la ragione per cui questa colonna non è stata riempita all'indietro sui piani esistenti.
     *
     * ⚠️ La controparte TypeScript è `partenzaCalendario()` in
     * `resources/js/lib/gestionale/pianiRate/calendario.ts`, che l'interfaccia usa per dire
     * all'amministratore da dove partirà. Le due devono rispondere allo stesso modo: è lo
     * schema che nella beta.35 è costato un centesimo di divergenza sul netto da pagare,
     * perché nessuna delle due copie era sbagliata da sola.
     */
    public function dataPartenzaCalendario(): ?\Carbon\CarbonInterface
    {
        if ($this->data_prima_scadenza) {
            return \Carbon\CarbonImmutable::parse($this->data_prima_scadenza);
        }

        $inizioGestione = $this->gestione?->data_inizio;
        if (! $inizioGestione) {
            return null;
        }
        $inizioGestione = \Carbon\CarbonImmutable::parse($inizioGestione);
        $inizioEsercizio = app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($this)?->data_inizio;

        return $inizioEsercizio === null ? $inizioGestione : $inizioGestione->max(\Carbon\CarbonImmutable::parse($inizioEsercizio));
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
            'capitolo' => 'capitoli',
            'rata' => 'rate',
        ];
    }

}