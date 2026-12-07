<?php

namespace App\Support\Layouts\Free;

/**
 * Closed catalog of the data a free layout can print: only what the existing documents
 * already show. A field that a document type does not have prints nothing.
 */
enum FreeField: string
{
    case IssuerName = 'issuer_name';
    case IssuerActivity = 'issuer_activity';
    case IssuerContact = 'issuer_contact';
    case IssuerLegal = 'issuer_legal';
    case DocumentTitle = 'document_title';
    case DocumentType = 'document_type';
    case DocumentNumber = 'document_number';
    case DocumentDate = 'document_date';
    case DocumentDue = 'document_due';
    case DocumentReference = 'document_reference';
    case DocumentSubject = 'document_subject';
    case ClientName = 'client_name';
    case ClientAddress = 'client_address';
    case ClientIds = 'client_ids';
    case ClientAttention = 'client_attention';
    case LegalMentions = 'legal_mentions';
    case PaymentTerms = 'payment_terms';
    case PaymentBank = 'payment_bank';
    case CreditScope = 'credit_scope';
    case CreditReason = 'credit_reason';

    /**
     * Fields every design must print: the number and the legal mentions.
     *
     * @return list<self>
     */
    public static function requiredFields(): array
    {
        return [self::DocumentNumber, self::LegalMentions];
    }

    public function group(): string
    {
        return match ($this) {
            self::IssuerName, self::IssuerActivity, self::IssuerContact, self::IssuerLegal => 'issuer',
            self::DocumentTitle, self::DocumentType, self::DocumentNumber, self::DocumentDate,
            self::DocumentDue, self::DocumentReference, self::DocumentSubject => 'document',
            self::ClientName, self::ClientAddress, self::ClientIds, self::ClientAttention => 'client',
            self::LegalMentions => 'amounts',
            self::PaymentTerms, self::PaymentBank => 'payment',
            self::CreditScope, self::CreditReason => 'credit_note',
        };
    }

    public function getLabel(): string
    {
        return __('layouts.free.fields.'.$this->value);
    }
}
