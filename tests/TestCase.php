<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against a real database.
     *
     * With the configuration cached (php artisan config:cache / optimize),
     * Laravel ignores phpunit.xml's testing settings, and RefreshDatabase
     * then migrates fresh whatever database the cache names: the local one,
     * or the live one if its credentials were the ones cached.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached() || ! $app->environment('testing')) {
            throw new \RuntimeException(
                'Tests stopped before touching any database: the configuration is cached, so they would '
                . 'run against the real one. Run "php artisan config:clear", then the tests again.'
            );
        }

        return $app;
    }
}
