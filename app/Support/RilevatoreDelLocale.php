<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

/**
 * Dall'indirizzo dell'installazione, se è di questo computer (o della rete locale) o di un server raggiungibile da internet.
 *
 * Serve a preselezionare la risposta alla domanda del wizard «Dove installi KondoManager?», con la ragione scritta. È una
 * proposta: decide chi installa, e il rilevatore da solo non accende né spegne niente.
 *
 * Di questo computer o della rete locale: `localhost`, i nomi che finiscono in `.localhost`, `.test`, `.local` o `.internal`, i
 * nomi senza punto, gli indirizzi di loopback (`127.x`, `::1`), quelli privati (`10.x`, `172.16–31.x`, `192.168.x`, `fc00::/7`)
 * e quelli riservati (`169.254.x`, `fe80::/10`). Il resto è un server.
 *
 * `eLaMacchinaStessa()` è la parte stretta, per chi deve fidarsi dell'host della richiesta (`RadiceDeiLink`): solo i nomi e gli
 * indirizzi che portano sempre alla macchina stessa.
 */
final class RilevatoreDelLocale
{
    public const SU_QUESTO_COMPUTER = 'questo_computer';

    public const SU_UN_SERVER = 'server';

    /** Le terminazioni dei nomi che non si raggiungono da internet. */
    private const TERMINAZIONI_LOCALI = ['.localhost', '.test', '.local', '.internal'];

    /**
     * La risposta da preselezionare per l'indirizzo dato (con o senza `http://`), con l'host letto e la ragione; `null` quando
     * l'indirizzo non ha un host.
     *
     * @return array{dove: string, host: string, ragione: string}|null
     */
    public static function dove(string $indirizzo): ?array
    {
        $host = self::host($indirizzo);
        if ($host === null) {
            return null;
        }

        if (self::eLocale($host)) {
            return [
                'dove' => self::SU_QUESTO_COMPUTER,
                'host' => $host,
                'ragione' => self::eRetePrivata($host)
                    ? 'La prima è già scelta perché «'.$host.'» è un indirizzo della rete locale: da internet non si raggiunge.'
                    : 'La prima è già scelta perché «'.$host.'» è un indirizzo di questo computer.',
            ];
        }

        return [
            'dove' => self::SU_UN_SERVER,
            'host' => $host,
            'ragione' => 'La seconda è già scelta perché «'.$host.'» è un indirizzo che si raggiunge da internet.',
        ];
    }

    /** Se l'indirizzo o l'host dato è di questo computer o della rete locale. */
    public static function eLocale(string $indirizzoOHost): bool
    {
        $host = self::host($indirizzoOHost);
        if ($host === null) {
            return false;
        }

        if (self::eLaMacchinaStessa($host) || self::eRetePrivata($host)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        if (! str_contains($host, '.')) {
            return true;
        }

        foreach (self::TERMINAZIONI_LOCALI as $terminazione) {
            if (str_ends_with($host, $terminazione)) {
                return true;
            }
        }

        return false;
    }

    /** Se l'host porta sempre alla macchina stessa: `localhost`, `*.localhost`, `127.x`, `::1`. */
    public static function eLaMacchinaStessa(string $indirizzoOHost): bool
    {
        $host = self::host($indirizzoOHost);
        if ($host === null) {
            return false;
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || $host === '::1') {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($host, '127.');
    }

    /** Un indirizzo IP privato o riservato che non è di loopback (la rete di casa o dell'ufficio). */
    private static function eRetePrivata(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) === false || self::eLaMacchinaStessa($host)) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** L'host in minuscolo, senza parentesi quadre né punto finale; `null` se non c'è. */
    private static function host(string $indirizzo): ?string
    {
        $indirizzo = trim($indirizzo);
        if ($indirizzo === '') {
            return null;
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $indirizzo)) {
            $indirizzo = 'http://'.$indirizzo;
        }

        $host = parse_url($indirizzo, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = rtrim(strtolower(trim($host, '[]')), '.');

        return $host === '' ? null : $host;
    }
}
