<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Testing;

use Mgknetcom\CloudflareCache\PendingPurge;
use Mgknetcom\CloudflareCache\PurgeType;

/**
 * @internal used by CloudflareCacheFake
 */
class FakePendingPurge extends PendingPurge
{
    public function dispatch(PurgeType $type, iterable|string $items): bool
    {
        $items = $this->cache->normalize($type, $items);

        if ($type !== PurgeType::Everything && $items === []) {
            return false;
        }

        if ($this->cache instanceof CloudflareCacheFake) {
            $this->cache->record($type, $items, queued: true);
        }

        return true;
    }
}
