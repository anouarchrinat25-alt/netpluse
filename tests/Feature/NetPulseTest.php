<?php
namespace Tests\Feature;
use App\Jobs\PollDevice;
use App\Models\Device;
use App\Models\User;
use App\Models\Alert;
use App\Services\NetworkMonitorService;
use App\Services\PingProbe;
use App\Services\SnmpReader;
use App\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NetPulseTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        config(['netpulse.allowed_cidrs'=>['127.0.0.0/8','192.168.1.0/24']]);
    }
    private function user(string $role): User { return User::factory()->create(['role'=>$role]); }
    private function device(): Device { return Device::create(['name'=>'Lab router','ip_address'=>'192.168.1.1','type'=>'router','snmp_enabled'=>false]); }

    public function test_guest_is_redirected_and_api_requires_auth(): void {
        $this->get('/')->assertRedirect('/login');
        $this->get('/devices')->assertRedirect('/login');
        $this->get('/alerts')->assertRedirect('/login');
        $this->getJson('/api/status')->assertUnauthorized();
        $this->get('/login')->assertOk();
    }
    public function test_login_redirects_to_dashboard_and_logout_redirects_to_login(): void {
        $user = User::factory()->create(['role' => 'admin', 'password' => 'admin123']);
        $this->post('/login', ['email' => $user->email, 'password' => 'admin123'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
    public function test_user_can_register_as_viewer_and_is_redirected_to_dashboard(): void {
        $this->get('/register')->assertOk()->assertSee('Inscription');
        $this->post('/register', [
            'name' => 'Nouveau Visiteur',
            'email' => 'visiteur@netpulse.local',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertRedirect('/');
        $user = User::where('email', 'visiteur@netpulse.local')->firstOrFail();
        $this->assertSame('viewer', $user->role);
        $this->assertAuthenticatedAs($user);
    }
    public function test_login_without_account_shows_link_to_register(): void {
        $this->followingRedirects()
            ->from('/login')
            ->post('/login', ['email' => 'inconnu@netpulse.local', 'password' => 'secret1234'])
            ->assertOk()
            ->assertSee('Aucun compte')
            ->assertSee(route('register', ['email' => 'inconnu@netpulse.local']), false);
    }
    public function test_viewer_can_read_but_not_change_equipment(): void {
        $d=$this->device();
        $this->actingAs($this->user('viewer'))->get('/')->assertOk()->assertSee('Vue d’ensemble');
        $this->get('/devices/'.$d->id)->assertOk();
        $this->getJson('/api/status')->assertOk()->assertJsonPath('stats.total',1);
        $this->post('/devices',['name'=>'blocked'])->assertForbidden();
        $this->delete('/devices/'.$d->id)->assertForbidden();
        $this->get('/settings')->assertForbidden();
        $this->get('/discovery')->assertForbidden();
    }
    public function test_admin_can_add_authorized_device_and_community_is_encrypted(): void {
        $ping=$this->mock(PingProbe::class);
        $ping->shouldReceive('probe')->times(3)->andReturn(['known'=>true,'reachable'=>true,'latency_ms'=>1.2,'packet_loss'=>0.0,'jitter_ms'=>0.1]);
        $snmp=$this->mock(SnmpReader::class);
        $snmp->shouldReceive('collect')->times(3)->andReturn(['status'=>'unavailable','cpu_usage'=>null,'ram_usage'=>null,'uptime'=>null,'interfaces'=>[]]);
        $this->actingAs($this->user('admin'))->post('/devices',[
            'name'=>'Router','ip_address'=>'192.168.1.2','type'=>'router','snmp_enabled'=>1,'snmp_community'=>'lab-secret',
        ])->assertRedirect();
        $d=Device::where('ip_address','192.168.1.2')->firstOrFail();
        $this->assertSame('lab-secret',$d->snmp_community);
        $this->assertNotSame('lab-secret',DB::table('devices')->where('id',$d->id)->value('snmp_community'));
        $this->assertSame('up',$d->status);
        $this->assertNull($d->cpu_usage);
        $this->assertNull($d->ram_usage);
        $this->post('/devices/'.$d->id.'/poll')->assertRedirect();
        $this->assertSame(2,$d->measurements()->count());
        $this->getJson('/api/status')->assertJsonMissing(['snmp_community'=>'lab-secret']);
        $this->get('/devices/create')->assertOk()->assertSee('Utiliser la communauté par défaut (public)')->assertSee('value="public"', false);
        $this->get('/devices/'.$d->id.'/edit')->assertOk()->assertSee('value="public" checked', false);
        $this->post('/devices',['name'=>'NoComm','ip_address'=>'192.168.1.3','type'=>'pc','snmp_enabled'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull(Device::where('ip_address','192.168.1.3')->firstOrFail()->snmp_community);
        $this->post('/devices',['name'=>'External','ip_address'=>'8.8.8.8','type'=>'server','snmp_enabled'=>0])->assertSessionHasErrors('ip_address');
    }
    public function test_monitor_persists_measurements_and_deduplicates_repeated_outage(): void {
        $d=$this->device();
        $ping=$this->mock(PingProbe::class);
        $ping->shouldReceive('probe')->twice()->andReturn(['known'=>true,'reachable'=>false,'latency_ms'=>null,'packet_loss'=>100.0,'jitter_ms'=>null]);
        $snmp=$this->mock(SnmpReader::class);
        $snmp->shouldReceive('collect')->twice()->andReturn(['status'=>'disabled','cpu_usage'=>null,'ram_usage'=>null,'uptime'=>null,'interfaces'=>[]]);
        $monitor=new NetworkMonitorService($ping,$snmp,new AlertService());
        $monitor->pollDevice($d);
        $monitor->pollDevice($d);
        $this->assertSame('down',$d->fresh()->status);
        $this->assertSame(2,$d->measurements()->count());
        $this->assertSame(1,Alert::where('event_key','availability')->whereNull('resolved_at')->count());
    }
    public function test_admin_views_and_exports(): void {
        $d=$this->device();
        $this->actingAs($this->user('admin'));
        foreach(['/','/devices','/devices/create','/devices/'.$d->id.'/edit','/topology','/alerts','/reports','/discovery','/settings','/users','/about','/account'] as $url) $this->get($url)->assertOk();
        $this->get('/about')->assertSee('Anas Mehdaoui')->assertSee('Anouar Chrinat');
        $this->get('/reports/export/pdf')->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get('/reports/export/csv')->assertOk();
    }
}
