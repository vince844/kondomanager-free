<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [

    'success_create_event'               => "Il nuovo evento in agenda è stato creato con successo.",
    'success_create_event_in_moderation' => "Il nuovo evento in agenda è stato creato con successo, ma deve essere approvato dall'amministratore",
    'error_create_event'                 => "Si è verificato un errore durante la creazione dell'evento in agenda.",
    'success_delete_event'               => "L'evento in agenda è stato eliminato con successo.",
    'success_update_event'               => "L'evento in agenda è stato aggiornato con successo",
    'error_update_event'                 => "Si è verificato un errore durante l'aggiornamento dell'evento in agenda.",
    'error_sposta_serie'                 => "Questa serie, spostata così, non si ripeterebbe più allo stesso modo: cambiala da «Modifica».",
    'success_approve_event'              => "L'evento in agenda è stato approvato con successo.",
    'success_unapprove_event'            => "Approvazione tolta: i condòmini non vedono più l'evento finché non lo approvi di nuovo.",
    'unapprove_event_not_allowed'        => "Una rata, un compito o un'assemblea in agenda la scrive il programma: l'approvazione non si toglie.",
    'error_approve_event'                => "Si è verificato un errore durante l'approvazione dell'evento in agenda.",
    /* ------------------------------------------------------------------
     | Front-end strings
     | ------------------------------------------------------------------ */
    'header' => [
        'list_events_head'        => "Agenda",
        'list_events_title'       => "Agenda",
        'list_events_description' => "Di seguito la tabella con l'elenco di tutte le prossime scadenze nell'agenda del condominio",
    ],
    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'calendar_title'  => 'Pianificazione',
        'calendar_desc'   => 'Visualizza in un unico posto tutte le scadenze fiscali, contrattuali e manutentive del condominio.',
        'reminders_title' => 'Alert Scadenze',
        'tracking_title'  => 'Tracciamento Attività',
        'tracking_desc'   => 'Controlla lo stato di completamento dei vari adempimenti e mantieni lo storico delle operazioni concluse.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count evento approvato.|[2,*] :count eventi approvati.',
        'gia_approvati' => '{1} :count lo era già.|[2,*] :count lo erano già.',
        'eliminati' => '{1} :count evento eliminato.|[2,*] :count eventi eliminati.',
        'rinvii_tolti' => '{1} Per :count compito rimandato ho tolto solo il rinvio: è tornato in «Da fare».|[2,*] Per :count compiti rimandati ho tolto solo il rinvio: sono tornati in «Da fare».',
        'rinvii_gia_tolti' => '{1} Il rinvio non c\'è più: il compito non è stato eliminato. Ricarica la pagina.|[2,*] Per :count compiti il rinvio non c\'è più: non sono stati eliminati. Ricarica la pagina.',
        'escluse' => '{1} Per :count no: si cambia dalla sua card (una serie, una seduta d\'assemblea o una scadenza delle rate).|[2,*] Per :count no: si cambiano dalla loro card (serie, sedute d\'assemblea, scadenze delle rate).',
        'nessuna' => 'Nessun evento cambiato.',
        'rifiutate' => '{1} Per :count no: non hai il permesso.|[2,*] Per :count no: non hai il permesso.',
    ],

    // Le categorie dell'agenda (Coda 936).
    'categorie' => [
        'creata' => "Categoria «:nome» aggiunta.",
        'modificata' => "Categoria «:nome» salvata.",
        'eliminata' => "Categoria «:nome» eliminata.",
        'eliminata_e_spostati' => "{1} Categoria «:nome» eliminata: il suo evento è in «:dove».|[2,*] Categoria «:nome» eliminata: i suoi :count eventi sono in «:dove».",
        'spostati' => "{1} Il suo evento è passato a «:dove».|[2,*] I suoi :count eventi sono passati a «:dove».",
        'dove_spostare' => "{1} Ha 1 evento: scegli in quale categoria metterlo.|[2,*] Ha :count eventi: scegli in quale categoria metterli.",
        'nome_preso' => "C'è già una categoria con questo nome.",
        'di_serie' => "Questa categoria è di serie: si cambia il colore, non si elimina.",
    ],
];
