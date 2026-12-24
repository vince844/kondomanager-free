<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\AccordoRientro;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\CifreDelRendiconto;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\PianiDellOpera;
use App\Services\Gestionale\RiallineaFondiService;
use App\Services\Gestionale\VersioniDelRendiconto;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I gesti della chiusura dell'esercizio (1.13.0-beta.3, tappa 4a; decisioni 1252, 1254, 1258, 1260, 1261, 1262, 1265, 1271, 1301, 1302):
 *
 * - **«Approva il …»** porta un esercizio terminato ad approvato e il conguaglio di ciascuno nel nuovo esercizio. Con il riparto non approvato
 *   dall'assemblea cambia solo lo stato, e il riporto resta rinviato.
 * - **«Riporta il conguaglio»** lo fa dopo: il riparto approvato in un'altra riunione, o le righe rimaste fuori perché senza una cifra.
 * - **«Annulla l'approvazione»** rimette tutto com'era, con un motivo, e la versione del rendiconto resta con «approvazione annullata».
 * - **«Rifai le scelte»** fa lo stesso e lascia approvata la versione: si rifanno solo i passi.
 * - **«Blocca»** ferma l'esercizio per sempre.
 *
 * Ogni gesto è una transazione sotto il lucchetto del condominio, rilegge tutto lì dentro, e scrive una riga sola nel registro delle modifiche. Ciò che non
 * si può fare si rifiuta con {@see ChiusuraRifiutataException}, senza scrivere niente. Le cifre le calcola {@see RiportoDellaChiusura}.
 *
 * Nel giornale scrive {@see ScrittureDiChiusura}: il conguaglio di ciascuno e il risultato dell'anno, e il loro storno quando si annulla.
 */
final class ChiusuraDellEsercizio
{
    // --- «Approva il …» ---------------------------------------------------------------------------------------------------------------------

    /** Le due scelte del riparto di cui il verbale non parla (decisione 1313). */
    public const RIPARTA = 'riporta';

    public const ASPETTA = 'aspetta';

    /** Il riparto della versione: `si`, `no` o `non_detto` (il verbale approva il consuntivo e non ne parla, decisione 1313). */
    public static function ripartoDi(array $versione): string
    {
        return (string) ($versione['riparto'] ?? ($versione['riparto_approvato'] ? 'si' : 'no'));
    }

    /** Il conguaglio si riporta con il clic: riparto approvato, o il verbale non lo dice e l'amministratore sceglie di riportarlo (1313). */
    public static function siRiportaConIlClic(array $versione, array $scelte): bool
    {
        return match (self::ripartoDi($versione)) {
            'si' => true,
            'non_detto' => ($scelte['riparto'] ?? null) === self::RIPARTA,
            default => false,
        };
    }

    /** Il riparto non è registrato come approvato e si può ancora riportare il conguaglio: «no» aspetta la delibera, «non detto» no (1313). */
    private static function ripartoRiportabile(array $versione): bool
    {
        return in_array(self::ripartoDi($versione), ['si', 'non_detto'], true);
    }

    /**
     * Il riporto com'è adesso, senza scrivere niente: lo stesso che scrive il clic. Null se il riparto non è approvato (non c'è niente da riportare), o se
     * il verbale non lo dice e si è scelto di aspettare. Con «il verbale non lo dice» e senza scelta il riporto c'è, e fra le scelte che mancano c'è `riparto`.
     *
     * @param array<string,mixed> $scelte
     *
     * @throws ChiusuraRifiutataException
     */
    public static function anteprima(Condominio $condominio, Esercizio $esercizio, array $scelte = []): ?RiportoDellaChiusura
    {
        [$nuovo, $versione] = self::siApprova($condominio, $esercizio);

        $aspetta = self::ripartoDi($versione) === 'non_detto' && ($scelte['riparto'] ?? null) === self::ASPETTA;

        return self::ripartoDi($versione) === 'no' || $aspetta ? null : self::calcola($esercizio, $nuovo, $versione, $scelte);
    }

    /**
     * @param array<string,mixed> $scelte vedi {@see RiportoDellaChiusura::calcola()}
     *
     * @throws ChiusuraRifiutataException
     */
    public static function approva(Condominio $condominio, Esercizio $esercizio, array $scelte, ?User $utente): ChiusuraEsercizio
    {
        return self::sottoIlLucchetto($condominio, $esercizio, function (Esercizio $esercizio) use ($condominio, $scelte, $utente) {
            [$nuovo, $versione] = self::siApprova($condominio, $esercizio);
            if (self::ripartoDi($versione) === 'non_detto' && ! in_array($scelte['riparto'] ?? null, [self::RIPARTA, self::ASPETTA], true)) {
                $frase = self::FRASE_DEL_RIPARTO_NON_DETTO;
                throw new ChiusuraRifiutataException('scelte', $frase, [['chiave' => 'riparto', 'frase' => $frase, 'quali' => []]]);
            }
            // Con il riparto non approvato il conguaglio resta una proposta, ma il risultato dell'anno si scrive: è ciò che resterà dopo averlo riportato.
            $siRiporta = self::siRiportaConIlClic($versione, $scelte);
            $proposto = self::calcola($esercizio, $nuovo, $versione, $siRiporta ? $scelte : []);
            $riporto = $siRiporta ? $proposto : null;
            self::sceltePresenti($riporto);

            return RegistroModifiche::durante(
                self::gesto($condominio, $esercizio, fn () => $riporto === null ? 'approvato il consuntivo, riporto rinviato: ' . (self::ripartoDi($versione) === 'non_detto' ? 'il verbale non parla del riparto e si aspetta' : 'il riparto non è approvato')
                    : 'approvato; ' . self::riportoInParole($riporto, $nuovo)),
                function () use ($condominio, $esercizio, $nuovo, $versione, $scelte, $riporto, $proposto, $utente) {
                    $chiusura = ChiusuraEsercizio::create(['condominio_id' => $condominio->id, 'esercizio_id' => $esercizio->id, 'versione_id' => $versione['versione_id'],
                        'nuovo_esercizio_id' => $riporto === null ? null : $nuovo->id, 'stato' => $riporto === null ? ChiusuraEsercizio::RIPORTO_RINVIATO : ChiusuraEsercizio::APPROVATA,
                        'scelte' => $scelte, 'righe' => ['persone' => [], 'fuori' => []], 'tolto' => self::TOLTO, 'approvata_da' => $utente?->id, 'approvata_il' => now()]);
                    if ($riporto !== null) {
                        self::scrivi($chiusura, $nuovo, $riporto, $scelte, $utente);
                    } else {
                        $chiusura->update(['righe' => ['risultato' => ScrittureDiChiusura::ilRisultato($chiusura, $proposto, $nuovo, riportato: false)] + $chiusura->righe]);
                    }
                    $esercizio->stato = Esercizio::APPROVATO;
                    $esercizio->save();

                    return $chiusura->fresh();
                }
            );
        });
    }

    /**
     * Ciò che ferma «Approva», e con che cosa si fa. La pagina «Approva il …» lo chiama senza i fondi: li mostra lei, con il pulsante che li riallinea.
     *
     * @return array{0: Esercizio, 1: array<string,mixed>} il nuovo esercizio e la versione approvata
     */
    public static function siApprova(Condominio $condominio, Esercizio $esercizio, bool $conIFondi = true): array
    {
        $il = ucfirst(AperturaDellEsercizio::detto($esercizio, 'il'));
        if ($esercizio->stato !== Esercizio::TERMINATO) {
            throw new ChiusuraRifiutataException('non_terminato', $il . ' è ' . Esercizio::statoInParole($esercizio->stato)
                . ($esercizio->stato === Esercizio::IN_CORSO ? ': si approva dopo averlo terminato, con «Apri il …».' : ': non è cambiato niente.'));
        }
        $nuovo = Esercizio::apertoPiuRecente((int) $condominio->id);
        if ($nuovo === null || $nuovo->data_inizio->lte($esercizio->data_inizio)) {
            throw new ChiusuraRifiutataException('senza_nuovo', 'Non c\'è un esercizio in corso dopo ' . AperturaDellEsercizio::detto($esercizio, 'il')
                . ': aprilo prima, perché il conguaglio va lì.');
        }
        $prima = self::altri($esercizio)->first(fn (Esercizio $e) => $e->data_inizio->lt($esercizio->data_inizio) && $e->scrivibile());
        if ($prima !== null) {
            throw new ChiusuraRifiutataException('anno_prima', ucfirst(AperturaDellEsercizio::detto($prima, 'il')) . ' è ancora ' . Esercizio::statoInParole($prima->stato)
                . ': gli esercizi si approvano in ordine, prima ' . AperturaDellEsercizio::detto($prima, 'il') . '.', [(int) $prima->id]);
        }
        $versione = VersioniDelRendiconto::perLaChiusura($esercizio);
        if ($versione === null) {
            throw self::senzaVersione($esercizio);
        }
        $fondi = $conIFondi ? app(RiallineaFondiService::class)->rileva($condominio) : collect();
        if ($fondi->isNotEmpty()) {
            throw new ChiusuraRifiutataException('fondi', 'Ci sono fondi da riallineare: ' . $fondi->count() . ($fondi->count() === 1 ? ' registrazione' : ' registrazioni')
                . '. Riallineali da «Giroconti», perché dopo non si scrive più ' . AperturaDellEsercizio::detto($esercizio, 'nel') . '.', $fondi->pluck('scrittura_id')->all());
        }

        return [$nuovo, $versione];
    }

    /**
     * Il rifiuto senza una versione approvata, con la causa vera (Coda 1091): nessuna versione fermata, una fermata con l'approvazione non registrata, o
     * l'approvazione annullata. Lo stato è quello che la pagina degli esercizi legge (`VersioniDelRendiconto::statiInTesta`); ognuna dice il gesto e dove.
     */
    public static function senzaVersione(Esercizio $esercizio): ChiusuraRifiutataException
    {
        $del = AperturaDellEsercizio::detto($esercizio, 'del');
        $stato = VersioniDelRendiconto::statiInTesta([(int) $esercizio->id])[(int) $esercizio->id] ?? ['stato' => 'bozza', 'versione_id' => null];
        $versione = $stato['versione_id'] !== null ? RendicontoVersione::find($stato['versione_id']) : null;
        $annullataIl = $versione?->annullata_il?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');

        return new ChiusuraRifiutataException('senza_versione', match (true) {
            $stato['stato'] === RendicontoVersione::PRESENTATA && $versione !== null => sprintf('La versione %d del rendiconto %s è fermata dal %s, ma la sua approvazione '
                . 'non è registrata. Registrala nella Sintesi del rendiconto, con «Registra l\'approvazione» sulla versione %d.', $versione->numero, $del,
                VersioniDelRendiconto::emessaIl($versione)->format('d/m/Y'), $versione->numero),
            $stato['stato'] === RendicontoVersione::ANNULLATA => sprintf('L\'approvazione del rendiconto %s è stata annullata%s. Ferma una versione nuova nella Sintesi '
                . 'del rendiconto, con «Ferma per l\'assemblea», e registra la sua approvazione.', $del, $annullataIl !== null ? ' il ' . $annullataIl : ''),
            default => sprintf('Il rendiconto %s non è ancora fermato per l\'assemblea. Fermalo nella Sintesi del rendiconto con «Ferma per l\'assemblea»; dopo '
                . 'l\'assemblea, registra l\'approvazione con «Registra l\'approvazione».', $del),
        });
    }

    // --- «Riporta il conguaglio» e «Registra l'approvazione del riparto» --------------------------------------------------------------------

    /**
     * Il riparto approvato dall'assemblea dopo il consuntivo (il seguito della decisione 1258): la data e il verbale, sulla versione già approvata. Non cambia una
     * cifra: se il riparto approvato è un altro, serve una versione nuova.
     *
     * @param array{data_delibera:string, numero_verbale?:?string} $dati
     */
    public static function approvaIlRiparto(Condominio $condominio, Esercizio $esercizio, array $dati, ?User $utente): RendicontoVersione
    {
        return self::sottoIlLucchetto($condominio, $esercizio, function (Esercizio $esercizio) use ($condominio, $dati) {
            $versione = RendicontoVersione::where('esercizio_id', $esercizio->id)->where('stato', RendicontoVersione::APPROVATA)->orderByDesc('numero')->first();
            if ($versione === null) {
                throw self::senzaVersione($esercizio);
            }
            if ($versione->riparto_approvato) {
                throw new ChiusuraRifiutataException('riparto_approvato', 'Il riparto della versione ' . $versione->numero . ' è già approvato.');
            }
            // Anche da bloccato (decisione 1313 (3)): data e verbale del riparto non cambiano una cifra, e il conguaglio riportato con «il verbale non lo dice» aspetta proprio questo.
            $giorno = CarbonImmutable::parse($dati['data_delibera'])->toDateString();
            if ($giorno < $versione->data_delibera->toDateString() || $giorno > DateHelper::oggiUtente()) {
                throw new ChiusuraRifiutataException('data', 'La data della delibera del riparto è fra il ' . $versione->data_delibera->format('d/m/Y')
                    . ', quando l\'assemblea ha approvato il consuntivo, e oggi.');
            }

            return RegistroModifiche::durante(
                self::gesto($condominio, $esercizio, fn () => 'approvato il riparto del rendiconto, delibera del ' . CarbonImmutable::parse($giorno)->format('d/m/Y')),
                function () use ($versione, $giorno, $dati) {
                    $versione->update(['riparto_approvato' => true, 'data_delibera_riparto' => $giorno,
                        'numero_verbale_riparto' => filled($dati['numero_verbale'] ?? null) ? trim((string) $dati['numero_verbale']) : null]);

                    return $versione;
                }
            );
        });
    }

    /**
     * Il riporto dopo l'approvazione: tutto, se era rinviato e ora il riparto è approvato; altrimenti le righe rimaste fuori, con la lettura di oggi. Le rate
     * si leggono al giorno di questo clic. L'esercizio resta approvato.
     *
     * @param array<string,mixed> $scelte
     *
     * @throws ChiusuraRifiutataException
     */
    public static function riporta(Condominio $condominio, Esercizio $esercizio, array $scelte, ?User $utente): ChiusuraEsercizio
    {
        return self::sottoIlLucchetto($condominio, $esercizio, function (Esercizio $esercizio) use ($condominio, $scelte, $utente) {
            [$chiusura, $riporto, $nuovo] = self::ilRiportoDiDopo($condominio, $esercizio, $scelte);
            self::sceltePresenti($riporto);
            if ($riporto->righe === [] && $riporto->quote === []) {
                throw new ChiusuraRifiutataException('niente', 'Non c\'è niente da riportare: ' . ($riporto->fuori === [] ? 'nessuna riga è rimasta fuori.'
                    : 'alle righe rimaste fuori manca ancora la cifra (' . self::nomi($riporto->fuori) . ').'));
            }

            return RegistroModifiche::durante(
                self::gesto($condominio, $esercizio, fn () => self::riportoInParole($riporto, $nuovo)),
                function () use ($chiusura, $riporto, $scelte, $utente, $nuovo, $esercizio) {
                    if ($chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO) {
                        // Con il riparto deciso dopo l'assemblea può avere approvato un'altra versione: la chiusura passa a quella.
                        $versione = VersioniDelRendiconto::perLaChiusura($esercizio);
                        $chiusura->fill(['stato' => ChiusuraEsercizio::APPROVATA, 'nuovo_esercizio_id' => $nuovo->id, 'versione_id' => $versione['versione_id'],
                            'scelte' => self::ripartoDi($versione) === 'non_detto' ? ['riparto' => self::RIPARTA] + $scelte : $scelte]);
                    }
                    self::scrivi($chiusura, $nuovo, $riporto, $scelte, $utente);

                    return $chiusura->fresh();
                }
            );
        });
    }

    /** Il riporto di «Riporta il conguaglio» com'è adesso, senza scrivere. @param array<string,mixed> $scelte */
    public static function anteprimaDelRiporto(Condominio $condominio, Esercizio $esercizio, array $scelte = []): RiportoDellaChiusura
    {
        return self::ilRiportoDiDopo($condominio, $esercizio, $scelte)[1];
    }

    /**
     * Le righe rimaste fuori hanno adesso una cifra da portare? Se no, «Riporta il conguaglio» risponderebbe «Non c'è niente da riportare», e alla strada della
     * chiusura resta «Blocca» (Coda 1172).
     */
    public static function leRigheFuoriSiRiportano(Condominio $condominio, Esercizio $esercizio): bool
    {
        try {
            $riporto = self::anteprimaDelRiporto($condominio, $esercizio);
        } catch (ChiusuraRifiutataException) {
            return false;
        }

        return $riporto->righe !== [] || $riporto->quote !== [];
    }

    /** @return array{0: ChiusuraEsercizio, 1: RiportoDellaChiusura, 2: Esercizio} */
    private static function ilRiportoDiDopo(Condominio $condominio, Esercizio $esercizio, array $scelte): array
    {
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
        $il = ucfirst(AperturaDellEsercizio::detto($esercizio, 'il'));
        if ($esercizio->stato !== Esercizio::APPROVATO || $chiusura === null) {
            throw new ChiusuraRifiutataException('non_approvato', $il . ' è ' . Esercizio::statoInParole($esercizio->stato) . ': il conguaglio si riporta con l\'esercizio approvato.');
        }
        $versione = VersioniDelRendiconto::perLaChiusura($esercizio);
        if ($versione === null || ! self::ripartoRiportabile($versione)) {
            throw new ChiusuraRifiutataException('riparto', 'L\'assemblea non ha ancora approvato il riparto ' . AperturaDellEsercizio::detto($esercizio, 'del') . ': registra prima la sua approvazione.');
        }
        if ($chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO) {
            // «Riporta il conguaglio» dopo un «aspetta»: il verbale non lo diceva, e adesso lo si riporta di proposito.
            $scelte['riparto'] = self::ripartoDi($versione) === 'non_detto' ? self::RIPARTA : ($scelte['riparto'] ?? null);
            $nuovo = Esercizio::apertoPiuRecente((int) $condominio->id);
            if ($nuovo === null || $nuovo->data_inizio->lte($esercizio->data_inizio)) {
                throw new ChiusuraRifiutataException('senza_nuovo', 'Non c\'è un esercizio in corso dopo ' . AperturaDellEsercizio::detto($esercizio, 'il') . ': aprilo prima, perché il conguaglio va lì.');
            }

            return [$chiusura, self::calcola($esercizio, $nuovo, $versione, $scelte), $nuovo];
        }
        // Le righe rimaste fuori vanno dove sono andate le altre, finché quell'esercizio è in corso; dopo, in quello che lo è.
        $nuovo = $chiusura->nuovoEsercizio;
        if ($nuovo === null || $nuovo->stato !== Esercizio::IN_CORSO) {
            $nuovo = Esercizio::apertoPiuRecente((int) $condominio->id);
        }
        if ($nuovo === null || (int) $nuovo->id === (int) $esercizio->id) {
            throw new ChiusuraRifiutataException('senza_nuovo', 'Non c\'è un esercizio in corso dove riportare il conguaglio.');
        }
        $solo = [];
        foreach ((array) ($chiusura->righe['fuori'] ?? []) as $f) {
            $chi = match ($f['perche']) {
                RiportoDellaChiusura::CAMBIO_DI_PERSONA => '*|' . $f['immobile_id'],
                RiportoDellaChiusura::GESTIONE_CAMBIATA => '*|*',
                default => $f['anagrafica_id'] . '|' . $f['immobile_id'],
            };
            // L'inquilino con la rata ferma per un proprietario senza cifra ha già il suo conguaglio nel primo riporto: qui c'è la sola rata.
            $solo[$f['gestione_id'] . '|' . $chi] = $f['perche'] !== RiportoDellaChiusura::PROPRIETARIO_FUORI;
        }
        if ($solo === []) {
            throw new ChiusuraRifiutataException('niente', 'Il conguaglio ' . AperturaDellEsercizio::detto($esercizio, 'del') . ' è già tutto ' . AperturaDellEsercizio::detto($nuovo, 'nel') . '.');
        }

        // La cifra di oggi, letta come una versione: il chiesto è quello di oggi, quindi non c'è una differenza da togliere. La scelta delle rate non pagate è
        // quella dell'anno (decisione 1261), se il primo clic l'ha fatta.
        $letto = app(ConguaglioDelRendiconto::class)->leggi($esercizio);
        $scelte['rate_non_pagate'] = $chiusura->rate_non_pagate ?? $scelte['rate_non_pagate'] ?? null;

        return [$chiusura, RiportoDellaChiusura::calcola($esercizio, $nuovo, self::comeUnaVersione($versione, $esercizio, $letto), $letto, $scelte, DateHelper::oggiUtente(), $solo), $nuovo];
    }

    /** La lettura di oggi nella forma di `perLaChiusura()`. */
    private static function comeUnaVersione(array $versione, Esercizio $esercizio, array $letto): array
    {
        $cifre = app(CifreDelRendiconto::class)->delConguaglio($esercizio, $letto);

        return ['conguaglio' => VersioniDelRendiconto::conguaglioPerLaChiusura($cifre), 'calcolato_il' => now()->format('Y-m-d H:i:s')] + $versione;
    }

    // --- La scrittura -----------------------------------------------------------------------------------------------------------------------

    /** La frase del passo «Da decidere» e del rifiuto, la stessa di {@see RiportoDellaChiusura}. */
    public const FRASE_DEL_RIPARTO_NON_DETTO = RiportoDellaChiusura::FRASE_DEL_RIPARTO_NON_DETTO;

    private const TOLTO = ['saldi' => [], 'inquilini' => [], 'accordi' => [], 'gestioni' => [], 'quote' => []];

    private static function calcola(Esercizio $esercizio, Esercizio $nuovo, array $versione, array $scelte): RiportoDellaChiusura
    {
        return RiportoDellaChiusura::calcola($esercizio, $nuovo, $versione, app(ConguaglioDelRendiconto::class)->leggi($esercizio), $scelte, DateHelper::oggiUtente());
    }

    private static function sceltePresenti(?RiportoDellaChiusura $riporto): void
    {
        if ($riporto !== null && ! $riporto->siPuoScrivere()) {
            throw new ChiusuraRifiutataException('scelte', implode(' ', array_column($riporto->mancano, 'frase')), $riporto->mancano);
        }
    }

    /**
     * Scrive il riporto: le scelte degli inquilini, gli agganci, gli accordi chiusi, le righe sostituite, i saldi, le quote, e le scritture nel giornale. Ogni cosa tolta o cambiata va in
     * `tolto`, perché «Annulla» la rimetta. `$nuovo` è quello dove vanno queste righe: le rimaste fuori possono andare in un esercizio dopo quello del primo
     * riporto, e allora lo dicono la riga, la quota e la gestione agganciata. Alla fine controlla che i saldi scritti siano i conguagli più ciò che le quote hanno portato, e se non torna si
     * ferma: niente resta scritto.
     */
    private static function scrivi(ChiusuraEsercizio $chiusura, Esercizio $nuovo, RiportoDellaChiusura $riporto, array $scelte, ?User $utente): void
    {
        $esercizio = $chiusura->esercizio;
        $oggi = DateHelper::oggiUtente();
        $tolto = array_replace(self::TOLTO, (array) $chiusura->tolto);

        foreach ($riporto->inquilini as $x) {
            if ($x['da_salvare']) {
                $tolto['inquilini'][] = self::salvaLaScelta($esercizio, $x, $utente);
            }
        }
        foreach ($riporto->gestioniFinite as $g) {
            if ($g['scelta'] === RiportoDellaChiusura::SULLA_SUA_GESTIONE) {
                $tolto['gestioni'][] = self::aggancia(Gestione::findOrFail($g['gestione_id']), $nuovo);
            }
        }
        foreach ($riporto->accordi as $a) {
            if ($a['si_chiude']) {
                $accordo = AccordoRientro::findOrFail($a['accordo_id']);
                $tolto['accordi'][] = ['id' => (int) $accordo->id] + array_intersect_key($accordo->getAttributes(), array_flip(['chiuso_il', 'nota_chiusura', 'chiuso_da']));
                $accordo->update(['chiuso_il' => $oggi, 'chiuso_da' => $utente?->id, 'chiusura_id' => $chiusura->id,
                    'nota_chiusura' => self::notaDellAccordo($nuovo, $esercizio)]);
            }
        }
        foreach ($riporto->aMano as $s) {
            if ($s['scelta'] === RiportoDellaChiusura::SOSTITUISCI) {
                $saldo = Saldo::findOrFail($s['saldo_id']);
                $tolto['saldi'][] = $saldo->getAttributes();
                $saldo->delete();
            }
        }

        $righe = [];
        foreach ($riporto->righe as $r) {
            if ($r['totale'] !== 0) {
                $r['saldo_id'] = (int) Saldo::create([
                    'condominio_id' => $chiusura->condominio_id, 'esercizio_id' => $nuovo->id, 'gestione_id' => $r['gestione_di_arrivo'], 'anagrafica_id' => $r['anagrafica_id'],
                    'immobile_id' => $r['immobile_id'] ?: null, 'saldo_iniziale' => $r['totale'], 'origine' => 'automatico', 'is_applicato' => false, 'descrizione' => $r['descrizione'],
                    'esercizio_origine_id' => $esercizio->id, 'origine_dichiarata' => \App\Services\Gestionale\Debiti\OriginePregresso::ESERCIZIO, 'origine_dichiarata_da' => $utente?->id,
                    'origine_dichiarata_il' => now(), 'chiusura_id' => $chiusura->id,
                ])->id;
            }
            $righe[] = $r + ['letta_il' => $oggi, 'portata_il' => now()->format('Y-m-d H:i:s'), 'nuovo_esercizio_id' => (int) $nuovo->id];
        }
        $altrove = (int) $nuovo->id === (int) $chiusura->nuovo_esercizio_id ? [] : ['nuovo_esercizio_id' => (int) $nuovo->id];
        $tolto['quote'] += array_map(fn (array $q) => $q + $altrove, self::segnaLeQuote($chiusura, $riporto->quote, $oggi));

        $scritti = (int) Saldo::where('chiusura_id', $chiusura->id)->whereIn('id', array_filter(array_column($righe, 'saldo_id')) ?: [0])->sum('saldo_iniziale');
        $portati = (int) RataQuote::where('chiusura_id', $chiusura->id)->whereIn('id', array_keys($riporto->quote) ?: [0])->sum('riportato');
        $conguagli = $riporto->conguagliRiportati();
        $acconti = $riporto->accontiRiportati();
        // Ciò che il nuovo esercizio ha già in un saldo scritto a mano, «È già questo conguaglio» (Coda 1227): i saldi della chiusura sono la differenza.
        $giaScritti = $riporto->giaScritti();
        if ($scritti !== $conguagli + $portati + $acconti - $giaScritti || ! $riporto->torna()) {
            throw new ChiusuraRifiutataException('non_torna', 'Le cifre del riporto non tornano: i saldi sono ' . MoneyHelper::format($scritti) . ', i conguagli ' . MoneyHelper::format($conguagli)
                . ', le rate portate ' . MoneyHelper::format($portati) . ', gli acconti ' . MoneyHelper::format($acconti) . ' e i saldi già scritti a mano ' . MoneyHelper::format($giaScritti) . '. È un errore del programma, non dei tuoi dati: non è cambiato niente.');
        }

        ScrittureDiChiusura::delRiporto($chiusura, $nuovo, $righe, $riporto->quote, $riporto->acconti, $riporto->compensazione?->movimenti ?? []);

        // Le righe riportate in un secondo momento si aggiungono alle prime; fuori resta ciò che manca ancora adesso.
        $chiusura->fill([
            'rate_non_pagate' => $chiusura->rate_non_pagate ?? ($riporto->totali['da_decidere_non_pagate'] !== 0 ? ($scelte['rate_non_pagate'] ?? null) : null),
            'rate_mai_emesse' => $riporto->totali['mai_emesse'] !== 0 ? ChiusuraEsercizio::NEL_CONGUAGLIO : $chiusura->rate_mai_emesse,
            'righe' => ['persone' => [...(array) ($chiusura->righe['persone'] ?? []), ...$righe], 'fuori' => $riporto->fuori, 'in_corso' => $riporto->inCorso,
                // I piani delle opere che il riporto ha contato (Coda 1038); un'opera rimasta fuori la prima volta li ha quando si porta.
                'piani' => (array) ($chiusura->righe['piani'] ?? []) + $riporto->pianiContati(), 'risultato' => ScrittureDiChiusura::ilRisultato($chiusura, $riporto, $nuovo)]
                // Gli acconti rimasti e che cosa ne ha fatto la chiusura: il prospetto, le stampe e «Annulla» li leggono da qui.
                + (($chiusura->righe['acconti'] ?? []) !== [] || $riporto->acconti !== [] ? ['acconti' => [...(array) ($chiusura->righe['acconti'] ?? []), ...$riporto->acconti]] : [])
                // Le stampe conservate con la chiusura (`StampeDellaChiusura`) non si perdono quando un secondo riporto riscrive le righe.
                + (isset($chiusura->righe['stampe']) ? ['stampe' => $chiusura->righe['stampe']] : []),
            'tolto' => $tolto, 'riportata_il' => now(),
        ])->save();

        self::promemoria($riporto->quote);
    }

    /** La nota che «Approva» scrive su un accordo di rientro chiuso: la pagina la dice prima del clic con le stesse parole. */
    public static function notaDellAccordo(Esercizio $nuovo, Esercizio $approvato): string
    {
        return 'Rate portate nel ' . AggancioDellaGestione::anni($nuovo) . ' con la chiusura del ' . AggancioDellaGestione::anni($approvato);
    }

    /** @return array{prima: ?array<string,mixed>, id: int} la riga com'era, o niente se la scelta non c'era */
    private static function salvaLaScelta(Esercizio $esercizio, array $x, ?User $utente): array
    {
        $scelta = SceltaInquilinoSenzaRate::firstOrNew(['esercizio_id' => $esercizio->id, 'gestione_id' => $x['gestione_id'], 'immobile_id' => $x['immobile_id'], 'anagrafica_id' => $x['anagrafica_id']]);
        $prima = $scelta->exists ? $scelta->getAttributes() : null;
        $scelta->fill(['condominio_id' => $esercizio->condominio_id, 'scelta' => $x['vale']['scelta'],
            'importo_inquilino' => $x['vale']['scelta'] === SceltaInquilinoSenzaRate::DUE_IMPORTI ? $x['vale']['importo'] : null, 'nota' => filled($x['vale']['nota'] ?? null) ? trim((string) $x['vale']['nota']) : null]);
        if ($scelta->isDirty()) {
            $scelta->user_id = $utente?->id;
            $scelta->save();
        }

        return ['id' => (int) $scelta->id, 'prima' => $prima];
    }

    /**
     * Aggancia una gestione finita al nuovo esercizio (decisione 1301). L'aggancio ferma anche le voci negli esercizi con la fotografia, e porta a € 0,00 le voci
     * tecniche di un'ordinaria: `tolto` conserva gli importi di prima e le fotografie aggiunte.
     *
     * @return array{gestione_id:int, esercizio_id:int, conti: array<int,int>, dopo: array<int,int>, fotografie: list<int>, aveva: array<string, list<int>>}
     */
    private static function aggancia(Gestione $gestione, Esercizio $nuovo): array
    {
        $aveva = self::nelNuovoEsercizio($gestione, $nuovo);
        $prima = self::importiDelleVoci($gestione);
        $fotografie = self::fotografieDelleVoci(array_keys($prima));
        AggancioDellaGestione::aggancia($gestione, $nuovo);
        $dopo = self::importiDelleVoci($gestione);

        return ['gestione_id' => (int) $gestione->id, 'esercizio_id' => (int) $nuovo->id, 'conti' => $prima, 'dopo' => $dopo, 'fotografie' => array_values(array_diff(self::fotografieDelleVoci(array_keys($dopo)), $fotografie)),
            'aveva' => $aveva];
    }

    /**
     * Ciò che una gestione ha nel nuovo esercizio. Può averne anche prima dell'aggancio: un incasso del 2027 su una sua rata del 2026 è una registrazione del
     * 2027. «Annulla» la tiene agganciata solo per ciò che è nato dopo.
     *
     * @return array{piani: list<int>, registrazioni: list<int>, saldi: list<int>}
     */
    private static function nelNuovoEsercizio(Gestione $gestione, Esercizio $nuovo): array
    {
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $ids = fn ($righe) => $righe->map(fn ($id) => (int) $id)->values()->all();

        return [
            'piani' => $ids(PianoRate::where('gestione_id', $gestione->id)->orderBy('id')->get()->filter(fn (PianoRate $p) => (int) $competenza->esercizioDelPiano($p)?->id === (int) $nuovo->id)->pluck('id')),
            'registrazioni' => $ids(DB::table('scritture_contabili')->where('esercizio_id', $nuovo->id)->where('gestione_id', $gestione->id)->whereNull('deleted_at')
                // Le scritture della chiusura e i loro storni non sono registrazioni della gestione: con loro «Annulla» non la sgancerebbe più.
                ->whereNull('chiusura_id')->orderBy('id')->pluck('id')),
            'saldi' => $ids(DB::table('saldi')->where('esercizio_id', $nuovo->id)->where('gestione_id', $gestione->id)->orderBy('id')->pluck('id')),
        ];
    }

    /** @return array<int,int> voce => importo */
    private static function importiDelleVoci(Gestione $gestione): array
    {
        return DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->orderBy('conti.id')
            ->pluck('conti.importo', 'conti.id')->map(fn ($c) => (int) $c)->all();
    }

    /** @param list<int> $voci @return list<int> */
    private static function fotografieDelleVoci(array $voci): array
    {
        return DB::table('fotografie_del_preventivo')->whereIn('conto_id', $voci ?: [0])->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Segna le quote portate: quanto, quando e con quale chiusura. La data del pagamento e lo stato di prima si conservano con l'impronta dei versamenti: «Annulla»
     * li rimette solo se i versamenti sono ancora quelli.
     *
     * @param array<int, array{riportato:int}> $quote
     * @return array<int, array<string,mixed>>
     */
    private static function segnaLeQuote(ChiusuraEsercizio $chiusura, array $quote, string $oggi): array
    {
        $prima = [];
        foreach (array_chunk(array_keys($quote), 500) as $ids) {
            $versamenti = self::versamentiDelle($ids);
            foreach (RataQuote::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $q) {
                $riga = $q->getAttributes();
                $prima[(int) $q->id] = ['stato' => $riga['stato'], 'data_pagamento' => $riga['data_pagamento'], 'importo_pagato' => (int) $riga['importo_pagato'], 'versamenti' => $versamenti[(int) $q->id] ?? ''];
                $q->fill(['chiusura_id' => $chiusura->id, 'riportato' => $quote[(int) $q->id]['riportato'], 'riportata_il' => $oggi]);
                $q->ricalcolaStato();
                // Il versato si rifà dai versamenti: se quello scritto sulla quota era un altro, la cifra portata è sbagliata.
                if ((int) $q->importo_pagato !== (int) $riga['importo_pagato'] + $quote[(int) $q->id]['riportato']) {
                    throw new ChiusuraRifiutataException('versato', 'Una rata di ' . self::nomeDi($q->anagrafica_id) . ' (' . MoneyHelper::format((int) $q->importo) . ', scadenza '
                        . ($q->data_scadenza?->format('d/m/Y') ?? '—') . ') ha un versato di ' . MoneyHelper::format((int) $riga['importo_pagato']) . ' che non torna con i suoi incassi: controllala '
                        . 'nell\'estratto conto. Non è cambiato niente.', [(int) $q->id]);
                }
            }
        }

        return $prima;
    }

    /** L'impronta dei versamenti di ogni quota: quanti, quanto e l'ultimo. @param list<int> $ids @return array<int,string> */
    private static function versamentiDelle(array $ids): array
    {
        return DB::table('quota_scrittura')->whereIn('rate_quota_id', $ids ?: [0])->groupBy('rate_quota_id')
            ->selectRaw('rate_quota_id, COUNT(*) as quanti, SUM(importo_pagato) as somma, MAX(scrittura_contabile_id) as ultimo')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->rate_quota_id => $r->quanti . '|' . (int) $r->somma . '|' . $r->ultimo])->all();
    }

    /** I promemoria dei condòmini seguono le quote: il terzo valore lascia com'è la segnalazione di pagamento della persona, perché nessuno ha versato. */
    private static function promemoria(array $quote): void
    {
        $coppie = [];
        foreach ($quote as $q) {
            $coppie[$q['rata_id'] . '-' . $q['anagrafica_id']] = [(int) $q['rata_id'], (int) $q['anagrafica_id'], false];
        }
        app(EventiRataCondomino::class)->allineaPagato(collect($coppie)->sortBy(0)->values());
    }

    // --- «Annulla l'approvazione» e «Rifai le scelte» ------------------------------------------------------------------------------------------

    /**
     * @param string $motivo uno di {@see ChiusuraEsercizio::MOTIVI}
     * @return array{persone: list<array<string,mixed>>, avvisi: list<string>} chi aveva un riporto, e ciò che non è tornato com'era
     *
     * @throws ChiusuraRifiutataException
     */
    public static function annulla(Condominio $condominio, Esercizio $esercizio, string $motivo, ?string $nota, ?User $utente): array
    {
        if (! in_array($motivo, ChiusuraEsercizio::MOTIVI, true)) {
            throw new ChiusuraRifiutataException('motivo', 'Scegli perché l\'approvazione si annulla: un errore materiale, la delibera impugnata o annullata, un fatto sopravvenuto.');
        }

        return self::togli($condominio, $esercizio, $motivo, $nota, $utente);
    }

    /**
     * @return array{persone: list<array<string,mixed>>, avvisi: list<string>}
     *
     * @throws ChiusuraRifiutataException
     */
    public static function rifai(Condominio $condominio, Esercizio $esercizio, ?User $utente): array
    {
        return self::togli($condominio, $esercizio, ChiusuraEsercizio::SCELTE_RIFATTE, null, $utente);
    }

    private static function togli(Condominio $condominio, Esercizio $esercizio, string $motivo, ?string $nota, ?User $utente): array
    {
        return self::sottoIlLucchetto($condominio, $esercizio, function (Esercizio $esercizio) use ($condominio, $motivo, $nota, $utente) {
            $chiusura = self::siAnnulla($esercizio);
            $rifai = $motivo === ChiusuraEsercizio::SCELTE_RIFATTE;
            $gesto = self::gesto($condominio, $esercizio, fn () => $rifai ? 'torna terminato: si rifanno le scelte della chiusura' : 'approvazione annullata, ' . VersioniDelRendiconto::motivoDelloAnnullamento($motivo));

            return RegistroModifiche::durante($gesto->perche($nota), function () use ($esercizio, $chiusura, $motivo, $nota, $utente, $rifai) {
                // Prima l'esercizio: le scelte degli inquilini e le voci tornano in un esercizio che riceve ancora registrazioni.
                $esercizio->stato = Esercizio::TERMINATO;
                $esercizio->save();
                ScrittureDiChiusura::storna($chiusura);
                $avvisi = [...self::pianiCheTornanoQui($esercizio, $chiusura), ...self::rimetti($chiusura)];
                $nota = filled($nota) ? trim((string) $nota) : null;
                $chiusura->update(['stato' => ChiusuraEsercizio::ANNULLATA, 'annullata_da' => $utente?->id, 'annullata_il' => now(), 'motivo' => $motivo, 'nota' => $nota]);
                if (! $rifai) {
                    // La versione approvata dell'esercizio, non quella della chiusura: con il riporto rinviato l'assemblea può averne approvata un'altra dopo.
                    RendicontoVersione::where('esercizio_id', $esercizio->id)->where('stato', RendicontoVersione::APPROVATA)->first()
                        ?->update(['stato' => RendicontoVersione::ANNULLATA, 'annullata_da' => $utente?->id, 'annullata_il' => now(), 'motivo_annullamento' => $motivo, 'nota_annullamento' => $nota]);
                }

                return ['persone' => array_values(array_filter((array) ($chiusura->righe['persone'] ?? []), fn (array $r) => ($r['saldo_id'] ?? null) !== null)), 'avvisi' => $avvisi];
            });
        });
    }

    private static function siAnnulla(Esercizio $esercizio): ChiusuraEsercizio
    {
        $il = ucfirst(AperturaDellEsercizio::detto($esercizio, 'il'));
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
        if ($esercizio->stato === Esercizio::BLOCCATO) {
            throw new ChiusuraRifiutataException('bloccato', $il . ' è bloccato: l\'approvazione non si annulla più. Una correzione si registra nell\'esercizio in corso.');
        }
        if ($esercizio->stato !== Esercizio::APPROVATO || $chiusura === null) {
            throw new ChiusuraRifiutataException('non_approvato', $il . ' è ' . Esercizio::statoInParole($esercizio->stato) . ': non c\'è un\'approvazione da annullare.');
        }
        $dopo = self::altri($esercizio)->first(fn (Esercizio $e) => $e->data_inizio->gt($esercizio->data_inizio) && $e->chiusoAllaScrittura());
        if ($dopo !== null) {
            // Con l'anno dopo bloccato, la sua approvazione non si annulla più: la frase non lo chiede, dice la strada che resta (Coda 1096).
            $prima = $dopo->stato === Esercizio::BLOCCATO
                ? ', e la sua approvazione non si annulla più. Una correzione si registra nell\'esercizio in corso.'
                : '. Annulla prima l\'approvazione ' . AperturaDellEsercizio::detto($dopo, 'del') . '.';
            throw new ChiusuraRifiutataException('anno_dopo', ucfirst(AperturaDellEsercizio::detto($dopo, 'il')) . ' è già ' . $dopo->stato . ': il suo rendiconto parte da questo riporto'
                . $prima, [(int) $dopo->id]);
        }
        $saldi = Saldo::query()->where('chiusura_id', $chiusura->id)->with(['pianoRate', 'anagrafica'])->orderBy('id')->get();
        $presi = $saldi->filter(fn (Saldo $s) => $s->piano_rate_id !== null || $s->is_applicato);
        if ($presi->isNotEmpty()) {
            throw self::presoDaUnPiano($presi);
        }
        $fonte = $saldi->map(fn (Saldo $s) => $s->fraseFonteDellArretrato())->filter()->first();
        if ($fonte !== null) {
            throw new ChiusuraRifiutataException('successione', 'Una successione ha già usato il riporto: ' . $fonte);
        }
        self::siTornaSenzaAccontiUsati($chiusura);

        return $chiusura;
    }

    /**
     * L'acconto passato all'ordinaria nuova con «Resta un acconto» non si può più togliere se è già stato scalato da una rata, spostato o rimborsato: lo storno della
     * scrittura che lo ha portato lo lascerebbe sotto zero (Coda 1078). La strada è tornare indietro di un gesto alla volta, dal più recente.
     *
     * @throws ChiusuraRifiutataException
     */
    private static function siTornaSenzaAccontiUsati(ChiusuraEsercizio $chiusura): void
    {
        $passati = [];
        foreach ((array) ($chiusura->righe['acconti'] ?? []) as $a) {
            if (($a['scelta'] ?? null) !== RiportoDellaChiusura::ACCONTO_RESTA || (int) ($a['ordinaria']['id'] ?? 0) === (int) $a['gestione_id']) {
                continue;
            }
            $k = (int) $a['anagrafica_id'] . '|' . (int) $a['ordinaria']['id'];
            $passati[$k] = ['anagrafica_id' => (int) $a['anagrafica_id'], 'gestione_id' => (int) $a['ordinaria']['id'], 'nome' => (string) $a['nome'], 'gestione' => (string) $a['ordinaria']['nome'],
                'importo' => ($passati[$k]['importo'] ?? 0) + (int) $a['importo']];
        }
        $usati = [];
        foreach ($passati as $p) {
            // Il netto del conto degli anticipi, con le scritture di chiusura: quello che resta dopo lo scalo, lo spostamento o il rimborso.
            $netto = (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
                ->whereNull('sc.deleted_at')->where('sc.condominio_id', $chiusura->condominio_id)->where('sc.gestione_id', $p['gestione_id'])->where('cc.ruolo', \App\Services\Gestionale\AccontiDellePersone::RUOLO)
                ->where('rs.anagrafica_id', $p['anagrafica_id'])->sum(DB::raw("CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END"));
            if ($netto < $p['importo']) {
                $usati[] = $p;
            }
        }
        if ($usati !== []) {
            $frasi = array_map(fn (array $p) => 'L\'acconto di ' . $p['nome'] . ' passato all\'ordinaria «' . $p['gestione'] . '» è già stato scalato, spostato o rimborsato: annulla prima l\'emissione della rata che lo ha scalato, '
                . 'oppure lo spostamento o il rimborso dall\'estratto conto di ' . $p['nome'] . ', poi riprova.', $usati);

            throw new ChiusuraRifiutataException('acconto_usato', implode(' ', $frasi), array_map(fn (array $p) => ['anagrafica_id' => $p['anagrafica_id'], 'gestione_id' => $p['gestione_id'], 'persona' => $p['nome']], $usati));
        }
    }

    /**
     * Un piano nato dopo il riporto può essere già in un rendiconto votato, quello dell'anno dopo (Coda 1038). Con l'approvazione annullata torna nel
     * conguaglio di questo esercizio, e le cifre di quel rendiconto cambiano: si dice, perché l'anno dopo vuole una versione nuova.
     *
     * @return list<string>
     */
    private static function pianiCheTornanoQui(Esercizio $esercizio, ChiusuraEsercizio $chiusura): array
    {
        $avvisi = [];
        foreach (self::altri($esercizio)->filter(fn (Esercizio $e) => $e->data_inizio->gt($esercizio->data_inizio)) as $dopo) {
            $contati = PianiDellOpera::perGestione(RendicontoVersione::where('esercizio_id', $dopo->id)->where('stato', RendicontoVersione::APPROVATA)->latest('numero')->first()?->cifre['piani'] ?? null);
            foreach ((array) ($chiusura->righe['piani'] ?? []) as $g => $portati) {
                $nomi = PianoRate::query()->whereIn('id', array_diff($contati[(int) $g] ?? [], array_map('intval', (array) $portati)))->orderBy('id')->pluck('nome')->all();
                if ($nomi !== []) {
                    $avvisi[] = 'L\'assemblea ha già approvato il rendiconto ' . AperturaDellEsercizio::anno($dopo) . ', che per «' . Gestione::whereKey((int) $g)->value('nome') . '» conta '
                        . (count($nomi) === 1 ? 'il piano ' : 'i piani ') . self::inFila(array_map(fn ($n) => '«' . $n . '»', $nomi)) . ': adesso ' . (count($nomi) === 1 ? 'torna' : 'tornano')
                        . ' nel conguaglio ' . AperturaDellEsercizio::detto($esercizio, 'del') . ', e per ' . AperturaDellEsercizio::detto($dopo, 'il') . ' serve una versione nuova.';
                }
            }
        }

        return $avvisi;
    }

    /**
     * Il riporto già preso da un piano del nuovo esercizio. Anche un piano che non ha emesso niente ferma l'annullamento: la rata dell'anno prima si riaprirebbe, e
     * il piano chiederebbe la stessa cifra. Il ricalcolo riprenderebbe gli stessi saldi, quindi la strada è eliminare il piano.
     *
     * @param Collection<int, Saldo> $presi
     */
    private static function presoDaUnPiano(Collection $presi): ChiusuraRifiutataException
    {
        $frasi = [];
        $dettagli = [];
        foreach ($presi->groupBy(fn (Saldo $s) => (int) $s->piano_rate_id) as $pianoId => $righe) {
            $piano = $righe->first()->pianoRate;
            $chi = $righe->map(fn (Saldo $s) => (string) ($s->anagrafica->nome ?? ''))->unique()->values()->all();
            $nomi = count($chi) > 5 ? implode(', ', array_slice($chi, 0, 5)) . ' e altri ' . (count($chi) - 5) : self::inFila($chi);
            $dettagli[] = ['piano_rate_id' => $pianoId ?: null, 'piano' => $piano?->nome, 'persone' => $chi];
            $frasi[] = $piano === null ? 'Il riporto di ' . $nomi . ' è già in un piano rate: toglilo da lì, poi riprova.'
                : 'Il piano «' . $piano->nome . '» ha già preso il riporto di ' . $nomi . ': ' . ($piano->eImmutabile()
                    ? 'e ' . ($piano->fraseDelFermo() ?? 'non si cambia più') . '. ' . ucfirst(implode('; ', [...$piano->rimediDelFermo(), 'poi riporta il piano in bozza ed eliminalo'])) . ', e riprova.'
                    : 'riporta in bozza ed elimina il piano «' . $piano->nome . '», poi riprova.');
        }

        return new ChiusuraRifiutataException('piano', implode(' ', $frasi), $dettagli);
    }

    /** Rimette ciò che il clic ha tolto o cambiato. @return list<string> ciò che non è tornato com'era, con il perché */
    private static function rimetti(ChiusuraEsercizio $chiusura): array
    {
        $tolto = array_replace(self::TOLTO, (array) $chiusura->tolto);
        $avvisi = [];

        Saldo::where('chiusura_id', $chiusura->id)->orderBy('id')->get()->each(fn (Saldo $s) => $s->delete());
        foreach ($tolto['saldi'] as $riga) {
            $occupato = Saldo::query()->postoOccupato((int) $riga['esercizio_id'], $riga['gestione_id'] === null ? null : (int) $riga['gestione_id'], (int) $riga['immobile_id'],
                $riga['anagrafica_id'] === null ? null : (int) $riga['anagrafica_id'])->exists();
            self::rimettiLaRiga(new Saldo, $riga);
            if ($occupato) {
                $avvisi[] = 'Il saldo scritto a mano di ' . self::nomeDi($riga['anagrafica_id']) . ' (' . MoneyHelper::format((int) $riga['saldo_iniziale'])
                    . ') è tornato, e intanto ne è stato scritto un altro: controllali tutti e due.';
            }
        }

        $toccate = [];
        foreach (array_chunk(RataQuote::where('chiusura_id', $chiusura->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(), 500) as $ids) {
            $versamenti = self::versamentiDelle($ids);
            foreach (RataQuote::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $q) {
                $q->fill(['chiusura_id' => null, 'riportato' => 0, 'riportata_il' => null]);
                $prima = $tolto['quote'][(int) $q->id] ?? null;
                if ($prima !== null && $prima['versamenti'] === ($versamenti[(int) $q->id] ?? '')) {
                    $q->fill(['importo_pagato' => $prima['importo_pagato'], 'stato' => $prima['stato'], 'data_pagamento' => $prima['data_pagamento']])->save();
                } else {
                    $q->ricalcolaStato();
                }
                $toccate[(int) $q->id] = ['rata_id' => (int) $q->rata_id, 'anagrafica_id' => (int) $q->anagrafica_id];
            }
        }

        foreach ($tolto['accordi'] as $riga) {
            $avviso = self::riapri($riga, $chiusura);
            $avvisi = $avviso === null ? $avvisi : [...$avvisi, $avviso];
        }
        foreach ($tolto['gestioni'] as $riga) {
            $avviso = self::sgancia($riga, $chiusura);
            $avvisi = $avviso === null ? $avvisi : [...$avvisi, $avviso];
        }
        foreach (array_reverse($tolto['inquilini']) as $riga) {
            $scelta = SceltaInquilinoSenzaRate::find($riga['id']);
            if ($riga['prima'] === null) {
                $scelta?->delete();
            } else {
                self::rimettiLaRiga($scelta ?? new SceltaInquilinoSenzaRate, $riga['prima']);
            }
        }
        self::promemoria($toccate);

        return $avvisi;
    }

    /** Una riga com'era, con il suo id e le sue date. Passa dal modello: il registro delle modifiche e la guardia degli esercizi la vedono. */
    private static function rimettiLaRiga(Saldo|SceltaInquilinoSenzaRate $modello, array $attributi): void
    {
        $modello->timestamps = false;
        foreach ($attributi as $colonna => $valore) {
            $modello->setAttribute($colonna, $valore);
        }
        $modello->save();
    }

    /** Riapre un accordo chiuso dal clic, salvo che nel frattempo la persona ne abbia uno nuovo sulle stesse rate: le due coperture si sommerebbero. */
    private static function riapri(array $riga, ChiusuraEsercizio $chiusura): ?string
    {
        $accordo = AccordoRientro::with('rate')->find($riga['id']);
        if ($accordo === null || (int) $accordo->chiusura_id !== (int) $chiusura->id) {
            return null;
        }
        $nuovo = AccordoRientro::where('anagrafica_id', $accordo->anagrafica_id)->whereKeyNot($accordo->id)->whereNull('chiuso_il')
            ->whereHas('rate', fn ($q) => $q->whereIn('rata_id', $accordo->rate->pluck('rata_id')))->first();
        if ($nuovo !== null) {
            return 'L\'accordo di rientro di ' . self::nomeDi($accordo->anagrafica_id) . ' del ' . $accordo->data_accordo->format('d/m/Y') . ' resta chiuso: sulle stesse rate c\'è quello del '
                . $nuovo->data_accordo->format('d/m/Y') . '.';
        }
        $accordo->update(['chiuso_il' => $riga['chiuso_il'], 'nota_chiusura' => $riga['nota_chiusura'], 'chiuso_da' => $riga['chiuso_da'], 'chiusura_id' => null]);

        return null;
    }

    /**
     * Sgancia una gestione che il clic aveva agganciato, e rimette le sue voci e le fotografie com'erano. Se nel nuovo esercizio ha già qualcosa di suo resta
     * agganciata, e l'esito lo dice.
     */
    private static function sgancia(array $riga, ChiusuraEsercizio $chiusura): ?string
    {
        $gestione = Gestione::find($riga['gestione_id']);
        $nuovo = Esercizio::find($riga['esercizio_id'] ?? $chiusura->nuovo_esercizio_id);
        if ($gestione === null || $nuovo === null) {
            return null;
        }
        $adesso = self::nelNuovoEsercizio($gestione, $nuovo);
        $natiDopo = fn (string $che) => array_diff($adesso[$che], array_map('intval', (array) ($riga['aveva'][$che] ?? []))) !== [];
        $ha = array_keys(array_filter([
            'un piano rate' => $natiDopo('piani'),
            'delle registrazioni' => $natiDopo('registrazioni'),
            'dei saldi' => $natiDopo('saldi'),
            'il preventivo cambiato' => self::importiDelleVoci($gestione) != array_map('intval', (array) $riga['dopo']),
        ]));
        if ($ha !== []) {
            return 'La gestione «' . $gestione->nome . '» resta anche ' . AperturaDellEsercizio::detto($nuovo, 'nel') . ': lì c\'è ciò che è nato dopo l\'approvazione (' . implode(', ', $ha) . ').';
        }
        RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', fn () => $nuovo->gestioni()->detach($gestione->id));
        $diversi = array_filter((array) $riga['conti'], fn ($importo, $id) => (int) $importo !== (int) ($riga['dopo'][$id] ?? 0), ARRAY_FILTER_USE_BOTH);
        foreach (Conto::whereIn('id', array_keys($diversi) ?: [0])->orderBy('id')->get() as $voce) {
            $voce->importo = (int) $diversi[(int) $voce->id];
            $voce->save();
        }
        DB::table('fotografie_del_preventivo')->whereIn('id', $riga['fotografie'] ?: [0])->delete();

        return null;
    }

    // --- «Blocca» -------------------------------------------------------------------------------------------------------------------------------

    /**
     * «Blocca» (decisione 1254): solo da approvato, e non si torna indietro. Con il riporto rinviato si rifiuta, perché da bloccato non si potrebbe più fare; con
     * righe ancora fuori si ferma, dice i nomi e le cifre, e prosegue solo con la conferma dell'amministratore.
     *
     * @throws ChiusuraRifiutataException
     */
    public static function blocca(Condominio $condominio, Esercizio $esercizio, ?User $utente, bool $conLeRigheFuori = false): Esercizio
    {
        return self::sottoIlLucchetto($condominio, $esercizio, function (Esercizio $esercizio) use ($condominio, $utente, $conLeRigheFuori) {
            if ($esercizio->stato !== Esercizio::APPROVATO) {
                throw new ChiusuraRifiutataException('non_approvato', ucfirst(AperturaDellEsercizio::detto($esercizio, 'il')) . ' è ' . Esercizio::statoInParole($esercizio->stato)
                    . ($esercizio->stato === Esercizio::BLOCCATO ? ': non è cambiato niente.' : ': si blocca un esercizio approvato.'));
            }
            $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
            if ($chiusura?->stato === ChiusuraEsercizio::RIPORTO_RINVIATO) {
                throw new ChiusuraRifiutataException('riporto_rinviato', 'Il conguaglio ' . AperturaDellEsercizio::detto($esercizio, 'del')
                    . ' non è ancora riportato, e da bloccato non si potrebbe più: registra prima l\'approvazione del riparto e riportalo.');
            }
            $fuori = (array) ($chiusura?->righe['fuori'] ?? []);
            if ($fuori !== [] && ! $conLeRigheFuori) {
                throw new ChiusuraRifiutataException('righe_fuori', 'Restano fuori dal riporto: ' . implode('; ', array_map(fn (array $f) => $f['nome'] . ', ' . $f['unita'] . ', spesa '
                    . MoneyHelper::format((int) $f['spesa']), $fuori)) . '. Da bloccato non si potranno più riportare: conferma se vuoi bloccare lo stesso.', $fuori);
            }

            return RegistroModifiche::durante(self::gesto($condominio, $esercizio, fn () => 'bloccato'), function () use ($esercizio, $chiusura, $utente) {
                $chiusura?->update(['bloccata_da' => $utente?->id, 'bloccata_il' => now()]);
                $esercizio->stato = Esercizio::BLOCCATO;
                $esercizio->save();

                return $esercizio;
            });
        });
    }

    /**
     * Quando proporre «Blocca»: il giorno dopo i trenta giorni per impugnare, passati per tutti, della delibera più tarda fra il rendiconto e il riparto. Null in
     * `dal` quando non c'è un giorno da proporre, e `perche` dice perché. Non rifiuta niente: il pulsante c'è sempre.
     *
     * @return array{dal: ?string, perche: ?string}
     */
    public static function quandoSiBlocca(Esercizio $esercizio): array
    {
        $versione = $esercizio->stato === Esercizio::APPROVATO ? VersioniDelRendiconto::perLaChiusura($esercizio) : null;
        if ($versione === null) {
            return ['dal' => null, 'perche' => 'non_approvato'];
        }
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);

        return self::quandoSiBloccaDa($versione, $chiusura?->stato === ChiusuraEsercizio::RIPORTO_RINVIATO, (array) ($chiusura?->righe['fuori'] ?? []));
    }

    /**
     * Lo stesso giorno, da ciò che si sa prima del clic: la versione, se il riporto resta rinviato e le righe che restano fuori. La pagina «Approva il …» lo
     * dice nella conferma.
     *
     * @param  list<array<string,mixed>>  $fuori
     * @return array{dal: ?string, perche: ?string}
     */
    public static function quandoSiBloccaDa(array $versione, bool $rinviato, array $fuori): array
    {
        if ($rinviato) {
            return ['dal' => null, 'perche' => 'riporto_rinviato'];
        }
        if ($fuori !== []) {
            return ['dal' => null, 'perche' => 'righe_fuori'];
        }
        $delibere = array_values(array_filter($versione['delibere']));
        // Il riparto approvato in un'altra riunione ha i suoi trenta giorni: se quella delibera non è registrata, il giorno non si sa.
        if ($versione['delibere']['rendiconto'] === null || ($versione['data_delibera_riparto'] !== null && $versione['delibere']['riparto'] === null)) {
            return ['dal' => null, 'perche' => 'senza_assemblea'];
        }
        if (array_filter(array_column($delibere, 'impugnata_il')) !== []) {
            return ['dal' => null, 'perche' => 'impugnata'];
        }
        $giorni = array_column($delibere, 'trenta_giorni_per_tutti');
        if (in_array(null, $giorni, true)) {
            return ['dal' => null, 'perche' => 'manca_una_consegna'];
        }

        return ['dal' => CarbonImmutable::parse(max($giorni))->addDay()->toDateString(), 'perche' => null];
    }

    // --- Di servizio ----------------------------------------------------------------------------------------------------------------------------

    /**
     * La transazione, il lucchetto sul condominio e l'esercizio riletto: due clic insieme passano uno alla volta, e il secondo trova ciò che ha scritto il primo.
     *
     * @template T
     * @param \Closure(Esercizio): T $lavoro
     * @return T
     */
    private static function sottoIlLucchetto(Condominio $condominio, Esercizio $esercizio, \Closure $lavoro): mixed
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);

        return DB::transaction(function () use ($condominio, $esercizio, $lavoro) {
            Condominio::query()->whereKey($condominio->id)->lockForUpdate()->first();

            return $lavoro(Esercizio::query()->whereKey($esercizio->id)->lockForUpdate()->firstOrFail());
        });
    }

    /** @return Collection<int, Esercizio> gli altri esercizi del condominio, dal primo */
    private static function altri(Esercizio $esercizio): Collection
    {
        return Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->whereKeyNot($esercizio->id)->orderBy('data_inizio')->get();
    }

    private static function gesto(Condominio $condominio, Esercizio $esercizio, \Closure $riepilogo): Gesto
    {
        return Gesto::sulModello($esercizio)->nelCondominio($condominio)->riepilogo(fn () => $esercizio->nome . ': ' . $riepilogo());
    }

    private static function riportoInParole(RiportoDellaChiusura $riporto, Esercizio $nuovo): string
    {
        $righe = array_filter($riporto->righe, fn (array $r) => $r['totale'] !== 0);
        $n = count(array_unique(array_column($righe, 'anagrafica_id')));

        // Coda 1057: «; compensate le unità di 2 persone, 1 fra gestioni».
        $compensate = CompensazioneDelleUnita::quante($riporto->righe);

        return 'conguaglio ' . MoneyHelper::format($riporto->totali['riporto']) . ' riportato ' . AperturaDellEsercizio::detto($nuovo, 'nel') . ' per ' . $n . ($n === 1 ? ' persona' : ' persone')
            . ($compensate['persone'] === 0 ? '' : '; compensate le unità di ' . ($compensate['persone'] === 1 ? '1 persona' : $compensate['persone'] . ' persone')
                . ($compensate['fra'] === 0 ? '' : ', ' . $compensate['fra'] . ' fra gestioni'))
            . ($riporto->fuori === [] ? '' : '; fuori dal riporto: ' . self::nomi($riporto->fuori));
    }

    /** @param list<array<string,mixed>> $righe */
    private static function nomi(array $righe): string
    {
        return self::inFila(array_values(array_unique(array_map(fn (array $r) => trim($r['nome'] . ($r['unita'] === '' ? '' : ', ' . $r['unita'])), $righe))));
    }

    /** @param list<string> $cose */
    private static function inFila(array $cose): string
    {
        $ultima = array_pop($cose);

        return $cose === [] ? (string) $ultima : implode(', ', $cose) . ' e ' . $ultima;
    }

    private static function nomeDi(mixed $anagraficaId): string
    {
        return $anagraficaId === null ? 'tutta l\'unità' : (string) (Anagrafica::whereKey($anagraficaId)->value('nome') ?? '');
    }
}
