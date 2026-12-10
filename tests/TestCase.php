<?php

namespace Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Eloquent caches the real column list of each model class (used to
        // decide mass-assignable keys) in a static property for the lifetime of
        // the PHP process. Several feature tests build partial schema fixtures
        // (for example a minimal `users` table), and that fixture's columns
        // must not poison every later test that mass-assigns a User.
        $property = new \ReflectionProperty(Model::class, 'guardableColumns');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }
}
