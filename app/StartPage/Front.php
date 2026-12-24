<?php

namespace App\StartPage;

use App\Support\Network;
use App\Support\Places;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Answers the visitors of the start page from the ready-made files, without the framework and the database.
 *
 * "/" gives the page of the unit whose network the computer is on. There nothing can be chosen, so that nobody ends up
 * on the page of another unit. From an unknown network it is the unit chosen earlier, or the page for choosing, which is
 * also at "/?choose". "/<address part>" is the page of a unit from anywhere, and with "?download" the same as a file.
 *
 * If the admin has switched choosing off, an unknown network gets a message, and nothing chosen earlier counts. Then the
 * page of a unit can also be limited to its own network: from another unit it leads to the own page, from an unknown
 * network to the message.
 */
class Front
{
    public const CHOOSER = '_choose';

    /** In the place of the page for choosing, where that is switched off. */
    public const NO_UNIT = '_no-unit';

    /** After the name of a page: the same page, but the name of the unit leads to the choice. */
    public const WITH_CHOICE = '_choice';

    /** After the name of a page: the same page as a single file, if the unit has it switched on. */
    public const DOWNLOAD = '_download';

    public const COOKIE = 'erbstart-unit';

    /** After a publishing that did not succeed, visitors try again this often. */
    public const RETRY_SECONDS = 60;

    /** @var ?array<string, mixed> */
    private ?array $map;

    /** The address part in the request; empty: the start page itself; null: certainly not a request for us. */
    private ?string $unit = null;

    private bool $isSent = false;

    /**
     * @param  array<string, mixed>  $server
     * @param  array<array-key, mixed>  $query
     * @param  array<array-key, mixed>  $cookies
     * @param  ?string  $proxies  the environment's TRUSTED_PROXIES; null: whatever was set at the time of publishing
     */
    public function __construct(
        private readonly PageStore $store,
        private readonly array $server,
        private readonly array $query,
        private readonly array $cookies,
        private readonly ?string $proxies,
        private readonly ?string $settings,
        private readonly int $now,
    ) {
        $this->map = $store->current();
        $path = strtolower((string) strtok((string) ($server['REQUEST_URI'] ?? '/'), '?'));

        if (! in_array($server['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            return;
        }

        if (in_array($path, ['/', '/index.php'], true)) {
            $this->unit = '';
        } elseif (preg_match('~^/([a-z0-9-]{1,32})$~D', $path, $match)) {
            $this->unit = $match[1];
        }
    }

    public static function fromGlobals(string $root): self
    {
        $variable = fn (string $name): ?string => $_SERVER[$name] ?? (getenv($name) === false ? null : getenv($name));

        return new self(new PageStore(Places::pages()), $_SERVER, $_GET, $_COOKIE, $variable('TRUSTED_PROXIES'), self::settings($root), time());
    }

    /**
     * Changes whenever the settings file does. The language, the time zone and the proxies come from there.
     */
    public static function settings(string $root): ?string
    {
        return @md5_file(Places::settings($root)) ?: null;
    }

    /**
     * Until there are pages, any address part may turn out to be a unit.
     */
    public function isResponsible(): bool
    {
        return $this->unit !== null && ($this->unit === '' || $this->map === null || in_array($this->unit, $this->map['units'], true));
    }

    /**
     * Whether the pages have to be made again: a message starts or ends, the settings have changed, or the last
     * publishing did not succeed. While someone else is at it, or right after a failure, the page we have will do.
     */
    public function needsPublishing(): bool
    {
        $pending = $this->store->pendingSince();

        if ($pending !== null && abs($this->now - $pending) < self::RETRY_SECONDS) {
            return false;
        }

        return $this->map === null || $pending !== null || $this->now >= ($this->map['refresh_at'] ?? PHP_INT_MAX) || ($this->map['settings'] ?? null) !== $this->settings;
    }

    /**
     * Has the pages made again. Whatever happens meanwhile, even a fatal error, the visitor gets the previous page.
     */
    public function publishWith(callable $publish): void
    {
        $level = ob_get_level();
        ob_start();

        register_shutdown_function(function (): void {
            if (! $this->isSent) {
                $this->discardOutput(0);

                if ($this->send()) {
                    exit;
                }
            }
        });

        try {
            $publish();
        } catch (Throwable) {
            // The publisher has logged it if it could.
        }

        $this->discardOutput($level);
        $this->map = $this->store->current();
    }

    /**
     * @return bool false: there is no ready-made page, the framework has to answer
     */
    public function send(): bool
    {
        $this->isSent = true;
        $answer = $this->answer();

        if ($answer === null) {
            return false;
        }

        [$status, $headers, $html] = $answer;
        // Neither the version of PHP nor anything the interrupted framework wanted to say.
        header_remove();
        // After a fatal error PHP has a status line of its own ready, which http_response_code() does not replace.
        header("HTTP/1.1 {$status}", true, $status);

        foreach ($headers as $name => $value) {
            header("{$name}: {$value}");
        }

        echo $html;

        return true;
    }

    /**
     * @return ?array{int, array<string, string>, string} status, headers, HTML
     */
    public function answer(): ?array
    {
        $answer = $this->answerFromMap();

        if ($answer !== null || $this->map === null || ! $this->isResponsible()) {
            return $answer;
        }

        // If a new release came between reading the map and the page, and the old one is gone already, once more. All of
        // it, because who may see what may have changed too.
        $this->map = $this->store->current();

        return $this->answerFromMap();
    }

    /**
     * @return ?array{int, array<string, string>, string}
     */
    private function answerFromMap(): ?array
    {
        if ($this->map === null || ! $this->isResponsible()) {
            return null;
        }

        if ($this->unit !== '' && ($this->map['own_network_only'] ?? false) && ($given = $this->unitOfNetwork()) !== $this->unit) {
            return $given === null ? $this->page([self::NO_UNIT], 403) : [303, ['Location' => '/'] + $this->headers(), ''];
        }

        if ($this->unit !== '' && isset($this->query['remember'])) {
            return $this->unitOfNetwork() === null
                ? [303, ['Location' => "/{$this->unit}"] + ($this->canChoose() ? ['Set-Cookie' => $this->cookie($this->unit)] : []) + $this->headers(), '']
                : [303, ['Location' => '/'] + $this->headers(), ''];
        }

        if ($this->unit !== '' && isset($this->query['download'])) {
            $html = $this->store->page($this->map['release'], $this->unit.self::DOWNLOAD);

            // Without a file the framework tells that there is nothing here.
            return $html === null ? null : [200, ['Content-Disposition' => 'attachment; filename="'.$this->fileName().'"'] + $this->headers(), $html];
        }

        return $this->page($this->pageNames());
    }

    /**
     * @param  list<string>  $names  the first one that there is
     * @return ?array{int, array<string, string>, string}
     */
    private function page(array $names, int $status = 200): ?array
    {
        foreach ($names as $name) {
            $html = $this->store->page($this->map['release'], $name);

            if ($html !== null) {
                return [$status, $this->headers(), $html];
            }
        }

        return null;
    }

    /**
     * @return list<string> the page to show, and what will do if a release does not have it
     */
    private function pageNames(): array
    {
        $units = $this->map['units'];

        if (count($units) === 1) {
            return $units;
        }

        $given = $this->unitOfNetwork();

        if ($given !== null) {
            return [$this->unit ?: $given];
        }

        if (! $this->canChoose()) {
            return [$this->unit ?: self::NO_UNIT];
        }

        $chosen = $this->cookies[self::COOKIE] ?? null;
        $unit = $this->unit ?: (! isset($this->query['choose']) && in_array($chosen, $units, true) ? $chosen : null);

        return $unit === null ? [self::CHOOSER] : [$unit.self::WITH_CHOICE, $unit];
    }

    /**
     * Pages made by an earlier version say nothing about it.
     */
    private function canChoose(): bool
    {
        return $this->map['chooser'] ?? true;
    }

    /**
     * The map lists the narrower networks first.
     */
    private function unitOfNetwork(): ?string
    {
        $visitor = VisitorAddress::of($this->server, $this->proxies());

        foreach ($this->map['networks'] as [$network, $unit]) {
            if (Network::parse($network)?->contains($visitor)) {
                return $unit;
            }
        }

        return null;
    }

    /**
     * With the day in it, because a file grows old.
     */
    private function fileName(): string
    {
        $day = (new DateTimeImmutable("@{$this->now}"))->setTimezone(new DateTimeZone($this->map['time_zone'] ?? 'UTC'))->format('Y-m-d');

        return "start-{$this->unit}-{$day}.html";
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Content-Type' => 'text/html; charset=UTF-8',
            // The same address gives another page on another network, so no common cache may keep it.
            'Cache-Control' => 'private, no-cache',
            'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self' '{$this->styleHash()}'; font-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
        ];
    }

    private function styleHash(): string
    {
        return $this->map['style'] ?? 'none';
    }

    private function cookie(string $unit): string
    {
        $isSecure = ! in_array(strtolower((string) ($this->server['HTTPS'] ?? '')), ['', 'off'], true)
            || (VisitorAddress::comesThroughProxy($this->server, $this->proxies()) && strtolower((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        return self::COOKIE."={$unit}; Max-Age=31536000; Path=/; HttpOnly; SameSite=Lax".($isSecure ? '; Secure' : '');
    }

    private function proxies(): ?string
    {
        return $this->proxies ?? $this->map['proxies'] ?? null;
    }

    private function discardOutput(int $level): void
    {
        while (ob_get_level() > $level && @ob_end_clean());
    }
}
