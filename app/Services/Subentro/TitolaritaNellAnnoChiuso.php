<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * La titolarità in un esercizio approvato o bloccato non cambia (decisioni 1113 e 1130): chi era titolare in quell'anno lo resta, perché il suo
 * rendiconto, il conguaglio e lo stato patrimoniale lo dicono già. Un atto datato lì vale nei conti dal primo giorno del primo esercizio dopo l'atto che
 * non è approvato né bloccato, e la data dell'atto resta sul passaggio (`subentri.data_atto`); le correzioni a mano delle righe di titolarità con una data
 * lì si rifiutano, con la strada. Dalla 1.13.0-beta.2 vale anche per la successione, con il giorno del decesso in `data_atto` (decisioni 1143 e 1146,
 * `SuccessioneTardiva`).
 *
 * Un anno terminato non è chiuso (decisione 1407, Coda 1098): il suo rendiconto non è approvato, quindi si ricalcola con chi entra. Con il 2024 approvato,
 * il 2025 terminato e il 2026 in corso, l'atto del 01/10/2024 vale dal 01/01/2025, non dal 01/01/2026; prima della 1.13.0-beta.4 il 2025 restava tutto a
 * chi vendeva, mentre la successione lo prendeva nel riquadro come se fosse chiuso.
 */
final class TitolaritaNellAnnoChiuso
{
    /**
     * Il giorno da cui un atto con quella data cambia la titolarità: il giorno stesso, o, se il giorno sta in un esercizio approvato o bloccato, il primo
     * giorno del primo esercizio dopo che non lo è (`primoNonChiusoDopo`: in corso o terminato, decisione 1407). Senza un esercizio così il giorno
     * resta, e la registrazione lo rifiuta con la frase.
     *
     * @return array{decorrenza: CarbonImmutable, data_atto: ?CarbonImmutable}
     */
    public static function decorrenzaNeiConti(int $condominioId, CarbonImmutable $atto): array
    {
        $dopo = Esercizio::chiusoAllaData($condominioId, $atto) !== null ? self::primoNonChiusoDopo($condominioId, $atto) : null;
        if ($dopo === null) {
            return ['decorrenza' => $atto, 'data_atto' => null];
        }

        return ['decorrenza' => CarbonImmutable::parse($dopo->data_inizio->toDateString())->startOfDay(), 'data_atto' => $atto];
    }

    /**
     * Il primo esercizio che comincia dopo il giorno e riceve ancora registrazioni, in corso o terminato (decisione 1407: un anno terminato non è chiuso,
     * e si ricalcola con chi entra); null se non c'è. Un esercizio il cui primo giorno sta in uno chiuso (date sovrapposte) non conta: lì la titolarità non
     * cambia, e la registrazione si rifiuterebbe con un giorno che la richiesta non userebbe mai (scettico della Coda 1098).
     */
    public static function primoNonChiusoDopo(int $condominioId, string|\DateTimeInterface $giorno): ?Esercizio
    {
        return Esercizio::query()->where('condominio_id', $condominioId)->whereIn('stato', Esercizio::SCRIVIBILI)
            ->whereDate('data_inizio', '>', self::giorno($giorno))->orderBy('data_inizio')->orderBy('id')->get()
            ->first(fn (Esercizio $e) => Esercizio::chiusoAllaData($condominioId, $e->data_inizio) === null);
    }

    /**
     * L'esercizio nelle frasi della titolarità, con lo stato (Coda 965): «nell'«Esercizio 2026», bloccato». Il nome passa da `AperturaDellEsercizio::nominato`,
     * che con un nome già cominciato da «Esercizio» non ripete la parola («nell'esercizio «Esercizio 2026»» era la frase vecchia); un altro nome la dice,
     * «nell'esercizio «2024/2025», bloccato».
     */
    private static function nel(Esercizio $e): string
    {
        return AperturaDellEsercizio::nominato((string) $e->nome, 'nel') . ', ' . Esercizio::statoInParole($e->stato);
    }

    /**
     * La frase dell'anteprima e del registro quando l'atto è in un esercizio che non cambia più: «L'atto è del 15/06/2026, nell'«Esercizio
     * 2026», bloccato: nei conti il passaggio vale dal 01/01/2027.» Null quando la data dell'atto è la decorrenza. Per la successione (decisione 1143)
     * la frase è quella del decesso, con gli eredi (`SuccessioneTardiva::fraseDelDecesso`).
     */
    public static function fraseDellAtto(int $condominioId, ?\DateTimeInterface $atto, \DateTimeInterface $decorrenza, ?string $tipo = null, ?string $eredi = null): ?string
    {
        if ($atto === null || $atto->format('Y-m-d') === $decorrenza->format('Y-m-d')) {
            return null;
        }
        $chiuso = Esercizio::query()->where('condominio_id', $condominioId)->get()
            ->first(fn (Esercizio $e) => $e->data_inizio->toDateString() <= $atto->format('Y-m-d') && $atto->format('Y-m-d') <= $e->data_fine->toDateString());
        if ($tipo === 'successione') {
            return SuccessioneTardiva::fraseDelDecesso($chiuso, $atto, $decorrenza, $eredi);
        }

        return 'L\'atto è del ' . $atto->format('d/m/Y') . ($chiuso !== null ? ', ' . self::nel($chiuso) : '')
            . ': nei conti il passaggio vale dal ' . $decorrenza->format('d/m/Y') . '.';
    }

    /**
     * Il primo giorno fra `$dal` e `$al` (compresi; `$al` null è senza fine) che sta in un esercizio approvato o bloccato, con quell'esercizio; null se
     * nessuno.
     *
     * @return array{0: string, 1: Esercizio}|null
     */
    public static function primoGiornoChiuso(int $condominioId, string|\DateTimeInterface $dal, string|\DateTimeInterface|null $al = null): ?array
    {
        $da = self::giorno($dal);
        $a = $al === null ? '9999-12-31' : self::giorno($al);
        if ($a < $da) {
            [$da, $a] = [$a, $da];
        }
        $chiuso = Esercizio::query()->where('condominio_id', $condominioId)->whereNotIn('stato', Esercizio::SCRIVIBILI)->get()
            ->filter(fn (Esercizio $e) => $e->data_inizio->toDateString() <= $a && $e->data_fine->toDateString() >= $da)
            ->sortBy(fn (Esercizio $e) => $e->data_inizio->toDateString())->first();

        return $chiuso === null ? null : [max($da, $chiuso->data_inizio->toDateString()), $chiuso];
    }

    /**
     * La frase: «Il 15/06/2026 è nell'«Esercizio 2026», bloccato: la titolarità può cambiare dal 01/01/2027. Per un atto di quella data usa il
     * passaggio.» Il giorno da cui può cambiare è il primo del primo esercizio dopo, in corso o terminato (decisione 1407), o senza un esercizio così il
     * giorno dopo la fine dell'esercizio chiuso.
     *
     * Con `$cosa` («quota» o «tipologia», decisione 1137) la correzione cambia solo la quota o la tipologia di una riga che vale anche nell'anno chiuso, e
     * la frase lo dice con le due strade (1.13.0-beta.2: «Per un atto di quella data usa il passaggio» lì si leggeva male): «Questa riga vale
     * anche nell'«Esercizio 2026», bloccato, e lì la quota non cambia più. Per una quota diversa dal 01/01/2027 registra il passaggio, o chiudi
     * questa riga al 31/12/2026 e registra da «Associa soggetto» la quota nuova dal 01/01/2027.»
     *
     * Con `decorrenza` il rifiuto viene dal passaggio stesso (`RegistraSubentroAction::applicaRighe`), e «usa il passaggio» lì non dice niente: senza
     * un esercizio in corso la frase dice di aprirlo (1.13.0-beta.2): «Il 10/09/2026 è nell'«Esercizio 2026», approvato, e non c'è un
     * esercizio in corso da cui il passaggio possa valere nei conti. Apri il nuovo esercizio, poi registra il passaggio: varrà dal suo primo giorno, e
     * la data dell'atto resterà scritta.»
     */
    public static function frase(string $giorno, Esercizio $chiuso, ?string $cosa = null): string
    {
        $dopo = self::primoNonChiusoDopo((int) $chiuso->condominio_id, $chiuso->data_fine);
        $dal = $dopo !== null ? $dopo->data_inizio : $chiuso->data_fine->copy()->addDay();
        if ($cosa === 'quota' || $cosa === 'tipologia') {
            $la = $cosa === 'quota' ? 'la quota' : 'la tipologia';

            // La 1231 (2): anche il rimedio per l'anno chiuso, che la guida dell'unità spiega con le cifre.
            return sprintf('Questa riga vale anche %s, e lì %s non cambia più. Per una %s diversa dal %s registra il passaggio, o chiudi questa riga al %s e registra da «Associa soggetto» %s nuova dal %s. Se nell\'anno chiuso era sbagliata, i conti si pareggiano con due saldi nell\'anno in corso: la guida dei saldi lo spiega in «Un errore in un anno chiuso».',
                self::nel($chiuso), $la, $cosa, $dal->format('d/m/Y'), $dal->copy()->subDay()->format('d/m/Y'), $la, $dal->format('d/m/Y'));
        }

        if ($cosa === 'decorrenza') {
            $nel = 'Il ' . CarbonImmutable::parse($giorno)->format('d/m/Y') . ' è ' . AperturaDellEsercizio::nominato((string) $chiuso->nome, 'nel') . ', '
                . Esercizio::statoInParole($chiuso->stato);

            return $dopo !== null
                ? $nel . ': nei conti il passaggio può valere dal ' . $dal->format('d/m/Y') . '.'
                : $nel . ', e non c\'è un esercizio in corso da cui il passaggio possa valere nei conti. Apri il nuovo esercizio, poi registra il passaggio: varrà dal suo primo giorno, e la data dell\'atto resterà scritta.';
        }

        return 'Il ' . CarbonImmutable::parse($giorno)->format('d/m/Y') . ' è ' . self::nel($chiuso) . ': la titolarità può cambiare dal '
            . $dal->format('d/m/Y') . '. Per un atto di quella data usa il passaggio.';
    }

    /**
     * Rifiuta, sotto il campo dato, se un giorno fra `$dal` e `$al` sta in un esercizio approvato o bloccato. Sotto `quota` e `tipologia` la frase è quella
     * della correzione della sola quota o tipologia, sotto `decorrenza` quella del passaggio (`frase`).
     *
     * @throws ValidationException
     */
    public static function controlla(int $condominioId, string $campo, string|\DateTimeInterface $dal, string|\DateTimeInterface|null $al = null): void
    {
        if (($trovato = self::primoGiornoChiuso($condominioId, $dal, $al)) !== null) {
            throw ValidationException::withMessages([$campo => self::frase($trovato[0], $trovato[1], in_array($campo, ['quota', 'tipologia', 'decorrenza'], true) ? $campo : null)]);
        }
    }

    /**
     * «Modifica associazione» (decisione 1113 (2)): cambiano titolare solo i giorni fra la data di prima e quella nuova. Spostare l'inizio dal 01/03
     * al 10/03 toglie i giorni dal 01/03 al 09/03; spostare la fine dal 30/06 al 31/12 aggiunge i giorni dal 01/07 al 31/12. Se uno di quei giorni
     * sta in un esercizio approvato o bloccato la correzione si rifiuta, sotto il campo cambiato.
     *
     * @throws ValidationException
     */
    public static function controllaLaCorrezione(int $condominioId, ?string $inizioPrima, ?string $finePrima, ?string $inizioDopo, ?string $fineDopo): void
    {
        $g = fn (?string $d): ?string => $d === null || $d === '' ? null : substr($d, 0, 10);
        [$ip, $fp, $id, $fd] = [$g($inizioPrima), $g($finePrima), $g($inizioDopo), $g($fineDopo)];
        if ($ip !== null && $id !== null && $ip !== $id) {
            [$min, $max] = $ip < $id ? [$ip, $id] : [$id, $ip];
            self::controlla($condominioId, 'data_inizio', $min, CarbonImmutable::parse($max)->subDay());
        }
        if ($fp !== $fd) {
            if ($fp === null || $fd === null) {
                self::controlla($condominioId, 'data_fine', CarbonImmutable::parse($fp ?? $fd)->addDay(), null);
            } else {
                [$min, $max] = $fp < $fd ? [$fp, $fd] : [$fd, $fp];
                self::controlla($condominioId, 'data_fine', CarbonImmutable::parse($min)->addDay(), $max);
            }
        }
    }

    private static function giorno(string|\DateTimeInterface $data): string
    {
        return $data instanceof \DateTimeInterface ? $data->format('Y-m-d') : substr($data, 0, 10);
    }
}
