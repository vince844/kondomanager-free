<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_document'        => 'The new document was created successfully.',
    // The document uploaded from the portal that waits for the office (19/12/2026): whoever uploaded it finds it marked «Awaiting approval», nobody else does.
    'success_create_document_in_moderation' => 'The document has been uploaded and is waiting for the office\'s approval: until then only you can see it, marked «Waiting for the office».',
    'success_update_document_in_moderation' => 'The document has been updated and is waiting for the office\'s approval: until then only the person who uploaded it can see it, marked «Waiting for the office».',
    'error_create_document'          => 'An error occurred while creating the document.',
    'no_file_uploaded'               => 'No file uploaded. Please try again.',
    'file_not_found'                 => 'No file found on the server.',
    'success_delete_document'        => 'The document was deleted successfully.',
    'success_update_document'        => 'The document was updated successfully.',
    'error_update_document'          => 'An error occurred while updating the document.',
    'error_delete_document'          => 'An error occurred while deleting the document.',
    'error_downloading_document'     => 'An error occurred while downloading the document.',
    'success_approve_document'       => 'The document was approved successfully.',
    'success_unapprove_document'     => 'The approval has been removed: the document no longer shows in the portal and is back among those «To approve».',
    'error_approve_document'         => 'An error occurred while approving the document.',
    'error_notify_new_document'      => 'The document was created, but an error occurred sending the notification.',
    'error_notify_approved_document' => 'The document was approved, but an error occurred sending the notification.',
    'error_notify_updated_document' => "The document was updated, but an error occurred while sending the notification.",
    'category_has_documents'         => 'The category was not deleted: there are documents using it. Remove it from those documents and try again.',
    'category_of_the_program'        => 'This category cannot be deleted: the program uses it for invoice attachments. It can be renamed.',
    'success_delete_versions'        => '{1} Previous version deleted: its file has been removed from the disk.|[2,*] :n previous versions deleted: their files have been removed from the disk.',
    'error_delete_versions'          => 'The previous versions were not deleted: an error occurred. Please try again.',
    'no_versions_to_delete'          => 'The document has no previous versions to delete.',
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
        'no_category'                   => 'no category',
        'date'                          => 'Date',
        'buildings'             => 'Buildings',
        'buildings_desc'                => 'The buildings this document is linked to. Open a record to see its details.',
        'residents'             => 'Residents',
        'residents_desc'                => 'The people this document is shared with. Open a record to see their contact details.',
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
            'documents'     => 'Documents',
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
        'notify_update' => "Email the people who already received this document",
        'name'                          => 'Document name',
        'description'                   => 'Document description',
        'category'                      => 'Categories',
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
        'document_supported_types'      => 'Only the PDF format is allowed.',
        'categories' => [
            'delete_category_title'       => 'Are you sure you want to delete this category?',
            'delete_category_description' => 'This action cannot be undone. Documents are not touched: a category that holds any cannot be deleted.',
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
        'notify_update' => "Sends an email to those who were already recipients, telling them the document has changed. Leave it off if you are fixing a typo: anyone added now receives it anyway, because for them it is new. While it is a draft or awaiting approval nothing is sent; once it is published and approved, all recipients receive it. Each email only reaches those who turned that notice on.",
        'visibility' => 'A draft document, or one awaiting approval, is not shown to residents; once published and approved, the residents it is addressed to can see it.',
        'category'   => 'A document can belong to several categories, and it is found inside each of them. Select at least one, or create a new one.',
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
        'approve'            => 'Approve',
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
        'titolo' => 'This category cannot be deleted',
        'intro'  => '{1} One document is using «:nome». While that is the case, deleting it would leave that document without a category.|[2,*] :count documents are using «:nome». While that is the case, deleting it would leave them without a category.',
        'come'   => 'Open a document and remove this category from its list: once nobody uses it, deletion works.',
        'del_programma' => 'The program uses it for invoice attachments: it can be renamed, but it has to stay.',
        'chiudi' => 'Got it',
        'usata'  => '{0} None|{1} 1 document|[2,*] :count documents',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione (Coda 306): i documenti non hanno la privacy
     | ------------------------------------------------------------------ */
    'publication' => [
        'draft'     => 'Draft',
        'published' => 'Published',
        'pending'   => 'Awaiting approval',
        'needs_approval' => 'It is awaiting approval: residents will see it once approved, with «Approve» at the top.',
        'waiting_approver' => 'It is awaiting approval: choosing «Published» is not enough to show it to residents. They will see it once it is approved by whoever approves documents.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count document approved and published: the notice goes out as from the card.|[2,*] :count documents approved and published: the notices go out as from the card.',
        'gia_approvati' => '{1} :count already was.|[2,*] :count already were.',
        'categoria' => '{1} Category «:nome» added to :count document.|[2,*] Category «:nome» added to :count documents.',
        'gia_categoria' => '{1} :count already had it.|[2,*] :count already had it.',
        'spostati' => '{1} :count document moved to «:nome».|[2,*] :count documents moved to «:nome».',
        'allegati_spostati' => '{1} :count attachment moved to «:nome».|[2,*] :count attachments moved to «:nome».',
        'gia_solo_li' => '{1} :count was already only there.|[2,*] :count were already only there.',
        'non_la_usava' => '{1} :count no longer used it.|[2,*] :count no longer used it.',
        'stessa_categoria' => 'Choose a category other than the one you are moving from.',
        'pubblicati' => '{1} :count document published: the person sees it in their private area.|[2,*] :count documents published: the person sees them in their private area.',
        'gia_pubblicati' => '{1} :count already was.|[2,*] :count already were.',
        'nascosti' => '{1} :count document no longer published: it stays with the office.|[2,*] :count documents no longer published: they stay with the office.',
        'gia_nascosti' => '{1} :count already was not.|[2,*] :count already were not.',
        'eliminati' => '{1} :count document deleted, with its previous versions.|[2,*] :count documents deleted, with their previous versions.',
        'nessuna' => 'No document changed.',
        'zip_vuoto' => 'There is no file to download among the selected documents.',
        'zip_nome' => 'documents.zip',
        'rifiutate' => '{1} Not for :count: you do not have permission.|[2,*] Not for :count: you do not have permission.',
    ],
];
