<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

/**
 * L'XML che arriva da fuori (una fattura elettronica, il `daticert.xml` di una ricevuta PEC), portato in UTF-8 prima che qualcuno lo legga.
 *
 * ## Le regole
 *
 * - I controlli sul testo (il DOCTYPE, le entità, il conteggio delle righe) si fanno sul testo che restituisce {@see self::inUtf8()}, mai sui byte
 *   ricevuti.
 * - UTF-16 e UTF-32, con o senza BOM, si riconoscono dai primi byte (XML 1.0, appendice F) e si portano in UTF-8.
 * - Le codifiche dichiarate che si leggono sono UTF-8, US-ASCII, ISO-8859-1, ISO-8859-15 e windows-1252; le ultime tre si portano in UTF-8.
 *   Ogni altra si rifiuta, perché il risultato dipenderebbe dalla libxml installata sulla macchina.
 * - Dopo la conversione la dichiarazione dice UTF-8, così libxml legge il testo per quello che è.
 * - Un contenuto che non comincia con un elemento XML (una busta firmata `.p7m`) esce identico: lo apre chi lo riceve, e lo ripassa di qui.
 *
 * Il file che si archivia resta quello ricevuto: la conversione serve solo alla lettura. Senza framework, come i lettori che la usano.
 */
final class XmlInEntrata
{
    /** Le codifiche dichiarate che si leggono, scritte come il messaggio le mostra. */
    public const AMMESSE = ['UTF-8', 'US-ASCII', 'ISO-8859-1', 'ISO-8859-15', 'windows-1252'];

    /** Le codifiche a un byte che si portano in UTF-8: nome dichiarato (maiuscolo) → nome per mbstring. */
    private const A_UN_BYTE = ['ISO-8859-1' => 'ISO-8859-1', 'ISO-8859-15' => 'ISO-8859-15', 'WINDOWS-1252' => 'Windows-1252'];

    /** Gli altri nomi con cui si scrivono le stesse codifiche: nome dichiarato (maiuscolo) → nome dell'elenco. */
    private const ALTRI_NOMI = ['UTF8' => 'UTF-8', 'ASCII' => 'US-ASCII', 'LATIN1' => 'ISO-8859-1', 'ISO_8859-1' => 'ISO-8859-1', 'CP1252' => 'WINDOWS-1252'];

    /** I nomi dichiarati che si accettano su un testo in UTF-16 o UTF-32. */
    private const LARGHE = ['UTF-16', 'UTF-16LE', 'UTF-16BE', 'UTF-32', 'UTF-32LE', 'UTF-32BE'];

    private const DICHIARAZIONE = '/^(\s*<\?xml\s[^?]*?\bencoding\s*=\s*)(["\'])([^"\']*)\2/';

    private function __construct() {}

    /**
     * Il testo in UTF-8, con la dichiarazione che lo dice. Un contenuto in UTF-8 o in US-ASCII esce identico, e così un contenuto che non è XML.
     *
     * @throws \UnexpectedValueException con il messaggio per chi ha caricato il file, se la codifica non si legge
     */
    public static function inUtf8(string $byte): string
    {
        [$larga, $senzaBom] = self::codificaLarga($byte);

        if ($larga !== null) {
            if (! mb_check_encoding($senzaBom, $larga)) {
                throw new \UnexpectedValueException(self::danneggiato());
            }
            $testo = mb_convert_encoding($senzaBom, 'UTF-8', $larga);
            if (! self::sembraXml($testo)) {
                return $byte;
            }
            $dichiarata = self::dichiarata($testo);
            if ($dichiarata !== null && ! in_array(strtoupper($dichiarata), self::LARGHE, true)) {
                throw new \UnexpectedValueException(self::incoerente($dichiarata));
            }

            return self::dichiaraUtf8($testo);
        }

        if (! self::sembraXml($byte)) {
            return $byte;
        }

        // Il carattere nullo non esiste in un XML a un byte: dove c'è, il testo è in una codifica che qui non si legge.
        if (str_contains($byte, "\0")) {
            throw new \UnexpectedValueException(self::danneggiato());
        }

        $dichiarata = self::dichiarata($byte);
        $nome = $dichiarata === null ? 'UTF-8' : strtoupper($dichiarata);
        $altroNome = isset(self::ALTRI_NOMI[$nome]);
        $nome = self::ALTRI_NOMI[$nome] ?? $nome;

        if ($nome === 'UTF-8' || $nome === 'US-ASCII') {
            // Con un altro nome la dichiarazione si riscrive, perché libxml lo legga sempre.
            return $altroNome ? self::dichiaraUtf8($byte) : $byte;
        }
        if (isset(self::A_UN_BYTE[$nome])) {
            $senzaBom = str_starts_with($byte, "\xEF\xBB\xBF") ? substr($byte, 3) : $byte;

            return self::dichiaraUtf8(mb_convert_encoding($senzaBom, 'UTF-8', self::A_UN_BYTE[$nome]));
        }
        if (in_array($nome, self::LARGHE, true)) {
            throw new \UnexpectedValueException(self::incoerente((string) $dichiarata));
        }

        throw new \UnexpectedValueException(sprintf(
            'Il file è scritto nella codifica «%s», che il programma non legge: si leggono i file in %s, oltre a UTF-16 e UTF-32. '
            .'Riscarica il file da dove l\'hai preso (il portale Fatture e Corrispettivi, la PEC); se resta così, chiedi a chi te l\'ha mandato di salvarlo in UTF-8.',
            $dichiarata,
            implode(', ', array_slice(self::AMMESSE, 0, -1)).' e '.self::AMMESSE[count(self::AMMESSE) - 1],
        ));
    }

    /** Se il testo, già in UTF-8, dichiara un'entità (generale o di parametro). */
    public static function dichiaraEntita(string $utf8): bool
    {
        return preg_match('/<!ENTITY/i', $utf8) === 1;
    }

    /**
     * La codifica larga riconosciuta dai primi byte, e il contenuto senza il BOM. Senza BOM vale solo se il primo carattere è `<` o uno spazio,
     * come in ogni XML: una busta firmata non comincia così.
     *
     * @return array{0: ?string, 1: string}
     */
    private static function codificaLarga(string $byte): array
    {
        foreach (["\x00\x00\xFE\xFF" => 'UTF-32BE', "\xFF\xFE\x00\x00" => 'UTF-32LE', "\xFE\xFF" => 'UTF-16BE', "\xFF\xFE" => 'UTF-16LE'] as $bom => $codifica) {
            if (str_starts_with($byte, $bom)) {
                return [$codifica, substr($byte, strlen($bom))];
            }
        }

        if (strlen($byte) < 4) {
            return [null, $byte];
        }

        $inizio = fn (string $c): bool => in_array($c, ['<', ' ', "\t", "\n", "\r"], true);
        [$a, $b, $c, $d] = [$byte[0], $byte[1], $byte[2], $byte[3]];

        $codifica = match (true) {
            $a === "\0" && $b === "\0" && $c === "\0" && $inizio($d) => 'UTF-32BE',
            $inizio($a) && $b === "\0" && $c === "\0" && $d === "\0" => 'UTF-32LE',
            $a === "\0" && $inizio($b) && $c === "\0" && $d !== "\0" => 'UTF-16BE',
            $inizio($a) && $b === "\0" && $c !== "\0" && $d === "\0" => 'UTF-16LE',
            default => null,
        };

        return [$codifica, $byte];
    }

    private static function sembraXml(string $testo): bool
    {
        return str_starts_with(ltrim($testo, "\xEF\xBB\xBF \t\n\r\0\x0B"), '<');
    }

    /** La codifica scritta nella dichiarazione XML, come è scritta; null se non c'è. */
    private static function dichiarata(string $testo): ?string
    {
        $senzaBom = str_starts_with($testo, "\xEF\xBB\xBF") ? substr($testo, 3) : $testo;

        return preg_match(self::DICHIARAZIONE, $senzaBom, $m) === 1 ? trim($m[3]) : null;
    }

    private static function dichiaraUtf8(string $testo): string
    {
        return (string) preg_replace(self::DICHIARAZIONE, '${1}${2}UTF-8${2}', $testo, 1);
    }

    private static function incoerente(string $dichiarata): string
    {
        return sprintf(
            'Il file dichiara la codifica «%s», ma è scritto in un\'altra: il contenuto è danneggiato o non è quello che sembra. Riscarica il file e riprova.',
            $dichiarata,
        );
    }

    private static function danneggiato(): string
    {
        return 'Il file contiene caratteri che la sua codifica non ammette: il contenuto è danneggiato o incompleto. Riscarica il file e riprova.';
    }
}
