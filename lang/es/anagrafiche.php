<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_anagrafica' => 'The new resident record has been created successfully.',
    'error_create_anagrafica'   => 'An error occurred while creating the new resident record.',
    'success_update_anagrafica' => 'The resident record has been updated successfully.',
    'error_update_anagrafica'   => 'An error occurred while updating the resident record.',
    'success_delete_anagrafica' => 'The resident record has been deleted successfully.',
    'error_delete_anagrafica'   => 'An error occurred while deleting the resident record.',
    'anagrafica_has_building'   => 'The resident record cannot be deleted because it is associated with one or more buildings',

    // El portal de una cuenta sin ficha (CheckHasAnagrafica): la página de los propios datos dice por qué se llega allí.
    'account_without_anagrafica' => 'Tu cuenta aún no está vinculada a una ficha: para usar el portal, rellena aquí tus datos.',

    // Las páginas y las acciones de las fichas del panel, para quien no tiene el permiso (AnagraficaPolicy).
    'permessi' => [
        'view' => "No tienes permisos suficientes para ver las fichas registradas.",
        'create' => "No tienes permisos suficientes para crear fichas.",
        'update' => "No tienes permisos suficientes para modificar las fichas registradas.",
        'delete' => "No tienes permisos suficientes para eliminar las fichas registradas.",
        // La lista «Destinatarios» de comunicados, vencimientos y documentos (AnagraficaPolicy::sceglieDestinatari).
        'destinatari' => "No tienes permisos suficientes para elegir los destinatarios entre las fichas.",
    ],

    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_residents_head'         => 'Residents list',
        'list_residents_title'        => 'Residents in address book',
        'list_residents_description'  => 'Below is the table listing all resident records registered in the address book',
        'new_resident_head'           => 'Create resident record',
        'new_resident_title'          => 'Create new resident record',
        'new_resident_description'    => 'Fill out the following form to create a new resident record',
        'edit_resident_head'          => 'Edit resident record',
        'edit_resident_title'         => 'Edit resident record',
        'edit_resident_description'   => 'Fill out the following form to edit the resident record registered in the address book',
        'resident_info_heading'       => 'Personal information',
        'resident_info_description'   => 'Below you can enter the general personal details of the resident',
        'resident_fiscal_heading'     => 'Tax information',
        'resident_fiscal_description' => 'Below you can enter the tax details of the resident',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'      => 'Full name',
        'contacts'  => 'Contacts',
        'address'   => 'Address',
        'buildings' => 'Buildings',
        'actions'   => 'Actions',
        'filter'    => 'Filter by name...',
        'no_contacts' => 'No contacts',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_resident'    => 'Create',
        'edit_resident'   => 'Edit',
        'delete_resident' => 'Delete',
        'save_resident'   => 'Save',
        'list_residents'  => 'List',
        'back_to_dashboard' => 'Volver al panel',
    ],

    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'              => 'Full name',
        'address'           => 'Residential address',
        'telephone'         => 'Landline phone',
        'mobile'            => 'Mobile phone',
        'primary_email'     => 'Primary email address',
        'secondary_email'   => 'Secondary email address',
        'pec'               => 'Certified email (PEC) address',
        'document_type'     => 'Document type',
        'document_number'   => 'Document number',
        'document_expiry'   => 'Document expiry date',
        'fiscal_code'       => 'Tax code',
        'birth_place'       => 'Place of birth',
        'birthday'          => 'Date of birth',
        'buildings'         => 'Buildings',
        'notes'             => 'Additional notes',
        'passport'          => 'Passport',
        'id_card'           => 'ID card',
    ],

    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'              => 'Enter full name',
        'address'           => 'Enter residential address',
        'telephone'         => 'Enter landline phone number',
        'mobile'            => 'Enter mobile phone number',
        'primary_email'     => 'Enter primary email address',
        'secondary_email'   => 'Enter secondary email address',
        'pec'               => 'Enter certified email (PEC) address',
        'document_type'     => 'Select document type',
        'document_number'   => 'Enter document number',
        'document_expiry'   => 'Document expiry date',
        'fiscal_code'       => 'Enter tax code',
        'birth_place'       => 'Enter place of birth',
        'birthday'          => 'Enter date of birth',
        'buildings'         => 'Select buildings',
        'notes'             => 'Enter an additional note',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'buildings_header'      => 'Select and associate buildings',
        'buildings_description' => 'You can select one or more buildings to associate with this resident record. This will allow the resident to view data related to the associated buildings.',
        'buildings_missing_registered_only' => "Aquí solo aparecen los condominios ya registrados en el sistema.",
        'system_notifications'  => 'System notifications',
        'primary_email_desc'    => 'All system notifications for this resident (e.g. new tickets) will be sent to this address. The email address the associated user uses to log in may be different.',
        'secondary_email_desc'  => 'Additional address to receive a copy of system notifications sent to this resident.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_resident_title'       => 'Are you sure you want to delete this resident record?',
        'delete_resident_description' => 'This action is irreversible. It will delete the resident record and all associated data.',
        'no_residents_created'        => 'No resident records created yet',
    ],

    /* ------------------------------------------------------------------
     | Page Guides (Cards)
     | ------------------------------------------------------------------ */
    'guides' => [
        'centralized_book_title' => 'Centralized Address Book',
        'centralized_book_desc'  => 'Manage all contacts (owners, tenants, suppliers) of your studio in a single shared archive.',
        'building_link_title'    => 'Building Association',
        'building_link_desc'     => 'Link contacts to their respective buildings to simplify successions and unit assignments.',
        'fiscal_data_title'      => 'Fiscal Data & Documents',
        'fiscal_data_desc'       => 'Keep tax codes and ID documents up to date to ensure compliance for all procedures and invoices.',
        'come_si_convoca_desc'   => 'En «Come si convoca» eliges cómo se convoca a la persona a las asambleas (PEC, carta certificada, en mano, fax): vacío, lo propone el programa a partir de los datos. El correo simple no vale.',
    ],
    // Acciones en bloque de la lista (decisiones 941 y 943): el mensaje nombra a quién se hizo y a quién no.
    'in_blocco' => [
        'e' => 'y',
        'e_altre' => 'y otras :count',
        'aggiunte' => '{1} :count persona añadida a «:condominio»: :nomi.|[2,*] :count personas añadidas a «:condominio»: :nomi.',
        'nessuna_aggiunta' => 'Ninguna persona añadida a «:condominio».',
        'gia' => '{1} :nomi ya estaba.|[2,*] :nomi ya estaban.',
        'tolte' => '{1} :count persona quitada de «:condominio»: :nomi.|[2,*] :count personas quitadas de «:condominio»: :nomi.',
        'nessuna_tolta' => 'Ninguna persona quitada de «:condominio».',
        'restano' => '{1} Para :nomi no: tiene unidades en este condominio.|[2,*] Para :nomi no: tienen unidades en este condominio.',
        'restano_con_dati' => '{1} Para :nomi no: en este condominio todavía tiene cuotas por pagar, créditos por usar o saldos que aún no están en un plan.|[2,*] Para :nomi no: en este condominio todavía tienen cuotas por pagar, créditos por usar o saldos que aún no están en un plan.',
        'fuori' => '{1} :nomi no estaba en este condominio.|[2,*] :nomi no estaban en este condominio.',
        'rifiutate' => '{1} Para :count persona no: no la puedes modificar.|[2,*] Para :count personas no: no las puedes modificar.',
        'csv' => [
            'file' => 'personas.csv',
            'nome' => 'Nombre',
            'codice_fiscale' => 'Código fiscal',
            'indirizzo' => 'Dirección',
            'email' => 'Email',
            'pec' => 'PEC',
            'telefono' => 'Teléfono',
            'cellulare' => 'Móvil',
            'condomini' => 'Condominios',
        ],
    ],
];
