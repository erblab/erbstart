<?php

namespace Tests\Feature;

use App\StartPage\VisitorAddress;
use App\Support\Network;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class VisitorAddressTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The start page works without the framework, the login with it. Both have to see the same visitor.
     */
    #[DataProvider('requests')]
    public function test_forwarded_address_counts_only_from_the_listed_proxies(?string $proxies, string $peer, ?string $forwarded, string $expected): void
    {
        $server = ['REMOTE_ADDR' => $peer, ...($forwarded === null ? [] : ['HTTP_X_FORWARDED_FOR' => $forwarded])];
        $this->assertSame($expected, VisitorAddress::of($server, $proxies));

        config(['trustedproxy.proxies' => $proxies ?: null]);
        $seen = (new TrustProxies)->handle(Request::create('/', server: $server), fn (Request $request) => response($request->ip()));
        $this->assertSame($expected, $seen->getContent(), 'The framework sees another address.');
    }

    /**
     * The address, https and the port are right behind a proxy, but what a visitor sends along cannot change where the
     * links of the answer lead.
     */
    #[TestWith(['192.0.2.1', 'https://start.example.com:8443'], 'listed proxy')]
    #[TestWith(['192.0.2.99', 'http://start.example.com:8443'], 'somebody else')]
    public function test_only_the_address_and_https_are_believed_from_a_proxy(string $proxies, string $address): void
    {
        config(['trustedproxy.proxies' => $proxies]);
        $html = (string) $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get('http://start.example.com:8443/admin/login', [
            'X-Forwarded-For' => '198.18.2.3', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example.org', 'X-Forwarded-Port' => '99', 'X-Forwarded-Prefix' => '/evil',
        ])->assertOk()->getContent();

        $this->assertStringContainsString("data-update-uri=\"{$address}/livewire-", $html);
        $this->assertStringNotContainsString('evil.example.org', $html);
    }

    public static function requests(): array
    {
        return [
            'nobody is believed by default' => [null, '192.0.2.1', '198.18.2.3', '192.0.2.1'],
            'empty setting' => ['', '192.0.2.1', '198.18.2.3', '192.0.2.1'],
            'direct visitor' => ['192.0.2.1', '198.18.2.3', null, '198.18.2.3'],
            'listed proxy' => ['192.0.2.1', '192.0.2.1', '198.18.2.3', '198.18.2.3'],
            'listed proxy forwards nothing' => ['192.0.2.1', '192.0.2.1', null, '192.0.2.1'],
            'another computer claims an address' => ['192.0.2.1', '192.0.2.2', '198.18.2.3', '192.0.2.2'],
            'visitor claims an address through the proxy' => ['192.0.2.1', '192.0.2.1', '198.18.20.9, 198.18.2.3', '198.18.2.3'],
            'visitor claims to be a proxy too' => ['192.0.2.1', '192.0.2.1', '198.18.20.9, 192.0.2.7, 198.18.2.3', '198.18.2.3'],
            'two proxies in a row' => ['192.0.2.1, 192.0.2.7', '192.0.2.1', '198.18.20.9, 198.18.2.3, 192.0.2.7', '198.18.2.3'],
            'network of proxies' => ['192.0.2.0/28', '192.0.2.15', '198.18.2.3', '198.18.2.3'],
            'just outside the network of proxies' => ['192.0.2.0/28', '192.0.2.16', '198.18.2.3', '192.0.2.16'],
            'everybody: only the last step counts' => ['*', '192.0.2.1', '198.18.20.9, 198.18.2.3', '198.18.2.3'],
            'port after the address' => ['192.0.2.1', '192.0.2.1', '198.18.2.3:5120', '198.18.2.3'],
            'IPv6 visitor' => ['192.0.2.1', '192.0.2.1', '2001:db8:1::5', '2001:db8:1::5'],
            'IPv6 with a port' => ['192.0.2.1', '192.0.2.1', '[2001:db8:1::5]:5120', '2001:db8:1::5'],
            'IPv6 proxy' => ['2001:db8:ff::/64', '2001:db8:ff::1', '198.18.2.3', '198.18.2.3'],
            'rubbish' => ['192.0.2.1', '192.0.2.1', "x, <script>, 198.18.2, , 198.18.2.3'", '192.0.2.1'],
            'a step that cannot be read hides the ones before it' => ['192.0.2.1', '192.0.2.1', '198.18.2.3, unknown', '192.0.2.1'],
            'empty step' => ['192.0.2.1', '192.0.2.1', '198.18.2.3, ', '198.18.2.3'],
            'only proxies' => ['192.0.2.0/24', '192.0.2.1', '192.0.2.9, 192.0.2.8', '192.0.2.9'],
        ];
    }

    #[DataProvider('members')]
    public function test_network_contains_exactly_its_own_addresses(string $network, string $address, bool $contains): void
    {
        $this->assertSame($contains, Network::parse($network)->contains($address));
    }

    public static function members(): array
    {
        return [
            ['198.18.2.0/24', '198.18.2.0', true],
            ['198.18.2.0/24', '198.18.2.255', true],
            ['198.18.2.0/24', '198.18.20.1', false],
            ['198.18.2.0/24', '198.18.200.1', false],
            ['198.18.20.0/24', '198.18.2.1', false],
            ['198.18.16.0/20', '198.18.31.255', true],
            ['198.18.16.0/20', '198.18.32.0', false],
            ['0.0.0.0/0', '203.0.113.9', true],
            ['0.0.0.0/0', '2001:db8::1', false],
            ['::/0', '2001:db8::1', true],
            ['::/0', '203.0.113.9', false],
            ['2001:db8:1::/48', '2001:db8:1:ffff::1', true],
            ['2001:db8:1::/48', '2001:db8:2::1', false],
            ['2001:db8::/33', '2001:db8:7fff::1', true],
            ['2001:db8::/33', '2001:db8:8000::1', false],
            ['198.18.2.0/24', '::ffff:198.18.2.9', true],
            ['198.18.2.0/24', 'x', false],
            ['198.18.2.0/24', '', false],
        ];
    }
}
