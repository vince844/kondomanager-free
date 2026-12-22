<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\RegistraLeModifiche;
use App\Traits\SottoLaGuardiaDegliEsercizi;

/**
 * Modello Saldo
 * * Rappresenta un singolo "cassetto" finanziario del Wallet di un condòmino.
 * A differenza delle versioni precedenti, ogni saldo è ora vincolato a una specifica
 * gestione (Ordinaria, Straordinaria, ecc.): un credito maturato su una gestione non copre
 * da solo un debito su un'altra.
 */
class Saldo extends Model
{
    use RegistraLeModifiche;

    // 1.13.0-beta.2: in un esercizio approvato o bloccato non si crea, non si modifica e non si cancella (la guardia comune degli esercizi).
    use SottoLaGuardiaDegliEsercizi;

    protected $table = 'saldi';

    /**
     * Campi assegnabili massivamente.
     * Abbiamo aggiunto gestione_id e is_applicato per supportare il nuovo sistema a Wallet.
     */
    protected $fillable = [
        'esercizio_id',   // L'esercizio di riferimento (es. 2026)
        'condominio_id',  // Il condominio di appartenenza
        'anagrafica_id',  // Il soggetto (proprietario/inquilino)
        'immobile_id',    // L'unità immobiliare specifica
        'gestione_id',    // La gestione a cui appartiene il debito/credito (Novità v1.9)
        'piano_rate_id',  // Il piano rate che ha assorbito questo saldo (chi ha chiuso il lucchetto)
        'subentro_id',    // Il passaggio di titolarità che ha generato la riga di conguaglio (B2, D9); nullo per i saldi ordinari
        'passaggio_id',   // Il passaggio a cui l'amministratore ha legato la riga scritta dal Wallet (1.11.0-beta.53); nullo per i saldi ordinari e per le righe di un passaggio
        // Positivo = DEBITO del condòmino, negativo = CREDITO. È la convenzione di tutto il
        // progetto — vedi `docs/architettura_saldi_iniziali.md`. Il commento diceva il
        // contrario, e stava proprio sulla riga che chiunque legge per capire il segno.
        'saldo_iniziale', // Debito (+) o Credito (-) pregresso in centesimi
        'saldo_finale',   // Saldo risultante a fine esercizio
        'origine',        // 'manuale', 'importato', 'automatico'
        'is_applicato',   // Se true, il saldo è bloccato perché già inserito in un piano rate (Novità v1.9)
        'fornitore_id',
        'descrizione',
        // L'origine del pregresso dichiarata dall'amministratore (1.12.0-beta.4): esercizio, con_il_piano, prima_del_primo; nulla = non
        // dichiarata. Non tocca l'importo: si dichiara anche su un saldo fermo in un piano emesso. Chi e quando, accanto.
        'origine_dichiarata',
        'esercizio_origine_id',
        'origine_dichiarata_da',
        'origine_dichiarata_il',
        // La chiusura dell'esercizio che ha scritto la riga (1.13.0-beta.3): il conguaglio riportato. Nulla per tutte le altre.
        'chiusura_id',
    ];

    /**
     * Cast degli attributi.
     * Gestiamo i saldi come integer (centesimi) per evitare problemi di approssimazione decimale.
     */
    protected $casts = [
        'saldo_iniziale' => 'integer',
        'saldo_finale'   => 'integer',
        'is_applicato'   => 'boolean',
        'origine'        => 'string',
        'origine_dichiarata_il' => 'datetime',
    ];

    /**
     * Le righe che occupano il posto di un saldo: uno per persona (o uno solidale, senza persona), gestione, unità ed esercizio. Le righe
     * del conguaglio di un passaggio (`subentro_id`) e quelle legate a un passaggio (`passaggio_id`) non lo occupano: dopo un passaggio
     * chi entra deve poter avere il suo pregresso sulla stessa gestione. La usano la scheda dei saldi e l'importazione.
     */
    public function scopePostoOccupato(Builder $query, int $esercizioId, ?int $gestioneId, int $immobileId, ?int $anagraficaId): Builder
    {
        return $query->where('esercizio_id', $esercizioId)
            ->where('gestione_id', $gestioneId)
            ->where('immobile_id', $immobileId)
            ->where('anagrafica_id', $anagraficaId)
            ->whereNull('subentro_id')
            ->whereNull('passaggio_id')
            // Il riporto della chiusura (1.13.0-beta.3) non occupa il posto di una riga scritta a mano: le due si sommano.
            ->whereNull('chiusura_id');
    }

    // --- RELAZIONI ---

    /** L'esercizio d'origine del pregresso, dichiarato dall'amministratore (1.12.0-beta.4). */
    public function esercizioOrigine(): BelongsTo
    {
        return $this->belongsTo(Esercizio::class, 'esercizio_origine_id');
    }

    /** La chiusura dell'esercizio che ha scritto questa riga: il conguaglio dell'anno approvato, portato nel nuovo (1.13.0-beta.3). */
    public function chiusura(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestionale\ChiusuraEsercizio::class, 'chiusura_id');
    }

    /** La riga viene dalla chiusura di un esercizio: non si modifica e non si cancella da sola. */
    public function delRiporto(): bool
    {
        return $this->chiusura_id !== null;
    }

    /**
     * Dove va il saldo scritto a mano che corregge una riga del riporto (Coda 1112, decisione 1577). Il caso: dopo «Blocca», Bianchi ha la rata 1 del
     * «Preventivo 2027» emessa; il saldo di − € 50,00 non cambia le rate e quel piano non si ricalcola. Lo prende il prossimo piano della gestione che
     * applica i saldi, con le parole che il programma usa già per un saldo scritto dopo la generazione (`AvvisoSpeseNegative`): un ordinario li applica,
     * uno straordinario solo se generato subito (`GeneratePianoRateAction::saldiSiApplicano`).
     */
    public const FRASE_DOVE_VA_IL_SALDO = 'Il saldo scritto a mano non cambia le rate già emesse, e un piano che ne ha non lo prende: lo prende il prossimo piano della gestione che applica i saldi.';

    /**
     * Perché una riga del riporto non si modifica, non si sblocca e non si cancella da qui; null se la riga non è del riporto. La frase sta in
     * un posto solo, con l'anno dell'esercizio d'origine («2026», o «2025/2026» per un esercizio a cavallo).
     *
     * Con l'esercizio d'origine bloccato, o con quello della riga bloccato (l'anno dopo, che si annulla prima), «Annulla l'approvazione» e «Rifai le
     * scelte» si rifiutano (`ChiusuraDellEsercizio::siAnnulla`): la frase dice allora la strada che resta, un saldo scritto a mano nell'esercizio in
     * corso, dove vanno i saldi nuovi (Coda 1096).
     */
    public function fraseDelRiporto(): ?string
    {
        if (! $this->delRiporto()) {
            return null;
        }
        $origine = $this->esercizioOrigine ?? $this->chiusura?->esercizio;
        $anni = $origine !== null ? \App\Services\Gestionale\Esercizi\AggancioDellaGestione::anni($origine) : null;
        $di = $anni !== null ? ' del ' . $anni : ' dell\'esercizio';
        // Lo stato si legge anche quando l'esercizio è stato caricato con alcune colonne soltanto.
        $stato = $origine === null ? null : ($origine->getAttributes()['stato'] ?? Esercizio::whereKey($origine->getKey())->value('stato'));
        // Coda 1112 (decisione 1577): la frase dice anche dove va quel saldo, perché le rate già emesse non cambiano.
        $correzione = ': non si toglie più, e una correzione si fa con un saldo scritto a mano nell\'esercizio in corso. ' . self::FRASE_DOVE_VA_IL_SALDO;
        if ($stato === Esercizio::BLOCCATO) {
            return 'Questa riga viene dalla chiusura' . $di . ', che è bloccato' . $correzione;
        }
        // Anche con l'esercizio della riga bloccato: «Annulla l'approvazione» chiede di annullare prima quella dell'anno dopo, che non si annulla più.
        $dellaRiga = $this->relationLoaded('esercizio') ? $this->esercizio : ($this->esercizio_id === null ? null : Esercizio::find($this->esercizio_id, ['id', 'nome', 'stato', 'data_inizio', 'data_fine']));
        if ($dellaRiga !== null && $dellaRiga->stato === Esercizio::BLOCCATO) {
            return 'Questa riga viene dalla chiusura' . $di . ' ed è ' . \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($dellaRiga, 'nel') . ', che è bloccato' . $correzione;
        }

        return 'Questa riga viene dalla chiusura' . $di . ': si toglie con «Annulla l\'approvazione» o «Rifai le scelte».';
    }

    /**
     * Il passaggio di titolarità da cui nasce questa riga di conguaglio (B2, 1.11.0-beta.31). Le due
     * righe della coppia — credito all'uscente, debito all'entrante — portano lo stesso `subentro_id`
     * e sommano zero: `SaldoInizialeController` non ne tocca una sola (invariante 19).
     */
    public function subentro()
    {
        return $this->belongsTo(\App\Models\Gestionale\Subentro::class, 'subentro_id');
    }

    /**
     * Il passaggio di titolarità a cui l'amministratore ha legato questa riga scritta dal Wallet (1.11.0-beta.53, Coda 244): la parte di
     * una fermata che il programma non sposta. Si lega sempre al passaggio padre, anche per una riga sul box passato con lui. Una riga
     * legata non occupa il posto di un riporto e si toglie quando il passaggio si annulla; non ha mai `subentro_id`.
     */
    public function passaggio(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestionale\Subentro::class, 'passaggio_id');
    }

    /** Una riga del Wallet legata a un passaggio. */
    public function legata(): bool
    {
        return $this->passaggio_id !== null;
    }

    /** Perché una riga dell'arretrato non si modifica né si cancella da sola: il Wallet lo dice con queste parole. */
    public const FRASE_ARRETRATO = 'Questa riga fa parte dell\'arretrato di una successione (la posizione del defunto passata agli eredi: per ogni erede due righe di segno opposto, una al defunto e una all\'erede, che sommano zero): non si modifica e non si cancella da sola. Si toglie annullando il passaggio dallo storico dell\'unità («Passaggi registrati»); se un piano l\'ha già assorbita, resta un saldo manuale di segno opposto in «Saldi iniziali», legato a quel passaggio.';

    /**
     * Perché un saldo scritto a mano non si modifica né si cancella quando una chiusura lo ha già contato (Coda 1227): con «È già questo conguaglio» la
     * chiusura ha portato la differenza fra il conguaglio e questa cifra. Null se nessuna chiusura valida lo ha contato.
     */
    public function fraseContatoNelRiporto(): ?string
    {
        if ($this->delRiporto() || $this->esercizio_id === null || $this->anagrafica_id === null) {
            return null;
        }
        foreach (\App\Models\Gestionale\ChiusuraEsercizio::valide()->where('condominio_id', $this->condominio_id)->with('esercizio:id,nome,data_inizio,data_fine')->orderBy('id')->get() as $chiusura) {
            foreach ((array) ($chiusura->righe['persone'] ?? []) as $r) {
                if (in_array((int) $this->id, array_map('intval', array_column((array) ($r['gia_scritti'] ?? []), 'saldo_id')), true)) {
                    $del = \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($chiusura->esercizio, 'del');

                    return 'Questo saldo è già contato nel conguaglio ' . $del . ': cambiarlo qui lascerebbe sbagliata la differenza che la chiusura ha portato. Si cambia dopo «Annulla l\'approvazione» o «Rifai le scelte» '
                        . $del . '.';
                }
            }
        }

        return null;
    }

    /**
     * Decisione 67 (3): perché un saldo da cui una successione ha calcolato l'arretrato agli eredi non si modifica né si cancella;
     * null se nessuna lo ha letto.
     */
    public function fraseFonteDellArretrato(): ?string
    {
        $successione = \App\Models\Gestionale\Subentro::successioneCheLeggeISaldi([(int) $this->id], (int) $this->condominio_id);
        if ($successione === null) {
            return null;
        }
        $defunto = $successione->uscente?->nome ?? ($successione->registro['nomi']['uscente'] ?? 'questa persona');

        // Rilievo GC12 del giro sulle correzioni: le righe degli eredi possono essere un credito; la correzione che resta è la differenza;
        // e una fonte che è la riga di un conguaglio si toglie annullando quel conguaglio.
        return sprintf('Questo saldo è fra le cifre da cui è calcolato l\'arretrato di %s, passato agli eredi con la successione del %s: cambiarlo qui lascerebbe sbagliate le righe degli eredi. Per correggerlo annulla la successione dallo storico dell\'unità («Passaggi registrati»), correggi il saldo (se è una riga di conguaglio, annulla quel conguaglio) e registra di nuovo la successione; se la successione non si può più annullare, scrivi agli eredi un saldo manuale per la differenza, ogni erede per la sua quota.',
            // Il giorno della successione è quello del decesso (`dataDellAtto`: nella successione tardiva la decorrenza è il primo giorno del primo esercizio non chiuso dopo (1407), 1143).
            $defunto, \Carbon\CarbonImmutable::parse($successione->dataDellAtto())->locale('it')->translatedFormat('j F Y'));
    }

    /**
     * Rilievo L1 della Fase 1-bis: una gamba del conguaglio di una successione con l'arretrato agli eredi. Conguaglio e arretrato fanno un
     * conto solo, e l'annullamento del solo conguaglio si rifiuta: la strada è annullare il passaggio.
     */
    public const FRASE_CONGUAGLIO_CON_ARRETRATO = 'Questa riga fa parte del conguaglio di una successione con l\'arretrato agli eredi: conguaglio e arretrato fanno un conto solo, e la riga non si modifica né si cancella da sola. Si toglie annullando la successione dallo storico dell\'unità («Passaggi registrati»); se un piano l\'ha già assorbita, resta un saldo manuale di segno opposto in «Saldi iniziali», legato a quel passaggio.';

    /** Una delle righe dell'arretrato di una successione (1.11.0-beta.44, decisione 65), non del conguaglio. */
    public function dellArretrato(): bool
    {
        return $this->subentro_id !== null && in_array((int) $this->id, $this->subentro?->saldiDellArretrato() ?? [], true);
    }

    /**
     * Ottiene la gestione associata a questo specifico saldo.
     * Fondamentale per dividere i debiti (es. Ordinaria vs Lavori Tetto).
     */
    public function gestione(): BelongsTo
    {
        return $this->belongsTo(Gestione::class);
    }

    /**
     * Il piano rate che ha assorbito questo saldo, cioè chi ha chiuso il
     * lucchetto. Null quando il saldo è libero: senza questo legame lo sblocco
     * andava dedotto leggendo le quote generate, e ogni ricalcolo lo perdeva.
     */
    public function pianoRate(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestionale\PianoRate::class, 'piano_rate_id');
    }

    /**
     * Questo saldo è ormai intoccabile?
     *
     * Non basta che sia stato assorbito da un piano: finché quel piano non è
     * emesso o incassato è ancora interamente riscrivibile, e vietare la
     * correzione del saldo che lo alimenta sarebbe più severo di quanto il
     * sistema sia con il piano stesso.
     *
     * Restano bloccati i saldi con `is_applicato` ma senza titolare: sono i
     * debiti verso fornitori e i dati storici anteriori alla beta.32, per i
     * quali non è possibile stabilire quale piano li tenga.
     */
    public function eBloccato(): bool
    {
        if ($this->pianoRate) {
            return $this->pianoRate->eImmutabile();
        }

        return (bool) $this->is_applicato;
    }

    /**
     * Dove scrive i suoi saldi un passaggio (coppie del conguaglio, arretrato agli eredi, coppie del versamento degli eredi): i saldi stanno solo
     * nell'esercizio in corso (decisione 1081; tabella stato × azione, righe S04, S05, S06). Una riga che verrebbe in un altro esercizio (il piano del
     * 2026 terminato, approvato o bloccato) va nell'in corso, con quell'esercizio come origine dichiarata: le colonne dell'origine si scrivono in coppia,
     * come fa l'importatore (`LivelloSaldi`), perché `LetturaDebiti` le legge insieme (scettico della tappa 1, B9; laboratorio, K87). Senza un esercizio
     * della riga, l'in corso senza origine. Senza un in corso, la riga resta dove la voleva il piano solo se quell'esercizio riceve registrazioni.
     *
     * @return array{0: ?int, 1: array<string, mixed>} l'esercizio, e le colonne dell'origine da aggiungere alla riga
     */
    public static function doveScriveIlPassaggio(int $condominioId, int|string|null $esercizioDellaRiga): array
    {
        $inCorso = Esercizio::apertoPiuRecente($condominioId)?->id;
        if ($esercizioDellaRiga === null || $esercizioDellaRiga === '') {
            return [$inCorso, ['esercizio_origine_id' => null]];
        }
        $esercizioDellaRiga = (int) $esercizioDellaRiga;
        if ($inCorso === null || (int) $inCorso === $esercizioDellaRiga) {
            $stato = Esercizio::whereKey($esercizioDellaRiga)->value('stato');

            return [$inCorso ?? (Esercizio::statoScrivibile($stato) ? $esercizioDellaRiga : null), ['esercizio_origine_id' => null]];
        }

        return [(int) $inCorso, ['esercizio_origine_id' => $esercizioDellaRiga, 'origine_dichiarata' => \App\Services\Gestionale\Debiti\OriginePregresso::ESERCIZIO,
            'origine_dichiarata_da' => auth()->id(), 'origine_dichiarata_il' => now()]];
    }

    /**
     * Perché la correzione di questo saldo (modifica, sblocco, eliminazione) non si fa per il suo esercizio, o null (decisione 1105; tabella stato ×
     * azione, riga S02): in un esercizio approvato o bloccato il saldo non cambia più; in un terminato si corregge finché nessun piano l'ha preso, e preso
     * da un piano si corregge dal piano. Nell'in corso valgono le regole di prima (il muro del piano emesso, `eBloccato`). Lo chiedono la pagina dei saldi e
     * la situazione debitoria del fornitore, prima delle altre regole.
     *
     * @param string $verbo «modifica», «sblocca», «elimina»
     */
    public function fraseDellEsercizio(string $verbo): ?string
    {
        $esercizio = $this->esercizio_id === null ? null : Esercizio::find($this->esercizio_id);
        if ($esercizio === null) {
            return null;
        }
        if ($esercizio->chiusoAllaScrittura()) {
            return sprintf('Il saldo è nell\'esercizio %s, che non cambia più: non si %s. Una differenza si registra in «Saldi iniziali», nell\'esercizio in corso.',
                $esercizio->nomeEStato(), $verbo);
        }
        if ($esercizio->terminato() && $this->fornitore_id === null && ($this->piano_rate_id !== null || $this->is_applicato) && ! $this->eBloccato()) {
            $piano = $this->pianoRate?->nome;

            return sprintf('Il saldo è dell\'esercizio %s, e %s l\'ha già preso: si corregge dal piano, non da qui.', $esercizio->nomeEStato(),
                $piano === null ? 'un piano rate' : "il piano rate «{$piano}»");
        }

        return null;
    }

    /**
     * L'esercizio contabile in cui questo saldo è stato registrato come "iniziale".
     */
    public function esercizio(): BelongsTo
    { 
        return $this->belongsTo(Esercizio::class); 
    }

    /**
     * Il condominio di riferimento.
     */
    public function condominio(): BelongsTo
    { 
        return $this->belongsTo(Condominio::class); 
    }

    /**
     * Il condòmino a cui appartiene questo debito/credito.
     */
    public function anagrafica(): BelongsTo
    { 
        return $this->belongsTo(Anagrafica::class); 
    }

    /**
     * L'unità immobiliare a cui è agganciato il saldo (per gestire la solidarietà nel subentro).
     */
    public function immobile(): BelongsTo
    { 
        return $this->belongsTo(Immobile::class); 
    }

    // --- HELPER METODS ---

    // `isDebito()` e `isCredito()` sono stati RIMOSSI nella beta.43. Erano invertiti rispetto
    // alla convenzione del progetto — `isDebito()` rispondeva `saldo_iniziale < 0` — e non
    // avevano un solo chiamante in tutto il codice. Non sono stati corretti ma tolti: un
    // metodo con quel nome è esattamente ciò che qualcuno chiamerebbe in buona fede scrivendo
    // logica sui segni, e avrebbe ottenuto il verso opposto senza alcun modo di accorgersene.
    // Chi serve, scriva il confronto: è una riga, e si legge.
}