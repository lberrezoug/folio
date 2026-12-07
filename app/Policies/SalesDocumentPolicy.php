<?php

namespace App\Policies;

use App\Enums\Area;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Models\SalesDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A quote can be edited as long as it is not accepted, refused or expired;
 * only a draft (without a number) can be deleted.
 */
class SalesDocumentPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Sales;
    }

    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model)
            && $model instanceof SalesDocument
            && ! $model->isLocked();
    }

    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model)
            && $model instanceof SalesDocument
            && $model->number === null
            && ! $model->hasProposals();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    /**
     * Presentation only: allowed even once the document is locked.
     */
    public function chooseLayout(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area());
    }

    public function issue(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area()) && $document->status === SalesDocumentStatus::Draft;
    }

    /**
     * Sending by e-mail: a draft is issued along the way.
     */
    public function send(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area()) && in_array($document->status, [SalesDocumentStatus::Draft, SalesDocumentStatus::Sent], true);
    }

    public function refuse(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area())
            && $document->type === SalesDocumentType::Quote
            && $document->status === SalesDocumentStatus::Sent;
    }

    /**
     * Upload of the signed quote, also possible after expiry (late signature).
     */
    public function accept(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area())
            && $document->type === SalesDocumentType::Quote
            && in_array($document->status, [SalesDocumentStatus::Sent, SalesDocumentStatus::Expired], true);
    }

    public function createProforma(User $user, SalesDocument $document): bool
    {
        return $user->canWrite($this->area())
            && $document->type === SalesDocumentType::Quote
            && $document->status === SalesDocumentStatus::Accepted;
    }

    /**
     * An invoice comes out of an accepted quote: the user needs the rights on accounting as well.
     */
    public function createDepositInvoice(User $user, SalesDocument $document): bool
    {
        return $this->createProforma($user, $document) && $user->canWrite(Area::Accounting);
    }

    public function createBalanceInvoice(User $user, SalesDocument $document): bool
    {
        return $this->createDepositInvoice($user, $document);
    }
}
