<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_communication'                => "The new communication has been created successfully.",
    'success_schedule_communication'              => "Communication scheduled for :date at :time.",
    'success_create_communication_in_moderation'  => "The new communication has been created successfully, but it requires to be approved by administrator.",
    'error_create_communication'                  => "An error occurred while creating the new communication.",
    'success_update_communication'                => "The communication has been updated successfully.",
    'error_update_communication'                  => "An error occurred while updating the communication.",
    'success_delete_communication'                => "The communication has been deleted successfully.",
    'error_delete_communication'                  => "An error occurred while deleting the communication.",
    'success_approve_communication'               => "The communication has been approved successfully.",
    'success_disapprove_communication'            => "The communication has been disapproved successfully.",
    'error_approve_communication'                 => "An error occurred while approving the communication.",
    'error_notify_new_communication'              => "The communication was created, but there was an error sending the notification.",
    'error_notify_updated_communication'          => "The communication was updated, but an error occurred while sending the notification.",
    'error_notify_approved_communication'         => "The communication was approved, but there was an error sending the notification.",
    
    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_communications_head'          => "List of communications",
        'list_communications_title'         => "List of communications",
        'list_communications_description'   => "Below is the table with the list of all communications saved on the bulletin board",
        'new_communication_head'            => "Create new communication",
        'new_communication_title'           => "Create new communication",
        'new_communication_description'     => "Fill out the form below to submit a new communication to the bulletin board",
        'edit_communication_head'           => "Edit communication",
        'edit_communication_title'          => "Edit communication",
        'edit_communication_description'    => "Modify the details of the communication on the bulletin board",
        'view_communication_head'           => "View communication",
        'view_communication_title'          => "Communication details",
        'view_communication_description'    => "View the content and delivery information of the message.",
        'widget_communications_title'       => "Recent communications recorded",
        'widget_communications_description' => "Overview of the most recent communications",
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Communication content",
        'content_desc'     => "Main details of the message.",
        'recipients_title' => "Recipients",
        'recipients_desc'  => "Select the buildings and residents to send the communication to.",
        'settings_title'   => "Publishing settings",
        'settings_desc'    => "Manage the status, priority, and permissions of the communication.",
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_communication_title'       => "Are you sure you want to delete this communication?",
        'delete_communication_description' => "This action cannot be undone. It will permanently delete the communication from the system.",
        'no_communications'                => "No communications",
        'no_communications_created'        => "No communications have been created yet",
        'no_view_permission'               => "You do not have permission to view communications!",
        'no_communications_found'          => "No communications found.",
        'change_search_criteria'           => "Please change the search criteria and try again.",
        'cancel_search'                    => "Cancel search",
        'loading_error'                    => "An error occurred while loading the communications. Please try again later.",
        'loading'                          => "Loading...",
        'try_again'                        => "Try again",
    ],

    /* ------------------------------------------------------------------
     | Table 
     | ------------------------------------------------------------------ */
    // P8 della Fase 1-bis della beta.12: lo scudo dell'approvazione nell'elenco chiede conferma dove il clic ha conseguenze.
    'shield' => [
        'unschedule_title' => 'Remove the approval?',
        'unschedule_description' => 'The communication is scheduled for :date at :time. Removing the approval also removes the date: it will not go out, and it will wait for approval. If you approve it again, it goes out at once.',
        'unschedule_confirm' => 'Remove the approval',
        'publish_title' => 'Approve and publish now?',
        'publish_description' => 'The communication goes out at once: the recipients see it in the portal.',
        'publish_emails' => 'The notice emails go to the recipients who receive them.',
        'publish_confirm' => 'Approve and publish',
    ],
    'table' => [
        'priority'           => 'Priority',
        'status'             => 'Status',
        'filter_by_title'    => 'Filter by title...',
        'title'              => 'Title',
        'buildings'          => 'Buildings',
        'residents'          => 'Residents',
        'visibility'         => 'Visibility',
        'selected'           => 'Selected',
        'loading'            => 'Loading...',
        'no_results'         => 'No results found.',
        'clear_all_filters'  => 'Reset all filters',
        'sort_asc'           => 'Ascending',
        'sort_desc'          => 'Descending',
        'approved_tooltip'   => 'Approved - click to remove approval',
        'unapproved_tooltip' => 'Not approved - click to approve',
        'actions'            => 'Actions',
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    'stats' => [
        'low_priority'    => "Low priority",
        'medium_priority' => "Medium priority",
        'high_priority'   => "High priority",
        'urgent_priority' => "Urgent priority",
        'open_tickets'    => "Open tickets",
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'subject'           => 'Communication subject',
        'description'       => 'Communication description',
        'visibility'        => 'Communication visibility',
        'priority'          => 'Communication priority',
        'buildings'         => 'Buildings',
        'residents'         => 'Residents',
        'comments'          => 'Allow comments',
        'commenti_moderati' => 'Moderate comments',
        'ask_acknowledgement' => 'Request acknowledgment',
        'featured'          => 'Featured communication',
        'notify_update'     => 'Email the people who already received this communication',
        'private'           => 'Create as private communication',
        'administrator'     => 'Administrator',
        'none'              => 'None',
        'published'         => 'Published on board',
        'draft_hidden'      => 'Draft / Hidden',
        'interactions'      => 'Interactions',
        'comments_enabled'  => 'Comments enabled',
        'comments_disabled' => 'Comments disabled',
        // La scheda: il testo lungo, le interazioni e i destinatari (decisione 467).
        'read_more'         => 'Read more',
        'read_less'         => 'Read less',
        'in_evidenza'       => 'Featured',
        'recipients'        => 'Recipients',
        'destinatari_condomini' => '{1} :count condominium|[2,*] :count condominiums',
        'destinatari_persone'   => '{1} :count person|[2,*] :count people',
        'destinatari_privata'   => 'Private, with the office',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'subject'      => 'Enter the communication subject',
        'description'  => 'Enter the communication description',
        'visibility'   => 'Select communication visibility',
        'priority'     => 'Select communication priority',
        'buildings'    => 'Select buildings',
        'residents'    => 'Select residents',
    ],

    /* ------------------------------------------------------------------
     | Priority
     | ------------------------------------------------------------------ */
    'priority' => [
        'low'    => 'Low',
        'medium' => 'Medium',
        'high'   => 'High',
        'urgent' => 'Urgent',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'     => 'Public',
        'private'    => 'Private',
        'created_on' => 'Created on',
        'sent_on_by' => 'Sent :date by :name',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_communication'         => 'Create new',
        'edit_communication'        => 'Edit',
        'delete_communication'      => 'Delete',
        'save_communication'        => 'Save',
        'save'                      => 'Save',
        'list_communications'       => 'List',
        'show_more'                 => 'Show more',
        'show_less'                 => 'Show less',
        'view_all_communications'   => 'View all',
        'cancel'                    => 'Cancel',
        'back'                      => 'Back',
        'back_to_list'              => 'Back to list',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'visibility'  => 'A draft, or a communication awaiting approval, is not shown to residents; once published and approved, the residents it is addressed to can see it.',
        'priority'    => 'The priority level may affect the visibility or urgency on the bulletin board.',
        'comments'    => 'When this option is selected, comments will be enabled for this communication.',
        'commenti_moderati' => 'Comments written by recipients await the management office\'s approval before becoming visible.',
        'ask_acknowledgement' => 'Below the communication the resident will find the button "I confirm I have read", and in the details you see who confirmed and who did not. Has no legal value.',
        'ask_acknowledgement_email' => 'When you save, the «Communication to confirm» email goes to those who can already see it and have not confirmed yet. Anyone who turned that notice off does not receive it.',
        'featured'    => 'Featured communications are highlighted on the bulletin board to draw more attention.',
        'notify_update' => "Sends an email to those who were already recipients, telling them the communication has changed. Leave it off if you are fixing a typo: anyone added to the audience now receives it anyway, because for them it is new. While it is a draft or awaiting approval nothing is sent; once it is published and approved, all recipients receive it. Each email only reaches those who turned that notice on.",
        'private'     => 'Private communications can only be viewed by administrators and you.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Communications',
        'new'  => 'New communication',
        'edit' => 'Edit communication',
        'view' => 'Communication details',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'board_title'       => 'Centralized board',
        'board_desc'        => 'Keep track of all published communications and keep the history organized by priority and status.',
        'target_title'      => 'Segmentation',
        'target_desc'       => 'Define target buildings and residents to ensure every communication reaches the right audience.',
        'delivery_title'    => 'Delivery and approval',
        'delivery_desc'     => 'Control the approval and publishing flow to keep communication consistent and secure.',
        'message_title'     => 'Drafting the Message',
        'message_desc'      => 'Draft the communication content by defining a clear subject and comprehensive explanatory text. Ensure the information is structured for maximum readability.',
        'audience_title'    => 'Selecting the Audience',
        'audience_desc'     => 'Accurately identify the target of your communication. You can send the message to entire buildings or filter specific residents for targeted and strictly confidential communications.',
        'priority_title'    => 'Settings and Priority',
        'priority_desc'     => 'Configure the message urgency level, decide whether to pin the announcement on the board, and manage interaction permissions by enabling or disabling comments.',
        'tracking_title'    => 'Readings',
        'tracking_desc'     => 'For each communication see who confirmed acknowledgment and, if enabled in general settings, who opened it in the portal.',
        'history_title'     => 'Complete History',
        'history_desc'      => 'Browse the archive of all past communications along with their attachments and comments.',
        'visibility_title'  => 'Visibility',
        'visibility_desc'   => 'Check the publishing status and who the message is intended for.',
        'read_title'        => 'Reading',
        'read_desc'         => 'View the details and the full content of the sent communication.',
        'urgency_title'     => 'Urgency',
        'urgency_desc'      => 'The priority level indicates how quickly it needs to be acknowledged.',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Coda 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'Awaiting approval',
        'draft'     => 'Draft',
        'published' => 'Published',
        'scheduled' => 'Scheduled',
        'needs_approval' => 'It is awaiting approval: choosing «Published» is not enough to show it to residents. They will see it once it is approved, with the shield next to the title in the list of communications.',
        'waiting_approver' => 'It is awaiting approval: choosing «Published» is not enough to show it to residents. They will see it once it is approved by whoever approves communications.',
    ],

    'scheduling' => [
        'field_label'        => 'Publication date and time',
        'timezone_hint'      => ':timezone time.',
        'scheduler_down'     => 'The scheduler does not appear to be active: the communication will be published when it restarts. Check cron settings.',
        'scheduled_for'      => 'Scheduled for :date at :time',
        'date_required'      => 'Choose the publication date and time.',
        'must_be_future'     => 'The publication date must be in the future.',
        'not_with_published' => 'A communication published immediately does not have a scheduled publication date.',
        'not_allowed'        => 'You do not have permission to schedule the publication.',
        'needs_approval'     => 'A communication pending approval cannot be scheduled: it must be approved first.',
    ],

    'privacy' => [
        'private'      => 'Private',
        'private_hint' => 'Visible only to the author, the linked people and the administrator',
        'recipients_required' => 'A private communication must stay addressed to at least one recipient: without recipients only the person who wrote it, and the administrator, could see it.',
    ],
    'settings' => [
        'comments_title'              => 'Comment settings',
        'comments_dialog_description' => 'Configure comments for this communication.',
        'can_comment'                 => 'Allow comments',
        'commenti_moderati'           => 'Moderate comments',
    ],
    'readings' => [
        'title'                       => 'Readings',
        'no_legal_value'              => 'This is internal information for the office: it has no legal value.',
        'how_to_enable'               => 'Nothing is recorded for this communication. To know who read it, request acknowledgment by editing it, or turn on "Record when a communication is opened in the portal" in general settings.',
        'summary_opened'              => 'Opened by :count of :total',
        'summary_acknowledged'        => 'Acknowledged by :count of :total',
        'summary_no_access'           => 'No portal access: :count',
        'status_no_access'            => 'No portal access',
        'status_not_opened'           => 'Not opened',
        'status_not_acknowledged'     => 'Not confirmed',
        'status_opened'               => 'Opened on :date at :time',
        'status_acknowledged'         => 'Acknowledged on :date at :time',
        'filter_missing'              => 'Missing',
        'nobody_missing'              => 'Nobody is missing.',
        'no_recipients'               => 'No recipients: readings are counted once the communication is published.',
        'tracking_off_note'           => 'Recording of openings is disabled: here are those recorded previously.',
        'page'                        => 'Page :page of :pages',
        'previous'                    => 'Previous',
        'next'                        => 'Next',
        'list_opened'                 => 'Openings: :count',
        'list_acknowledged'           => 'Acknowledgments: :count',
        'portal_opened'               => 'The office can see that you opened this communication on :date at :time.',
        'confirm_hint'                => 'The office asks to confirm that you have read this communication.',
        'confirm_button'              => 'I confirm I have read',
        'confirmed_on'                => 'You confirmed acknowledgment on :date at :time.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvate' => '{1} :count communication approved and published: the notice emails go out as from the card.|[2,*] :count communications approved and published: the notice emails go out as from the card.',
        'gia_approvate' => '{1} :count already was.|[2,*] :count already were.',
        'in_evidenza' => '{1} :count communication featured.|[2,*] :count communications featured.',
        'tolte_evidenza' => '{1} :count communication no longer featured.|[2,*] :count communications no longer featured.',
        'eliminate' => '{1} :count communication deleted.|[2,*] :count communications deleted.',
        'nessuna' => 'No communication changed.',
        'rifiutate' => '{1} Not for :count: you do not have permission.|[2,*] Not for :count: you do not have permission.',
    ],
];
