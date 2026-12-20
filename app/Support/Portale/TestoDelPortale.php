<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Helpers\DateHelper;
use App\Support\TestoFormattato;

/**
 * Le parole e le date come le ricevono le pagine del portale (1.13.0-beta.5, tappa 12): il testo semplice di una comunicazione o di una segnalazione
 * scritta con l'editor, la sua prima riga per l'elenco, la sigla di un nome, il giorno e l'ora nel fuso dell'installazione, il mese in tre lettere.
 */
final class TestoDelPortale
{
    /** Il mese in tre lettere minuscole, come lo scrive «Com'è andata» («nov»). */
    private const MESI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

    /**
     * Il testo semplice con i paragrafi separati da una riga vuota, come lo chiede la pagina: un paragrafo, un titolo o un elenco dell'editor finiscono
     * con una riga vuota, una voce di elenco o un a capo con un a capo. Un testo già semplice (scritto dal condòmino, o prima dell'editor) resta com'è.
     */
    public static function inParagrafi(?string $testo): string
    {
        $testo = (string) $testo;
        if (! preg_match('/<\/?(?:p|h2|strong|b|em|i|u|ul|ol|li|br)\s*\/?>/i', $testo)) {
            return trim(str_replace("\r\n", "\n", $testo));
        }
        $conGliACapo = preg_replace(['/<br\s*\/?>/i', '/<\/li\s*>/i', '/<\/(?:p|h2|ul|ol)\s*>/i'], ["\n", "\n", "\n\n"], $testo) ?? $testo;
        $senzaTag = html_entity_decode(strip_tags($conGliACapo), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $righe = array_map(fn (string $riga) => trim($riga), explode("\n", $senzaTag));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $righe)) ?? '');
    }

    /** La prima parte del testo, su una riga, per l'elenco (la pagina la taglia con i puntini); `null` se il testo è vuoto. */
    public static function incipit(?string $testo, int $quanti = 200): ?string
    {
        $riga = trim(preg_replace('/\s+/u', ' ', TestoFormattato::inTesto($testo)) ?? '');

        return $riga === '' ? null : mb_substr($riga, 0, $quanti);
    }

    /** Le iniziali delle prime due parole del nome, in maiuscolo: «Lucia Bianchi» è «LB». */
    public static function sigla(?string $nome): string
    {
        $parole = array_slice(array_values(array_filter(preg_split('/\s+/u', trim((string) $nome)) ?: [], fn ($p) => $p !== '')), 0, 2);

        return implode('', array_map(fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)), $parole));
    }

    /** Il giorno di un istante del server, `AAAA-MM-GG` nel fuso dell'installazione. */
    public static function giorno(?\DateTimeInterface $istante): ?string
    {
        return DateHelper::istanteUtente($istante, 'Y-m-d');
    }

    /** L'ora di un istante del server, `HH:MM` nel fuso dell'installazione. */
    public static function ora(?\DateTimeInterface $istante): ?string
    {
        return DateHelper::istanteUtente($istante, 'H:i');
    }

    /** Il mese di un giorno `AAAA-MM-GG` in tre lettere minuscole. */
    public static function meseCorto(string $giorno): string
    {
        return self::MESI[((int) substr($giorno, 5, 2)) - 1] ?? '';
    }
}
