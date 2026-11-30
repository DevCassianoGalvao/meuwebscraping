<?php

declare(strict_types=1);

namespace App\Sources;

use App\Sources\Web\Page;
use App\Sources\Web\PageFetcher;
use App\Sources\Web\Robots;
use App\Support\Link;
use App\Support\Phone;
use Closure;
use DOMDocument;

/**
 * Contatos do site, em PHP: home, até 3 páginas internas e o Linktree, respeitando o robots.txt.
 * Instagram e Facebook nunca são acessados; só o @ é anotado.
 */
final class WebsiteContacts implements ContactSource
{
    private const REQUEST_TIMEOUT = 10.0;
    /** Teto da visita inteira, para o job caber na fatia do worker. */
    private const TOTAL_BUDGET = 14.0;
    private const INTERNAL_PAGES = 3;

    private readonly Closure $clock;
    private float $deadline = 0;

    /** @var array<string, Robots> */
    private array $robots = [];

    public function __construct(
        private readonly PageFetcher $fetcher,
        private readonly Link $links,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    public function inspect(string $url): array
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'http://' . ltrim($url, '/');
        }
        $this->deadline = ($this->clock)() + self::TOTAL_BUDGET;
        $this->robots = [];

        $result = [
            'url' => $url, 'tipo' => 'site', 'alcancado' => false, 'bloqueado_robots' => false, 'https' => null,
            'viewport' => null, 'copyright' => null, 'tem_whatsapp' => false, 'emails' => [], 'whatsapps' => [],
            'instagram' => null, 'facebook' => null, 'linktree' => null, 'paginas' => [],
        ];

        $host = Link::host($url);
        if ($host === 'linktr.ee') {
            $result['tipo'] = 'linktree';
            $result['linktree'] = $url;
        } elseif ($this->links->isSocial($url)) {
            // O próprio link já é o contato.
            $result['tipo'] = 'rede_social';
            $this->collectLink($url, $result);

            return $result;
        }

        $home = $this->home($url, $result);
        if ($home === null) {
            return $result;
        }
        $result['alcancado'] = true;
        $this->extract($home, $result);

        if ($result['tipo'] === 'site') {
            $result['https'] = str_starts_with($home->url, 'https://');
            $result['viewport'] = (bool) preg_match('/<meta[^>]+name\s*=\s*["\']?viewport/i', $home->body);
            foreach ($this->internalLinks($home) as $link) {
                $page = $this->fetch($link, $result);
                if ($page !== null) {
                    $this->extract($page, $result);
                }
            }
            if ($result['linktree'] !== null) {
                $page = $this->fetch($result['linktree'], $result);
                if ($page !== null) {
                    $this->extract($page, $result);
                }
            }
        }

        return $result;
    }

    /**
     * A home em HTTPS quando o site tem; senão, em HTTP. Evita dizer "sem HTTPS" só porque
     * o Maps guardou o endereço antigo.
     *
     * @param array<string,mixed> $result
     */
    private function home(string $url, array &$result): ?Page
    {
        $secure = (string) preg_replace('#^http://#i', 'https://', $url);
        $page = $this->fetch($secure, $result);
        // Proibido pelo robots.txt: não tentar contornar pelo outro esquema.
        if ($page !== null || $result['bloqueado_robots']) {
            return $page;
        }
        $plain = (string) preg_replace('#^https://#i', 'http://', $secure);

        return $this->fetch($plain, $result);
    }

    /** @param array<string,mixed> $result */
    private function fetch(string $url, array &$result): ?Page
    {
        $remaining = $this->deadline - ($this->clock)();
        if ($remaining < 1) {
            return null;
        }
        if (!$this->robotsFor($url)->allows($url)) {
            $result['bloqueado_robots'] = true;

            return null;
        }
        $remaining = $this->deadline - ($this->clock)();
        $page = $this->fetcher->get($url, max(1.0, min(self::REQUEST_TIMEOUT, $remaining)));
        if ($page === null || $page->status < 200 || $page->status >= 300 || $page->body === '') {
            return null;
        }
        $result['paginas'][] = $page->url;

        return $page;
    }

    private function robotsFor(string $url): Robots
    {
        $parts = parse_url($url);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        if (!isset($this->robots[$origin])) {
            $remaining = max(1.0, min(5.0, $this->deadline - ($this->clock)()));
            $page = $this->fetcher->get($origin . '/robots.txt', $remaining);
            $this->robots[$origin] = match (true) {
                $page === null => Robots::allowAll(), // se o site está fora, a própria visita vai falhar
                $page->status >= 500 => Robots::denyAll(),
                $page->status === 200 => Robots::parse($page->body),
                default => Robots::allowAll(),
            };
        }

        return $this->robots[$origin];
    }

    /** @param array<string,mixed> $result */
    private function extract(Page $page, array &$result): void
    {
        $html = html_entity_decode($page->body, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        foreach ($this->anchors($page) as [$href]) {
            $this->collectLink($href, $result);
        }
        // Botões de WhatsApp costumam estar em onclick ou em scripts, fora de <a href>.
        if (preg_match_all('#(?:https?:)?//(?:wa\.me|api\.whatsapp\.com|wa\.link)/[^\s"\'<>\\\\)]*#i', str_replace('\\/', '/', $html), $m)) {
            foreach ($m[0] as $link) {
                $this->collectLink(str_starts_with($link, '//') ? 'https:' . $link : $link, $result);
            }
        }

        $text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);
        if (preg_match_all('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $text, $m)) {
            foreach ($m[0] as $email) {
                self::addEmail($email, $result);
            }
        }

        if (preg_match_all('/(?:©|\(c\)|copyright)[^<\n]{0,40}?((?:19|20)\d{2})(?:\s*[-–a]\s*((?:19|20)\d{2}))?/iu', strip_tags($text), $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $year = (int) ($match[2] ?? $match[1]);
                $result['copyright'] = max((int) $result['copyright'], $year);
            }
        }
    }

    /** @param array<string,mixed> $result */
    private function collectLink(string $href, array &$result): void
    {
        $href = trim($href);
        if (str_starts_with(strtolower($href), 'mailto:')) {
            self::addEmail(rawurldecode((string) strtok(substr($href, 7), '?')), $result);

            return;
        }
        if (str_starts_with(strtolower($href), 'whatsapp:')) {
            $result['tem_whatsapp'] = true;
        }

        $host = Link::host($href);
        if (in_array($host, ['wa.me', 'api.whatsapp.com', 'web.whatsapp.com', 'wa.link'], true) || str_starts_with(strtolower($href), 'whatsapp:')) {
            $result['tem_whatsapp'] = true;
            parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
            $path = trim((string) parse_url($href, PHP_URL_PATH), '/');
            $number = $host === 'wa.me' ? $path : (is_string($query['phone'] ?? null) ? $query['phone'] : '');
            $phone = Phone::normalize($number);
            if ($phone !== null && !in_array($phone, $result['whatsapps'], true)) {
                $result['whatsapps'][] = $phone;
            }
        } elseif ($host === 'instagram.com') {
            $result['instagram'] ??= Link::instagramHandle($href);
        } elseif ($host === 'facebook.com' || $host === 'fb.com') {
            $path = trim((string) parse_url($href, PHP_URL_PATH), '/');
            if ($path !== '' && !preg_match('#^(sharer|share|plugins|tr|dialog)#i', $path)) {
                $result['facebook'] ??= mb_substr($href, 0, 300);
            }
        } elseif ($host === 'linktr.ee' && trim((string) parse_url($href, PHP_URL_PATH), '/') !== '') {
            $result['linktree'] ??= mb_substr($href, 0, 300);
        }
    }

    /** @param array<string,mixed> $result */
    private static function addEmail(string $email, array &$result): void
    {
        $email = mb_strtolower(trim($email, " .\t\r\n"));
        $junk = preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/', $email)
            || preg_match('/@(example\.|exemplo\.com|sentry|wixpress|seudominio|dominio\.com|email\.com$|yourdomain|domain\.com)/', $email)
            || preg_match('/^(seu|seuemail|nome|your|name|user|usuario)@/', $email);
        if (!$junk && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL)
            && !in_array($email, $result['emails'], true) && count($result['emails']) < 10) {
            $result['emails'][] = $email;
        }
    }

    /** @return list<array{0:string, 1:string}> [href, texto] */
    private function anchors(Page $page): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $page->body, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $anchors = [];
        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href !== '') {
                $anchors[] = [$href, trim($a->textContent)];
            }
        }

        return $anchors;
    }

    /** @return list<string> páginas de contato e "sobre" do mesmo site */
    private function internalLinks(Page $home): array
    {
        $base = \GuzzleHttp\Psr7\Utils::uriFor($home->url);
        $host = Link::host($home->url);
        $found = [];
        foreach ($this->anchors($home) as [$href, $text]) {
            if (preg_match('#^(mailto|tel|javascript|whatsapp|data):#i', $href) || str_starts_with($href, '#')) {
                continue;
            }
            if (!preg_match('/contato|contact|sobre|about|fale|quem[\s-]*somos/iu', rawurldecode($href) . ' ' . $text)) {
                continue;
            }
            try {
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve($base, \GuzzleHttp\Psr7\Utils::uriFor($href))->withFragment('');
            } catch (\InvalidArgumentException) {
                continue;
            }
            if (Link::host($url) === $host && rtrim($url, '/') !== rtrim($home->url, '/') && !preg_match('/\.(pdf|jpe?g|png|zip)$/i', $url)) {
                $found[$url] = true;
            }
            if (count($found) >= self::INTERNAL_PAGES) {
                break;
            }
        }

        return array_keys($found);
    }
}
