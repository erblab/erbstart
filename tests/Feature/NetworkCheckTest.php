<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Unit;
use App\StartPage\Front;
use App\StartPage\PageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Make;
use Tests\TestCase;

class NetworkCheckTest extends TestCase
{
    use RefreshDatabase;

    /**
     * It has to say the same unit that the start page shows to the same computer.
     */
    #[DataProvider('computers')]
    public function test_it_tells_what_the_program_sees(?string $proxies, string $caller, ?string $forwarded, string $address, ?string $unit, bool $isThroughProxy, bool $isUnlisted): void
    {
        config(['trustedproxy.proxies' => $proxies]);
        Make::unit('red', '198.51.100.0/24', '2001:db8:1::/48');
        Make::unit('blue', '203.0.113.0/24');
        $this->actingAs(Make::admin());

        $response = $this->check($caller, $forwarded)->assertOk();

        $response->assertSeeTextInOrder(['Address of this computer', $address, 'Unit', $unit ? "Unit {$unit}" : 'None of them', 'Came through a listed proxy', $isThroughProxy ? 'yes' : 'no', 'Direct caller', $caller]);
        $isUnlisted ? $response->assertSeeText("TRUSTED_PROXIES={$caller}") : $response->assertDontSeeText('There is a proxy that is not listed');
        $proxies === '*' ? $response->assertSeeText('Every direct caller is believed') : $response->assertDontSeeText('Every direct caller is believed');

        $server = ['REMOTE_ADDR' => $caller, 'REQUEST_URI' => '/'] + ($forwarded === null ? [] : ['HTTP_X_FORWARDED_FOR' => $forwarded]);
        $page = (new Front(new PageStore($this->pages), $server, [], [], $proxies, null, time()))->answer()[2];
        $this->assertStringContainsString($unit ? "<span class=\"unit\">Unit {$unit}</span>" : 'class="chooser"', $page);
    }

    public static function computers(): array
    {
        return [
            'directly' => [null, '198.51.100.7', null, '198.51.100.7', 'red', false, false],
            'directly over IPv6' => [null, '2001:db8:1::7', null, '2001:db8:1::7', 'red', false, false],
            'unknown network' => [null, '192.0.2.7', null, '192.0.2.7', null, false, false],
            'through a listed proxy' => ['192.0.2.2', '192.0.2.2', '203.0.113.9', '203.0.113.9', 'blue', true, false],
            'through a proxy that is not listed' => ['192.0.2.3', '192.0.2.2', '203.0.113.9', '192.0.2.2', null, false, true],
            'no proxy is listed at all' => [null, '192.0.2.2', '203.0.113.9', '192.0.2.2', null, false, true],
            'any proxy is believed' => ['*', '192.0.2.2', '203.0.113.9', '203.0.113.9', 'blue', true, false],
            'any proxy is believed, but nothing was forwarded' => ['*', '192.0.2.2', null, '192.0.2.2', null, false, false],
        ];
    }

    public function test_with_choosing_switched_off_it_tells_about_the_message(): void
    {
        Make::unit('red', '198.51.100.0/24');
        Make::unit('blue');
        $this->actingAs(Make::admin());
        $this->check('192.0.2.7', null)->assertSeeText('It gets the page for choosing');

        Setting::current()->update(['chooser_enabled' => false]);
        $this->check('192.0.2.7', null)->assertSeeText('It gets the message instead of a start page')->assertDontSeeText('page for choosing');
        $this->check('198.51.100.7', null)->assertSeeText('The start page shows this unit here.')->assertDontSeeText('other units');

        Setting::current()->update(['own_network_only' => true]);
        $this->check('192.0.2.7', null)->assertSeeText('the page of no unit opens here');
        $this->check('198.51.100.7', null)->assertSeeText('The pages of the other units do not open here.');

        Setting::current()->update(['chooser_enabled' => true]);
        $this->check('198.51.100.7', null)->assertSeeText('The start page shows this unit here.')->assertDontSeeText('other units');
    }

    public function test_with_a_single_unit_the_network_does_not_matter(): void
    {
        Make::unit('home');
        $this->actingAs(Make::admin());

        $this->check('192.0.2.7', null)->assertSeeText('There is a single unit');
        Setting::current()->update(['chooser_enabled' => false]);
        $this->check('192.0.2.7', null)->assertSeeText('There is a single unit')->assertDontSeeText('It gets the message');
        $this->assertSame(1, Unit::count());
    }

    public function test_editors_have_no_such_page(): void
    {
        $this->actingAs(Make::editor(Make::unit('one')));

        $this->get('/admin/links')->assertOk()->assertDontSeeText('Network check');
        $this->check('192.0.2.2', null)->assertForbidden();
    }

    public function test_forwarded_text_is_only_text(): void
    {
        $this->actingAs(Make::admin());

        $this->check('192.0.2.2', '"><script>alert(1)</script>')->assertOk()->assertDontSee('<script>alert(1)', escape: false);
    }

    private function check(string $caller, ?string $forwarded): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $caller] + ($forwarded === null ? [] : ['HTTP_X_FORWARDED_FOR' => $forwarded]))->get('/admin/network-check');
    }
}
