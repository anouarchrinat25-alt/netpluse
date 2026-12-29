<?php
namespace App\Jobs;
use App\Models\Alert;
use App\Models\MonitorSetting;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
class SendAlertNotification implements ShouldQueue {
    use Queueable;
    public int $tries=1;
    public int $timeout=25;
    public function __construct(public int $alertId) {}
    public function handle(): void {
        $alert=Alert::find($this->alertId);
        if (!$alert || !$alert->device || $alert->device->is_virtual || $alert->device->inMaintenance() || (int)$alert->generation!==(int)$alert->device->monitor_generation) return;
        if ($alert->resolved_at && $alert->severity!=='info') return;
        $prefs=MonitorSetting::preferences();
        $message='NetPulse — '.strtoupper($alert->severity)."\n".$alert->message;
        if ($prefs['email_enabled'] && config('netpulse.notification_email')) {
            try { Mail::raw($message,fn($m)=>$m->to(config('netpulse.notification_email'))->subject('NetPulse : '.$alert->severity)); }
            catch (\Throwable $e) { Log::warning('NetPulse : échec de notification e-mail.'); }
        }
        if ($prefs['telegram_enabled'] && ($token=config('netpulse.telegram_token')) && ($chat=config('netpulse.telegram_chat_id'))) {
            try {
                $response=Http::timeout(10)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage",['chat_id'=>$chat,'text'=>$message]);
                if (!$response->successful()) Log::warning('NetPulse : envoi Telegram refusé.');
            } catch (\Throwable $e) { Log::warning('NetPulse : échec de notification Telegram.'); }
        }
    }
}
