<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Settings;

use App\Enums\Role;

class GeneralSettings extends ImpostazioniDelRegistro
{
    public bool $user_frontend_registration = false;
    public string $language = 'it';
    public string $app_name = 'KondoManager';
    public string $version = '1.7.0';
    public bool $external_cron_enabled = false;
    public ?string $external_cron_token = null;
    public string $default_user_role = Role::UTENTE->value;
    public bool $commenti_segnalazioni_moderati_di_serie = false;
    public bool $commenti_comunicazioni_moderati_di_serie = true;
    public bool $allegati_moderati_di_serie = true;
    public int $allegati_massimo_per_elemento = 5;
    public bool $segnalazioni_assegnazione_visibile_nel_portale = false;
    public bool $segnalazioni_assegnazione_porta_in_lavorazione = false;
    public bool $comunicazioni_registra_aperture = false;

    /** Coda 788, decisione 713: i condòmini e i fornitori hanno «Avvisa lo studio» sulla pagina d'errore. Acceso di serie. */
    public bool $errori_avviso_dalla_pagina = true;

    /** Chi entra nel pannello deve avere la verifica in due passaggi confermata (`DueFattoriPerIlPannello`). Spenta di serie. */
    public bool $due_fattori_obbligatoria_pannello = false;

    /** I condòmini entrano nel portale, ricevono inviti e comunicazioni. Spento per chi usa il programma sul proprio computer. Acceso di serie. */
    public bool $portale_condomini = true;

    /** Fa girare i lavori in programma e quelli in coda mentre si usa il programma, dove non c'è un cron. Spento di serie. */
    public bool $pianificatore_interno = false;

    /**
     * Il logo online (decisione 1341), separato da quello delle stampe: il percorso sul disco dei file pubblici, o null. Il «Logo» va sopra le pagine di
     * accesso, l'«Icona» quadrata nel menu e nella testa della pagina iniziale; senza, resta il «Km» di KondoManager. Vuoti di serie.
     */
    public ?string $logo_online_path = null;
    public ?string $icona_online_path = null;

    /**
     * Quante righe mostrano gli elenchi a chi non ha ancora scelto.
     *
     * È il valore di partenza, non un vincolo: resta la scelta di ciascuno, tabella per tabella,
     * e chi la cambia se la ritrova al rientro. Serve all'amministratore che sa già di lavorare
     * su condomìni grandi e non vuole ricominciare da dieci righe su ogni elenco.
     *
     * I valori ammessi sono quelli di `config('pagination.consentite')`.
     */
    public int $default_per_page = 10;


    public static function group(): string
    {
        return 'general';
    }
    
}