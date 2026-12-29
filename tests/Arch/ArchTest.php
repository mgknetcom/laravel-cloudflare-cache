<?php

use Mgknetcom\CloudflareCache\CloudflareClient;

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'var_export', 'die', 'exit', 'error_log'])
    ->not->toBeUsed();

arch('every file declares strict types')
    ->expect('Mgknetcom\CloudflareCache')
    ->toUseStrictTypes();

arch('HTTP goes through the Laravel client, never Guzzle or curl directly')
    ->expect('Mgknetcom\CloudflareCache')
    ->not->toUse(['GuzzleHttp', 'curl_init', 'curl_exec', 'file_get_contents', 'fsockopen']);

arch('only the queued job logs, and only its final failure')
    ->expect('Illuminate\Support\Facades\Log')
    ->toOnlyBeUsedIn('Mgknetcom\CloudflareCache\Jobs');

arch('only the client talks HTTP')
    ->expect('Illuminate\Http\Client')
    ->toOnlyBeUsedIn([CloudflareClient::class]);

arch('the result object is final and readonly')
    ->expect('Mgknetcom\CloudflareCache\PurgeResult')
    ->toBeFinal()
    ->toBeReadonly();
