<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The compiled panel theme (public/build) is not needed to test behaviour.
        $this->withoutVite();

        // A restore or a data reset deletes the API seal file: never the one of this instance.
        config(['folio.api.seal_path' => storage_path('framework/testing/api-seal-'.getmypid().'-'.uniqid().'.json')]);
    }
}
