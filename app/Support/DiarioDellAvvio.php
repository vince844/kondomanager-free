<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

/**
 * L'ultimo avvio del container, letto da storage/logs/avvio.json (Coda 625), che scrive docker/production/diario-avvio.php.
 * Un file assente, rotto o di un'altra forma vuol dire «non so»: `null`, mai un errore. Le righe dell'uscita di un passo
 * fallito restano nel file, per chi ha il server: qui si leggono solo il passo e l'esito.
 */
final class DiarioDellAvvio
{
    public const RIUSCITO = 'riuscito';

    public const FALLITO = 'fallito';

    /** Né riuscito né fallito: sta ancora partendo, o si è bloccato in un passo. */
    public const INTERROTTO = 'interrotto';

    public function __construct(private readonly ?string $file = null) {}

    /** @return array{nome: string, esito: string, codice: ?int}|null */
    public function ultimoPasso(): ?array
    {
        $avvio = $this->leggiUltimo();
        $passi = $avvio['passi'] ?? [];
        $passo = end($passi);

        if (! is_array($passo) || ! is_string($passo['nome'] ?? null)) {
            return null;
        }

        $esito = match (true) {
            ($passo['esito'] ?? null) === 'fallito' => self::FALLITO,
            // L'ultimo passo, i processi, non ha una fine: è l'avvio a dirsi riuscito.
            ($passo['esito'] ?? null) === 'fatto', ($avvio['esito'] ?? null) === self::RIUSCITO => 'fatto',
            default => self::INTERROTTO,
        };

        return ['nome' => $passo['nome'], 'esito' => $esito, 'codice' => isset($passo['codice']) ? (int) $passo['codice'] : null];
    }

    /** @return array{versione: ?string, inizio: string, fine: ?string, esito: string, passo: ?string, codice: ?int, secondi: ?int}|null */
    public function ultimoAvvio(): ?array
    {
        $avvio = $this->leggiUltimo();
        if ($avvio === null || ! is_string($avvio['inizio'] ?? null) || strtotime($avvio['inizio']) === false) {
            return null;
        }

        $passo = $this->ultimoPasso();
        $fine = is_string($avvio['fine'] ?? null) ? $avvio['fine'] : null;
        $esito = in_array($avvio['esito'] ?? null, [self::RIUSCITO, self::FALLITO], true) ? $avvio['esito'] : self::INTERROTTO;
        $secondi = $fine !== null && strtotime($fine) !== false ? max(0, strtotime($fine) - strtotime($avvio['inizio'])) : null;

        return [
            'versione' => is_string($avvio['versione'] ?? null) ? $avvio['versione'] : null,
            'inizio' => $avvio['inizio'],
            'fine' => $fine,
            'esito' => $esito,
            'passo' => $passo['nome'] ?? null,
            'codice' => $passo['codice'] ?? null,
            'secondi' => $secondi,
        ];
    }

    /** @return array<string, mixed>|null */
    private function leggiUltimo(): ?array
    {
        $file = $this->file ?? storage_path('logs/avvio.json');
        if (! is_file($file)) {
            return null;
        }

        $letto = json_decode((string) @file_get_contents($file), true);
        $avvii = is_array($letto) ? ($letto['avvii'] ?? null) : null;
        $ultimo = is_array($avvii) && $avvii !== [] ? end($avvii) : null;

        return is_array($ultimo) && is_array($ultimo['passi'] ?? null) ? $ultimo : null;
    }
}
