<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Restore;

use Illuminate\Contracts\Container\BindingResolutionException;

/**
 * I messaggi del motore del ripristino che arrivano alla finestra dei backup (un archivio che non si apre, un
 * backup non compatibile, un ripristino o un backup già in corso), nella lingua dell'installazione. Le frasi
 * stanno in `impostazioni.php` di ogni lingua, sotto `restore_engine`, e non nel codice.
 *
 * `ArchiveReader` si usa anche fuori dall'applicazione (i suoi test girano senza il framework): lì il messaggio è
 * la chiave, e l'eccezione resta la stessa.
 */
final class MessaggiDelRipristino
{
    /**
     * @param  array<string, string|int>  $valori
     */
    public static function di(string $chiave, array $valori = []): string
    {
        $chiave = 'impostazioni.restore_engine.'.$chiave;

        try {
            return (string) __($chiave, $valori);
        } catch (BindingResolutionException) {
            return $chiave;
        }
    }

    /**
     * Il messaggio di un errore senza le cartelle del server in cui lavorano il ripristino e i backup: quella
     * dell'installazione, quella dei temporanei (`backup.tmp_path`) e quella degli archivi (il disco dei backup), che si
     * possono spostare fuori dalla prima. Al loro posto «…»: il resto del percorso resta, e dice all'assistenza quale
     * file. È il messaggio che lo stato di un ripristino fallito porta alla finestra dei backup e al log della pagina
     * 503, e che un backup fallito salva nel suo errore (la finestra dei backup lo ripassa da qui quando lo mostra, per
     * gli errori salvati prima che ci passassero); quello intero, con il percorso, va nel log del server.
     *
     * Una cartella si toglie solo dove apre un percorso: prima l'inizio del messaggio, uno spazio, una parentesi, le
     * virgolette, una virgola, «=», «:» o «;»; dopo una «/», la fine del percorso o il punto che chiude la frase (seguito
     * da uno spazio o dalla fine: «/app.old» resta intero). Le cartelle più lunghe prima, così una cartella dentro
     * un'altra si toglie intera. Nell'immagine Docker l'installazione è `/app`: senza i limiti sparirebbe anche dentro
     * `storage/app/` e dentro i dati di un errore del database.
     *
     * Serve per gli errori del sistema (un avviso di PHP su un file, la finalizzazione): quelli del ripristino stesso
     * hanno già un messaggio senza percorsi (`RestoreFileException`).
     *
     * Su Windows (Coda 1140) un separatore della cartella vale come «\» e come «/»: un percorso composto con «/» dopo
     * `storage_path()` li ha tutti e due («C:\km\storage\app/backups»). Il resto del percorso, dopo «…», si scrive con
     * «/» soltanto: «…/storage/app/x.pdf», non «…\storage/app/x.pdf».
     */
    public static function senzaPercorsi(string $messaggio): string
    {
        // Una cartella vuota (o la radice «/») resta vuota, e non toglie niente.
        $cartelle = array_values(array_unique(array_filter(array_map(fn (string $cartella) => rtrim($cartella, '/\\'), [
            base_path(),
            (string) config('backup.tmp_path'),
            (string) config('filesystems.disks.'.config('backup.disk', 'backups').'.root'),
        ]), fn (string $cartella) => $cartella !== '')));

        if ($cartelle === []) {
            return $messaggio;
        }

        usort($cartelle, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $alternative = implode('|', array_map(fn (string $cartella) => implode('[/\\\\]',
            array_map(fn (string $pezzo) => preg_quote($pezzo, '#'), preg_split('#[/\\\\]#', $cartella) ?: [$cartella])), $cartelle));

        $senza = preg_replace_callback(
            '#(^|[\s(\[{\'"`,=:;])(?:'.$alternative.')(?=[/\\\\]|$|[\s)\]}\'"`,;:]|\.(?:\s|$))([/\\\\][^\s)\]}\'"`,;:]*)?#',
            fn (array $m) => $m[1].'…'.strtr($m[2] ?? '', '\\', '/'),
            $messaggio);

        if ($senza !== null) {
            return $senza;
        }

        // Se l'espressione non si applica, ogni occorrenza delle cartelle sparisce: meglio un messaggio storpiato che un
        // percorso del server fuori dal log. Le cartelle più lunghe prima, con il separatore che le segue.
        $togli = [];
        foreach ($cartelle as $cartella) {
            foreach (array_unique([$cartella, strtr($cartella, '\\', '/'), strtr($cartella, '/', '\\')]) as $scritta) {
                $togli[$scritta.'/'] = '…/';
                $togli[$scritta.'\\'] = '…/';
            }
            foreach (array_unique([$cartella, strtr($cartella, '\\', '/'), strtr($cartella, '/', '\\')]) as $scritta) {
                $togli[$scritta] = '…';
            }
        }

        return str_replace(array_keys($togli), array_values($togli), $messaggio);
    }
}
