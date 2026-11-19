<?php

use App\Integrations\Pixelforge\WebhookSignature;

beforeEach(fn () => $this->verifier = new WebhookSignature('whsec_abc', 300));

it('accepts a valid signature', function () {
    $sig = WebhookSignature::sign('{"a":1}', 1_700_000_000, 'whsec_abc');

    expect($this->verifier->isValid('{"a":1}', "t=1700000000,v1={$sig}", 1_700_000_010))->toBeTrue();
});

it('rejects a tampered body, wrong secret, stale timestamp or malformed header', function () {
    $sig = WebhookSignature::sign('{"a":1}', 1_700_000_000, 'whsec_abc');

    expect($this->verifier->isValid('{"a":2}', "t=1700000000,v1={$sig}", 1_700_000_010))->toBeFalse()
        ->and((new WebhookSignature('whsec_other'))->isValid('{"a":1}', "t=1700000000,v1={$sig}", 1_700_000_010))->toBeFalse()
        ->and($this->verifier->isValid('{"a":1}', "t=1700000000,v1={$sig}", 1_700_000_301))->toBeFalse()
        ->and($this->verifier->isValid('{"a":1}', "v1={$sig}", 1_700_000_000))->toBeFalse()
        ->and($this->verifier->isValid('{"a":1}', null))->toBeFalse();
});
