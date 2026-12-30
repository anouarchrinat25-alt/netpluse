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

    public function test_ubuntu_and_windows_localhost_outputs_parse_cleanly(): void
    {
        $probe = new PingProbe();
        $ubuntu = $this->process(
            "PING 127.0.0.1 (127.0.0.1) 56(84) bytes of data.\n"
            ."64 bytes from 127.0.0.1: icmp_seq=1 ttl=64 time=0.108 ms\n"
            ."64 bytes from 127.0.0.1: icmp_seq=2 ttl=64 time=0.077 ms\n"
            ."64 bytes from 127.0.0.1: icmp_seq=3 ttl=64 time=0.074 ms\n\n"
            ."--- 127.0.0.1 ping statistics ---\n"
            ."3 packets transmitted, 3 received, 0% packet loss, time 2032ms\n"
            ."rtt min/avg/max/mdev = 0.074/0.086/0.108/0.015 ms\n",
            0
        );
        $r = $probe->parse($ubuntu, 3);
        $this->assertTrue($r['known']);
        $this->assertTrue($r['reachable']);
        $this->assertSame(0.09, $r['latency_ms']);
        $this->assertSame(0.0, $r['packet_loss']);
        $this->assertSame(0.02, $r['jitter_ms']);

        $windows = $this->process(
            "Reply from 127.0.0.1: bytes=32 time<1ms TTL=128\n"
            ."Reply from 127.0.0.1: bytes=32 time<1ms TTL=128\n"
            ."Reply from 127.0.0.1: bytes=32 time<1ms TTL=128\n\n"
            ."Ping statistics for 127.0.0.1:\n"
            ."    Packets: Sent = 3, Received = 3, Lost = 0 (0% loss),\n",
            0
        );
        $rw = $probe->parse($windows, 3);
        $this->assertTrue($rw['known']);
        $this->assertTrue($rw['reachable']);
        $this->assertSame(0.5, $rw['latency_ms']);
        $this->assertSame(0.0, $rw['packet_loss']);
        $this->assertSame(0.0, $rw['jitter_ms']);
    }
}
