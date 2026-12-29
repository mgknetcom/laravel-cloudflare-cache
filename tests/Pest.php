<?php

use Illuminate\Support\Facades\Http;
use Mgknetcom\CloudflareCache\Tests\TestCase;

uses(TestCase::class)->in('Unit', 'Feature');
uses()->group('arch')->in('Arch');

const PURGE_URL = 'https://api.cloudflare.com/client/v4/zones/'.TestCase::ZONE.'/purge_cache';

/**
 * A successful Cloudflare purge answer.
 */
function cloudflareOk(string $id = 'purge-1'): mixed
{
    return Http::response(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => $id]]);
}

/**
 * A Cloudflare error answer.
 *
 * @param  list<array{code: int, message: string}>  $errors
 */
function cloudflareError(array $errors, int $status = 400): mixed
{
    return Http::response(['success' => false, 'errors' => $errors, 'messages' => [], 'result' => null], $status);
}

/**
 * @return list<array<string, mixed>>
 */
function sentBodies(): array
{
    return Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->values()->all();
}
