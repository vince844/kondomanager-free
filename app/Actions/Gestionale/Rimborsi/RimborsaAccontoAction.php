<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Rimborsi;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\SaldoCassaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Rimborsa l'acconto» (Coda 1078, decisioni 1354 e 1358): il denaro di un acconto che esce da una cassa del condominio verso la persona, fino a quanto
 * ne resta nella gestione. Sorella di {@see RimborsaCreditoAction}, che rimborsa una quota a credito: l'acconto non ha una quota, e il giornale è più
 * semplice. Una scrittura `rimborso_condomino` nella gestione dell'acconto: DARE «Anticipi da condomini» con la persona (e l'unità, se ne ha una sola) /
 * AVERE la cassa (`cassa_id`, senza persona: l'estratto conto filtra le righe di cassa per `cassa_id`, e con la persona il movimento comparirebbe due
 * volte). Nessuna pivot, nessuna quota.
 *
 * **La parte normale e quella «per l'esercizio dopo»** (tappa 7, decisione 1352 (2)). Se il rimborso tocca anche quella, le scritture sono due: la
 * seconda porta il segno `acconto_anno_dopo`, così il DARE toglie dalla parte «non ancora utile» e l'acconto utile non sparisce dalla lettura
 * ({@see AccontiDellePersone::saldiPerLEmissione()}). Quando l'acconto ha tutte e due le parti la divisione la sceglie l'amministratore (decisione
 * 1365 (2)): la finestra propone prima l'utile, poi l'anno dopo, e manda sempre «di cui per il 2027»; senza, il rimborso si rifiuta e non scrive niente,
 * perché il programma non sceglie al posto suo. Con una parte sola la divisione è quella.
 *
 * Le guardie sono quelle del rimborso del credito: l'esercizio e il giorno li dice la data ({@see EsercizioDellaData::per()}), tre tentativi in caso di
 * stallo, una cassa del condominio attiva (banca o contanti) con la capienza per l'uscita, e il quadro dei conti. Si blocca l'anagrafica e si rilegge il
 * saldo dentro la transazione: il secondo invio dello stesso rimborso trova l'acconto già a zero e si rifiuta.
 */
final class RimborsaAccontoAction
{
    public function __construct(private readonly AccontiDellePersone $acconti, private readonly SaldoCassaService $saldoCassa = new SaldoCassaService()) {}

    /**
     * @param int $importoCents già in centesimi (la conversione avviene al confine, nella Request)
     * @param int|null $diCuiAnnoDopoCents quanto del rimborso viene dalla parte «per l'esercizio dopo», in centesimi; null se la richiesta non lo dice
     * @return list<ScritturaContabile> una scrittura, o due se il rimborso tocca anche la parte «per l'esercizio dopo»
     *
     * @throws ValidationException con la chiave `acconto` (o `cassa_id`, `importo`, `di_cui_anno_dopo`) e la frase del rifiuto
     */
    public function execute(Condominio $condominio, Anagrafica $persona, int $gestioneId, Cassa $cassa, CarbonImmutable $data, int $importoCents, ?string $nota,
        ?int $utenteId = null, ?int $diCuiAnnoDopoCents = null): array
    {
        // L'esercizio e il giorno del giornale li dice la data del rimborso (1.13.0-beta.2, G16); un esercizio da aprire si rifiuta con la sua frase (1125).
        $dove = EsercizioDellaData::per((int) $condominio->id, $data->toDateString());

        return DB::transaction(function () use ($condominio, $persona, $gestioneId, $cassa, $importoCents, $nota, $utenteId, $dove, $diCuiAnnoDopoCents) {
            Anagrafica::whereKey($persona->id)->lockForUpdate()->first();

            $c = (int) $condominio->id;
            $nome = (string) $persona->nome;
            $gestione = DB::table('gestioni')->where('condominio_id', $c)->where('id', $gestioneId)->first(['id', 'nome']);
            if ($gestione === null) {
                throw ValidationException::withMessages(['acconto' => 'La gestione scelta non è di questo condominio.']);
            }
            if ((int) $cassa->condominio_id !== $c || ! in_array($cassa->tipo, ['banca', 'contanti'], true) || ! $cassa->attiva) {
                throw ValidationException::withMessages(['cassa_id' => 'Scegli una cassa attiva di questo condominio, banca o contanti: un fondo vincolato non rimborsa acconti.']);
            }

            // Il saldo riletto sotto il blocco: il secondo invio, o un'emissione che ha scalato l'acconto, lo trova cambiato.
            $lettura = $this->acconti->saldi($c, [(int) $persona->id], $gestioneId)[(int) $persona->id][$gestioneId] ?? null;
            if ($lettura === null) {
                throw ValidationException::withMessages(['acconto' => "{$nome} non ha più un acconto nella " . \App\Services\Subentro\FrasiObbligati::gestione($gestione->nome) . ": potrebbe essere stato rimborsato, spostato o scalato dopo che hai aperto la pagina. Ricarica e riprova."]);
            }
            $saldo = (int) $lettura['saldo'];
            if ($importoCents <= 0) {
                throw ValidationException::withMessages(['importo' => 'L\'importo del rimborso deve essere maggiore di zero.']);
            }
            if ($importoCents > $saldo) {
                throw ValidationException::withMessages(['importo' => sprintf('Puoi rimborsare al massimo %s: è quanto resta dell\'acconto di %s nella %s.', MoneyHelper::format($saldo), $nome, $gestione->nome)]);
            }
            [$normale, $annoDopo] = self::divisione($c, (int) $persona->id, $gestioneId, $nome, $importoCents, (int) $lettura['utile'], (int) $lettura['anno_dopo'], $diCuiAnnoDopoCents);

            $cassa->loadMissing('contoContabile');
            if (! $cassa->contoContabile) {
                throw ValidationException::withMessages(['cassa_id' => 'La cassa scelta non ha un conto contabile: non può registrare uscite.']);
            }
            $capienza = $this->saldoCassa->saldoPerContoContabile((int) $cassa->contoContabile->id);
            if ($capienza < $importoCents) {
                throw ValidationException::withMessages(['cassa_id' => sprintf('La cassa «%s» ha %s: non basta per rimborsare %s.', $cassa->nome, MoneyHelper::format($capienza), MoneyHelper::format($importoCents))]);
            }
            $contoAnticipi = ContoContabile::where('condominio_id', $c)->where('ruolo', AccontiDellePersone::RUOLO)->whereNull('deleted_at')->first();
            if ($contoAnticipi === null) {
                throw ValidationException::withMessages(['acconto' => \App\Services\Gestionale\AccontiDellePersone::FRASE_SENZA_ANTICIPI]);
            }

            // La parte normale, poi quella «per l'esercizio dopo»: due scritture se le tocca tutte e due.
            $unita = $this->acconti->unicaUnita($c, (int) $persona->id);
            $scritture = [];
            foreach ([[$normale, false], [$annoDopo, true]] as [$parte, $conIlSegno]) {
                if ($parte <= 0) {
                    continue;
                }
                $scrittura = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $dove->esercizio->id,
                    'gestione_id'        => $gestione->id,
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $dove->dataNelGiornale,
                    'causale'            => 'Rimborso acconto a ' . $nome,
                    'descrizione'        => $nota ?: null,
                    'tipo_movimento'     => 'rimborso_condomino',
                    'stato'              => 'registrata',
                    'created_by'         => $utenteId,
                    'acconto_anno_dopo'  => $conIlSegno,
                    'note'               => $conIlSegno ? 'Rimborso della parte dell\'acconto versata per le rate dell\'esercizio dopo.' : 'Rimborso dell\'acconto della ' . $gestione->nome . '.',
                ]);
                $scrittura->righe()->create([
                    'conto_contabile_id' => $contoAnticipi->id, 'anagrafica_id' => $persona->id, 'immobile_id' => $unita, 'tipo_riga' => 'dare', 'importo' => $parte,
                    'note' => 'Rimborso dell\'acconto' . ($nota ? ' — ' . $nota : ''),
                ]);
                $scrittura->righe()->create([
                    'conto_contabile_id' => $cassa->contoContabile->id, 'cassa_id' => $cassa->id, 'tipo_riga' => 'avere', 'importo' => $parte,
                    'note' => 'Rimborso acconto a ' . $nome,
                ]);
                DoubleEntryValidator::validateOrFail($scrittura->id);
                $scritture[] = $scrittura;
            }

            return $scritture;
        }, 3);
    }

    /**
     * Quanto del rimborso esce dalla parte normale e quanto da quella «per l'esercizio dopo», in centesimi. Con tutte e due le parti decide la richiesta
     * (`di cui`), entro i limiti: da 0 alla parte per l'anno dopo, non oltre il rimborso, e il resto non oltre la parte utile. Con una parte sola la
     * divisione è quella, e il `di cui` non conta.
     *
     * @return array{0:int, 1:int} [dalla parte normale, dalla parte per l'anno dopo]
     *
     * @throws ValidationException con la chiave `di_cui_anno_dopo` e la frase che dice che cosa fare
     */
    private static function divisione(int $condominioId, int $personaId, int $gestioneId, string $nome, int $importoCents, int $utile, int $annoDopo, ?int $diCui): array
    {
        if ($utile <= 0 || $annoDopo <= 0) {
            $normale = min($importoCents, max(0, $utile));

            return [$normale, $importoCents - $normale];
        }
        $per = 'per ' . (($anno = self::annoDellaParteDopo($condominioId, $personaId, $gestioneId)) === null ? 'l\'anno dopo' : 'il ' . $anno);
        if ($diCui === null) {
            self::rifiutaLaDivisione(sprintf('Scegli quanto del rimborso viene dall\'acconto %s: %s ha %s di acconto utile e %s %s.', $per, $nome, MoneyHelper::format($utile), MoneyHelper::format($annoDopo), $per));
        }
        if ($diCui < 0) {
            self::rifiutaLaDivisione(sprintf('Quanto viene dall\'acconto %s non può essere sotto zero.', $per));
        }
        if ($diCui > $annoDopo) {
            self::rifiutaLaDivisione(sprintf('Dall\'acconto %s puoi rimborsare al massimo %s: è quanto ne resta.', $per, MoneyHelper::format($annoDopo)));
        }
        if ($diCui > $importoCents) {
            self::rifiutaLaDivisione(sprintf('Quanto viene dall\'acconto %s non può superare il rimborso, %s.', $per, MoneyHelper::format($importoCents)));
        }
        if ($importoCents - $diCui > $utile) {
            self::rifiutaLaDivisione(sprintf('Dall\'acconto utile puoi rimborsare al massimo %s: scrivi almeno %s da quello %s.', MoneyHelper::format($utile), MoneyHelper::format($importoCents - $utile), $per));
        }

        return [$importoCents - $diCui, $diCui];
    }

    private static function rifiutaLaDivisione(string $frase): never
    {
        throw ValidationException::withMessages(['di_cui_anno_dopo' => $frase]);
    }

    /**
     * L'anno delle rate per cui è stata versata la parte «per l'esercizio dopo» dell'acconto, per le frasi: «2027». È l'esercizio dopo quello in cui è
     * stata registrata (l'ultimo versamento col segno): il suo nome breve se esiste già, se no l'anno dopo la fine, come dice «Nuovo incasso» («In anticipo,
     * per le rate del 2027»). Null se la persona non ha quella parte.
     */
    public static function annoDellaParteDopo(int $condominioId, int $personaId, int $gestioneId): ?string
    {
        $lettura = app(AccontiDellePersone::class)->perLEsercizioDopo($condominioId, [$personaId], $gestioneId)[$personaId][$gestioneId] ?? null;
        $esercizio = $lettura === null ? null : \App\Models\Esercizio::where('condominio_id', $condominioId)->find($lettura['esercizio_id']);
        if ($esercizio === null) {
            return null;
        }
        $dopo = \App\Models\Esercizio::where('condominio_id', $condominioId)->whereDate('data_inizio', '>', $esercizio->data_fine->toDateString())->orderBy('data_inizio')->first();

        return $dopo !== null ? trim((string) preg_replace('/^esercizio\s+/iu', '', (string) $dopo->nome)) : (string) ((int) $esercizio->data_fine->format('Y') + 1);
    }
}
