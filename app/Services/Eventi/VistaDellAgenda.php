<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Eventi;

use App\Helpers\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Come si guarda l'agenda dello studio: a elenco o a calendario, e nel calendario il mese, la settimana o il giorno (Coda 1055).
 *
 * - L'indirizzo decide (`vista`, `modo`, `giorno`). Un indirizzo con i filtri dell'elenco (`card`, `date_from`, `page`…) apre l'elenco: è il segnalibro
 *   di chi lo usa.
 * - Senza parametri vale l'ultima vista scelta da quella persona su quel dispositivo, in un cookie: sul computer si può tenere il calendario e sul
 *   telefono l'elenco. Si ricorda solo una scelta fatta dentro il programma (richiesta Inertia, non un precaricamento), come le righe per pagina
 *   ({@see \App\Traits\PaginaElenco}).
 * - Il calendario si apre sempre sul mese di oggi. Solo chi torna dal modulo di un evento o dalle categorie ritrova ciò che stava guardando
 *   ({@see ricordaDaDove()}).
 * - Di ogni vista il server manda il mese intero: passare alla settimana o a un altro giorno dello stesso mese non chiede niente.
 */
final readonly class VistaDellAgenda
{
    public const VISTE = ['elenco', 'calendario'];

    public const MODI = ['mese', 'settimana', 'giorno'];

    private const SESSIONE = 'agenda.calendario_guardato';

    private const MODULI = '#/eventi/(create|\d+/edit|categorie)$#';

    private const UN_ANNO = 60 * 24 * 365;

    private function __construct(public string $vista, public string $modo, public CarbonImmutable $giorno) {}

    /** @param array<string, mixed> $validati i parametri di `EventoIndexRequest` */
    public static function scelta(Request $request, array $validati): self
    {
        $ricordata = self::ricordata($request);

        $vista = $validati['vista'] ?? match (true) {
            isset($validati['modo']) || isset($validati['giorno']) => 'calendario',
            $request->query() === [] => $ricordata,
            default => 'elenco',
        };
        $guardato = $vista === 'calendario' ? self::guardatoPrimaDelModulo($request) : [];
        $giorno = $validati['giorno'] ?? $guardato['giorno'] ?? null;

        if (isset($validati['vista']) && $vista !== $ricordata && $request->hasHeader('X-Inertia') && ! self::precaricamento($request)) {
            Cookie::queue(self::cookie($request), $vista, self::UN_ANNO);
        }

        return new self(
            $vista,
            $validati['modo'] ?? $guardato['modo'] ?? 'mese',
            $giorno === null ? DateHelper::oggiUtenteImmutable() : CarbonImmutable::parse($giorno)->startOfDay(),
        );
    }

    /**
     * I giorni che il calendario riceve: il mese del giorno che si guarda, a settimane intere, dal lunedì alla domenica.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function periodo(): array
    {
        return [
            $this->giorno->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY),
            $this->giorno->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY),
        ];
    }

    /**
     * Da chiamare aprendo il modulo di un evento, o le categorie: tornando si ritrova ciò che si guardava nel calendario. Lo dice l'indirizzo da cui si
     * arriva, perché nel calendario si cambia giorno senza passare dal server.
     */
    public static function ricordaDaDove(Request $request): void
    {
        $provenienza = (string) $request->headers->get('referer');
        $percorso = (string) parse_url($provenienza, PHP_URL_PATH);

        // Il modulo riaperto, per esempio dopo un errore: vale ciò che si sapeva.
        if (preg_match(self::MODULI, $percorso) === 1) {
            return;
        }

        parse_str((string) parse_url($provenienza, PHP_URL_QUERY), $parametri);
        $modo = $parametri['modo'] ?? null;
        $giorno = $parametri['giorno'] ?? null;

        if ($percorso === parse_url(route('admin.eventi.index'), PHP_URL_PATH) && in_array($modo, self::MODI, true)
            && is_string($giorno) && CarbonImmutable::canBeCreatedFromFormat($giorno, 'Y-m-d')) {
            $request->session()->put(self::SESSIONE, ['modo' => $modo, 'giorno' => $giorno]);
        } else {
            $request->session()->forget(self::SESSIONE);
        }
    }

    /** @return array{modo?: string, giorno?: string} */
    private static function guardatoPrimaDelModulo(Request $request): array
    {
        $da = (string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);

        return preg_match(self::MODULI, $da) === 1 ? (array) $request->session()->get(self::SESSIONE, []) : [];
    }

    private static function ricordata(Request $request): string
    {
        $vista = $request->cookie(self::cookie($request));

        return in_array($vista, self::VISTE, true) ? $vista : 'elenco';
    }

    private static function precaricamento(Request $request): bool
    {
        return \App\Support\Precaricamento::e($request);
    }

    /** Uno per persona: sullo stesso computer due persone dello studio possono volere due viste diverse. */
    private static function cookie(Request $request): string
    {
        return 'agenda_vista_'.$request->user()?->id;
    }
}
