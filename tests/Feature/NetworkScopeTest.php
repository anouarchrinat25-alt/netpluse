<?php
namespace Tests\Feature;
use App\Support\NetworkScope;
use Tests\TestCase;
class NetworkScopeTest extends TestCase {
    public function test_discovery_is_bounded_and_authorized(): void {
        config(['netpulse.allowed_cidrs'=>['192.168.5.0/24']]);
        $this->assertCount(254,NetworkScope::discoveryHosts('192.168.5.0/24'));
        $this->assertSame(['192.168.5.1'],NetworkScope::discoveryHosts('192.168.5.1/32'));
        $this->assertFalse(NetworkScope::allows('192.168.6.1'));
        $this->expectException(\InvalidArgumentException::class);
        NetworkScope::discoveryHosts('192.168.0.0/16');
    }
}
