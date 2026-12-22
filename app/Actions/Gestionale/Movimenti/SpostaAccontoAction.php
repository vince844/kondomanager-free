<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\DestinazioniDellAcconto;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\ScaloDegliAcconti;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Sposta l'acconto» (Coda 1078, decisioni 1354 e 1358): l'acconto che una persona ha in una gestione dove non ha quote va in un'altra gestione aperta,
 * dove ne ha. Il denaro non si muove: cambia il posto dell'acconto sul conto «Anticipi da condomini». Due strade, secondo la destinazione:
 *
 * - **2a, la persona ha rate emesse da pagare nella destinazione.** Una scrittura sola, `spostamento_acconto`, nella gestione dell'acconto: DARE
 *   «Anticipi da condomini» (l'acconto si consuma) / AVERE «Crediti verso condomini» per ogni quota che paga, con la rata e l'unità della quota. Le
 *   rate si pagano nell'ordine di «Nuovo incasso» ({@see \App\Services\Gestionale\Incassi\OrdineImputazione::rateAperte()}), solo emesse, senza le
 *   quote portate nel nuovo da una chiusura, e **non oltre quanto resta da pagare**. Lo scrive la stessa metà dello scalo dell'emissione
 *   ({@see ScaloDegliAcconti::scriviLaQuota()}): la pivot `quota_scrittura` e il ricalcolo dello stato.
 * - **2b, la persona non ha rate lì.** L'acconto resta un acconto nella destinazione, e la prima emissione propone di scalarlo. Le righe di un conto non
 *   hanno la gestione, ce l'ha la scrittura: servono due scritture legate dal padre, S_out nella gestione dell'acconto (DARE anticipi / AVERE cassa) e S_in
 *   nella destinazione (DARE cassa / AVERE anticipi). La cassa è quella dell'ultimo incasso dell'acconto, altrimenti la prima banca attiva: il suo saldo
 *   non cambia (netto zero), per questo non si guarda la capienza.
 *
 * Con rate non ancora emesse e nessuna emessa da pagare si rifiuta: prima si emette. La parte «per l'esercizio dopo» (tappa 7) non si sposta, si
 * rimborsa soltanto: il massimo è l'acconto utile, `saldo − anno_dopo`. Si rilegge tutto sotto il blocco dell'anagrafica, dentro la transazione: un
 * secondo invio, o un'emissione appena fatta, trova l'acconto com'è. Lo storno è quello degli incassi (`StornoIncassoRateAction`): per 2a toglie i
 * pagamenti delle quote, per 2b rovescia S_out e S_in insieme.
 */
final class SpostaAccontoAction
{
    public function __construct(
        private readonly AccontiDellePersone $acconti,
        private readonly DestinazioniDellAcconto $destinazioni,
        private readonly ScaloDegliAcconti $scalo,
    ) {}

    /**
     * @param int $importoCents già in centesimi (la conversione avviene al confine, nella Request)
     * @param string|null $alla con «Rimetti in ordine» (decisione 1381), il giorno delle rate: quelle della data dello spostamento; senza, quelle di oggi
     * @return ScritturaContabile la scrittura dello spostamento (per 2b, S_out: S_in è la sua figlia)
     *
     * @throws ValidationException con la chiave `acconto` e la frase del rifiuto
     */
    public function execute(Condominio $condominio, Anagrafica $persona, int $gestioneId, int $destinazioneId, int $importoCents, CarbonImmutable $data,
        ?string $nota, ?int $utenteId = null, ?string $alla = null): ScritturaContabile
    {
        // L'esercizio e il giorno del giornale li dice la data dello spostamento, come per ogni registrazione (1.13.0-beta.2): un esercizio da aprire si rifiuta
        // con la sua frase (decisione 1125), che arriva alla pagina come errore del modulo.
        $dove = EsercizioDellaData::per((int) $condominio->id, $data->toDateString());

        return DB::transaction(function () use ($condominio, $persona, $gestioneId, $destinazioneId, $importoCents, $nota, $utenteId, $dove, $alla) {
            // L'anagrafica bloccata prima di ogni lettura, e le sue quote: due spostamenti (o uno spostamento e un'emissione) della stessa persona si mettono in fila.
            Anagrafica::whereKey($persona->id)->lockForUpdate()->first();
            RataQuote::where('anagrafica_id', $persona->id)->orderBy('id')->lockForUpdate()->pluck('id');

            $c = (int) $condominio->id;
            $nome = (string) $persona->nome;
            $origine = DB::table('gestioni')->where('condominio_id', $c)->where('id', $gestioneId)->first(['id', 'nome']);
            $arrivo = DB::table('gestioni')->where('condominio_id', $c)->where('id', $destinazioneId)->first(['id', 'nome']);
            if ($origine === null || $arrivo === null) {
                throw self::rifiuto('La gestione scelta non è di questo condominio.');
            }

            // Il saldo riletto sotto il blocco: se è cambiato dopo che la finestra si è aperta, lo dice.
            $lettura = $this->acconti->saldi($c, [(int) $persona->id], $gestioneId)[(int) $persona->id][$gestioneId] ?? null;
            if ($lettura === null) {
                throw self::rifiuto("{$nome} non ha più un acconto nella " . \App\Services\Subentro\FrasiObbligati::gestione($origine->nome) . ": potrebbe essere stato spostato, rimborsato o scalato dopo che hai aperto la pagina. Ricarica e riprova.");
            }
            if ((int) $lettura['utile'] <= 0) {
                throw self::rifiuto('È un versamento per le rate dell\'anno dopo: si può solo rimborsare.');
            }
            if ($importoCents <= 0) {
                throw self::rifiuto('L\'importo dello spostamento deve essere maggiore di zero.');
            }
            if ($importoCents > (int) $lettura['utile']) {
                throw self::rifiuto(sprintf('Puoi spostare al massimo %s: è quanto resta dell\'acconto di %s nella %s.', MoneyHelper::format((int) $lettura['utile']), $nome, $origine->nome));
            }

            $destinazione = collect($this->destinazioni->per($c, (int) $persona->id, $nome, $gestioneId, $alla))->firstWhere('gestione_id', $destinazioneId);
            if ($destinazione === null) {
                throw self::rifiuto($this->perche($c, $nome, $gestioneId, $destinazioneId, (string) $origine->nome, (string) $arrivo->nome));
            }

            $contoAnticipi = ContoContabile::where('condominio_id', $c)->where('ruolo', AccontiDellePersone::RUOLO)->whereNull('deleted_at')->first();
            if ($contoAnticipi === null) {
                throw self::rifiuto(AccontiDellePersone::FRASE_SENZA_ANTICIPI);
            }
            $unita = $this->acconti->unicaUnita($c, (int) $persona->id);

            if ($destinazione['rate'] !== []) {
                return $this->suLeRate($condominio, $persona, $origine, $arrivo, $destinazione, $contoAnticipi, $unita, $importoCents, $nota, $utenteId, $dove);
            }
            if ($destinazione['rifiuto'] !== null) {
                throw self::rifiuto($destinazione['rifiuto']);
            }

            return $this->restaAcconto($condominio, $persona, $origine, $arrivo, $contoAnticipi, $unita, $importoCents, $nota, $utenteId, $dove);
        }, 3);
    }

    /**
     * Perché la destinazione non è fra quelle della finestra, una causa per frase (Coda 1088): la gestione dell'acconto stessa, una gestione che non riceve
     * più niente (spenta, finita, fuori dall'esercizio in corso: `DestinazioniDellAcconto::gestioniAperte`), o una gestione dove la persona non ha quote.
     * Dalla finestra ci si arriva solo se qualcosa è cambiato dopo che si è aperta.
     */
    private function perche(int $c, string $nome, int $gestioneId, int $destinazioneId, string $origine, string $arrivo): string
    {
        if ($destinazioneId === $gestioneId) {
            return "L'acconto è già nella {$origine}: scegli un'altra gestione.";
        }
        if (! $this->destinazioni->gestioniAperte($c)->has($destinazioneId)) {
            $g = \App\Models\Gestione::find($destinazioneId);
            $perche = match (true) {
                $g !== null && ! $g->attiva => 'è spenta',
                $g !== null && $g->tipo !== 'ordinaria' && $g->data_fine !== null && $g->data_fine->toDateString() < \App\Helpers\DateHelper::oggiUtente()
                    => 'i suoi lavori sono finiti il ' . $g->data_fine->format('d/m/Y'),
                default => 'non è nell\'esercizio in corso',
            };

            return "{$arrivo} non riceve più niente: {$perche}. Ricarica la finestra «Sposta l'acconto» e scegli una delle gestioni che propone.";
        }

        return "{$nome} non ha quote in {$arrivo}: l'acconto si sposta solo dove ha delle rate. Scegli una delle gestioni che la finestra propone.";
    }

    /** 2a: l'acconto paga le rate emesse della destinazione, una scrittura nella gestione dell'acconto. */
    private function suLeRate(Condominio $condominio, Anagrafica $persona, object $origine, object $arrivo, array $destinazione, ContoContabile $contoAnticipi,
        ?int $unita, int $importoCents, ?string $nota, ?int $utenteId, $dove): ScritturaContabile
    {
        $nome = (string) $persona->nome;
        if ($importoCents > $destinazione['da_pagare']) {
            throw self::rifiuto(sprintf('In %s %s ha da pagare %s: non puoi spostare di più. Il resto dell\'acconto resta nella %s.', $arrivo->nome, $nome, MoneyHelper::format($destinazione['da_pagare']), \App\Services\Subentro\FrasiObbligati::gestione($origine->nome)));
        }
        $contoCrediti = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->whereNull('deleted_at')->first();
        if ($contoCrediti === null) {
            throw self::rifiuto(AccontiDellePersone::FRASE_SENZA_CREDITI);
        }

        // Quanto va su ogni quota, nell'ordine in cui la finestra le ha mostrate; un piano da ricalcolare ferma lo spostamento come ferma un incasso.
        $parti = [];
        $resto = $importoCents;
        foreach ($destinazione['rate'] as $r) {
            if ($resto <= 0) {
                break;
            }
            $x = min($resto, (int) $r['residuo']);
            $quota = RataQuote::with('rata.pianoRate')->findOrFail($r['rata_quote_id']);
            if (($frase = $quota->rata?->pianoRate?->fraseRicalcolaPrima(['uno spostamento', 'lo spostamento'])) !== null) {
                throw self::rifiuto($frase);
            }
            $parti[] = [$quota, $x];
            $resto -= $x;
        }

        $scrittura = ScritturaContabile::create([
            'condominio_id'      => $condominio->id,
            'esercizio_id'       => $dove->esercizio->id,
            'gestione_id'        => $origine->id,
            'data_registrazione' => DateHelper::oggiUtente(),
            'data_competenza'    => $dove->dataNelGiornale,
            'causale'            => self::causale($origine, $arrivo),
            'descrizione'        => $nota ?: null,
            'tipo_movimento'     => 'spostamento_acconto',
            'stato'              => 'registrata',
            'created_by'         => $utenteId,
        ]);
        $scrittura->righe()->create([
            'conto_contabile_id' => $contoAnticipi->id, 'anagrafica_id' => $persona->id, 'immobile_id' => $unita, 'tipo_riga' => 'dare', 'importo' => $importoCents,
            'note' => "Acconto spostato da {$origine->nome}" . ($nota ? ' — ' . $nota : ''),
        ]);
        foreach ($parti as [$quota, $x]) {
            $this->scalo->scriviLaQuota($scrittura, $contoCrediti, $quota, $quota->rata, $x, (int) $persona->id, $dove->dataNelGiornale,
                "Acconto spostato da {$origine->nome} sulla rata n. {$quota->rata->numero_rata}");
        }
        DoubleEntryValidator::validateOrFail($scrittura->id);

        return $scrittura;
    }

    /** 2b: l'acconto resta un acconto nella destinazione. Due scritture legate: S_out nella gestione dell'acconto, S_in nella destinazione. */
    private function restaAcconto(Condominio $condominio, Anagrafica $persona, object $origine, object $arrivo, ContoContabile $contoAnticipi, ?int $unita,
        int $importoCents, ?string $nota, ?int $utenteId, $dove): ScritturaContabile
    {
        $cassa = $this->cassaDelPassaggio($condominio, (int) $persona->id, (int) $origine->id);
        if ($cassa === null || ! $cassa->contoContabile) {
            throw self::rifiuto('Il condominio non ha una banca o una cassa attiva: serve per registrare lo spostamento dell\'acconto.');
        }
        $base = [
            'condominio_id'      => $condominio->id,
            'esercizio_id'       => $dove->esercizio->id,
            'data_registrazione' => DateHelper::oggiUtente(),
            'data_competenza'    => $dove->dataNelGiornale,
            'descrizione'        => $nota ?: null,
            'tipo_movimento'     => 'spostamento_acconto',
            'stato'              => 'registrata',
            'created_by'         => $utenteId,
        ];
        $fuori = ScritturaContabile::create($base + ['gestione_id' => $origine->id, 'causale' => self::causale($origine, $arrivo)]);
        $fuori->righe()->create([
            'conto_contabile_id' => $contoAnticipi->id, 'anagrafica_id' => $persona->id, 'immobile_id' => $unita, 'tipo_riga' => 'dare', 'importo' => $importoCents,
            'note' => "Acconto spostato in {$arrivo->nome}" . ($nota ? ' — ' . $nota : ''),
        ]);
        $fuori->righe()->create([
            'conto_contabile_id' => $cassa->contoContabile->id, 'cassa_id' => $cassa->id, 'tipo_riga' => 'avere', 'importo' => $importoCents,
            'note' => "Acconto spostato in {$arrivo->nome}",
        ]);
        DoubleEntryValidator::validateOrFail($fuori->id);

        $dentro = ScritturaContabile::create($base + ['gestione_id' => $arrivo->id, 'scrittura_padre_id' => $fuori->id, 'causale' => self::causale($origine, $arrivo)]);
        $dentro->righe()->create([
            'conto_contabile_id' => $cassa->contoContabile->id, 'cassa_id' => $cassa->id, 'tipo_riga' => 'dare', 'importo' => $importoCents,
            'note' => "Acconto spostato da {$origine->nome}",
        ]);
        $dentro->righe()->create([
            'conto_contabile_id' => $contoAnticipi->id, 'anagrafica_id' => $persona->id, 'immobile_id' => $unita, 'tipo_riga' => 'avere', 'importo' => $importoCents,
            'note' => "Acconto spostato da {$origine->nome}" . ($nota ? ' — ' . $nota : ''),
        ]);
        DoubleEntryValidator::validateOrFail($dentro->id);

        return $fuori;
    }

    /**
     * La cassa che fa da contropartita nei due versi: quella dell'ultimo incasso dell'acconto nella gestione (non stornato), altrimenti la prima banca
     * attiva del condominio, altrimenti la prima cassa attiva.
     */
    private function cassaDelPassaggio(Condominio $condominio, int $personaId, int $gestioneId): ?Cassa
    {
        $conti = AccontiDellePersone::contiDegliAnticipi((int) $condominio->id);
        $cassaId = DB::table('scritture_contabili as sc')
            ->join('righe_scritture as ra', fn ($j) => $j->on('ra.scrittura_id', '=', 'sc.id')->where('ra.tipo_riga', 'avere')->where('ra.anagrafica_id', $personaId)->whereIn('ra.conto_contabile_id', $conti ?: [0]))
            ->join('righe_scritture as rc', fn ($j) => $j->on('rc.scrittura_id', '=', 'sc.id')->where('rc.tipo_riga', 'dare')->whereNotNull('rc.cassa_id'))
            ->where('sc.condominio_id', $condominio->id)->where('sc.gestione_id', $gestioneId)->where('sc.tipo_movimento', 'incasso_rata')
            ->whereNull('sc.deleted_at')->where('sc.stato', '!=', 'annullata')
            ->whereRaw('NOT ' . StornoIncassoRateAction::rettificaDiStornoSql('sc.id'))
            ->orderByDesc('sc.data_competenza')->orderByDesc('sc.id')->value('rc.cassa_id');
        $buona = fn ($q) => $q->where('condominio_id', $condominio->id)->where('attiva', true);
        $cassa = $cassaId === null ? null : $buona(Cassa::with('contoContabile'))->whereIn('tipo', ['banca', 'contanti'])->find($cassaId);

        return $cassa
            ?? $buona(Cassa::with('contoContabile'))->where('tipo', 'banca')->orderBy('id')->first()
            ?? $buona(Cassa::with('contoContabile'))->where('tipo', 'contanti')->orderBy('id')->first();
    }

    /**
     * «Acconto spostato da Facciata 2025 a Riscaldamento 2026», dentro i 255 caratteri della colonna (Coda 1110). Il nome di una gestione arriva a
     * 255 caratteri: se la causale intera non ci sta, si accorciano i due nomi, con «…», così restano tutti e due e si legge ancora dove è andato
     * l'acconto. Un nome corto resta intero, e l'altro prende lo spazio che avanza.
     */
    private static function causale(object $origine, object $arrivo): string
    {
        $da = (string) $origine->nome;
        $a = (string) $arrivo->nome;
        $intera = "Acconto spostato da {$da} a {$a}";
        if (mb_strlen($intera) <= ScritturaContabile::LUNGHEZZA_CAUSALE) {
            return $intera;
        }
        $spazio = ScritturaContabile::LUNGHEZZA_CAUSALE - mb_strlen('Acconto spostato da  a ');
        $corto = fn (string $nome, int $quanto) => mb_strlen($nome) <= $quanto ? $nome : mb_substr($nome, 0, $quanto - 1) . '…';
        $perDa = max(intdiv($spazio, 2), $spazio - mb_strlen($a));
        $da = $corto($da, $perDa);

        return 'Acconto spostato da ' . $da . ' a ' . $corto($a, $spazio - mb_strlen($da));
    }

    private static function rifiuto(string $frase): ValidationException
    {
        return ValidationException::withMessages(['acconto' => $frase]);
    }
}
