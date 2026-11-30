<?php

declare(strict_types=1);

namespace App\Sources\Web;

use Closure;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Throwable;

/**
 * Baixa páginas de endereços vindos de fora, então se protege de SSRF: só http/https nas portas
 * padrão, só IPs públicos (conferidos a cada redirecionamento e fixados na conexão) e tamanho limitado.
 */
final class SafePageFetcher implements PageFetcher
{
    public const USER_AGENT = 'MeuWebScrapingBot/1.0';
    private const MAX_BYTES = 2_000_000;
    private const MAX_REDIRECTS = 5;

    private readonly Closure $resolve;

    /** @param (Closure(string):list<string>)|null $resolve devolve os IPs de um host */
    public function __construct(private readonly ClientInterface $http, ?Closure $resolve = null)
    {
        $this->resolve = $resolve ?? static function (string $host): array {
            $ips = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                $ips[] = $record['ipv6'];
            }

            return $ips;
        };
    }

    public function get(string $url, float $timeoutSeconds): ?Page
    {
        $deadline = microtime(true) + $timeoutSeconds;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->validate($url);
            $remaining = $deadline - microtime(true);
            if ($target === null || $remaining < 0.5) {
                return null;
            }

            $body = '';
            $buffer = Utils::streamFor(fopen('php://temp', 'w+'));
            $size = 0;
            // Aborta o download quando passa do limite (conta os bytes já descompactados).
            $sink = FnStream::decorate($buffer, ['write' => static function (string $chunk) use ($buffer, &$size): int {
                $size += strlen($chunk);

                return $size > self::MAX_BYTES ? 0 : $buffer->write($chunk);
            }]);

            try {
                $response = $this->http->request('GET', $url, [
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => $remaining,
                    'connect_timeout' => min(5.0, $remaining),
                    'sink' => $sink,
                    'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => 'text/html,text/plain;q=0.9,*/*;q=0.1'],
                    'curl' => [CURLOPT_RESOLVE => [$target]],
                ]);
                $body = (string) $response->getBody();
            } catch (Throwable) {
                return null;
            }

            $status = $response->getStatusCode();
            $location = $response->getHeaderLine('Location');
            if ($status >= 300 && $status < 400 && $location !== '') {
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(Utils::uriFor($url), Utils::uriFor($location));
                continue;
            }

            return new Page($url, $status, self::utf8($body));
        }

        return null;
    }

    /** @return string|null entrada "host:porta:ip" para fixar a conexão, ou null se o endereço não é permitido */
    private function validate(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        // Só nomes de domínio: IP escrito na URL não é site de empresa.
        if (!in_array($port, [80, 443], true) || !preg_match('/^[a-z0-9\x80-\xff.-]+\.[a-z\x80-\xff-]{2,}[a-z0-9-]*$/', $host)) {
            return null;
        }
        $ips = ($this->resolve)($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                return null;
            }
        }
        $ip = str_contains($ips[0], ':') ? "[{$ips[0]}]" : $ips[0];

        return "{$host}:{$port}:{$ip}";
    }

    public static function isPublic(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Faixas que o filtro do PHP deixa passar: CGNAT, multicast, IPv4 embutido em IPv6.
        if (str_contains($ip, ':')) {
            $lower = strtolower($ip);

            return !str_starts_with($lower, '::') && !str_starts_with($lower, '64:ff9b') && !str_starts_with($lower, 'ff')
                && !str_starts_with($lower, '2002:');
        }
        $first = (int) strtok($ip, '.');
        $long = ip2long($ip);

        return $first < 224 && !($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
    }

    private static function utf8(string $body): string
    {
        return mb_check_encoding($body, 'UTF-8') ? $body : mb_convert_encoding($body, 'UTF-8', 'ISO-8859-1');
    }
}
