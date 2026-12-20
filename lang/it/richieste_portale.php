<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// Le richieste del condòmino allo studio dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): le risposte del server e le email. Le parole delle pagine stanno in `portale.php`.
return [
    'eliminazione' => [
        'duplicata' => 'Hai già chiesto di eliminare l\'account: lo studio ti risponde per email.',
        'mandata' => 'Richiesta mandata: lo studio ti risponde per email.',
        'annullata' => 'Richiesta annullata: il tuo account resta com\'è.',
    ],
    'correzione' => [
        'mandata' => 'Richiesta mandata: lo studio aggiorna i tuoi dati dopo la verifica.',
        'annullata' => 'Richiesta di correzione annullata.',
    ],
    'compito' => [
        'fatto_rifiutato' => 'Questo compito non ha «Fatto»: l\'account si elimina dall\'elenco utenti con «Elimina»; per rispondere senza eliminarlo scegli «Non serve» e scrivi il motivo, che la persona riceve per email.',
    ],
    'campi' => [
        'convocazioni' => 'PEC o recapito convocazioni',
        'rate' => 'Email per rate e ricevute',
        'indirizzo' => 'Indirizzo di residenza',
        'telefono' => 'Telefono o cellulare',
        'anagrafica' => 'Dati anagrafici o unità',
        'altro' => 'Altro',
    ],
    'riepilogo' => [
        'convocazioni' => 'Convocazioni: :valore',
        'rate' => 'Email rate: :valore',
        'telefono' => 'Telefono: :valore',
    ],
    'studio' => [
        'subject_eliminazione' => 'Richiesta di eliminare un account: :nome',
        'subject_correzione' => 'Richiesta di correzione dei dati: :nome',
        'line_eliminazione' => ':nome (:email) ha chiesto il :giorno di eliminare il suo account del portale.',
        'line_correzione' => ':nome (:email) ha chiesto il :giorno di correggere i suoi dati: :campi.',
        'line_palazzo' => 'Il condominio: :palazzo.',
        'line_riepilogo' => 'Che cosa scrive: :riepilogo',
        'come_eliminazione' => 'Elimini l\'account dall\'elenco utenti con «Elimina», o rispondi con «Non serve» e il motivo: la persona riceve la risposta per email.',
        'come_correzione' => 'Aggiorni l\'anagrafica e segni il compito come fatto, o rispondi con «Non serve» e il motivo.',
        'action' => 'Apri «Da fare»',
    ],
    'persona' => [
        'subject_eliminata' => 'Il tuo account è stato eliminato',
        'line_eliminata' => 'Lo studio ha eliminato il tuo account del portale, come hai chiesto il :giorno.',
        'line_dati' => 'I tuoi dati nel condominio restano allo studio, che li tiene per la gestione.',
        'subject_risposta' => 'La tua richiesta di eliminare l\'account',
        'line_risposta' => 'Lo studio ha risposto alla richiesta di eliminare l\'account che hai mandato il :giorno, e non l\'ha eliminato.',
        'line_motivo' => 'Il motivo: «:motivo»',
        'line_entra' => 'Puoi continuare a entrare nel portale come sempre.',
    ],
];
