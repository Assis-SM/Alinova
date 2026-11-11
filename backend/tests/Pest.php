<?php

use Tests\TestCase;

/*
 * Feature tests run against the real PostgreSQL, with RLS active — never a
 * mocked tenant scope. Authorization and isolation assertions depend on the
 * database enforcing the policy, so an in-memory stand-in would prove nothing.
 */
pest()->extend(TestCase::class)->in('Feature');
