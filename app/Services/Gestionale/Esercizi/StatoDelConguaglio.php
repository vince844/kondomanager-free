<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use App\Services\Gestionale\VersioniDelRendiconto;

/**
 * Le parole del conguaglio, in un posto solo (Coda 1050): una proposta, approvata dall'assemblea ma non ancora portata, portata nel nuovo esercizio, o rimasta
 * una proposta perché l'assemblea non ha approvato il riparto. Lo dicono la Sintesi, la scheda Conguaglio, i fogli in PDF, l'email dei fogli e la situazione
 * patrimoniale: nessuno rilegge da sé la chiusura e la versione approvata.
 *
 * Si legge da {@see ChiusuraEsercizio::dellEsercizio()} e dalla versione approvata ({@see VersioniDelRendiconto::perLaChiusura()}). Le frasi già ferme in una
 * versione non cambiano: questa dà le parole di oggi, per le pagine e le stampe di oggi.
 *
 * @phpstan-type Stato array{anno:string, caso:string, data:?string, anno_nuovo:?string, persone:?int, frase:string, frase_foglio:string, frase_invio:string, etichetta:string, approvato:bool}
 */
final class StatoDelConguaglio
{
    public const PROPOSTA = 'proposta';

    public const VOTATO = 'votato';

    public const PORTATO = 'portato';

    public const RINVIATO = 'rinviato';

    public const FRASE_PROPOSTA = 'Proposta di conguaglio, da approvare dall\'assemblea: si registra quando il rendiconto è approvato.';

    public const FRASE_FOGLIO_PROPOSTA = 'Proposta di conguaglio, da approvare dall\'assemblea.';

    public const FRASE_INVIO_PROPOSTA = 'È una proposta di conguaglio, da approvare dall\'assemblea: finché non è approvata non c\'è niente da pagare per il conguaglio, '
        .'e per le rate già chieste vale l\'avviso a parte.';

    public const ETICHETTA_PROPOSTA = 'Proposta di conguaglio, da approvare';

    /** @return Stato */
    public static function per(Esercizio $esercizio): array
    {
        // Un esercizio non salvato o senza date (una stampa di prova) non ha una chiusura: è una proposta.
        if (! $esercizio->exists || $esercizio->data_inizio === null || $esercizio->data_fine === null) {
            return self::proposta() + ['anno' => ''];
        }

        return self::calcola($esercizio) + ['anno' => self::annoDi($esercizio)];
    }

    /** @return Stato */
    private static function calcola(Esercizio $esercizio): array
    {
        $proposta = self::proposta();

        $v = VersioniDelRendiconto::perLaChiusura($esercizio);
        if ($v === null) {
            return $proposta;
        }
        $data = self::giorno($v['data_delibera']);
        $anno = self::annoDopo($esercizio);
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
        $base = ['data' => $data, 'anno_nuovo' => $anno, 'persone' => null, 'approvato' => true, 'etichetta' => 'Conguaglio approvato'];

        // Il rendiconto è approvato e il riparto no, o il verbale non lo dice: finché il conguaglio non è riportato resta una proposta, e le parole non dicono
        // «approvato dall'assemblea» (bozza della tappa 5, Coda 1050). Vale prima del clic e con il riporto rinviato.
        $ripartoNo = $chiusura === null ? ChiusuraDellEsercizio::ripartoDi($v) !== 'si' : $chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO;
        if ($ripartoNo) {
            $frase = 'Rendiconto approvato il '.$data.'; il riparto no: il conguaglio resta una proposta';

            return ['caso' => self::RINVIATO, 'data' => $data, 'anno_nuovo' => $anno, 'persone' => null, 'approvato' => false, 'etichetta' => self::ETICHETTA_PROPOSTA,
                'frase' => $frase.'.', 'frase_foglio' => $frase.'.',
                'frase_invio' => 'Il rendiconto è stato approvato il '.$data.' e il riparto no: il conguaglio resta una proposta, e finché non è approvato non c\'è niente da pagare per il conguaglio.'];
        }
        if ($chiusura === null) {
            return $base + ['caso' => self::VOTATO,
                'frase' => 'Conguaglio approvato dall\'assemblea il '.$data.'. Passa nel '.$anno.' con «Approva il '.self::annoDi($esercizio).'».',
                'frase_foglio' => 'Conguaglio approvato dall\'assemblea il '.$data.'.',
                'frase_invio' => 'È il conguaglio approvato dall\'assemblea il '.$data.': passa nel '.$anno.' e l\'avviso della rata arriva a parte.'];
        }

        // Riportato. Il giorno del conguaglio è quello del riparto, se l'assemblea lo ha approvato dopo e prima del riporto; altrimenti quello del rendiconto.
        // Il «quando» del riporto è il giorno del riporto, e l'anno è quello dell'esercizio in cui è andato davvero (il 2028 se il 2027 era già approvato).
        $persone = (int) Saldo::query()->where('chiusura_id', $chiusura->id)->distinct()->count('anagrafica_id');
        $riportataIl = ($chiusura->riportata_il ?? $chiusura->approvata_il)?->format('d/m/Y');
        $dataRiparto = filled($v['data_delibera_riparto'] ?? null) ? self::giorno($v['data_delibera_riparto']) : null;
        if ($dataRiparto !== null && $riportataIl !== null && \Carbon\Carbon::createFromFormat('d/m/Y', $dataRiparto)->gt(\Carbon\Carbon::createFromFormat('d/m/Y', $riportataIl))) {
            $dataRiparto = null;
        }
        $data = $dataRiparto ?? $data;
        $anno = $chiusura->nuovoEsercizio !== null ? self::annoDi($chiusura->nuovoEsercizio) : $anno;
        $quando = $riportataIl === $data ? 'lo stesso giorno' : ($riportataIl !== null ? 'il '.$riportataIl : 'dopo');
        $nei = 'nei saldi di '.$persone.' '.($persone === 1 ? 'persona' : 'persone');

        return ['caso' => self::PORTATO, 'persone' => $persone, 'data' => $data, 'anno_nuovo' => $anno,
            'frase' => 'Conguaglio approvato il '.$data.' e portato nel '.$anno.' '.$quando.', '.$nei.'.',
            'frase_foglio' => 'Conguaglio approvato il '.$data.': ti sarà chiesto con una rata del '.$anno.'.',
            'frase_invio' => 'È il conguaglio approvato il '.$data.' e portato nel '.$anno.': l\'avviso della rata arriva a parte.'] + $base;
    }

    /** @return array<string,mixed> */
    private static function proposta(): array
    {
        return ['caso' => self::PROPOSTA, 'data' => null, 'anno_nuovo' => null, 'persone' => null, 'frase' => self::FRASE_PROPOSTA, 'frase_foglio' => self::FRASE_FOGLIO_PROPOSTA,
            'frase_invio' => self::FRASE_INVIO_PROPOSTA, 'etichetta' => self::ETICHETTA_PROPOSTA, 'approvato' => false];
    }

    private static function giorno(string $iso): string
    {
        [$y, $m, $g] = explode('-', substr($iso, 0, 10));

        return $g.'/'.$m.'/'.$y;
    }

    /** L'anno dell'esercizio, scritto come lo chiama l'amministratore: «2026», o «2026/27» se a cavallo. */
    public static function annoDi(Esercizio $e): string
    {
        $a = $e->data_inizio->format('Y');
        $b = $e->data_fine->format('Y');

        return $a === $b ? $a : $a.'/'.substr($b, 2);
    }

    private static function annoDopo(Esercizio $e): string
    {
        $giornoDopo = \Carbon\CarbonImmutable::parse($e->data_fine->format('Y-m-d'), 'UTC')->addDay()->format('Y-m-d');
        $nuovo = Esercizio::where('condominio_id', $e->condominio_id)->where('data_inizio', '>=', $giornoDopo)->orderBy('data_inizio')->first();

        return $nuovo !== null ? self::annoDi($nuovo) : (string) ((int) $e->data_fine->format('Y') + 1);
    }
}
