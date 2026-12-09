<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Carbon\CarbonImmutable;

/**
 * Un anno che viene prima di un esercizio che c'è già non si crea a mano (1.13.0-beta.2, tappa 4a): gli anni passati entrano solo con l'importazione
 * (decisione 1104), con la copia ferma del preventivo (1175). La porta degli esercizi lo rifiuta per chiunque non dichiari di essere l'importazione; la
 * pagina «Nuovo esercizio», che lo rifiutava con la frase sotto le date, non c'è più (decisione 1216).
 */
final class AnnoPassatoNonSiCreaException extends \DomainException
{
    public function __construct(string $messaggio, public readonly Esercizio $dopo)
    {
        parent::__construct($messaggio);
    }

    /** L'esercizio che c'è già e viene dopo il giorno `$dal`: l'in corso se c'è (dove si registrano le pregresse), altrimenti il primo. Null se non c'è. */
    public static function esercizioDopo(int $condominioId, string $dal): ?Esercizio
    {
        return Esercizio::where('condominio_id', $condominioId)->whereDate('data_inizio', '>', $dal)
            ->orderByRaw("CASE WHEN stato = 'aperto' THEN 0 ELSE 1 END")->orderBy('data_inizio')->orderBy('id')->first();
    }

    public static function per(Esercizio $dopo, string $nome, string $dal, string $al): self
    {
        $dal = CarbonImmutable::parse($dal);
        $al = CarbonImmutable::parse($al);
        $solare = fn (CarbonImmutable $i, CarbonImmutable $f) => $i->year === $f->year;
        $anno = fn (string $come) => $solare($dal, $al) ? $come . ' ' . $dal->year : AperturaDellEsercizio::nominato($nome, $come);
        $dopoSolare = $solare(CarbonImmutable::parse($dopo->data_inizio), CarbonImmutable::parse($dopo->data_fine));
        $dopoCome = fn (string $come) => $dopoSolare ? $come . ' ' . CarbonImmutable::parse($dopo->data_inizio)->year : AperturaDellEsercizio::nominato((string) $dopo->nome, $come);

        return new self(sprintf('%s viene prima %s: un anno passato non si crea a mano. Le fatture rimaste %s si registrano come pregresse %s, i debiti dell\'anno '
            . 'prima si scrivono nella pagina dei saldi, e la storia degli anni passati entra con l\'importazione.',
            ucfirst($anno('il')), AperturaDellEsercizio::nominato((string) $dopo->nome, 'del'),
            $anno('del'), $dopoCome('nel')), $dopo);
    }
}
