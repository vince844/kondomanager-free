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

    // The portal of an account without a resident record (CheckHasAnagrafica): the page with one's own details says why one lands there.
    'account_without_anagrafica' => 'Your account is not linked to a resident record yet: to use the portal, fill in your details here.',

    // The panel's resident record pages and actions, for those without the permission (AnagraficaPolicy).
    'permessi' => [
        'view' => "You don't have sufficient permissions to view resident records.",
        'create' => "You don't have sufficient permissions to create resident records.",
        'update' => "You don't have sufficient permissions to edit resident records.",
        'delete' => "You don't have sufficient permissions to delete resident records.",
        // The «Recipients» list of notices, deadlines and documents (AnagraficaPolicy::sceglieDestinatari).
        'destinatari' => "You don't have sufficient permissions to choose recipients among the resident records.",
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
        'back_to_dashboard' => 'Back to dashboard',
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
        'buildings_missing_registered_only' => "Only the buildings already registered in the system appear here.",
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
        'come_si_convoca_desc'   => 'In «Come si convoca» choose how the person is summoned to meetings (PEC, registered letter, by hand, fax): left empty, the program suggests it from the data. Plain email does not count.',
    ],
    // Bulk actions of the list (decisions 941 and 943): the message names who was done and who was not.
    'in_blocco' => [
        'e' => 'and',
        'e_altre' => 'and :count others',
        'aggiunte' => '{1} :count person added to «:condominio»: :nomi.|[2,*] :count people added to «:condominio»: :nomi.',
        'nessuna_aggiunta' => 'Nobody added to «:condominio».',
        'gia' => '{1} :nomi was already there.|[2,*] :nomi were already there.',
        'tolte' => '{1} :count person removed from «:condominio»: :nomi.|[2,*] :count people removed from «:condominio»: :nomi.',
        'nessuna_tolta' => 'Nobody removed from «:condominio».',
        'restano' => '{1} Not :nomi: they own units in this condominio.|[2,*] Not :nomi: they own units in this condominio.',
        'restano_con_dati' => '{1} Not :nomi: in this condominio they still have installments to pay, credits to use or balances not yet in a plan.|[2,*] Not :nomi: in this condominio they still have installments to pay, credits to use or balances not yet in a plan.',
        'fuori' => '{1} :nomi was not in this condominio.|[2,*] :nomi were not in this condominio.',
        'rifiutate' => '{1} Not done for :count person: you cannot edit them.|[2,*] Not done for :count people: you cannot edit them.',
        'csv' => [
            'file' => 'people.csv',
            'nome' => 'Name',
            'codice_fiscale' => 'Tax code',
            'indirizzo' => 'Address',
            'email' => 'Email',
            'pec' => 'PEC',
            'telefono' => 'Phone',
            'cellulare' => 'Mobile',
            'condomini' => 'Condominiums',
        ],
    ],
];
