<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Subentro\FrasiObbligati;
use App\Services\Subentro\RegolaDelPiano;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use App\Traits\ContaNelGesto;

/**
 * Un passaggio di titolarità registrato: l'evento datato con un autore (tabella `subentri`, B2).
 *
 * Progetto `docs/subentro_e_competenza_temporale.md` §4.4 e decisioni 13–14; interfaccia nel §6 di
 * `pertinenze_vendita_locazione.md` («Registra passaggio»). Chi esce, chi entra, con che ruolo, da che
 * data, con quale titolo; le due righe della pivot che chiude e apre; la coppia di conguaglio in `saldi`
 * che gli appartiene (D9: somma zero, mai le rate emesse). `nota_cancello` è la nota del cancello (1).
 *
 * Lo scrive `RegistraSubentroAction` (S5). Le colonne di S5 (`documento_id`, `data_fine_locazione`,
 * `regime_contratto`, `nota_conguaglio`, `subentro_padre_id`) arrivano con l'ottava migrazione di B2.
 *
 * Più persone che escono con lo stesso atto (1.12.0-beta.14, decisione 705) sono un **insieme**: un passaggio per persona, scritti insieme da
 * `RegistraPassaggiInsiemeAction`, con `insieme_id` = l'id del primo su tutti, anche sul primo ({@see membriDellInsieme()}).
 */
class Subentro extends Model
{
    use ContaNelGesto;

    protected $table = 'subentri';

    public const TIPI_PASSAGGIO = ['vendita', 'inizio_locazione', 'fine_locazione', 'usufrutto', 'successione'];

    /**
     * La successione per legato (1.11.0-beta.44, decisioni 65 e 66): chi entra riceve l'unità per testamento e non eredita il
     * patrimonio, quindi l'arretrato del defunto resta a suo nome («eredi di …») e per le bozze valgono le regole della vendita.
     * Come la riserva, un marcatore nel `registro` e non una colonna.
     */
    public const LEGATO = 'legato';

    /** Decisione 65 (2): l'arretrato del defunto passa agli eredi per quota, o resta a suo nome («eredi di …»). */
    public const ARRETRATO_AGLI_EREDI = 'eredi';
    public const ARRETRATO_AL_DEFUNTO = 'defunto';

    /**
     * Decisione 483: nella successione, gli interessi del defunto dopo il decesso. «Si fermano al decesso»: nella proposta degli interessi del defunto, sulle
     * rate delle unità del passaggio, l'ultimo giorno contato è il giorno prima del decesso; «continuano a suo nome»: la proposta continua a contare i giorni.
     * Di serie la prima con l'arretrato agli eredi, la seconda con l'arretrato a nome del defunto ({@see interessiDiSerie()}). La scelta sta nella colonna
     * `interessi_del_defunto`, sul passaggio e su quelli delle pertinenze, e nel registro (`arretrato.interessi_del_defunto`); l'annullamento la toglie.
     */
    public const INTERESSI_AL_DECESSO = 'al_decesso';
    public const INTERESSI_CONTINUANO = 'continuano';

    /**
     * Decisioni 72 e 73 (1.11.0-beta.48): nella successione e nel legato, con l'arretrato a nome del defunto, il conguaglio si
     * sceglie, senza preselezione. Nella richiesta i valori sono `scrivi` e `non_scrivere`; nel registro, `scritto` e `non_scritto`.
     * Decisione 77 (1.11.0-beta.50): le stesse due voci alla fine di una locazione, con un nuovo inquilino o senza.
     */
    public const SCRIVI_IL_CONGUAGLIO = 'scrivi';
    public const NON_SCRIVERE_IL_CONGUAGLIO = 'non_scrivere';
    public const CONGUAGLIO_SCRITTO = 'scritto';
    public const CONGUAGLIO_NON_SCRITTO = 'non_scritto';

    /**
     * La vendita con riserva d'usufrutto (1.11.0-beta.38, decisione 28): una **vendita** — per la solidarietà, la copia
     * autentica e la regola delle straordinarie — in cui chi vende resta sulla stessa quota come usufruttuario. Il
     * marcatore sta nel `registro` e non in una colonna: nessun passaggio registrato prima può esserlo, perché fino alla
     * beta.38 la riserva era rifiutata.
     */
    public const RISERVA_USUFRUTTO = 'riserva_usufrutto';

    protected $fillable = [
        'condominio_id', 'immobile_id', 'subentro_padre_id', 'insieme_id', 'anagrafica_uscente_id', 'anagrafica_entrante_id',
        'riga_uscente_id', 'riga_entrante_id', 'tipologia', 'tipo_passaggio', 'decorrenza', 'data_atto',
        'data_fine_locazione', 'regime_contratto', 'estremi_titolo', 'copia_autentica_il', 'documento_id',
        'nota', 'nota_cancello', 'nota_conguaglio', 'conguaglio_annullato_il', 'nota_annullamento_conguaglio', 'utente_id',
        'annullato_il', 'annullato_da', 'nota_annullamento', 'registro', 'interessi_del_defunto', 'interessi_eredi',
    ];

    protected $casts = [
        'decorrenza' => 'date:Y-m-d',
        // Decisione 1113: la data dell'atto quando la titolarità cambia dopo, dal primo giorno del primo esercizio dopo che non è chiuso (1407); vuota, è la decorrenza.
        'data_atto' => 'date:Y-m-d',
        'copia_autentica_il' => 'date:Y-m-d',
        'data_fine_locazione' => 'date:Y-m-d',
        'conguaglio_annullato_il' => 'datetime',
        'annullato_il' => 'datetime',
        'registro' => 'array',
        // Decisioni 493 (14) e 494 (2): le otto scelte sugli interessi degli eredi cambiate per questa sola successione; null: le regole del condominio.
        'interessi_eredi' => 'array',
    ];

    /**
     * Un passaggio annullato (1.11.0-beta.37, decisione 27) **resta nella tabella** — lo storico lo mostra, con la data,
     * chi l'ha annullato e perché — ma nessun conto lo legge più: questo scope lo nasconde a ogni lettura del modello,
     * relazioni comprese (`TitolaritaImmobile::subentriComeUscente()`, `Immobile::subentri()`, la nota di solidarietà,
     * il conguaglio, il prospetto degli oneri, l'emissione). Chi deve vederlo lo chiede con `Subentro::conAnnullati()`:
     * lo storico, l'annullamento stesso e il binding delle rotte (`Immobile::subentriConAnnullati`, per un rifiuto
     * leggibile). Le guardie che impediscono di cancellare una persona o un'unità non lo vedono, per scelta (verbale
     * della beta.37): le chiavi esterne verso `subentri` sono `nullOnDelete` o in cascata, e i nomi restano nel registro.
     * Le letture dirette della tabella (`DB::table('subentri')`) non passano da qui e filtrano da sé.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('non_annullati', fn ($query) => $query->whereNull($query->getModel()->getTable() . '.annullato_il'));
    }

    public function scopeConAnnullati($query)
    {
        return $query->withoutGlobalScope('non_annullati');
    }

    /** La data dell'atto: quella scritta quando la titolarità cambia dopo (decisione 1113), altrimenti la decorrenza. */
    public function dataDellAtto(): ?\Illuminate\Support\Carbon
    {
        return $this->data_atto ?? $this->decorrenza;
    }

    public function annullato(): bool
    {
        return $this->annullato_il !== null;
    }

    /** Decisione 483: la scelta di serie per gli interessi del defunto dopo il decesso, dalla strada dell'arretrato. */
    public static function interessiDiSerie(?string $arretrato): string
    {
        return $arretrato === self::ARRETRATO_AGLI_EREDI ? self::INTERESSI_AL_DECESSO : self::INTERESSI_CONTINUANO;
    }

    /**
     * Decisione 47 (1.11.0-beta.42, rilievo W5): il passaggio ha un conguaglio. L'inizio locazione no, e la fine locazione solo con
     * un nuovo inquilino (con quello che entra, o il suo nome nel registro se l'anagrafica è stata cancellata): è la stessa regola
     * di `AnteprimaPassaggio::conguaglio()`. Un passaggio senza conguaglio non prende nessun piano, anche se registrato prima. Dalla
     * 1.11.0-beta.50 la fine senza un nuovo inquilino ha un conguaglio quando c'è la scelta (decisione 77): lo dice il registro
     * (`haUnConguaglio`), non il tipo.
     */
    public static function tipoHaUnConguaglio(string $tipo, bool $conChiEntra): bool
    {
        return match ($tipo) {
            'inizio_locazione' => false,
            'fine_locazione' => $conChiEntra,
            // Decisione 65 (4): il conguaglio per giorni della vendita, diviso fra gli eredi per quota.
            'successione' => true,
            default => true,
        };
    }

    /**
     * Decisione 77 (1.11.0-beta.50): la fine di una locazione senza un nuovo inquilino ha un conguaglio quando il suo registro porta la
     * scelta (`conguaglio.scelta`, «Scrivi» o «Non scriverlo»), che si chiede solo se l'anteprima propone coppie. La regola di lettura è
     * sicura per i passaggi di prima della .50, che la chiave non l'hanno. La scelta è una sola per l'unità e le pertinenze spuntate, e
     * sta nel registro del padre: il figlio della pertinenza la legge da lì.
     */
    public function haUnConguaglio(): bool
    {
        return self::tipoHaUnConguaglio((string) $this->tipo_passaggio, $this->anagrafica_entrante_id !== null || ! empty($this->registro['nomi']['entrante'] ?? null))
            || ($this->tipo_passaggio === 'fine_locazione' && isset($this->capo()->registro['conguaglio']['scelta']));
    }

    /** Il passaggio dell'unità principale: il padre per la riga di una pertinenza, sé stesso altrimenti. */
    public function capo(): self
    {
        return $this->subentro_padre_id !== null ? ($this->padre ?? $this) : $this;
    }

    /**
     * Le parole del conguaglio di questo passaggio, per le frasi che lo ricordano dopo la registrazione: «della successione», «della fine
     * locazione di Ines», «del cambio d'inquilino fra Ines e Luca» (1.11.0-beta.50: prima tutte dicevano «della successione»).
     */
    public function conguaglioInParole(): string
    {
        $uscente = $this->uscente?->nome ?? ($this->registro['nomi']['uscente'] ?? null);
        $entrante = $this->entrante?->nome ?? ($this->registro['nomi']['entrante'] ?? null);

        return match (true) {
            $this->successione() => 'della successione',
            $this->tipo_passaggio === 'fine_locazione' && $entrante !== null => $uscente !== null ? sprintf('del cambio d\'inquilino fra %s e %s', $uscente, $entrante) : 'del cambio d\'inquilino',
            $this->tipo_passaggio === 'fine_locazione' => $uscente !== null ? sprintf('della fine locazione di %s', $uscente) : 'della fine locazione',
            default => 'del passaggio',
        };
    }

    /** L'unico punto che dice se questo passaggio è una vendita con riserva d'usufrutto: vedi `RISERVA_USUFRUTTO`. */
    public function riservaUsufrutto(): bool
    {
        return $this->tipo_passaggio === 'vendita' && ($this->registro['sottotipo'] ?? null) === self::RISERVA_USUFRUTTO;
    }

    /** La successione (1.11.0-beta.44): muore un proprietario o un nudo proprietario, e gli eredi entrano nello stesso ruolo. */
    public function successione(): bool
    {
        return $this->tipo_passaggio === 'successione';
    }

    /** La successione per legato: vedi `LEGATO`. */
    public function legato(): bool
    {
        return $this->successione() && ($this->registro['sottotipo'] ?? null) === self::LEGATO;
    }

    /**
     * Gli eredi della successione, dal registro (decisione 65): persona, quota **ereditata** (non la somma della riga, se l'erede era già
     * titolare: lezione della decisione 36) e riga aperta. Vuoto per gli altri tipi.
     *
     * @return list<array{anagrafica_id: int, quota: float, riga_id: ?int}>
     */
    public function eredi(): array
    {
        return self::elencoDiChiRiceve((array) ($this->registro['eredi'] ?? []));
    }

    /**
     * L'estinzione con l'accrescimento (1.11.0-beta.44): l'usufrutto di chi muore va agli usufruttuari che restano, in proporzione, e la
     * nuda resta nuda. Dal registro, come gli eredi: persona, quota ricevuta (non la somma della riga) e riga aperta. Vuoto altrimenti.
     *
     * @return list<array{anagrafica_id: int, quota: float, riga_id: ?int}>
     */
    public function accrescimento(): array
    {
        return $this->estinzioneUsufrutto() ? self::elencoDiChiRiceve((array) ($this->registro['accrescimento'] ?? [])) : [];
    }

    public function conAccrescimento(): bool
    {
        return $this->accrescimento() !== [];
    }

    /**
     * Chi riceve la quota quando le persone che entrano sono più di una e il passaggio ne nomina una sola: gli eredi della successione,
     * gli usufruttuari dell'accrescimento. Vuoto per gli altri passaggi.
     *
     * @return list<array{anagrafica_id: int, quota: float, riga_id: ?int}>
     */
    public function destinatari(): array
    {
        return $this->successione() ? $this->eredi() : $this->accrescimento();
    }

    /** @return list<array{anagrafica_id: int, quota: float, riga_id: ?int}> */
    private static function elencoDiChiRiceve(array $elenco): array
    {
        return array_values(array_map(fn ($e) => ['anagrafica_id' => (int) $e['anagrafica_id'], 'quota' => (float) $e['quota'], 'riga_id' => isset($e['riga_id']) ? (int) $e['riga_id'] : null], $elenco));
    }

    /**
     * Le righe di `saldi` dell'arretrato del defunto (decisione 65, 2): due per erede, gestione, unità ed esercizio, con il
     * `subentro_id` del passaggio come le righe del conguaglio. Vuoto se l'arretrato è rimasto a nome del defunto.
     *
     * @return list<int>
     */
    public function saldiDellArretrato(): array
    {
        return array_values(array_map('intval', (array) ($this->registro['arretrato']['saldi'] ?? [])));
    }

    /**
     * Le righe di `saldi` che il passaggio ha scritto per scelta dell'amministratore e che non sono del conguaglio: le spese dopo il decesso della successione
     * tardiva (decisione 1146) e i giorni dell'anno chiuso della vendita (Coda 1008). Si tolgono con il passaggio, non con «Annulla il conguaglio».
     *
     * @return list<int>
     */
    public function saldiDelleScelte(): array
    {
        return array_values(array_map('intval', [...(array) ($this->registro['spese_dopo_il_decesso']['saldi'] ?? []), ...(array) ($this->registro['giorni_dell_anno_chiuso']['saldi'] ?? [])]));
    }

    /**
     * Le righe del passaggio che non sono del conguaglio: l'arretrato del defunto e quelle delle scelte. Portano da una persona all'altra ciò che è rimasto
     * aperto, o i giorni di un anno già approvato: non sono rate dell'anno in cui sono scritte, e il conguaglio di fine anno non le conta fra le quote
     * (Code 1215 e 1216). Restano da incassare a chi le ha.
     *
     * @return list<int>
     */
    public function saldiFuoriDalleQuote(): array
    {
        return array_values(array_unique([...$this->saldiDellArretrato(), ...$this->saldiDelleScelte()]));
    }

    /**
     * Le righe fuori dalle quote ({@see saldiFuoriDalleQuote()}) dei passaggi dati (id della riga => true).
     *
     * @param array<int, int|string|null> $subentroIds
     * @return array<int, true>
     */
    public static function righeFuoriDalleQuote(array $subentroIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $subentroIds))));

        return $ids === [] ? [] : array_fill_keys(self::whereIn('id', $ids)->get(['id', 'registro'])->flatMap(fn (self $s) => $s->saldiFuoriDalleQuote())->all(), true);
    }

    /**
     * Delle righe dell'arretrato, quelle che portano agli eredi gli addebiti a una persona sola del defunto (un contributo, una spesa con la fattura dello
     * studio): sono righe a parte, perché l'addebito non è una quota e il conguaglio le tiene fuori da B. Sono anche fra `saldiDellArretrato()`.
     *
     * @return list<int>
     */
    public function saldiDegliAddebiti(): array
    {
        return array_values(array_map('intval', (array) ($this->registro['arretrato']['addebiti']['saldi'] ?? [])));
    }

    /**
     * Le rate degli addebiti del defunto che la successione ha passato agli eredi: con le righe dell'arretrato (`saldiDegliAddebiti()`), o divisi fra
     * loro sulla stessa rata (gli interessi e le spese senza fattura, `arretrato.accessori`).
     *
     * @return list<int>
     */
    public function rateDegliAddebitiPassati(): array
    {
        $rate = array_map('intval', (array) ($this->registro['arretrato']['addebiti']['rate'] ?? []));
        $quote = array_values(array_filter(array_map(fn ($r) => (int) ($r['quota_id'] ?? 0), (array) ($this->registro['arretrato']['accessori'] ?? []))));
        if ($quote !== []) {
            $rate = [...$rate, ...RataQuote::whereIn('id', $quote)->pluck('rata_id')->map(fn ($id) => (int) $id)->all()];
        }

        return array_values(array_unique($rate));
    }

    /**
     * Le righe di saldo che portano agli eredi gli addebiti del defunto, fra quelle dei passaggi dati (id della riga => true).
     *
     * @param array<int, int|string|null> $subentroIds
     * @return array<int, true>
     */
    public static function righeDegliAddebiti(array $subentroIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $subentroIds))));
        if ($ids === []) {
            return [];
        }

        return array_fill_keys(self::whereIn('id', $ids)->where('tipo_passaggio', 'successione')->get(['id', 'registro'])
            ->flatMap(fn (self $s) => $s->saldiDegliAddebiti())->all(), true);
    }

    /**
     * La successione che ha passato agli eredi l'addebito di ogni rata data (rata => passaggio): l'addebito non si annulla finché il passaggio c'è.
     *
     * @param list<int> $rataIds
     * @param list<int> $condominioIds
     * @return array<int, self>
     */
    public static function passaggiDegliAddebiti(array $rataIds, array $condominioIds): array
    {
        $rataIds = array_flip(array_map('intval', $rataIds));
        if ($rataIds === [] || $condominioIds === []) {
            return [];
        }
        $esito = [];
        foreach (self::whereIn('condominio_id', $condominioIds)->where('tipo_passaggio', 'successione')->orderBy('id')->get() as $s) {
            if (! isset($s->registro['arretrato']['addebiti']) && ! isset($s->registro['arretrato']['accessori'])) {
                continue;
            }
            foreach ($s->rateDegliAddebitiPassati() as $rataId) {
                if (isset($rataIds[$rataId])) {
                    $esito[$rataId] ??= $s;
                }
            }
        }

        return $esito;
    }

    /** Decisione 67 (3): i saldi del defunto da cui l'arretrato agli eredi è stato calcolato. */
    public function fontiDellArretrato(): array
    {
        return array_values(array_map('intval', (array) ($this->registro['arretrato']['fonti'] ?? [])));
    }

    /**
     * Decisione 67 (3), rilievo X6 della Fase 1-bis: la successione non annullata che ha calcolato il suo arretrato agli eredi anche su
     * uno di questi saldi. Cambiarli sotto le righe degli eredi lascerebbe a loro un debito sbagliato e al defunto un credito finto.
     *
     * @param list<int> $saldoIds
     */
    public static function successioneCheLeggeISaldi(array $saldoIds, int $condominioId): ?self
    {
        $saldoIds = array_map('intval', $saldoIds);

        return self::where('condominio_id', $condominioId)->where('tipo_passaggio', 'successione')->orderByDesc('id')->get()
            ->first(fn (self $s) => array_intersect($s->fontiDellArretrato(), $saldoIds) !== []);
    }

    /**
     * L'arretrato è passato agli eredi con le righe di `saldi`: allora coppia e arretrato sono un conto solo (ciascun erede paga la
     * sua parte dell'anno intero), e il conguaglio da solo non si annulla né si rinuncia.
     */
    public function arretratoAgliEredi(): bool
    {
        return $this->successione() && ($this->registro['arretrato']['scelta'] ?? null) === self::ARRETRATO_AGLI_EREDI && $this->saldiDellArretrato() !== [];
    }

    /**
     * La scelta «Arretrato agli eredi», anche quando il giorno della registrazione non c'era niente da passare: il conguaglio di fine anno del defunto va
     * comunque agli eredi (decisione 1664).
     */
    public function posizioneAgliEredi(): bool
    {
        return $this->successione() && ! $this->legato() && ($this->registro['arretrato']['scelta'] ?? null) === self::ARRETRATO_AGLI_EREDI
            && (int) $this->anagrafica_uscente_id > 0 && $this->pesiDegliEredi() !== [];
    }

    /**
     * Le successioni del condominio che chiudono la posizione del defunto ({@see posizioneAgliEredi()}), dalla prima: se un erede muore a sua volta, la sua
     * successione viene dopo, e passa anche ciò che ha ricevuto.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function conLaPosizioneAgliEredi(int $condominioId): \Illuminate\Support\Collection
    {
        return self::where('condominio_id', $condominioId)->where('tipo_passaggio', 'successione')->whereNull('subentro_padre_id')
            ->orderBy('decorrenza')->orderBy('id')->get()->filter(fn (self $s) => $s->posizioneAgliEredi())->values();
    }

    /** @return array<int, float> erede => quota ereditata, nell'ordine del passaggio (il centesimo di resto al primo) */
    public function pesiDegliEredi(): array
    {
        return array_diff_key(array_column($this->eredi(), 'quota', 'anagrafica_id'), [(int) $this->anagrafica_uscente_id => true]);
    }

    /** @return list<int> l'unità del passaggio e le sue pertinenze */
    public function unitaDelPassaggio(): array
    {
        return array_values(array_unique([(int) $this->immobile_id, ...self::where('subentro_padre_id', $this->id)->pluck('immobile_id')->map(fn ($id) => (int) $id)->all()]));
    }

    /**
     * Chi il passaggio fa entrare: gli eredi della successione e gli usufruttuari dell'accrescimento (`destinatari()`), altrimenti chi
     * entra. Quei passaggi registrano come chi entra una persona sola (decisione 65), e chi cerca le persone di un passaggio con
     * `anagrafica_entrante_id` perderebbe le altre.
     *
     * @return list<int>
     */
    public function entranti(): array
    {
        return $this->destinatari() !== []
            ? array_column($this->destinatari(), 'anagrafica_id')
            : array_values(array_filter([(int) $this->anagrafica_entrante_id]));
    }

    /** La riga che il passaggio ha aperto a `$anagraficaId`, se è fra chi entra (vedi `entranti()`). */
    public function rigaEntranteDi(int $anagraficaId): ?int
    {
        if ($this->destinatari() !== []) {
            return collect($this->destinatari())->firstWhere('anagrafica_id', $anagraficaId)['riga_id'] ?? null;
        }

        return (int) $this->anagrafica_entrante_id === $anagraficaId && $this->riga_entrante_id !== null ? (int) $this->riga_entrante_id : null;
    }

    /**
     * L'estinzione dell'usufrutto. Dalla beta.37 il registro dice il sottotipo; prima no, e l'estinzione si riconosce dalla
     * tipologia del passaggio, «proprietario» (il nudo che torna pieno), come fa lo storico. Non da chi entra: l'estinzione
     * registra come chi entra il primo nudo proprietario (seconda revisione della Fase 1-ter, M2-3).
     */
    public function estinzioneUsufrutto(): bool
    {
        return $this->tipo_passaggio === 'usufrutto'
            && ($this->registro['sottotipo'] ?? ($this->tipologia === 'proprietario' ? 'estinzione' : 'costituzione')) === 'estinzione';
    }

    /**
     * Decisione 31.5 (1.11.0-beta.41): chi paga l'ordinaria dal giorno dell'atto, scelto dall'amministratore alla costituzione
     * o alla riserva d'usufrutto. `usufruttuario` (art. 1004 c.c.) è la regola di legge, e lo è anche per i passaggi
     * registrati prima, che non lo scrivevano: era la regola fissa. Con `voce` l'ordinaria ha seguito le voci, una per una —
     * nella riserva sono passate a chi ha comprato la nuda proprietà le sole voci sul «Proprietario», nella costituzione sono
     * rimaste al nudo proprietario —, e i passaggi che vengono dopo lo devono sapere (`ConguaglioPassaggio::predecessori()`).
     */
    public const ORDINARIA_ALL_USUFRUTTUARIO = 'usufruttuario';
    public const ORDINARIA_COME_LA_VOCE = 'voce';

    public function ordinariaComeLaVoce(): bool
    {
        return ($this->registro['ordinaria_dopo_atto'] ?? null) === self::ORDINARIA_COME_LA_VOCE;
    }

    /**
     * Il passaggio da cui è nata una riga d'usufrutto: la costituzione (che la apre come entrante) o la vendita con riserva
     * (che la riapre per chi vende, e la scrive nel registro). Serve all'estinzione per sapere se quell'usufrutto era nato
     * «come la voce» (rilievo D4 della Fase 1-bis della beta.41). Null per una riga censita a mano o anteriore al registro.
     *
     * Rilievo X5 della Fase 1-bis della 1.11.0-beta.44: una riga aperta da un'estinzione con l'accrescimento (l'usufrutto di chi muore
     * sommato a quello di chi resta) viene dalla riga d'usufrutto della stessa persona che quel passaggio ha chiuso, e si risale alla
     * sua origine. La parte arrivata da chi muore ha la sua origine, che può avere un'altra scelta: qui conta quella della riga propria.
     */
    public static function origineDellUsufrutto(int $rigaId, int $immobileId, int $profondita = 0): ?self
    {
        $costituzione = self::where('immobile_id', $immobileId)->where('tipo_passaggio', 'usufrutto')->where('tipologia', 'usufruttuario')
            ->where('riga_entrante_id', $rigaId)->latest('id')->first();
        if ($costituzione !== null) {
            return $costituzione;
        }

        $riserva = self::vincolaRiservaUsufrutto(self::query()->toBase())->where('immobile_id', $immobileId)->orderByDesc('id')->pluck('id')
            ->map(fn ($id) => self::find($id))->filter()
            ->first(fn (self $s) => in_array($rigaId, $s->righeDelRegistro(), true));
        if ($riserva !== null || $profondita > 20) {
            return $riserva;
        }

        $accrescimento = self::where('immobile_id', $immobileId)->where('tipo_passaggio', 'usufrutto')->orderByDesc('id')->get()
            ->first(fn (self $s) => collect($s->accrescimento())->contains(fn (array $a) => (int) ($a['riga_id'] ?? 0) === $rigaId));
        if ($accrescimento === null) {
            return null;
        }
        $persona = (int) collect($accrescimento->accrescimento())->first(fn (array $a) => (int) ($a['riga_id'] ?? 0) === $rigaId)['anagrafica_id'];
        $propria = \App\Models\TitolaritaImmobile::whereIn('id', $accrescimento->righeDelRegistro())->where('anagrafica_id', $persona)->where('tipologia', 'usufruttuario')
            ->whereKeyNot($rigaId)->orderByDesc('id')->first();

        return $propria === null ? null : self::origineDellUsufrutto((int) $propria->id, $immobileId, $profondita + 1);
    }

    /**
     * Decisione 68 (1): da dove viene la parte arrivata con l'accrescimento a questa riga d'usufrutto — il passaggio dell'accrescimento e
     * l'origine dell'usufrutto di chi è morto —, o null se la riga non è nata da un accrescimento o quell'origine non si conosce.
     *
     * @return array{passaggio: self, origine: self}|null
     */
    public static function origineDellaParteAccresciuta(int $rigaId, int $immobileId): ?array
    {
        $accrescimento = self::where('immobile_id', $immobileId)->where('tipo_passaggio', 'usufrutto')->orderByDesc('id')->get()
            ->first(fn (self $s) => collect($s->accrescimento())->contains(fn (array $a) => (int) ($a['riga_id'] ?? 0) === $rigaId));
        if ($accrescimento === null || $accrescimento->riga_uscente_id === null) {
            return null;
        }
        $origine = self::origineDellUsufrutto((int) $accrescimento->riga_uscente_id, $immobileId);

        return $origine === null ? null : ['passaggio' => $accrescimento, 'origine' => $origine];
    }

    /**
     * La stessa domanda di `riservaUsufrutto()` in SQL, per chi legge `subentri` senza il modello: `RisolutoreTitolari`,
     * nelle sue due forme (D7 via b, rilievo B4 della Fase 1-bis). `$tabella` è il nome con cui `subentri` compare nella
     * query.
     */
    public static function vincolaRiservaUsufrutto(QueryBuilder $query, string $tabella = 'subentri'): QueryBuilder
    {
        return $query->where("{$tabella}.tipo_passaggio", 'vendita')->where("{$tabella}.registro->sottotipo", self::RISERVA_USUFRUTTO);
    }

    /**
     * Gli id delle righe di titolarità che il passaggio ha scritto — chiuse, aperte o modificate —, letti dal registro
     * (1.11.0-beta.37). Vuoto per un passaggio registrato prima, che il registro non l'ha. Lo leggono le due forme della
     * decisione 24 (`TitolaritaImmobile::faParteDiUnPassaggio()` e l'elenco dei titolari), rilievo B7 della beta.38.
     *
     * @return list<int>
     */
    public function righeDelRegistro(): array
    {
        return collect($this->registro['righe'] ?? [])->pluck('id')->filter()->map(fn ($id) => (int) $id)->values()->all();
    }

    public function condominio(): BelongsTo { return $this->belongsTo(Condominio::class); }
    public function immobile(): BelongsTo { return $this->belongsTo(Immobile::class); }
    public function uscente(): BelongsTo { return $this->belongsTo(Anagrafica::class, 'anagrafica_uscente_id'); }
    public function entrante(): BelongsTo { return $this->belongsTo(Anagrafica::class, 'anagrafica_entrante_id'); }
    public function annullatoDa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annullato_da');
    }

    public function utente(): BelongsTo { return $this->belongsTo(User::class, 'utente_id'); }

    /** La coppia di conguaglio (D9): due righe, stesso `subentro_id`, somma zero. */
    public function saldi(): HasMany { return $this->hasMany(Saldo::class, 'subentro_id'); }

    /**
     * Le righe del Wallet che l'amministratore ha legato a questo passaggio (1.11.0-beta.53, Coda 244): la parte di una fermata passata a
     * mano. Si legano al passaggio padre, anche quelle sul box passato con lui; si tolgono quando il passaggio si annulla.
     */
    public function saldiLegati(): HasMany { return $this->hasMany(Saldo::class, 'passaggio_id'); }

    /** Il PDF del titolo allegato al passaggio (S5); documento **dell'unità**, solo dell'amministratore. */
    public function documento(): BelongsTo { return $this->belongsTo(\App\Models\Documento::class, 'documento_id'); }

    /** Per la riga di una pertinenza: il passaggio dell'unità principale. */
    public function padre(): BelongsTo { return $this->belongsTo(self::class, 'subentro_padre_id'); }

    /** Le righe delle pertinenze che questo passaggio ha trascinato con sé. */
    public function pertinenze(): HasMany { return $this->hasMany(self::class, 'subentro_padre_id'); }

    /**
     * Decisione 705: il primo dei passaggi registrati insieme (più persone che escono con lo stesso atto); nullo per un passaggio da solo. Solo sulle
     * righe padre: le righe delle pertinenze restano legate al loro padre con `subentro_padre_id`.
     */
    public function insieme(): BelongsTo { return $this->belongsTo(self::class, 'insieme_id'); }

    /** Decisione 705: il passaggio è stato registrato insieme ad altri, uno per ogni persona che esce con lo stesso atto. */
    public function nellInsieme(): bool
    {
        return $this->insieme_id !== null;
    }

    /**
     * Decisione 705: i passaggi registrati insieme a questo, lui compreso, nell'ordine in cui sono stati scritti (id crescente, il primo è quello
     * dell'`insieme_id`); per un passaggio da solo, lui solo. Le righe padre: le pertinenze di ciascuno si leggono da `pertinenze()`. Con
     * `$conAnnullati` anche quelli annullati (lo storico, l'annullamento): annullati insieme, restano insieme.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public function membriDellInsieme(bool $conAnnullati = false): \Illuminate\Database\Eloquent\Collection
    {
        if ($this->insieme_id === null) {
            return new \Illuminate\Database\Eloquent\Collection([$this]);
        }

        return self::query()->when($conAnnullati, fn ($q) => $q->conAnnullati())
            ->where('insieme_id', $this->insieme_id)->whereNull('subentro_padre_id')->orderBy('id')->get();
    }

    /** La coppia di conguaglio è stata tolta dopo la registrazione (S6), con data e ragione. */
    public function conguaglioAnnullato(): bool { return $this->conguaglio_annullato_il !== null; }

    /**
     * L'amministratore ha rinunciato alla coppia di conguaglio **alla registrazione**: con la sua ragione negli altri tipi, o con
     * la scelta «Non scriverlo» nella successione e nel legato, dove la nota è facoltativa (decisioni 72 e 73, 1.11.0-beta.48), e
     * dalla 1.11.0-beta.50 alla fine di una locazione (decisione 77).
     */
    public function conguaglioRinunciato(): bool
    {
        return ($this->nota_conguaglio !== null && trim((string) $this->nota_conguaglio) !== '') || $this->conguaglioNonScritto();
    }

    /**
     * Fase 1-bis della 1.11.0-beta.50 (R11): a chi il condominio addebita, ricalcolando, i giorni che le parti avevano regolato fra loro.
     * Alla fine di una locazione senza un nuovo inquilino nessuno entra: i giorni dopo l'uscita vanno a chi paga al posto dell'inquilino.
     * Coda 245 (1.11.0-beta.55): dove la locazione continuava con un coinquilino (la regola del piano nel registro), a ciascun conduttore
     * la sua parte, per quota e per giorni.
     */
    public function aChiVannoIGiorni(): string
    {
        return match (true) {
            ($this->registro['conguaglio']['piano'] ?? []) !== [] => 'a ciascun conduttore la sua parte, per quota e per giorni',
            $this->tipo_passaggio === 'fine_locazione' && $this->anagrafica_entrante_id === null && empty($this->registro['nomi']['entrante'] ?? null) => 'i giorni dopo l\'uscita a chi paga al posto dell\'inquilino',
            default => 'a chi entra i suoi giorni',
        };
    }

    /**
     * Decisioni 72 e 73 (1.11.0-beta.48): nella successione e nel legato, con l'arretrato a nome del defunto, il conguaglio è una
     * scelta senza preselezione, e il registro la conserva (`conguaglio.scelta`). «Non scritto» non dichiara un accordo fra le
     * parti: la posizione resta com'è. I passaggi di prima non hanno la chiave, e restano letti dalla nota. Decisione 77
     * (1.11.0-beta.50): lo stesso alla fine di una locazione, dove «Non scriverlo» lascia i giorni dopo l'uscita nelle rate di chi esce.
     */
    public function conguaglioNonScritto(): bool
    {
        return ($this->registro['conguaglio']['scelta'] ?? null) === self::CONGUAGLIO_NON_SCRITTO;
    }

    /**
     * Decisione 46 (1.11.0-beta.42, rilievo W2): ciò che le parti hanno regolato fra loro, con la rinuncia o con l'annullamento del
     * conguaglio — «€ 5,48 sulla gestione Ordinaria 2026» —, dal registro (`regolato_fuori`, per gestione). Null se il passaggio
     * non ha né rinuncia né conguaglio annullato, se il registro non lo dice (passaggi di prima della .42: allora resta la nota) o
     * se sulla gestione chiesta non c'era niente da regolare.
     */
    public function regolatoFuoriInParole(?int $gestioneId = null): ?string
    {
        if (! $this->conguaglioRinunciato() && ! $this->conguaglioAnnullato()) {
            return null;
        }
        $voci = collect($this->registro['regolato_fuori'] ?? [])
            ->filter(fn (array $v) => ($gestioneId === null || (int) ($v['gestione_id'] ?? 0) === $gestioneId)
                && ((int) ($v['importo'] ?? 0) !== 0 || collect($v['persone'] ?? [])->contains(fn ($p) => (int) ($p['importo'] ?? 0) !== 0)));

        // Rilievo R5 (denaro) della Fase 1-bis della .48: la successione con più eredi registrata prima della .48 non ha le cifre di
        // ciascuno nel registro, e la loro somma non è la cifra di nessuno. Le coppie non sono state scritte: non si ricostruiscono, si dice.
        $piuEredi = $this->successione() && count($this->eredi()) > 1;

        return $voci->isEmpty() ? null : $voci->map(fn (array $v) => $piuEredi && ! array_key_exists('persone', $v)
            // Rilievo denaro-g1 del giro sulle correzioni: chi riceve l'unità per legato non è un erede.
            ? sprintf($this->legato() ? 'il conguaglio sulla %s, ma le cifre di ciascuno non sono nel registro' : 'il conguaglio sulla %s, ma le cifre per erede non sono nel registro', FrasiObbligati::gestione($v['gestione'] ?? '?'))
            : self::cifreInParole($v, $this->anagrafica_uscente_id !== null ? (int) $this->anagrafica_uscente_id : null))->join('; ');
    }

    /**
     * Coda 245 (1.11.0-beta.55): alla fine di una locazione con «Non scriverlo» la coppia non entra nei saldi e le parti la regolano fra loro: le cifre per persona, dal
     * registro (`regolato_fuori`), come le dice l'avviso dell'annullamento. Null se il conguaglio è stato scritto (un conguaglio non scritto non si annulla: non ha righe), se non è la fine di una locazione
     * (nella successione e nel legato «Non scriverlo» non dichiara un accordo, decisione 72) o se il registro non ha cifre.
     */
    public function lasciatoFraLeParti(): ?string
    {
        if ($this->tipo_passaggio !== 'fine_locazione' || ! $this->conguaglioNonScritto()) {
            return null;
        }
        $voci = collect($this->registro['regolato_fuori'] ?? [])->filter(fn ($v) => is_array($v) && collect($v['persone'] ?? [])->contains(fn ($p) => (int) ($p['importo'] ?? 0) !== 0));
        if ($voci->isEmpty()) {
            return null;
        }
        $frasi = $voci->map(function (array $v): string {
            $pezzi = collect($v['persone'])->filter(fn ($p) => (int) ($p['importo'] ?? 0) !== 0)
                ->map(fn ($p) => sprintf('%s a %s di %s', \App\Helpers\MoneyHelper::format(abs((int) $p['importo'])), (int) $p['importo'] < 0 ? 'credito' : 'debito', $p['nome'] ?? '?'))->values()->all();
            $ultimo = array_pop($pezzi);

            return sprintf('%s, sulla %s', $pezzi === [] ? $ultimo : implode(', ', $pezzi) . ' e ' . $ultimo, FrasiObbligati::gestione($v['gestione'] ?? '?'));
        });

        $frase = sprintf('Le parti regolano fra loro %s.', $frasi->join('; '));
        // Dove la locazione continua con un coinquilino la coppia di chi esce può lasciare fuori una parte (chi era già uscito): con «Non scriverlo» il gruppo della regola del
        // piano la conserva nel registro, e il prospetto la dice come dice la coppia.
        $gruppi = (array) ($this->registro['conguaglio']['piano'] ?? []);
        $gestioni = $gruppi === [] ? [] : \App\Models\Gestione::whereIn('id', array_unique(array_map(fn ($g) => (int) ($g['gestione_id'] ?? 0), $gruppi)))->pluck('nome', 'id')->map(fn ($n) => (string) $n)->all();
        $resto = RegolaDelPiano::fraseDelRestoFraLeParti($gruppi, (string) ($this->uscente?->nome ?? ($this->registro['nomi']['uscente'] ?? 'chi esce')), $gestioni);

        return $resto === null ? $frase : $frase . ' ' . $resto;
    }

    /**
     * 1.11.0-beta.48 (P3): con più persone dalla parte di chi entra (gli eredi, i nudi che tornano pieni) la somma delle coppie ha
     * segni diversi e non è la cifra di nessuno — «€ 5,48» era € 531,45 a credito di Anna e € 268,47 e € 268,46 a debito di Bruno
     * e Carla —: si dice la cifra di ciascuno. Con una persona sola, la somma come prima. Dalla 1.11.0-beta.50 la locazione porta anche
     * chi esce, che è lo specchio di chi riceve: le parole dicono chi riceve.
     *
     * @param array{gestione?:string, importo?:int, persone?:list<array{anagrafica_id?:int, nome?:string, importo?:int}>} $voce
     */
    private static function cifreInParole(array $voce, ?int $chiEsce = null): string
    {
        $persone = collect($voce['persone'] ?? [])->filter(fn ($p) => (int) ($p['importo'] ?? 0) !== 0 && ($chiEsce === null || (int) ($p['anagrafica_id'] ?? 0) !== $chiEsce))->values();
        if ($persone->count() < 2) {
            return sprintf('%s sulla %s', \App\Helpers\MoneyHelper::format(abs((int) ($voce['importo'] ?? 0))), FrasiObbligati::gestione($voce['gestione'] ?? '?'));
        }
        $pezzi = $persone->map(fn ($p) => sprintf('%s a %s di %s', \App\Helpers\MoneyHelper::format(abs((int) $p['importo'])), (int) $p['importo'] < 0 ? 'credito' : 'debito', $p['nome'] ?? '?'))->all();
        $ultimo = array_pop($pezzi);

        return sprintf('%s e %s sulla %s', implode(', ', $pezzi), $ultimo, FrasiObbligati::gestione($voce['gestione'] ?? '?'));
    }

    /**
     * Una riga di `regolato_per_esercizio` nel registro (Coda 1217): la riga che la coppia avrebbe nei saldi, con lo stesso segno, quando le parti la regolano
     * fra loro. La usano la rinuncia alla registrazione e l'annullamento del conguaglio.
     *
     * @return array{gestione_id: int, immobile_id: int, esercizio_id: ?int, esercizio_origine_id: ?int, anagrafica_id: int, importo: int}
     */
    public static function rigaRegolata(int $gestioneId, int $immobileId, int|string|null $esercizioId, int|string|null $origineId, int $anagraficaId, int $importo): array
    {
        return ['gestione_id' => $gestioneId, 'immobile_id' => $immobileId, 'esercizio_id' => $esercizioId === null ? null : (int) $esercizioId,
            'esercizio_origine_id' => $origineId === null ? null : (int) $origineId, 'anagrafica_id' => $anagraficaId, 'importo' => $importo];
    }

    /**
     * Decisione 46: le coppie del conguaglio, per gestione, nella forma del registro (`regolato_fuori`): l'importo come quello della
     * coppia (positivo se chi entra doveva a chi esce).
     *
     * @param iterable<array{gestione_id:int, gestione:string, importo:int}> $coppie
     * @param array{anagrafica_id:int, nome:string}|null $chiEsce decisione 77 (1.11.0-beta.50): nella locazione anche chi esce, con il segno
     *                                                           dei saldi (la sua riga sarebbe stata a credito: negativa)
     * @param bool $perUnita Coda 245 (1.11.0-beta.55): nel cambio d'inquilino anche le cifre unità per unità (`per_unita`)
     * @return list<array{gestione_id:int, gestione:string, importo:int}>
     */
    public static function regolatoFuoriDalleCoppie(iterable $coppie, ?array $chiEsce = null, bool $perUnita = false): array
    {
        $persone = fn ($g) => [
            ...($chiEsce !== null ? [['anagrafica_id' => (int) $chiEsce['anagrafica_id'], 'nome' => (string) $chiEsce['nome'], 'importo' => -(int) $g->sum('importo')]] : []),
            ...$g->groupBy(fn ($c) => (int) ($c['anagrafica_entrante_id'] ?? 0))
                ->map(fn ($p, $aid) => ['anagrafica_id' => (int) $aid, 'nome' => (string) ($p->first()['entrante_nome'] ?? '?'), 'importo' => (int) $p->sum('importo')])
                ->values()->all(),
        ];

        return collect($coppie)->groupBy(fn ($c) => (int) $c['gestione_id'])
            ->map(fn ($g, $id) => ['gestione_id' => (int) $id, 'gestione' => (string) ($g->first()['gestione'] ?? '?'), 'importo' => (int) $g->sum('importo'),
                // P3 della 1.11.0-beta.48: la cifra di ciascuna persona che entra, per i messaggi con più eredi o più nudi.
                'persone' => $persone($g)]
                // Coda 245 (1.11.0-beta.55): nel cambio d'inquilino (`$perUnita`) le stesse cifre unità per unità (l'unità e le pertinenze spuntate), per il
                // prospetto degli oneri accessori (`RegolaDelPiano::regolatiDelCambio`).
                + ($perUnita ? ['per_unita' => $g->groupBy(fn ($c) => (int) ($c['immobile_id'] ?? 0))->map(fn ($u, $iid) => ['immobile_id' => (int) $iid, 'persone' => $persone($u)])->values()->all()] : []))
            ->values()->all();
    }
}
