<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    // Notification for new registered users (RegisteredUserNotification)
    'new_user_registered' => [
        'subject'   => 'Nuevo usuario registrado',
        'greeting'  => 'Hola :name',
        'line_1'    => 'Un nuevo usuario se ha registrado en el portal. Cuando confirme su dirección de email, podrá acceder a la zona privada.',
        'line_2'    => 'Recuerda asociar el perfil a una o varias comunidades si quieres que el usuario vea sus datos.',
        'action'    => 'Acceder al portal',
    ],
    
    // Reset password (CustomResetPasswordNotification)
    'reset_password' => [
        'subject'   => 'Aviso de restablecimiento de la contraseña',
        'greeting'  => '¡Hola!',
        'line_1'    => 'Recibes este correo porque hemos recibido una solicitud para restablecer la contraseña de tu cuenta.',
        'action'    => 'Restablecer contraseña',
        'line_2'    => 'Este enlace para restablecer la contraseña caducará en :count minutos.',
        'line_3'    => 'Si no has pedido restablecer la contraseña, ignora este correo.',
    ],
    
    // Email verification (CustomVerifyEmailNotification)
    'verify_email' => [
        'subject'   => 'Verifica tu dirección de email',
        'greeting'  => 'Hola',
        'line_1'    => 'Haz clic en el botón de abajo para verificar tu dirección de email.',
        'action'    => 'Verificar la dirección de email',
        'line_2'    => 'Si no has creado una cuenta, ignora este correo.',
    ],
    
    // User invitation (InviteUserNotification)
    'invite_user' => [
        'subject'   => 'Le damos la bienvenida a :appName',
        'line_1'    => 'El administrador del condominio le ha invitado a registrar su cuenta en línea.',
        'action'    => 'Registrarse ahora',
        'line_2'    => 'Esta invitación caducará dentro de tres días.',
        'expired'   => 'La invitación ha caducado. Pida al administrador que le envíe una nueva.',
        'already_used' => 'Esta invitación ya se ha utilizado. Inicie sesión con su cuenta.',
        'account_exists' => 'Ya existe una cuenta con este correo electrónico: inicie sesión o recupere la contraseña si no la recuerda.',
    ],
    
    // New user created by admin (NewUserEmailNotification)
    'new_user_created' => [
        'subject'   => 'Le damos la bienvenida a :appName',
        'greeting'  => 'Hola, :name,',
        'line_1'    => 'El administrador del condominio ha creado su perfil. Haga clic en el siguiente enlace para establecer su contraseña.',
        'action'    => 'Establecer contraseña',
        'line_2'    => 'Este enlace caducará dentro de tres días.',
        'password_already_set' => 'La contraseña ya se ha establecido. Inicie sesión con sus credenciales.',
        'password_set' => 'La contraseña se ha establecido. Ya puede iniciar sesión.',
        'link_expired' => 'El enlace de invitación ha caducado o ya no es válido. Póngase en contacto con el administrador para recibir una nueva invitación.',
    ],

    // Communication pending approval (ApproveComunicazioneNotification)
    'approve_communication' => [
        'subject'   => 'Nueva comunicación pendiente de aprobación',
        'greeting'  => 'Hola :name',
        'line_1'    => 'El usuario :user ha creado una nueva comunicación en el tablón de la comunidad.',
        'line_2'    => 'La comunicación está pendiente de aprobación porque quien la ha enviado no tiene permiso para publicarla.',
        'object'    => 'Asunto',
        'priority'  => 'Prioridad',
        'action'    => 'Ver comunicación',
    ],

    // Communication approved (ApprovedComunicazioneNotification)
    'approved_communication' => [
        'subject'   => 'Comunicación aprobada',
        'greeting'  => 'Hola :name',
        'line_1'    => 'El usuario :user ha aprobado la comunicación del tablón de la comunidad.',
        'object'    => 'Asunto',
        'priority'  => 'Prioridad',
        'action'    => 'Ver comunicación',
    ],

    'scheduled_communication_published' => [
        'subject'   => 'Comunicación publicada: :title',
        'line_1'    => 'La comunicación ":title", programada para el :date a las :time, ha sido publicada.',
        'line_late' => 'Se publicó con retraso, el :date a las :time: a la hora elegida el planificador no estaba activo.',
        'action'    => 'Ver comunicación',
    ],

    // New communication published (NewComunicazioneNotification)
    'new_communication' => [
        'subject'   => 'Nueva comunicación en el tablón',
        'greeting'  => 'Hola :name',
        'line_1'    => 'El usuario :user ha creado una nueva comunicación en el tablón de la comunidad.',
        'object'    => 'Asunto',
        'priority'  => 'Prioridad',
        'action'    => 'Ver comunicación',
    ],

    // Una comunicación nueva que pide la confirmación de lectura (1.13.0-beta.5, etapa 12): se envía en lugar de `new_communication`.
    'communication_to_confirm' => [
        'subject'   => 'Comunicación por confirmar',
        'greeting'  => 'Hola :name',
        'line_1'    => 'El usuario :user ha publicado una comunicación en el tablón de la comunidad y pide confirmar que la has leído.',
        // Chiesta dopo la pubblicazione (Coda 1251).
        'line_1_gia_in_bacheca' => 'El usuario :user pide confirmar que has leído una comunicación que ya está en el tablón de la comunidad.',
        'object'    => 'Asunto',
        'priority'  => 'Prioridad',
        'line_2'    => 'Abre la comunicación y pulsa «Confirmo que la he leído».',
        'action'    => 'Abrir la comunicación',
    ],

    // El resultado de la transferencia comunicada desde el portal (1.13.0-beta.5, etapa 12).
    'transfer_reviewed' => [
        'subject_registrato' => 'Tu transferencia ha sido registrada',
        'subject_rifiutato'  => 'La transferencia que comunicaste no consta',
        'greeting'           => 'Hola :name',
        'line_registrato'    => 'La administración ha registrado la transferencia que comunicaste para «:rata».',
        'line_rifiutato'     => 'La administración no ha encontrado la transferencia que comunicaste para «:rata».',
        'motivo'             => 'Motivo',
        'line_di_nuovo'      => 'Cuando hayas hecho la transferencia, puedes comunicarla de nuevo desde la agenda del portal.',
        // La solicitud «Usar el crédito»: no es una transferencia.
        'subject_registrato_credito' => 'La administración ha usado tu crédito',
        'subject_rifiutato_credito'  => 'La administración no ha usado tu crédito',
        'line_registrato_credito'    => 'La administración ha usado tu crédito para «:rata».',
        'line_rifiutato_credito'     => 'La administración no ha usado tu crédito para «:rata».',
        'line_di_nuovo_credito'      => 'Puedes pedirlo de nuevo desde «Mi posición» del portal.',
        'action'             => 'Abrir la agenda',
    ],

    // Document approved (ApprovedDocumentoNotification)
    'approved_document' => [
        'subject'     => 'Documento aprobado',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha aprobado el documento del archivo de la comunidad.',
        'title'       => 'Título',
        'description' => 'Descripción',
        'action'      => 'Ver documentos',
    ],

    // Document approval (ApproveDocumentoNotification)
    'approve_document' => [
        'subject'     => 'Nuevo documento pendiente de aprobación',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha creado un nuevo documento en el archivo de la comunidad.',
        // Il documento tornato da approvare per un file nuovo cambiato dal portale (19/12/2026).
        'subject_file' => 'Documento pendiente de aprobación otra vez: el archivo ha cambiado',
        'line_1_file' => 'El usuario :user ha cambiado el archivo de un documento del archivo que ya estaba aprobado: vuelve a estar pendiente de aprobación.',
        'line_2'      => 'El documento está pendiente de aprobación porque quien lo ha enviado no tiene permiso para publicarlo.',
        'title'       => 'Título',
        'description' => 'Descripción',
        'action'      => 'Ver documentos',
    ],

    // New document published (NewDocumentoNotification)
    'new_document' => [
        'subject'     => 'Nuevo documento en el archivo',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha publicado un nuevo documento en el archivo de la comunidad.',
        'title'       => 'Título',
        'description' => 'Descripción',
        'action'      => 'Ver documentos',
    ],

    // Report approved (ApprovedSegnalazioneNotification)
    'approved_ticket' => [
        'subject'     => 'Nueva incidencia aprobada',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha aprobado la incidencia.',
        'object'      => 'Asunto',
        'priority'    => 'Prioridad',
        'action'      => 'Ver incidencia',
    ],

    // Segnalazione privata resa pubblica (SegnalazioneResaPubblicaNotification)
    'ticket_made_public' => [
        'subject'  => 'Tu incidencia ahora es pública',
        'subject_pending' => 'Tu incidencia ya no es privada',
        'greeting' => 'Hola :name',
        'line_1'   => ':user ha hecho pública tu incidencia.',
        'line_1_pending' => ':user ha decidido que tu incidencia ya no es privada.',
        'object'   => 'Asunto',
        'line_2'   => 'Ahora la ven todos los vecinos de :condominio, con tu nombre.',
        'line_2_pending' => 'La verán todos los vecinos de :condominio, con tu nombre, cuando esté publicada y aprobada.',
        'action'   => 'Ver incidencia',
    ],

    // Por qué un correo al autor no lleva el botón a la ficha (PulsanteSoloSeLaApre)
    'author_cannot_open' => [
        'outside_building' => 'Ya no la ves en el portal: no figuras entre los vecinos de :condominio.',
        'no_permission'    => 'No la ves en el portal: tu cuenta no tiene permiso para abrirla.',
        'not_published'    => 'No la ves en el portal: en este momento no está publicada y aprobada.',
        'not_addressed'    => 'Ya no la ves en el portal: ya no va dirigida a ti.',
        'no_anagrafica'    => 'No la ves en el portal: tu cuenta no está vinculada a una ficha. Para usar el portal, accede y rellena tus datos.',
    ],

    // Ticket approval (ApproveSegnalazioneNotification)
    'approve_ticket' => [
        'subject'     => 'Nueva incidencia pendiente de aprobación',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha abierto una nueva incidencia en la comunidad.',
        'line_2'      => 'La incidencia está pendiente de aprobación porque quien la ha enviado no tiene permiso para publicarla.',
        'object'      => 'Asunto',
        'priority'    => 'Prioridad',
        'status'      => 'Estado',
        'action'      => 'Ver incidencia',
    ],

    // New ticket (NewSegnalazioneNotification)
    'new_ticket' => [
        'subject'     => 'Nueva incidencia',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El usuario :user ha abierto una nueva incidencia.',
        'object'      => 'Asunto',
        'priority'    => 'Prioridad',
        'status'      => 'Estado',
        'action'      => 'Ver incidencia',
    ],

    // New comment
    'new_ticket_comment' => [
        'subject'  => 'Nuevo comentario en: :entity',
        'greeting' => 'Hola :name',
        'line_1'   => ':user ha dejado un nuevo comentario:',
        'action'   => 'Ver la incidencia',
        'line_2'   => 'Recibes este correo porque estás involucrado en esta incidencia.',
    ],

    // Approved comment
    'approved_ticket_comment' => [
        'subject' => 'Tu comentario ha sido aprobado',
        'line_1'  => 'Tu comentario sobre :entity ha sido aprobado y publicado.',
        'action'  => 'Ver incidencia',
    ],

    // Pending comment
    'pending_ticket_comment' => [
        'subject' => 'Nuevo comentario para moderar en «:title»',
        'line_1'  => ':user ha escrito un comentario en ":title" que requiere aprobación.',
        'line_2'  => 'Inicia sesión para aprobar o rechazar el comentario.',
        'action'  => 'Ver incidencia',
    ],

    'edited_pending_ticket_comment' => [
        'subject' => 'Comentario modificado pendiente de aprobación',
        'line_1'  => ':user ha modificado un comentario en la incidencia ":title":',
        'line_2'  => 'Inicia sesión para aprobar o rechazar el comentario.',
        'action'  => 'Ver incidencia',
    ],

    // Deleted comment
    // La parola con cui i due avvisi del commento nascosto o eliminato chiamano l'elemento (con l'articolo, dove la lingua lo chiede).
    'comment_entity' => [
        'ticket'        => 'la incidencia',
        'communication' => 'el comunicado',
    ],

    'hidden_ticket_comment' => [
        'subject' => 'Uno de tus comentarios ha sido ocultado',
        'subject_pending' => 'Uno de tus comentarios no ha sido publicado',
        'line_1'  => 'Tu comentario del :data sobre :entity ha sido ocultado por el administrador del condominio: los demás ya no lo ven.',
        'line_1_pending' => 'Tu comentario del :data sobre :entity no ha sido aprobado por el administrador del condominio y no se ha publicado.',
        'action'  => 'Ver incidencia',
    ],

    'deleted_ticket_comment' => [
        'subject'        => 'Uno de tus comentarios ha sido eliminado',
        'subject_pending' => 'Uno de tus comentarios no ha sido publicado',
        'line_1'         => 'Tu comentario del :data sobre :entity ha sido eliminado por el administrador del condominio.',
        'line_1_pending' => 'Tu comentario del :data sobre :entity no ha sido aprobado y ha sido eliminado por el administrador del condominio.',
        'started'        => 'El comentario empezaba así: «:inizio»',
        'action'         => 'Ver incidencia',
    ],

    // Communication comments
    'new_communication_comment' => [
        'subject'  => 'Nuevo comentario en: :entity',
        'greeting' => 'Hola :name',
        'line_1'   => ':user ha dejado un nuevo comentario:',
        'action'   => 'Ver la comunicación',
        'line_2'   => 'Recibes este correo porque estás involucrado en esta comunicación.',
    ],

    'approved_communication_comment' => [
        'subject' => 'Tu comentario ha sido aprobado',
        'line_1'  => 'Tu comentario sobre :entity ha sido aprobado y publicado.',
        'action'  => 'Ver la comunicación',
    ],

    'pending_communication_comment' => [
        'subject' => 'Nuevo comentario para moderar en «:title»',
        'line_1'  => ':user ha escrito un comentario en ":title" que requiere aprobación.',
        'line_2'  => 'Inicia sesión para aprobar o rechazar el comentario.',
        'action'  => 'Ver la comunicación',
    ],

    'edited_pending_communication_comment' => [
        'subject' => 'Comentario modificado pendiente de aprobación',
        'line_1'  => ':user ha modificado un comentario en el comunicado ":title":',
        'line_2'  => 'Inicia sesión para aprobar o rechazar el comentario.',
        'action'  => 'Ver comunicado',
    ],

    'hidden_communication_comment' => [
        'subject' => 'Uno de tus comentarios ha sido ocultado',
        'subject_pending' => 'Uno de tus comentarios no ha sido publicado',
        'line_1'  => 'Tu comentario del :data sobre :entity ha sido ocultado por el administrador del condominio: los demás ya no lo ven.',
        'line_1_pending' => 'Tu comentario del :data sobre :entity no ha sido aprobado por el administrador del condominio y no se ha publicado.',
        'action'  => 'Ver comunicado',
    ],

    'deleted_communication_comment' => [
        'subject'        => 'Uno de tus comentarios ha sido eliminado',
        'subject_pending' => 'Uno de tus comentarios no ha sido publicado',
        'line_1'         => 'Tu comentario del :data sobre :entity ha sido eliminado por el administrador del condominio.',
        'line_1_pending' => 'Tu comentario del :data sobre :entity no ha sido aprobado y ha sido eliminado por el administrador del condominio.',
        'started'        => 'El comentario empezaba así: «:inizio»',
        'action'         => 'Ver comunicado',
    ],

    // Common strings for all notifications
    'common' => [
        'regards'             => 'Un saludo',
        'trouble_with_button' => 'Si no consigues pulsar el botón ":actionText", copia y pega en tu navegador la siguiente dirección:',
        'no_reply'            => 'No respondas a este correo.',
        'auto_generated'      => 'Este correo se ha generado automáticamente.',
    ],

    // ─── Avisos de modificación (beta.64) ──────────────────────────────────────
    'updated_communication' => [
        'subject'   => 'Comunicación actualizada en el tablón',
        'greeting'  => 'Hola :name',
        'line_1'    => 'La comunicación ha sido actualizada por :user.',
        'object'    => 'Asunto',
        'priority'  => 'Prioridad',
        'action'    => 'Ver comunicación',
    ],

    'updated_ticket' => [
        'subject'   => 'Incidencia actualizada',
        'greeting'  => 'Hola :name',
        'line_1'    => 'La incidencia ha sido actualizada por :user.',
        'object'    => 'Asunto',
        'status'    => 'Estado',
        'action'    => 'Ver incidencia',
    ],

    'updated_document' => [
        'subject'     => 'Documento actualizado en el archivo',
        'greeting'    => 'Hola :name',
        'line_1'      => 'El documento ha sido actualizado por :user en el archivo de la comunidad.',
        'title'       => 'Título',
        'description' => 'Descripción',
        'action'      => 'Ver documentos',
    ],

    // ─── Avisos de seguridad al titular de la cuenta (Coda 267) ────────────────
    'security_alert' => [
        'greeting' => 'Hola :name,',
        'autore'   => 'El cambio lo ha hecho :autore.',
        'sempre'   => 'Este aviso se envía con cada cambio de la seguridad de tu cuenta y no se puede desactivar.',
        'password_cambiata' => [
            'subject'   => 'La contraseña de tu cuenta ha cambiado',
            'line_1'    => 'El :data a las :ora se cambió la contraseña de tu cuenta en :appName.',
            'consiglio' => 'Si no has hecho tú este cambio, restablece ya la contraseña con «Password dimenticata?» en la página de acceso y avisa al administrador.',
        ],
        'password_reimpostata' => [
            'subject'   => 'La contraseña de tu cuenta se ha restablecido',
            'line_1'    => 'El :data a las :ora se restableció la contraseña de tu cuenta en :appName con el enlace «Password dimenticata?».',
            'consiglio' => 'Si no has hecho tú este cambio, restablece ya la contraseña con «Password dimenticata?» en la página de acceso y avisa al administrador.',
        ],
        'email_cambiata' => [
            'subject'   => 'La dirección de email de tu cuenta ha cambiado',
            'line_1'    => 'El :data a las :ora se cambió la dirección de email de tu cuenta en :appName por :email. Desde ahora se accede con la nueva dirección, y los enlaces para restablecer la contraseña llegan allí.',
            'consiglio' => 'Si no has pedido tú este cambio, contacta ya con el administrador.',
        ],
        'due_fattori_attivata' => [
            'subject'   => 'Autenticación de dos factores activada',
            'line_1'    => 'El :data a las :ora se activó la autenticación de dos factores de tu cuenta en :appName.',
            'consiglio' => 'Si no has hecho tú este cambio, cambia ya la contraseña y avisa al administrador.',
        ],
        'due_fattori_disattivata' => [
            'subject'   => 'Autenticación de dos factores desactivada',
            'line_1'    => 'El :data a las :ora se desactivó la autenticación de dos factores de tu cuenta en :appName: ahora basta la contraseña para entrar.',
            'consiglio' => 'Si no has hecho tú este cambio, cambia ya la contraseña, vuelve a activar la autenticación de dos factores y avisa al administrador.',
        ],
        'codici_rigenerati' => [
            'subject'   => 'Nuevos códigos de recuperación',
            'line_1'    => 'El :data a las :ora se generaron nuevos códigos de recuperación de la autenticación de dos factores de tu cuenta en :appName: los anteriores ya no valen.',
            'consiglio' => 'Si no has hecho tú este cambio, cambia ya la contraseña y avisa al administrador.',
        ],
        'accesso_da_dispositivo_nuovo' => [
            'subject'   => "Nuevo acceso a tu cuenta",
            'line_1'    => "El :data a las :ora alguien entró en tu cuenta de :appName desde un dispositivo que no conocíamos: :dispositivo.",
            'consiglio' => "Si fuiste tú, no tienes que hacer nada. Si no, cambia ya la contraseña y avisa al administrador.",
            'cookie'    => "Si usas la navegación privada, o si el navegador borra las cookies, este aviso llega en cada acceso.",
        ],
        'indirizzo' => "La dirección de red era :indirizzo.",
        'dispositivo' => ":browser en :sistema",
        'dispositivo_sconosciuto' => "un navegador que no reconocemos",
    ],

    'errore_avvisato' => [

        'subject' => 'Error :codice: te ha avisado :nome',

        'line_1' => ':nome (:ruolo) te ha avisado de un error el :quando.',

        'line_codice' => 'El código del error: :codice.',

        'line_pagina' => 'La página: :pagina.',

        'action' => 'Abrir el error',

        'line_dettaglio' => 'El detalle, la nota y el informe están en la pestaña «Errori» de la configuración: no están en este correo.',

    ],

    'assigned_ticket' => [
        'subject' => 'Aviso asignado a ti: :title',
        'line_1' => ':user te ha asignado el aviso ":title" (:building).',
        'action' => 'Ver aviso',
    ],
    'unassigned_ticket' => [
        'subject' => 'Aviso ya no asignado a ti: :title',
        'line_1' => ':user ha asignado a :name el aviso ":title", del que te encargabas tú.',
        'line_1_nobody' => ':user ha quitado la asignación del aviso ":title", del que te encargabas tú.',
        'line_1_self' => ':user ha tomado para sí el aviso ":title", del que te encargabas tú.',
        'action' => 'Ver aviso',
    ],
    // La delegación dada desde el portal (1.13.0-beta.5, etapa 15, decisión 1541): el correo al delegado y al despacho, con la delegación adjunta.
    'delega_portale' => [
        'delegato' => [
            'subject' => ':delegante te ha dado su delegación para la junta',
            'greeting' => 'Estimado/a :nome:',
            'line_data' => ':delegante te ha dado su delegación para :assemblea, :punti.',
            'line_allegata' => 'La delegación va adjunta: llévala contigo a la junta, impresa o en el teléfono.',
            'line_cambia' => 'Si la delegación cambia o se revoca, te escribiremos de nuevo.',
            'subject_revocata' => 'La delegación de :delegante ya no es válida',
            'line_revocata' => 'La delegación que :delegante te había dado para :assemblea ya no es válida: en la junta no lo representas.',
            'action' => 'Abrir la junta',
        ],
        'studio' => [
            'subject' => 'Delegación desde el portal: :delegante a :delegato',
            'line_data' => ':delegante ha dado desde el portal su delegación a :delegato para :assemblea, :punti, :firma.',
            'firma_accesso' => 'firmada con su acceso',
            'firma_mano' => 'firmada a mano (el archivo va adjunto)',
            'line_valida' => 'Está entre las delegaciones recibidas de la junta, con el cómputo del quinto.',
            'line_da_decidere' => 'Supera el quinto: la decide el presidente al abrir la sesión.',
            'line_rifiutata' => 'No ha sido aceptada: :motivo',
            'line_email_si' => 'El correo con la delegación se ha enviado también a :delegato.',
            'line_email_no' => ':delegato no ha recibido el correo: lo avisa quien delega.',
            // Il delegato con l'account che ha spento «Aggiornamento delega» (decisione 1554 (2)).
            'line_email_portale' => ':delegato ha elegido no recibir los correos de las delegaciones: la encuentra en el portal, en «También representas a».',
            // La delega oltre il quinto da decidere dal presidente non parte al delegato (tappa 16, dopo la decisione 1554).
            'line_email_da_decidere' => 'El correo con la delegación no se ha enviado a :delegato, porque la delegación espera la decisión del presidente.',
            'subject_revocata' => 'Delegación revocada desde el portal: :delegante',
            'line_revocata' => ':delegante ha revocado desde el portal la delegación a :delegato para :assemblea.',
            'action' => 'Abrir la junta',
        ],
        'tutti_i_punti' => 'para todos los puntos',
        'il_punto' => 'para el punto :punti',
        'i_punti' => 'para los puntos :punti',
        'assemblea' => 'la junta :tipo de :condominio del :giorno',
        // Il :tipo di «assemblea» nella lingua dell'email (tappa 16, dopo la decisione 1554).
        'tipi' => [
            'ordinaria' => 'ordinaria',
            'straordinaria' => 'extraordinaria',
        ],
    ],
    // Los dos correos del portal sobre las asambleas (1.13.0-beta.5, etapa 16, decisión 1554 (3)): «Nueva asamblea en el portal» cuando la administración
    // muestra la asamblea a los convocados, «Acta publicada» cuando publica en el portal la copia registrada; solo la primera vez.
    'assemblee_portale' => [
        'nuova' => [
            'subject' => 'Nueva asamblea en el portal: :condominio, :giorno',
            'greeting' => 'Hola :name',
            'line_1' => 'La administración ha puesto en el portal de los propietarios la asamblea :tipo de :condominio del :giorno.',
            'line_pagina' => 'En la página de la asamblea encontrarás las fechas, el lugar y los puntos del orden del día para los que estás convocado.',
            'line_delega' => 'Si no puedes asistir, desde allí puedes dar la delegación.',
            'line_convocazione' => 'Este correo es solo un aviso: la convocatoria solo es válida si llega por correo electrónico certificado, carta certificada, fax o en mano.',
            'action' => 'Abrir la asamblea',
        ],
        'verbale' => [
            'subject' => 'Acta publicada: :condominio, asamblea del :giorno',
            'greeting' => 'Hola :name',
            'line_1' => 'La administración ha publicado en el portal de los propietarios el acta de la asamblea :tipo de :condominio del :giorno.',
            'line_pagina' => 'En la página de la asamblea encontrarás la copia registrada, el resultado de cada punto y cómo participaste.',
            'action' => 'Abrir la asamblea',
        ],
        'tipi' => [
            'ordinaria' => 'ordinaria',
            'straordinaria' => 'extraordinaria',
        ],
    ],
];
