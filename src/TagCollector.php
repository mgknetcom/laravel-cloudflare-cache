<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

use Mgknetcom\CloudflareCache\Support\Normalizer;

/**
 * Cache tags collected during one request (bound as a scoped instance, so it starts empty for
 * every request and every queued job).
 */
class TagCollector
{
    /** @var list<string> */
    protected array $tags = [];

    /**
     * @param  iterable<mixed>  $tags
     */
    public function add(iterable $tags): void
    {
        $this->tags = Normalizer::tags([$this->tags, $tags]);
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->tags;
    }

    public function flush(): void
    {
        $this->tags = [];
    }
}
