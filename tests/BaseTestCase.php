<?php

namespace Noiiolelo\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Base test case with shared configuration for all Noiiolelo tests
 */
abstract class BaseTestCase extends TestCase
{
    /**
     * List of valid provider names to test
     * Modify this array to add, change, or remove provider names in one place
     */
    protected static array $validProviders = [
        'MySQL',
        'Elasticsearch',
        'Postgres'
    ];

    /**
     * Fast runs are set by tests/run-tests.sh. They keep the cheap MySQL
     * coverage and skip the live Elasticsearch/Postgres round-trips.
     */
    public static function isFastMode(): bool
    {
        return getenv('NOIIOLELO_TEST_FAST') === '1';
    }

    /**
     * Providers used by data providers and provider-parity assertions.
     */
    public static function testProviders(): array
    {
        return self::isFastMode() ? ['MySQL'] : self::$validProviders;
    }

    /**
     * Get the list of valid provider names
     */
    protected function getValidProviders(): array
    {
        return self::testProviders();
    }

    /**
     * Get the default provider name (first in list)
     */
    protected function getDefaultProvider(): string
    {
        return self::testProviders()[0];
    }

    /**
     * Check if a provider name is valid
     */
    protected function isValidProvider(string $provider): bool
    {
        return in_array($provider, self::testProviders());
    }

    /**
     * Skip the current test unless the provider's backend is reachable.
     *
     * For tests that do not go through getTestProvider() (direct client
     * construction, HTTP endpoint tests, ...): reports "Provider X was not
     * available" in the skip message so reports state the outage plainly.
     */
    protected function skipIfProviderUnavailable(string $provider): void
    {
        require_once __DIR__ . '/../lib/provider.php';
        if (!isProviderAvailable($provider)) {
            $this->markTestSkipped("Provider $provider was not available");
        }
    }
}
