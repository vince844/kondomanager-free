<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_document'        => 'The new document was created successfully.',
    // El documento subido desde el portal que espera a la administración (19/12/2026): quien lo subió lo ve con «Pendiente de aprobación», los demás no.
    'success_create_document_in_moderation' => 'El documento se ha subido y espera la aprobación de la administración: hasta entonces solo lo ves tú, con «A la espera de la administración».',
    'success_update_document_in_moderation' => 'El documento se ha actualizado y espera la aprobación de la administración: hasta entonces solo lo ve quien lo subió, con «A la espera de la administración».',
    'error_create_document'          => 'An error occurred while creating the document.',
    'no_file_uploaded'               => 'No file uploaded. Please try again.',
    'file_not_found'                 => 'No file found on the server.',
    'success_delete_document'        => 'The document was deleted successfully.',
    'success_update_document'        => 'The document was updated successfully.',
    'error_update_document'          => 'An error occurred while updating the document.',
    'error_delete_document'          => 'An error occurred while deleting the document.',
    'error_downloading_document'     => 'An error occurred while downloading the document.',
    'success_approve_document'       => 'The document was approved successfully.',
    'success_unapprove_document'     => 'Se ha quitado la aprobación: el documento ya no se ve en el portal y ha vuelto a los «Por aprobar».',
    'error_approve_document'         => 'An error occurred while approving the document.',
    'error_notify_new_document'      => 'The document was created, but an error occurred sending the notification.',
    'error_notify_approved_document' => 'The document was approved, but an error occurred sending the notification.',
    'error_notify_updated_document' => "El documento se ha actualizado, pero se ha producido un error al enviar la notificación.",
    'category_has_documents'         => 'La categoría no se ha eliminado: hay documentos que la usan. Quítala de esos documentos e inténtalo de nuevo.',
    'category_of_the_program'        => 'Esta categoría no se puede eliminar: el programa la usa para los adjuntos de las facturas. Se puede renombrar.',
    'success_delete_versions'        => '{1} Versión anterior eliminada: su archivo se ha quitado del disco.|[2,*] :n versiones anteriores eliminadas: sus archivos se han quitado del disco.',
    'error_delete_versions'          => 'Las versiones anteriores no se han eliminado: se ha producido un error. Inténtalo de nuevo.',
    'no_versions_to_delete'          => 'El documento no tiene versiones anteriores que eliminar.',
    'success_delete_category'        => 'The document category was deleted successfully.',
    'error_delete_category'          => 'An error occurred while deleting the document category.',
    'success_create_category'        => 'The document category was created successfully.',
    'error_create_category'          => 'An error occurred while creating the document category.',
    'success_update_category'        => 'The document category was updated successfully.',
    'error_update_category'          => 'An error occurred while updating the document category.',

    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_documents_head'           => 'Document archive list',
        'list_documents_title'          => 'Document archive list',
        'list_documents_description'    => 'Below is the table with the list of all documents saved in the building archive',
        'new_document_head'             => 'Create new document',
        'new_document_title'            => 'Create document in archive',
        'new_document_description'      => 'Fill out the form below to create a new document for the building archive',
        'edit_document_head'            => 'Edit document',
        'edit_document_title'           => 'Edit archive document',
        'edit_document_description'     => 'Fill out the form below to edit the document for the building archive',
        'list_categories_head'          => 'Archive categories',
        'list_categories_title'         => 'Document archive categories list',
        'list_categories_description'   => 'Below is the table with the list of all document categories in the building archive',
        'categories' => [
            'new_category_title'            => 'Create new category',
            'new_category_description'      => 'Add a new category for documents',
            'edit_category_title'           => 'Edit category: :category',
            'edit_category_description'     => 'Below you can edit the category details',
        ],
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => 'File and description',
        'content_desc'     => 'Attach the document and enter the main metadata.',
        'settings_title'   => 'Classification',
        'settings_desc'    => 'Organize the document in the archive by selecting a category and defining its visibility.',
        'recipients_title' => 'Document recipients',
        'recipients_desc'  => 'Link the file to specific buildings and residents.',
    ],

    /* ------------------------------------------------------------------
     | View Details (Sidebar)
     | ------------------------------------------------------------------ */
    'details' => [
        'card_title'        => 'Classification details',
        'current_status'    => 'File Status',
        'visibility_status' => 'Visibility Status',
        'published'         => 'Public',
        'draft'             => 'Private (Admin Only)',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'                  => 'Document name',
        'category'              => 'Category',
        'no_category'                   => 'sin categoría',
        'date'                          => 'Fecha',
        'buildings'             => 'Buildings',
        'buildings_desc'                => 'Los edificios a los que está vinculado este documento. Abre una ficha para ver sus datos.',
        'residents'             => 'Residents',
        'residents_desc'                => 'Las personas con las que se ha compartido este documento. Abre una ficha para ver los datos de contacto.',
        'status'                => 'Status',
        'filter_by'             => 'Filter by name...',
        'approved_tooltip'      => 'Approved - click to remove approval',
        'unapproved_tooltip'    => 'Not approved - click to approve',
        'no_results'            => 'No results found.',
        'actions'               => 'Actions',
        'selected'              => 'selected',
        'loading'               => 'Loading...',
        'clear_all_filters'     => 'Reset all filters',
        'sort_asc'              => 'Ascending',
        'sort_desc'             => 'Descending',
        'categories' => [
            'name'        => 'Category name',
            'documents'     => 'Documentos',
            'description' => 'Category description',
            'filter_by'   => 'Filter by name...',
            'no_results'  => 'No results found.',
            'actions'     => 'Actions',
        ],
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'notify_update' => "Avisar por correo a quienes ya recibieron este documento",
        'name'                          => 'Document name',
        'description'                   => 'Document description',
        'category'                      => 'Categorías',
        'buildings'                     => 'Buildings',
        'residents'                     => 'Residents',
        'visibility'                    => 'Document visibility',
        'select_document'               => 'Select document',
        'replace_document'              => 'Replace file',
        'remove_document'               => 'Remove file',
        'replace_existing_document'     => 'This file will replace the existing one.',
        'document'                      => 'Document',
        'document_info'                 => 'Information',
        'created'                       => 'Created on:',
        'status'                        => 'File status:',
        'missing'                       => 'Missing',
        'existing'                      => 'Present',
        'categories' => [
            'category_name'        => 'Name',
            'category_description' => 'Description',
        ],
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'        => 'Enter document name',
        'description' => 'Enter document description',
        'category'    => 'Select category',
        'visibility'  => 'Select document visibility',
        'buildings'   => 'Select buildings',
        'residents'   => 'Select residents',
        'categories'  => [
            'category_name'        => 'Category name',
            'category_description' => 'Category description',
        ],
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_documents_created'          => 'No document created in the archive yet.',
        'delete_document_title'         => 'Are you sure you want to delete this document?',
        'delete_document_description'   => 'This action cannot be undone. It will delete the document and all associated data.',
        'select_document_title'         => 'Drag your document here',
        'select_document_description'   => 'Or click to select it from your device.',
        'document_supported_types'      => 'Solo se admite el formato PDF.',
        'categories' => [
            'delete_category_title'       => 'Are you sure you want to delete this category?',
            'delete_category_description' => 'Esta acción no se puede deshacer. Los documentos no se tocan: una categoría que contiene alguno no se puede eliminar.',
        ],
    ],

    /* ------------------------------------------------------------------
     | Toast
     | ------------------------------------------------------------------ */
    'toast' => [
        'success_title'   => 'Success',
        'success_message' => 'Category created successfully.',
        'error_title'     => 'Error',
        'error_message'   => 'Unable to create the category. Please try again later.',
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    'stats' => [
        'total_storage_bytes'  => 'Archive space',
        'total_documents'      => 'Documents in the archive',
        'uploaded_this_month'  => 'Archived this month',
        'average_size_bytes'   => 'Average size in the archive',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'                => 'Public',
        'private'               => 'Private',
        'created_on'            => 'Created on',
        'sent_on_by'            => 'Sent :date by :name',
        'sent_on_by_category'   => 'Sent :date by :name in :category',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'notify_update' => "Envía un correo a quienes ya eran destinatarios para decirles que el documento ha cambiado. Déjala desactivada si estás corrigiendo una errata: quien se añada ahora lo recibirá igualmente, porque para él es nuevo. Mientras sea un borrador o esté pendiente de aprobación no se envía nada; cuando esté publicado y aprobado, lo recibirán todos los destinatarios. Cada correo llega solo a quien ha activado ese aviso.",
        'visibility' => 'Un documento en borrador o pendiente de aprobación no se muestra a los vecinos; una vez publicado y aprobado, lo ven los vecinos a los que va dirigido.',
        'category'   => 'Un documento puede estar en varias categorías, y se encuentra dentro de cada una. Selecciona al menos una, o crea una nueva.',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_document'       => 'Create document',
        'list_categories'    => 'Categories',
        'edit_document'      => 'Edit',
        'delete_document'    => 'Delete',
        'save_document'      => 'Save',
        'approve'            => 'Aprobar',
        'list_documents'     => 'List',
        'cancel'             => 'Cancel',
        'back'               => 'Back',
        'back_to_list'       => 'Back to list',
        'show_more'          => 'Show more',
        'show_less'          => 'Show less',
        'categories' => [
            'new_category'      => 'Create category',
            'list_documents'    => 'Documents',
            'save_category'     => 'Save',
            'edit_category'     => 'Edit',
            'delete_category'   => 'Delete',
            'back_to_documents' => 'Back to documents',
        ],
    ],

    /* ------------------------------------------------------------------
     | Default Categories
     | ------------------------------------------------------------------ */
    'categories' => [
        'bilanci'   => 'Budgets',
        'verbali'   => 'Minutes',
        'avvisi'    => 'Notices',
        'contratti' => 'Contracts',
    ],

    /* ------------------------------------------------------------------
     | User Dashboard (Frontend)
     | ------------------------------------------------------------------ */
    'user' => [
        'latest_documents_title'       => 'Latest uploaded documents',
        'latest_documents_description' => 'List of the latest documents in the archive.',
        'pdf_only'                     => 'Only PDF files are allowed.',
        'selected_file'                => 'Selected file',
        'private_document_label'       => 'Create private document',
        'private_document_title'       => 'Create private document',
        'private_document_description' => 'When this option is selected, the document will be private and visible only to administrators.',
    ],

    /* ------------------------------------------------------------------
     | User Document List
     | ------------------------------------------------------------------ */
    'user_list' => [
        'category_title'             => 'Documents: :category',
        'category_description'       => 'Management of digital documents related to this building category.',
        'search_placeholder'         => 'Search by title...',
        'loading'                    => 'Updating...',
        'load_error'                 => 'Loading error.',
        'try_again'                  => 'Try again',
        'no_results_title'           => 'No results found',
        'no_results_description'     => 'Try adjusting the search terms.',
        'empty_category_title'       => 'Empty category',
        'empty_category_description' => 'No documents have been uploaded to this category yet.',
        'clear_search'               => 'Clear search',
        'upload_document'            => 'Upload document',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Documents',
        'new'  => 'New document',
        'edit' => 'Edit document',
        'view' => 'Document details',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'storage_title'             => 'Centralized Archive',
        'storage_desc'              => 'Store invoices, contracts, and minutes in a single cloud space that is always accessible.',
        'organization_title'        => 'Quick Organization',
        'organization_desc'         => 'Use folders and tags to immediately find important documents during meetings.',
        'privacy_title'             => 'Privacy and Permissions',
        'privacy_desc'              => 'Manage who can view documents by setting public or private visibility levels.',
        'upload_title'              => 'Upload',
        'upload_desc'               => 'Attach the file and define a name and description to quickly identify it in the archive.',
        'category_title'            => 'Classification',
        'category_desc'             => 'Assign an organizational category and establish the document\'s visibility level.',
        'audience_title'            => 'Recipients',
        'audience_desc'             => 'Link the file to specific buildings and residents to make it visible only to interested parties.',
        'categories_org_title'      => 'Organization',
        'categories_org_desc'       => 'Use categories to create digital folders (e.g., "Invoices", "Minutes", "Contracts").',
        'categories_assoc_title'    => 'Association',
        'categories_assoc_desc'     => 'Every document you upload to the archive can be assigned to one of these categories.',
        'categories_search_title'   => 'Quick Search',
        'categories_search_desc'    => 'Filtering the archive by category allows you to instantly find files during meetings.',
    ],

    'categoria_bloccata' => [
        'titolo' => 'Esta categoría no se puede eliminar',
        'intro'  => '{1} Hay un documento que usa «:nome». Mientras sea así, eliminarla lo dejaría sin categoría.|[2,*] Hay :count documentos que usan «:nome». Mientras sea así, eliminarla los dejaría sin categoría.',
        'come'   => 'Abre un documento y quita esta categoría de su lista: cuando ya no la use nadie, la eliminación funciona.',
        'del_programma' => 'La usa el programa para los adjuntos de las facturas: se puede renombrar, pero tiene que quedarse.',
        'chiudi' => 'Entendido',
        'usata'  => '{0} Ninguno|{1} 1 documento|[2,*] :count documentos',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione (Coda 306): i documenti non hanno la privacy
     | ------------------------------------------------------------------ */
    'publication' => [
        'draft'     => 'Borrador',
        'published' => 'Publicado',
        'pending'   => 'Pendiente de aprobación',
        'needs_approval' => 'Está pendiente de aprobación: los vecinos lo verán cuando esté aprobado, con «Aprobar» arriba.',
        'waiting_approver' => 'Está pendiente de aprobación: elegir «Publicado» no basta para mostrarlo a los vecinos. Lo verán cuando lo apruebe quien aprueba los documentos.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count documento aprobado y publicado: el aviso sale como desde la tarjeta.|[2,*] :count documentos aprobados y publicados: los avisos salen como desde la tarjeta.',
        'gia_approvati' => '{1} :count ya lo estaba.|[2,*] :count ya lo estaban.',
        'categoria' => '{1} Categoría «:nome» añadida a :count documento.|[2,*] Categoría «:nome» añadida a :count documentos.',
        'gia_categoria' => '{1} :count ya la tenía.|[2,*] :count ya la tenían.',
        'spostati' => '{1} :count documento movido a «:nome».|[2,*] :count documentos movidos a «:nome».',
        'allegati_spostati' => '{1} :count adjunto movido a «:nome».|[2,*] :count adjuntos movidos a «:nome».',
        'gia_solo_li' => '{1} :count ya estaba solo ahí.|[2,*] :count ya estaban solo ahí.',
        'non_la_usava' => '{1} :count ya no la usaba.|[2,*] :count ya no la usaban.',
        'stessa_categoria' => 'Elige una categoría distinta de la que mueves.',
        'pubblicati' => '{1} :count documento publicado: la persona lo ve en su área reservada.|[2,*] :count documentos publicados: la persona los ve en su área reservada.',
        'gia_pubblicati' => '{1} :count ya lo estaba.|[2,*] :count ya lo estaban.',
        'nascosti' => '{1} :count documento ya no publicado: queda solo en el estudio.|[2,*] :count documentos ya no publicados: quedan solo en el estudio.',
        'gia_nascosti' => '{1} :count ya no lo estaba.|[2,*] :count ya no lo estaban.',
        'eliminati' => '{1} :count documento eliminado, con sus versiones anteriores.|[2,*] :count documentos eliminados, con sus versiones anteriores.',
        'nessuna' => 'Ningún documento cambiado.',
        'zip_vuoto' => 'Entre los documentos elegidos no hay ningún archivo para descargar.',
        'zip_nome' => 'documentos.zip',
        'rifiutate' => '{1} Para :count no: no tienes permiso.|[2,*] Para :count no: no tienes permiso.',
    ],
];
