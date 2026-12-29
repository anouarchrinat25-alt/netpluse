<?php

namespace Tests\Unit;

use App\Services\PingProbe;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PingParsingTest extends TestCase
{
    private function process(string $output, int $exit, string $error = ''): Process
    {
        $process=$this->createMock(Process::class);
        $process->method('getOutput')->willReturn($output);
        $process->method('getErrorOutput')->willReturn($error);
        $process->method('getExitCode')->willReturn($exit);
        return $process;
    }

    public function test_three_probes_with_two_valid_echoes(): void
    {
        $process=$this->process("64 bytes time=5.0 ms\n64 bytes time=7.0 ms\n3 packets transmitted, 2 received, 33% packet loss", 0);
        $r=(new PingProbe())->parse($process,3);
        $this->assertTrue($r['known']);
        $this->assertTrue($r['reachable']);
        $this->assertEquals(6.0,$r['latency_ms']);
        $this->assertEquals(33.33,$r['packet_loss']);
        $this->assertEquals(2.0,$r['jitter_ms']);
    }

    public function test_command_error_and_partial_send_do_not_invent_loss(): void
    {
        $probe=new PingProbe();
        $r=$probe->parse($this->process('',2,'Operation not permitted'),3);
        $this->assertFalse($r['known']);
        $this->assertNull($r['packet_loss']);
        $r=$probe->parse($this->process("64 bytes time=4.0 ms\n1 packets transmitted, 1 received",0),3);
        $this->assertTrue($r['reachable']);
        $this->assertFalse($r['known']);
        $this->assertNull($r['packet_loss']);
        $this->assertNull($r['jitter_ms']);
    }
}
