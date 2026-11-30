<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Scrive nel `.env` la configurazione dei proxy fidati, quando manca.
 *
 * ## Il problema che risolve
 *
 * Chi aggiorna da una v1.8 ha un `.env` scritto da un installer che non conosceva
 * `TRUSTED_PROXIES`. Su hosting condiviso o dietro un proxy, senza quella variabile Laravel non si
 * fida degli header `X-Forwarded-*`: `request()->ip()` restituisce l'indirizzo del proxy invece di
 * quello del visitatore, e lo schema `https` non viene riconosciuto — da cui contenuti misti e
 * collegamenti sbagliati.
 *
 * ## ⚠️ Cosa è cambiato nella beta.65, e perché
 *
 * Fino alla beta.64 questo provider decideva **guardando `HTTP_HOST`**, cercandoci dentro
 * `altervista`, `.av`, `infinityfree`, `netsons`, e in caso di corrispondenza scriveva
 * `TRUSTED_PROXIES=*`. Due difetti, tutti e due seri:
 *
 * 1. **`HTTP_HOST` lo manda il client.** Dove il web server accetta qualunque `Host` — l'nginx del
 *    `Dockerfile` di root ascolta senza `server_name`, quindi è il *default server* — una richiesta
 *    non autenticata con `Host: x.av` faceva scrivere quella riga, e ci restava.
 * 2. **`strpos($host, '.av')` è una sottostringa, non un dominio.** Prendeva `studio.aversa.it`,
 *    `condominio.avellino.it`, `mio.avvocato.it`: falso positivo con la stessa conseguenza, senza
 *    nessun attaccante.
 *
 * E la conseguenza non è teorica: con `proxies='*'` Laravel crede a `X-Forwarded-For` da chiunque,
 * quindi `request()->ip()` lo sceglie il client — e con esso le chiavi di throttle del login
 * (`email|ip`) e della doppia autenticazione (`userid|2fa|ip`). Ruotando indirizzi falsi **il blocco
 * a cinque tentativi non arriva mai**.
 *
 * ## La correzione: un valore che va bene ovunque, quindi niente da indovinare
 *
 * Si scrive **`TRUSTED_PROXIES=PRIVATE_SUBNETS`**, un segno che `config/trustedproxy.php` sostituisce
 * con l'elenco delle reti private davvero: loopback, le reti RFC1918, la CGNAT `100.64/10`, link-local
 * e le reti IPv6 locali, cioè solo reti da cui non si arriva da internet. Il segno non arriva così
 * com'è a Symfony (`IpUtils::PRIVATE_SUBNETS`): l'elenco è il nostro, e il commento di quel file dice
 * il perché.
 *
 * - **È sicuro su qualunque host.** Chi arriva da internet ha per forza un `REMOTE_ADDR` pubblico,
 *   quindi non rientra in quelle reti e i suoi `X-Forwarded-*` non vengono mai creduti.
 * - **Funziona sugli hosting condivisi e su ogni nginx/apache davanti a php-fpm**, dove il proxy è
 *   loopback o su rete privata.
 * - Se un hosting mette il proprio proxy su un indirizzo **pubblico**, non lo copre: là
 *   l'amministratore mette la lista esplicita, che è quello che `config/trustedproxy.php` già
 *   raccomanda. È un «non aiuta», non un «rompe».
 *
 * **Siccome quel valore è innocuo dove non serve, non c'è più niente da rilevare**: tutto il ramo
 * che leggeva l'host è sparito, e con esso la vulnerabilità.
 *
 * ## Le regole che proteggono le installazioni esistenti
 *
 * Il confine è uno: **si ripulisce solo ciò che abbiamo scritto noi, e lo si dice.**
 *
 * - Una riga `TRUSTED_PROXIES` scritta a mano **non si tocca mai**, qualunque valore abbia.
 * - Il blocco che avevamo scritto noi si riconosce dal suo commento, e si sostituisce **solo se è
 *   ancora esattamente come l'avevamo lasciato**. Se qualcuno ci ha messo mano dentro — anche solo
 *   cambiando il valore — quella è diventata una sua scelta e resta.
 * - I blocchi nostri da migrare sono due: quello che questo provider scriveva nella v1.9
 *   (`BLOCCO_VECCHIO`) e quello che il ponte dell'aggiornamento di una versione già installata può
 *   aver scritto (`BLOCCO_DEL_PONTE`), riconosciuto come righe intere.
 * - Il blocco nuovo **dice cosa è successo, quando e come tornare indietro**, perché modificare
 *   un'impostazione di sicurezza sul server di qualcun altro senza dirglielo non si fa.
 * - Non si cancella mai niente che non sia nostro: si sostituisce un blocco nostro, si aggiunge in
 *   coda, e si tolgono le tre righe del database che il ponte aveva scritto sotto il suo blocco
 *   (vedi `RIGHE_DB_DEL_PONTE`) o che il file di installazione aveva scritto sotto i due commenti del
 *   `.env` di esempio (vedi `COMMENTI_DELL_INSTALLATORE`, Coda 462), lasciando al loro posto una nota
 *   che dice cosa è successo.
 *
 * ## Quando gira
 *
 * Solo quando `installer.run_installer` è attivo — lo stesso interruttore che
 * `CheckForPendingUpdates` usa per portare alla pagina di aggiornamento del database. Fino alla
 * beta.64 girava a **ogni richiesta**, il che è la ragione per cui il difetto qui sopra era
 * raggiungibile da chiunque senza autenticarsi.
 *
 * ⚠️ **Detto onestamente: su un'installazione nata dal wizard quell'interruttore resta acceso.** Lo
 * script di build lo mette a `true` nel pacchetto e **niente nel codice lo rimette a `false`**
 * (verificato il 22/08/2026: nessuna scrittura su `run_installer` in tutto `app/`). Là dentro
 * questo provider gira quindi a ogni richiesta come prima — la differenza è che ora non c'è più
 * niente che un client possa influenzare, quindi il costo è una lettura di file che esce subito
 * appena `TRUSTED_PROXIES` compare nel `.env`. La condizione resta perché protegge le installazioni
 * con l'aggiornamento automatico spento, che sono quelle in cui questo codice non ha niente da fare.
 *
 * TODO: togliere questo provider (e la sua riga in `bootstrap/providers.php`) solo quando nessuno
 * aggiorna più da una versione il cui ponte dell'aggiornamento scrive il blocco `BLOCCO_DEL_PONTE`:
 * il ponte che esegue l'aggiornamento è quello della versione installata, e la migrazione di quel
 * blocco la fa soltanto questo provider.
 */
class UpgradePatchServiceProvider extends ServiceProvider
{
    /** Il valore che si scrive: vedi il blocco qui sopra per il perché non è più `*`. */
    public const VALORE = 'PRIVATE_SUBNETS';

    /** L'intestazione del blocco scritto dalla v1.9, quella che va migrata. */
    private const BLOCCO_VECCHIO = "# --- AUTO-PATCH v1.9 (Proxy Fix) ---\nTRUSTED_PROXIES=*";

    /**
     * Le tre righe (intestazione, commento, valore) che il ponte dell'aggiornamento di una versione già
     * installata può aver aggiunto in coda a un `.env` senza `TRUSTED_PROXIES`. Il ponte di questa
     * versione (`resources/installer/index.php`) scrive invece lo stesso blocco di `bloccoNuovo()`.
     * Si migrano come il blocco qui sopra, e solo come righe intere.
     *
     * Le riconosce il provider e non il ponte perché il ponte che esegue un aggiornamento è quello
     * della versione installata: il provider gira dopo, con il codice nuovo.
     *
     * Su una riga sola e fra virgolette doppie, come `BLOCCO_VECCHIO`: è un testo da riconoscere, non
     * un valore da scrivere (vedi il test «e non scrive più «*» da nessuna parte»).
     */
    private const BLOCCO_DEL_PONTE = "# --- AUTO-CONFIGURED BY V1.9 UPGRADER ---\n# Fix per HTTPS e Cron Job su Hosting Condivisi/Proxy\nTRUSTED_PROXIES=*";

    /** L'intestazione del blocco nuovo, che serve anche a riconoscerlo la prossima volta. */
    private const INTESTAZIONE_NUOVA = '# --- KondoManager: proxy fidati (scritto automaticamente) ---';

    /** L'intestazione con cui il ponte apriva il suo blocco dalla v1.9 alla 1.11.0-beta.59 (poi ha aperto con quella nuova). */
    private const INTESTAZIONE_DEL_PONTE = '# --- AUTO-CONFIGURED BY V1.9 UPGRADER ---';

    /**
     * Le tre righe che il ponte di una versione già installata (dalla v1.9 alla 1.11.0) aggiungeva
     * sotto il suo blocco quando il `.env` non nominava `DB_ENGINE`: la connessione a `utf8` a 3 byte
     * per carattere, che non salva le emoji, mentre `config/database.php` usa `utf8mb4` di serie. Il
     * ponte di questa versione non le scrive più; qui si tolgono a chi le ha già, e solo se sono
     * queste tre, intere, consecutive, subito sotto la riga `TRUSTED_PROXIES` di un blocco nostro.
     *
     * Le tabelle create mentre le righe erano attive restano come sono: l'aggiornamento non le converte.
     */
    private const RIGHE_DB_DEL_PONTE = "DB_CHARSET=utf8\nDB_COLLATION=utf8_unicode_ci\nDB_ENGINE=\"InnoDB ROW_FORMAT=DYNAMIC\"";

    /**
     * I due commenti di `.env.example` sopra le tre righe commentate del database: il file di installazione a file singolo, su un hosting condiviso o dietro
     * un proxy, sostituiva sul posto le tre righe commentate con quelle di `RIGHE_DB_DEL_PONTE` (Coda 462). La firma sono queste cinque righe intere e
     * consecutive: chi segue il suggerimento di `.env.example` a mano scrive `DB_ENGINE=InnoDB`, non il motore fra virgolette, e resta com'è.
     */
    private const COMMENTI_DELL_INSTALLATORE = "# Database advanced configuration, only change if necessary\n# Esempio: MySQL 5.5 o precedenti senza supporto utf8mb4/InnoDB";

    /** La nota che prende il posto delle tre righe: solo righe di commento, che l'analizzatore del `.env` salta. */
    private const NOTA_RIGHE_DB_TOLTE = "# Qui c'erano le righe DB_CHARSET, DB_COLLATION e DB_ENGINE, scritte automaticamente da una\n"
        ."# versione precedente dell'aggiornamento e tolte da questa: portavano la connessione al database\n"
        ."# a utf8, che non accetta i caratteri a 4 byte (alcune emoji). Il programma, di serie, usa utf8mb4.\n"
        ."# L'aggiornamento non ha convertito le tabelle già create: in quelle tabelle un testo con un'emoji non si salva, e il salvataggio dà un errore.";

    public function register(): void
    {
        // Nessun servizio da registrare nel container.
    }

    public function boot(): void
    {
        if (! $this->deveGirare()) {
            return;
        }

        try {
            $this->sistemaIlFileEnv(base_path('.env'));
        } catch (\Throwable $e) {
            // Fallimento silenzioso, come prima: se il `.env` è in sola lettura non si deve
            // impedire l'accesso al gestionale. L'amministratore avrà al più indirizzi sbagliati
            // negli URL, e quello si vede e si sistema; una schermata bianca no.
        }
    }

    /**
     * Questo provider deve fare qualcosa, in questa richiesta?
     *
     * ⚠️ **Metodo a parte, e per poterlo provare senza rischi.** La condizione è ciò che tiene
     * questo codice lontano dalle richieste normali, cioè è la metà della correzione di sicurezza
     * della beta.65 — ma provarla chiamando `boot()` vorrebbe dire che, **se la condizione fosse
     * rotta**, il test scriverebbe sul `.env` vero del progetto. Una prova che può fare danno se il
     * codice è sbagliato non è una prova: è un secondo modo di sbagliare.
     *
     * - **Solo durante installazione e aggiornamento** (`installer.run_installer`), che è lo stesso
     *   interruttore con cui `CheckForPendingUpdates` porta alla pagina di aggiornamento del
     *   database. Fino alla beta.64 girava a ogni richiesta, ed è per questo che il difetto era
     *   raggiungibile da chiunque senza autenticarsi.
     * - **Mai in sviluppo**: là il `.env` è di chi sviluppa e non va riscritto da solo.
     */
    public function deveGirare(): bool
    {
        return config('installer.run_installer', false) === true
            && config('app.env') !== 'local';
    }

    /**
     * Applica le regole a un file `.env` e dice cosa ha fatto.
     *
     * ⚠️ **Prende il percorso come argomento, e non è un dettaglio di stile.** Fino alla beta.64 il
     * percorso era cablato dentro il metodo, quindi questa logica **non era provabile**: un test
     * avrebbe dovuto scrivere sul `.env` vero del progetto. È il motivo per cui un difetto di
     * sicurezza è vissuto in questo file per due versioni senza che niente lo segnalasse.
     *
     * @return 'assente'|'aggiunto'|'migrato'|'ripulito'|'gia-configurato' cosa è stato fatto (`migrato`
     *         se si è migrato un blocco, anche quando si sono tolte pure le righe del database; `ripulito`
     *         se si sono tolte solo righe del database, del ponte o del file di installazione)
     */
    public function sistemaIlFileEnv(string $percorso): string
    {
        if (! is_file($percorso)) {
            return 'assente';
        }

        $contenuto = (string) file_get_contents($percorso);

        // 1. Le tre righe del database che il ponte aveva scritto sotto il suo blocco (Coda 447): si tolgono
        //    per prime, anche sotto un blocco ancora da migrare, così un blocco del ponte con le righe
        //    sotto si sistema in un giro solo. Insieme, quelle del file di installazione (Coda 462). Se qui
        //    non c'è ancora un blocco dei proxy, lo aggiunge il giro dopo.
        $senzaRighe = $this->senzaLeRigheDelDatabaseDellInstallatore($this->senzaLeRigheDelDatabaseDelPonte($contenuto));

        // 2. I blocchi che avevamo scritto noi, ancora intatti: si migrano a PRIVATE_SUBNETS, tutti
        //    nello stesso passaggio. Quello del ponte vale solo come righe intere (`^…$` con `m`):
        //    un valore allungato a mano (`*,10.0.0.1`) è una scelta di chi amministra e resta.
        //    Se l'espressione non si può valutare (`preg_replace_callback` restituisce null) quel
        //    blocco resta com'è: il file non si riscrive mai con un contenuto che non si è calcolato.
        $migrato = str_replace(self::BLOCCO_VECCHIO, $this->bloccoNuovo(migrazione: true), $senzaRighe);
        $migrato = preg_replace_callback(
            '/^'.preg_quote(self::BLOCCO_DEL_PONTE, '/').'$/m',
            fn () => $this->bloccoNuovo(migrazione: true),
            $migrato
        ) ?? $migrato;

        if ($migrato !== $contenuto) {
            file_put_contents($percorso, $migrato);

            return $migrato !== $senzaRighe ? 'migrato' : 'ripulito';
        }

        // 3. Qualunque altra menzione di TRUSTED_PROXIES è di chi amministra: non si tocca.
        //    Ci rientra anche il commento `# TRUSTED_PROXIES=null` di `.env.example`, ed è voluto:
        //    quell'installazione ha già una riga da scommentare, e scriverne una seconda più sotto
        //    darebbe due righe che dicono cose diverse.
        if (str_contains($contenuto, 'TRUSTED_PROXIES')) {
            return 'gia-configurato';
        }

        // 4. Non c'è niente: si aggiunge in coda, senza toccare una riga di quelle esistenti.
        file_put_contents($percorso, "\n\n".$this->bloccoNuovo(migrazione: false)."\n", FILE_APPEND);

        return 'aggiunto';
    }

    /**
     * Toglie le tre righe del database che il ponte aveva scritto sotto il suo blocco (Coda 447) e
     * lascia una nota al loro posto.
     *
     * Le toglie solo se stanno subito sotto la riga `TRUSTED_PROXIES` di un blocco nostro — quello che
     * apre con l'intestazione del ponte o con quella del provider, e ha solo commenti prima del
     * valore — e sono esattamente quelle tre, intere e consecutive. Il valore di `TRUSTED_PROXIES`
     * può essere qualunque: il blocco invita a scrivere la lista dei proxy, e chi lo fa non ha scelto
     * le righe del database. Due righe sole, un altro valore, una riga in mezzo o staccate dal blocco:
     * sono di chi amministra e restano. Se l'espressione non si può valutare, il contenuto resta com'è.
     */
    private function senzaLeRigheDelDatabaseDelPonte(string $contenuto): string
    {
        $intestazioni = preg_quote(self::INTESTAZIONE_DEL_PONTE, '/').'|'.preg_quote(self::INTESTAZIONE_NUOVA, '/');
        $righeDb = preg_quote(self::RIGHE_DB_DEL_PONTE, '/');

        // Un'intestazione nostra, i commenti, la riga del valore (qualunque) e subito sotto le tre righe.
        $schema = "/^((?:{$intestazioni})\n(?:#[^\n]*\n)*TRUSTED_PROXIES=[^\n]*)\n{$righeDb}\$/m";

        return preg_replace_callback(
            $schema,
            fn (array $trovato) => $trovato[1]."\n".self::NOTA_RIGHE_DB_TOLTE,
            $contenuto
        ) ?? $contenuto;
    }

    /**
     * Toglie le tre righe del database che il file di installazione a file singolo aveva scritto sotto i due commenti di `.env.example` (Coda 462) e lascia
     * la stessa nota al loro posto; i commenti restano. Solo con la firma intera: cinque righe consecutive, uguali byte per byte. Se l'espressione non si
     * può valutare, il contenuto resta com'è.
     */
    private function senzaLeRigheDelDatabaseDellInstallatore(string $contenuto): string
    {
        // Riga per riga, con il fine riga di Linux o di Windows (un `.env` salvato dal pannello dell'hosting o da un editor).
        $righe = fn (string $blocco) => implode('\r?\n', array_map(fn (string $r) => preg_quote($r, '/'), explode("\n", $blocco)));
        $commenti = $righe(self::COMMENTI_DELL_INSTALLATORE);
        $righeDb = $righe(self::RIGHE_DB_DEL_PONTE);
        $fineRiga = str_contains($contenuto, "\r\n") ? "\r\n" : "\n";

        return preg_replace_callback(
            "/^({$commenti})\r?\n{$righeDb}(?=\r?$)/m",
            fn (array $trovato) => $trovato[1].$fineRiga.str_replace("\n", $fineRiga, self::NOTA_RIGHE_DB_TOLTE),
            $contenuto
        ) ?? $contenuto;
    }

    /**
     * Il blocco da scrivere, con dentro la spiegazione.
     *
     * Il testo cambia a seconda che si stia **sostituendo** un `*` scritto da noi o scrivendo per la
     * prima volta: nel primo caso l'amministratore si trova un valore diverso da quello di ieri e ha
     * diritto di sapere perché, e come rimettere il precedente se il suo hosting lo richiede.
     */
    private function bloccoNuovo(bool $migrazione): string
    {
        $intestazione = self::INTESTAZIONE_NUOVA."\n";

        if ($migrazione) {
            return $intestazione
                ."# Qui c'era TRUSTED_PROXIES=*, scritto automaticamente da una versione precedente.\n"
                ."# Sostituito perché '*' fa credere a X-Forwarded-For da chiunque: dove l'origine è\n"
                ."# raggiungibile fuori dal proxy, permette di falsificare il proprio indirizzo IP e\n"
                ."# di aggirare il blocco dei tentativi su accesso e codice a due fattori.\n"
                ."# PRIVATE_SUBNETS si fida solo di proxy su reti private o loopback: sugli hosting\n"
                ."# condivisi e dietro nginx/apache funziona identico, da internet non è falsificabile.\n"
                ."# Se il tuo hosting mette il proxy su un IP pubblico e ti servono gli indirizzi\n"
                ."# reali, scrivi qui la lista esplicita degli IP del proxy (non '*').\n"
                .'TRUSTED_PROXIES='.self::VALORE;
        }

        return $intestazione
            ."# Serve dietro un reverse proxy (hosting condiviso, nginx/apache davanti a php-fpm)\n"
            ."# perché Laravel riconosca https e l'indirizzo IP reale di chi visita.\n"
            ."# PRIVATE_SUBNETS si fida solo di proxy su reti private o loopback: da internet non è\n"
            ."# falsificabile. Se il tuo proxy ha un IP pubblico, scrivi qui la sua lista esplicita.\n"
            .'TRUSTED_PROXIES='.self::VALORE;
    }
}
