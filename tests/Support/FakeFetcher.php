<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Sources\Web\Page;
use App\Sources\Web\PageFetcher;

/** Sites de mentira: URL => HTML (200), ou [status, corpo]. O que não está na lista "não abre". */
final class FakeFetcher implements PageFetcher
{
    /** @var list<string> */
    public array $requested = [];

    /** @param array<string, string|array{0:int,1:string}> $pages */
    public function __construct(private readonly array $pages = [])
    {
    }

    public function get(string $url, float $timeoutSeconds): ?Page
    {
        $this->requested[] = $url;
        $page = $this->pages[$url] ?? null;
        if ($page === null) {
            return null;
        }
        [$status, $body] = is_array($page) ? $page : [200, $page];

        return new Page($url, $status, $body);
    }
}
