<?php
namespace Tests\Unit;
use App\Services\NetworkMonitorService;
use App\Support\SimplePdf;
use PHPUnit\Framework\TestCase;
class MonitoringMathTest extends TestCase {
    public function test_counter_rates_do_not_invent_reset_or_wrap_data(): void {
        $this->assertSame(800.0,NetworkMonitorService::rate('1000','2000',10,64,1000000));
        $this->assertSame(8.0,NetworkMonitorService::rate('9007199254740992','9007199254740993',1,64,1000000));
        $this->assertNull(NetworkMonitorService::rate('2000','1000',10,64,1000000));
        $this->assertNull(NetworkMonitorService::rate('1000','2000',60,32,1000000000));
        $this->assertNull(NetworkMonitorService::rate(null,'2000',60,64,1000000));
    }
    public function test_pdf_contains_header_and_cross_reference(): void {
        $pdf=SimplePdf::build('NetPulse',['Test']);
        $this->assertStringStartsWith('%PDF-1.4',$pdf);
        $this->assertStringContainsString('startxref',$pdf);
    }
}
