<?php

namespace Noiiolelo\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Base test case with shared configuration for all Noiiolelo tests
 */
abstract class BaseTestCase extends TestCase
{
    /**
     * Shared diagnose.sh treats skips marked with this prefix as expected and
     * skips the LLM diagnostic run when nothing else needs attention.
     */
    private const EXPECTED_SKIP = 'EXPECTED_SKIP:';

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
     *
     * Named without a `test` prefix so PHPUnit does not discover this helper
     * as a test method on every subclass.
     */
    public static function activeProviders(): array
    {
        return self::isFastMode() ? ['MySQL'] : self::$validProviders;
    }

    /**
     * Get the list of valid provider names
     */
    protected function getValidProviders(): array
    {
        return self::activeProviders();
    }

    /**
     * Get the default provider name (first in list)
     */
    protected function getDefaultProvider(): string
    {
        return self::activeProviders()[0];
    }

    /**
     * Check if a provider name is valid
     */
    protected function isValidProvider(string $provider): bool
    {
        return in_array($provider, self::activeProviders(), true);
    }

    /**
     * Skip a provider-specific test unless this run exercises that provider.
     *
     * Fast mode narrows activeProviders() to MySQL; say so plainly in the skip
     * message rather than implying the provider was removed from the valid
     * provider list.
     */
    protected function skipUnlessProviderTested(string $provider): void
    {
        if ($this->isValidProvider($provider)) {
            return;
        }
        if (self::isFastMode() && in_array($provider, self::$validProviders, true)) {
            $this->markTestSkipped(
                self::EXPECTED_SKIP . " $provider tests are excluded in fast mode; run ./tests/run-tests.sh --full to include them"
            );
        }
        $this->markTestSkipped("$provider provider not in valid provider list");
    }

    /**
     * Skip a multi-provider test unless this run exercises enough providers.
     *
     * Returns the active provider list for the caller to use.
     */
    protected function skipUnlessMultipleProvidersTested(int $minimum = 2): array
    {
        $providers = self::activeProviders();
        if (count($providers) < $minimum) {
            $this->markTestSkipped(self::isFastMode()
                ? self::EXPECTED_SKIP . " This test needs at least $minimum providers; excluded in fast mode (run ./tests/run-tests.sh --full)"
                : "Need at least $minimum providers for this test");
        }
        return $providers;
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
