<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Testing;

use Mgknetcom\CloudflareCache\CloudflareCache;
use Mgknetcom\CloudflareCache\PendingPurge;
use Mgknetcom\CloudflareCache\PurgeResult;
use Mgknetcom\CloudflareCache\PurgeType;
use PHPUnit\Framework\Assert;

/**
 * Records purges instead of sending them. Input is still validated, so bad URLs or tags fail the test.
 * Queued purges are recorded at once (with "queued" set), without a queue or a job.
 */
class CloudflareCacheFake extends CloudflareCache
{
    /** @var list<array{type: PurgeType, items: list<string>, queued: bool}> */
    protected array $purges = [];

    public function enabled(): bool
    {
        return true;
    }

    public function queue(): PendingPurge
    {
        return new FakePendingPurge($this, $this->container);
    }

    /**
     * @param  list<string>  $items
     */
    public function record(PurgeType $type, array $items, bool $queued): void
    {
        $this->purges[] = ['type' => $type, 'items' => $items, 'queued' => $queued];
    }

    /**
     * @return list<array{type: PurgeType, items: list<string>, queued: bool}>
     */
    public function purges(): array
    {
        return $this->purges;
    }

    public function assertPurgedEverything(): void
    {
        Assert::assertNotEmpty(
            array_filter($this->purges, fn (array $p): bool => $p['type'] === PurgeType::Everything),
            'Expected a purge of everything, but there was none.',
        );
    }

    /**
     * @param  iterable<mixed>|string  $urls
     */
    public function assertPurgedUrls(iterable|string $urls): void
    {
        $this->assertPurged(PurgeType::Urls, $urls);
    }

    /**
     * @param  iterable<mixed>|string  $tags
     */
    public function assertPurgedTags(iterable|string $tags): void
    {
        $this->assertPurged(PurgeType::Tags, $tags);
    }

    /**
     * @param  iterable<mixed>|string  $hosts
     */
    public function assertPurgedHosts(iterable|string $hosts): void
    {
        $this->assertPurged(PurgeType::Hosts, $hosts);
    }

    /**
     * @param  iterable<mixed>|string  $prefixes
     */
    public function assertPurgedPrefixes(iterable|string $prefixes): void
    {
        $this->assertPurged(PurgeType::Prefixes, $prefixes);
    }

    public function assertNothingPurged(): void
    {
        Assert::assertSame([], $this->purges, 'Expected no purges, but '.count($this->purges).' were recorded.');
    }

    /**
     * Every given value must be among the purged ones of that type (in any purge call).
     *
     * @param  iterable<mixed>|string  $expected
     */
    public function assertPurged(PurgeType $type, iterable|string $expected): void
    {
        $expected = $this->normalize($type, $expected);
        $purged = [];

        foreach ($this->purges as $purge) {
            if ($purge['type'] === $type) {
                array_push($purged, ...$purge['items']);
            }
        }

        $missing = $type === PurgeType::Tags
            ? array_udiff($expected, $purged, 'strcasecmp')
            : array_diff($expected, $purged);

        Assert::assertSame([], array_values($missing), 'These '.$type->label().' were not purged: '.implode(', ', $missing));
    }

    protected function send(PurgeType $type, array $items): PurgeResult
    {
        $this->record($type, $items, queued: false);

        return new PurgeResult($type, $items, ok: true, skipped: false, ids: ['fake-'.count($this->purges)], requests: 0);
    }
}
