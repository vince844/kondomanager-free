<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanifica l'HTML prodotto dall'editor semplice (gli 8 formati della barra di Assemblee:
 * grassetto, corsivo, sottolineato, elenchi puntati/numerati, titolo h2, paragrafi e a capo).
 *
 * Mantiene intatto il testo semplice senza tag; rimuove ogni tag non consentito, ogni attributo
 * (classi, stili, eventi, link) e l'intero contenuto di tag pericolosi come script o style.
 *
 * Il testo semplice dei condòmini (una casella senza editor) passa di qui anche quando ha un «<» che
 * non è un tag: «se a<b allora», «<<domani>>», «vedi <allegato>». Resta com'è: un «<» che non chiude
 * un tag e non ha un «=», o una parola fra «<» e «>» senza attributi e fuori dagli elenchi qui sotto,
 * non può eseguire niente, e senza questa regola il testo perdeva dei pezzi in silenzio. Un tag con
 * attributi, uno degli elenchi o un commento mandano tutto il testo alla pulizia.
 */
final class TestoFormattato
{
    /** @var list<string> */
    private const TAG_CONSENTITI = [
        'p',
        'h2',
        'strong',
        'b',
        'em',
        'i',
        'u',
        'ul',
        'ol',
        'li',
        'br',
    ];

    /** @var list<string> */
    private const TAG_DA_RIMUOVERE_CON_CONTENUTO = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'noscript',
    ];

    public static function sanifica(?string $testo): string
    {
        if ($testo === null) {
            return '';
        }

        $trimmed = trim($testo);
        if ($trimmed === '') {
            return '';
        }

        // Testo semplice senza tag HTML: resta intatto (compatibile con le segnalazioni esistenti).
        if (! preg_match('/<[a-z\/!]/i', $trimmed)) {
            return $trimmed;
        }

        // Un «<» che è testo non è un tag: se non resta nient'altro, il testo è semplice e resta intatto.
        $segnato = self::segnaIMinoriDiTesto($trimmed);
        if (! preg_match('/<[a-z\/!]/i', self::senzaParoleFraIMinori($segnato))) {
            return $trimmed;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $precedente = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="utf-8" ?><div>' . $segnato . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($precedente);

        $radice = $dom->getElementsByTagName('div')->item(0);
        if (! $radice) {
            return trim(strip_tags($trimmed));
        }

        $pulito = trim(self::serializzaFigli($radice));
        $testoPuro = trim(html_entity_decode(strip_tags($pulito), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $testoPuro === '' ? '' : $pulito;
    }

    /**
     * La descrizione da mostrare come testo (le card della dashboard, l'elenco e la scheda del condòmino, la card
     * dell'Action inbox): senza i tag dell'editor, con un a capo dove finiva un paragrafo, un titolo o una voce di
     * elenco, e con i caratteri al posto delle entità (`&amp;` torna `&`). Un testo semplice, scritto prima
     * dell'editor o dal condòmino, torna com'è: è HTML solo se ha uno dei tag dell'editor scritto intero e senza
     * attributi, come li lascia `sanifica` («se a<b allora» resta testo).
     */
    public static function inTesto(?string $testo): string
    {
        $testo = (string) $testo;
        if (! preg_match('/<\/?(?:p|h2|strong|b|em|i|u|ul|ol|li|br)\s*\/?>/i', $testo)) {
            return $testo;
        }

        $conGliACapo = preg_replace(['/<br\s*\/?>/i', '/<\/(?:p|h2|li|ul|ol)\s*>/i'], "\n", $testo) ?? $testo;
        $senzaTag = html_entity_decode(strip_tags($conGliACapo), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $righe = array_map(fn (string $riga) => trim($riga), explode("\n", $senzaTag));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $righe)) ?? '');
    }

    /**
     * Un «<» che non apre un tag diventa `&lt;`: dopo di lui, prima del prossimo «<», non c'è un «>» e non c'è un
     * «=» (un attributo con un valore). Non tocca i tag degli elenchi pericolosi, che restano alla pulizia anche
     * scritti a metà, né «<!», che apre un commento HTML e va sempre alla pulizia.
     */
    private static function segnaIMinoriDiTesto(string $testo): string
    {
        $pericolosi = implode('|', self::TAG_DA_RIMUOVERE_CON_CONTENUTO);

        return preg_replace('/<(?=[a-z\/])(?!\/?(?:' . $pericolosi . ')\b)(?![^<>]*[>=])/i', '&lt;', $testo) ?? $testo;
    }

    /** Il testo senza le parole fra «<» e «>» che non sono un tag degli elenchi e non hanno attributi: `<allegato>`, `</fine>`. */
    private static function senzaParoleFraIMinori(string $testo): string
    {
        $conosciuti = [...self::TAG_CONSENTITI, ...self::TAG_DA_RIMUOVERE_CON_CONTENUTO];

        return preg_replace_callback(
            '/<\/?([a-z][a-z0-9-]*)\s*\/?>/i',
            fn (array $m) => in_array(strtolower($m[1]), $conosciuti, true) ? $m[0] : '',
            $testo
        ) ?? $testo;
    }

    private static function serializzaFigli(DOMNode $nodo): string
    {
        $out = '';

        foreach ($nodo->childNodes as $figlio) {
            if ($figlio->nodeType === XML_TEXT_NODE) {
                $out .= htmlspecialchars($figlio->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }

            if (! ($figlio instanceof DOMElement)) {
                continue;
            }

            $tag = strtolower($figlio->tagName);

            if (in_array($tag, self::TAG_DA_RIMUOVERE_CON_CONTENUTO, true)) {
                continue;
            }

            if ($tag === 'br') {
                $out .= '<br>';
                continue;
            }

            $interno = self::serializzaFigli($figlio);

            if (in_array($tag, self::TAG_CONSENTITI, true)) {
                $tagNorm = match ($tag) {
                    'b' => 'strong',
                    'i' => 'em',
                    default => $tag,
                };
                $out .= "<{$tagNorm}>{$interno}</{$tagNorm}>";
            } else {
                $out .= $interno;
            }
        }

        return $out;
    }
}
