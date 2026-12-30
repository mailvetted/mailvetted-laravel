<?php

declare(strict_types=1);

namespace Mailvetted\Laravel;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Mailvetted\Exception\InvalidRequestException;
use Mailvetted\Exception\MailvettedException;
use Mailvetted\Mailvetted;
use Psr\Log\LoggerInterface;

/** Verifies an address once and remembers the answer. Returns null when the API couldn't answer. */
final class EmailChecker
{
    /**
     * @param Closure(): Mailvetted $client
     * @param Closure(): array $config read on every check, so runtime config changes apply
     */
    public function __construct(
        private readonly Closure $client,
        private readonly Cache $cache,
        private readonly Closure $config,
        private readonly ?LoggerInterface $log = null,
    ) {
    }

    public function check(string $email): ?array
    {
        $email = trim($email);
        $key = 'mailvetted:' . hash('sha256', strtolower($email));
        $config = ($this->config)();
        $ttl = (int) ($config['cache_ttl'] ?? 0);
        if ($ttl > 0 && is_array($hit = $this->cache->get($key))) {
            return $hit;
        }
        try {
            $result = ($this->client)()->verify($email);
        } catch (InvalidRequestException $e) {
            // The API says it isn't an email address at all.
            $result = ['email' => $email, 'state' => 'undeliverable', 'reason' => 'invalid_format'];
        } catch (MailvettedException $e) {
            $this->log?->warning('Mailvetted check skipped: ' . $e->getMessage(), ['status' => $e->getStatus()]);
            if (!($config['fail_open'] ?? true)) {
                return ['email' => $email, 'state' => 'unknown', 'reason' => 'api_unavailable'];
            }
            return null;
        }
        // Don't cache "unknown": the server may answer next time.
        if ($ttl > 0 && ($result['state'] ?? '') !== 'unknown') {
            $this->cache->put($key, $result, $ttl);
        }
        return $result;
    }
}
