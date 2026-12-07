<?php

return [
    'model_label' => 'contract',
    'plural_model_label' => 'contracts',
    'actions' => [
        'document' => 'Document',
        'signed_version' => 'Signed version',
        'save' => 'Save',
    ],
    'notifications' => [
        'issued' => ':label issued',
        'signed' => ':label signed',
        'cancelled' => ':label cancelled',
        'not_created' => 'Contract not created',
    ],
    'issue' => [
        'label' => 'Issue',
        'description' => 'The number is assigned permanently. The contract can no longer be edited or deleted.',
    ],
    'upload_signed' => [
        'label' => 'Upload signed version',
        'file' => 'Signed contract (scan)',
        'helper' => 'PDF, PNG or JPG, 10 MB max. The contract will be read-only.',
    ],
    'fields' => [
        'document' => 'Document',
        'signature_date' => 'Signature date',
        'reason' => 'Reason',
        'type' => 'Type',
        'company' => 'Company',
        'contact' => 'Attention of',
        'linked_quote' => 'Linked quote',
        'parent' => 'Parent contract',
        'title' => 'Title',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'amount' => 'Amount',
        'number' => 'Number',
        'status' => 'Status',
        'starts_on' => 'Start',
        'ends_on' => 'End',
        'issued_on' => 'Issued on',
        'signed_on' => 'Signed on',
        'cancellation_reason' => 'Cancellation reason',
        'draft' => 'Draft',
    ],
    'cancel' => [
        'label' => 'Cancel the contract',
        'description' => 'The contract remains viewable and its number stays assigned.',
    ],
    'sections' => [
        'document' => 'Contract document',
        'contract' => 'Contract',
    ],
    'form' => [
        'document_helper' => 'The contract you wrote (or received from the client), as a PDF. Folio numbers it when it is issued, links it to the client and keeps the signed version.',
        'quote_helper' => 'Takes over the subject and amount; feeds the quote variables in the template.',
        'parent_helper' => 'Only an issued or signed contract can receive an amendment; the amendment number is derived from it.',
        'title_helper' => 'Defaults to the template name.',
    ],
    'infolist' => [
        'document_missing' => 'Not attached yet',
        'document_attached' => 'Attached ("Document" button to download it)',
        'draft_number' => 'Draft (number assigned on issue)',
    ],
    'table' => [
        'empty_heading' => 'No contracts',
        'empty_description' => 'A contract is created from an accepted quote or directly here.',
    ],
    'relation_title' => 'Contracts',
];
