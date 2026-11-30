<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Errori;

use Throwable;

/**
 * Quale guasto impedisce di collegarsi al database, in parole che chi installa può correggere (Coda 235).
 *
 * `RegistroDegliErrori` ha un elenco di segni simile ma risponde a un'altra domanda («è il database che non risponde?», per non
 * provare a scriverci); qui la domanda è «quale guasto?». Una prova tiene questo elenco in pari con quello.
 *
 * «Definitiva» vuol dire che aspettare non la guarisce (utente o password, database): chi aspetta il database si ferma subito.
 * Il messaggio del driver lo mostra chi chiama, e solo dopo {@see senzaPassword()}.
 */
final class CausaDellaConnessione
{
    public const CREDENZIALI = 'credenziali';

    public const DATABASE = 'database';

    public const IRRAGGIUNGIBILE = 'irraggiungibile';

    public const HOST = 'host';

    public const SOCKET = 'socket';

    public const TROPPE_CONNESSIONI = 'troppe_connessioni';

    public const INTERROTTA = 'interrotta';

    public const DRIVER = 'driver';

    public const SQLITE = 'sqlite';

    public const ALTRO = 'altro';

    private const FRASI = [
        self::CREDENZIALI => 'il database risponde ma rifiuta l\'accesso (utente o password sbagliati)',
        self::DATABASE => 'il database non esiste o l\'utente non lo vede',
        self::IRRAGGIUNGIBILE => 'il server non risponde ancora (la porta rifiuta o non risponde)',
        self::HOST => 'il nome dell\'host non si trova',
        self::SOCKET => 'il file socket del database non c\'è: con «localhost» si usa il socket, controlla l\'host',
        self::TROPPE_CONNESSIONI => 'il server ha già troppe connessioni aperte',
        self::INTERROTTA => 'la connessione si è interrotta',
        self::DRIVER => 'a PHP manca il driver del database (pdo_mysql)',
        self::SQLITE => 'il file del database SQLite non si apre (percorso o permessi)',
        self::ALTRO => 'la connessione al database non è riuscita',
    ];

    /**
     * I segni nel testo, nell'ordine in cui si provano: i più precisi prima (un 2002 può essere un nome che non si trova,
     * un socket che manca o una porta chiusa).
     */
    private const SEGNI = [
        'getaddrinfo' => self::HOST,
        'php_network_getaddresses' => self::HOST,
        '[2005]' => self::HOST,
        'No such file or directory' => self::SOCKET,
        '[1045]' => self::CREDENZIALI,
        '[2054]' => self::CREDENZIALI,
        '[1044]' => self::DATABASE,
        '[1049]' => self::DATABASE,
        'Unknown database' => self::DATABASE,
        'is not allowed to connect' => self::CREDENZIALI,
        '[1040]' => self::TROPPE_CONNESSIONI,
        'Too many connections' => self::TROPPE_CONNESSIONI,
        '[2006]' => self::INTERROTTA,
        '[2013]' => self::INTERROTTA,
        'server has gone away' => self::INTERROTTA,
        'Lost connection' => self::INTERROTTA,
        'could not find driver' => self::DRIVER,
        'Database file at path' => self::SQLITE,
        'unable to open database file' => self::SQLITE,
        'Connection refused' => self::IRRAGGIUNGIBILE,
        'Connection timed out' => self::IRRAGGIUNGIBILE,
        'Can\'t connect' => self::IRRAGGIUNGIBILE,
        '[2002]' => self::IRRAGGIUNGIBILE,
        '[2003]' => self::IRRAGGIUNGIBILE,
        // La classe 08 dello standard SQL è la connessione, senza un motivo più preciso: viene per ultima.
        'SQLSTATE[08' => self::INTERROTTA,
    ];

    /** Con questi codici MySQL aspettare non serve: i valori vanno corretti. */
    private const DEFINITIVE = [1044, 1045, 1049];

    /** @return array{tipo: string, frase: string, codice: ?int, definitiva: bool} */
    public static function di(Throwable $e): array
    {
        $testo = '';
        for ($causa = $e; $causa !== null; $causa = $causa->getPrevious()) {
            $testo .= $causa->getMessage()."\n";
        }

        // Il codice del server o del client MySQL è fra parentesi quadre: «SQLSTATE[HY000] [1045] …».
        $codice = preg_match('/\[(\d{4})\]/', $testo, $m) ? (int) $m[1] : null;

        $tipo = self::ALTRO;
        $frase = self::FRASI[self::ALTRO];
        foreach (self::SEGNI as $segno => $trovato) {
            if (str_contains($testo, $segno)) {
                $tipo = $trovato;
                $frase = self::FRASI[$tipo];
                break;
            }
        }

        return [
            'tipo' => $tipo,
            'frase' => $frase,
            'codice' => $codice,
            'definitiva' => in_array($codice, self::DEFINITIVE, true),
        ];
    }

    /** Il messaggio del driver senza la password configurata, se mai vi comparisse. */
    public static function senzaPassword(string $messaggio, ?string $password): string
    {
        return $password === null || $password === '' ? $messaggio : str_replace($password, '***', $messaggio);
    }
}
