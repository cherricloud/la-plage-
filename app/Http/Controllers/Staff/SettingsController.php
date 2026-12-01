<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\CashfreeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Owner-only: payment, WhatsApp and SMS keys, entered on screen instead of in server files. */
class SettingsController extends Controller
{
    public function show(Request $request)
    {
        abort_unless($request->user()->is_owner, 403, 'Only the owner can change settings.');
        $saved = Setting::pluck('key')->flip();

        return view('staff.settings', [
            'saved' => fn (string $k) => isset($saved[$k]) && filled(config($k)),
            'property' => \App\Models\Property::whereIn('id', $request->user()->propertyIds())->orderBy('name')->first(),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->is_owner, 403);
        $data = $request->validate([
            'services_payments_gateway' => 'nullable|in:cashfree,razorpay',
            'services_cashfree_env' => 'nullable|in:sandbox,production',
            'services_cashfree_app_id' => 'nullable|string|max:120',
            'services_cashfree_secret_key' => 'nullable|string|max:200',
            'services_wati_url' => 'nullable|url:https|max:200',
            'services_wati_token' => 'nullable|string|max:2000',
            'services_wati_owner_phone' => ['nullable', 'regex:/^\+?[0-9 ]{10,15}$/'],
            'services_sms_provider' => 'nullable|in:msg91,fast2sms,textlocal',
            'services_sms_api_key' => 'nullable|string|max:200',
            'services_sms_sender' => 'nullable|string|max:11',
            'services_sms_dlt_entity_id' => 'nullable|string|max:30',
        ]);
        $changed = [];
        foreach ($data as $field => $value) {
            $key = $this->keyFor($field);
            if ($value === null || $value === '') {
                continue; // empty box = keep what is saved
            }
            Setting::put($key, trim($value));
            $changed[] = $key;
        }
        AuditLog::record('settings.updated', null, null, ['keys' => $changed]); // names only, never values

        return back()->with('ok', $changed ? 'Saved.' : 'Nothing changed.');
    }

    /** Check the Cashfree keys without taking any money: look up an order that does not exist. */
    public function testCashfree(Request $request)
    {
        abort_unless($request->user()->is_owner, 403);
        $base = app(CashfreeService::class)->mode() === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
        try {
            $res = Http::timeout(15)->withHeaders([
                'x-client-id' => (string) config('services.cashfree.app_id'),
                'x-client-secret' => (string) config('services.cashfree.secret_key'),
                'x-api-version' => CashfreeService::API_VERSION,
            ])->get($base.'/orders/keycheck-'.now()->timestamp);
        } catch (Throwable $e) {
            return back()->withErrors(['cashfree' => 'Could not reach Cashfree: '.$e->getMessage()]);
        }

        return $res->status() === 404
            ? back()->with('ok', 'Cashfree accepted the keys ('.app(CashfreeService::class)->mode().').')
            : back()->withErrors(['cashfree' => 'Cashfree did not accept the keys (HTTP '.$res->status().'). Check App ID, Secret Key and Test/Live mode.']);
    }

    private function keyFor(string $field): string
    {
        $map = [];
        foreach (array_keys(Setting::ALLOWED) as $k) {
            $map[str_replace('.', '_', $k)] = $k;
        }

        return $map[$field] ?? abort(422);
    }
}
