<?php

use App\Models\DunningDraft;

it('does not allow mass assignment of the status or the sent date', function () {
    $draft = new DunningDraft;

    expect($draft->isFillable('status'))->toBeFalse()
        ->and($draft->isFillable('sent_at'))->toBeFalse()
        ->and($draft->isFillable('subject'))->toBeTrue();
});
