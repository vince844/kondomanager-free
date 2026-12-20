<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// Le richieste del condòmino allo studio dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): le risposte del server e le email. Le parole delle pagine stanno in `portale.php`.
return [
    'eliminazione' => [
        'duplicata' => 'Ya has pedido eliminar la cuenta: la administración te responde por email.',
        'mandata' => 'Solicitud enviada: la administración te responde por email.',
        'annullata' => 'Solicitud anulada: tu cuenta queda como está.',
    ],
    'correzione' => [
        'mandata' => 'Solicitud enviada: la administración actualiza tus datos después de verificarlos.',
        'annullata' => 'Solicitud de corrección anulada.',
    ],
    'compito' => [
        'fatto_rifiutato' => 'Esta tarea no tiene «Hecho»: la cuenta se elimina desde la lista de usuarios con «Eliminar»; para responder sin eliminarla elige «Ya no hace falta» y escribe el motivo, que la persona recibe por email.',
    ],
    'campi' => [
        'convocazioni' => 'PEC o dirección para las convocatorias',
        'rate' => 'Email para cuotas y recibos',
        'indirizzo' => 'Dirección de residencia',
        'telefono' => 'Teléfono o móvil',
        'anagrafica' => 'Datos personales o unidades',
        'altro' => 'Otro',
    ],
    'riepilogo' => [
        'convocazioni' => 'Convocatorias: :valore',
        'rate' => 'Email de cuotas: :valore',
        'telefono' => 'Teléfono: :valore',
    ],
    'studio' => [
        'subject_eliminazione' => 'Solicitud de eliminar una cuenta: :nome',
        'subject_correzione' => 'Solicitud de corrección de datos: :nome',
        'line_eliminazione' => ':nome (:email) pidió el :giorno eliminar su cuenta del portal.',
        'line_correzione' => ':nome (:email) pidió el :giorno corregir sus datos: :campi.',
        'line_palazzo' => 'La comunidad: :palazzo.',
        'line_riepilogo' => 'Lo que escribe: :riepilogo',
        'come_eliminazione' => 'Elimina la cuenta desde la lista de usuarios con «Eliminar», o responde con «Ya no hace falta» y el motivo: la persona recibe la respuesta por email.',
        'come_correzione' => 'Actualiza la ficha y marca la tarea como hecha, o responde con «Ya no hace falta» y el motivo.',
        'action' => 'Abrir «Pendientes»',
    ],
    'persona' => [
        'subject_eliminata' => 'Tu cuenta ha sido eliminada',
        'line_eliminata' => 'La administración ha eliminado tu cuenta del portal, como pediste el :giorno.',
        'line_dati' => 'Tus datos en la comunidad quedan en la administración, que los conserva para la gestión.',
        'subject_risposta' => 'Tu solicitud de eliminar la cuenta',
        'line_risposta' => 'La administración ha respondido a la solicitud de eliminar la cuenta que enviaste el :giorno, y no la ha eliminado.',
        'line_motivo' => 'El motivo: «:motivo»',
        'line_entra' => 'Puedes seguir entrando en el portal como siempre.',
    ],
];
