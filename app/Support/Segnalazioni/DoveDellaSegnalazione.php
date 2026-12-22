<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Segnalazioni;

use App\Support\Portale\SegnalazioniDelPortale;

/**
 * «Dove» della segnalazione come lo legge lo studio (1.13.0-beta.6, Coda 1179, decisione 1600). Le parti del palazzo sono quelle del portale
 * ({@see SegnalazioniDelPortale::DOVE}, una fonte sola per le chiavi); le parole sono quelle di `lang/it/segnalazioni.php` (`dove`), le stesse del portale
 * tranne «Casa mia», che lo studio legge «Appartamento». Un valore vuoto o che non è nell'elenco non ha parola: nessuna pagina, nessuna email e nessuna riga
 * del registro scrive niente al suo posto.
 */
final class DoveDellaSegnalazione
{
    /**
     * Le parti del palazzo con la parola dello studio, nell'ordine del portale.
     *
     * @return array<string, string>
     */
    public static function parole(): array
    {
        $parole = [];
        foreach (array_keys(SegnalazioniDelPortale::DOVE) as $chiave) {
            $parole[$chiave] = (string) __('segnalazioni.dove.' . $chiave);
        }

        return $parole;
    }

    /**
     * La parola dello studio per la parte del palazzo; `null` se il valore manca o non è nell'elenco. Con «Altro» e un testo («locale caldaia») si legge
     * «Altro: locale caldaia»; senza testo «Altro»; il testo di un'altra parte non conta.
     */
    public static function parola(mixed $chiave, ?string $altro = null): ?string
    {
        if (! is_string($chiave) || ! isset(SegnalazioniDelPortale::DOVE[$chiave])) {
            return null;
        }
        $parola = (string) __('segnalazioni.dove.' . $chiave);
        $testo = $chiave === 'altro' ? trim((string) $altro) : '';

        return $testo === '' ? $parola : $parola . ': ' . $testo;
    }

    /** Il testo di «Altro» come lo mostrano le pagine del portale: solo con «Altro» e se c'è, altrimenti `null`. */
    public static function testoAltro(mixed $chiave, ?string $altro): ?string
    {
        $testo = trim((string) $altro);

        return $chiave === 'altro' && $testo !== '' ? $testo : null;
    }

    /**
     * Il testo di «Altro» si salva solo con «Altro»: con un'altra parte, o senza «Dove» nel modulo, diventa `null` o non si tocca. Si applica ai dati già
     * validati della creazione e della modifica.
     *
     * @param  array<string, mixed>  $validati
     * @return array<string, mixed>
     */
    public static function conIlTestoDiAltro(array $validati): array
    {
        if (array_key_exists('dove', $validati)) {
            $validati['dove_altro'] = $validati['dove'] === 'altro' ? self::testoOppureNull($validati['dove_altro'] ?? null) : null;
        } else {
            unset($validati['dove_altro']);
        }

        return $validati;
    }

    /** Il testo di «Altro» pulito dagli spazi ai lati; vuoto è `null`, ma «0» è un testo. */
    private static function testoOppureNull(mixed $testo): ?string
    {
        $pulito = trim((string) $testo);

        return $pulito === '' ? null : $pulito;
    }

    /** La parte del palazzo come la salva la segnalazione, o `null` se il valore manca o non è nell'elenco. */
    public static function chiave(mixed $valore): ?string
    {
        return is_string($valore) && isset(SegnalazioniDelPortale::DOVE[$valore]) ? $valore : null;
    }

    /**
     * Le voci del menu dei moduli dello studio.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function opzioni(): array
    {
        $opzioni = [];
        foreach (self::parole() as $chiave => $parola) {
            $opzioni[] = ['value' => $chiave, 'label' => $parola];
        }

        return $opzioni;
    }
}
