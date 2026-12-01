<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

class SettingsTest extends PmsTestCase
{
    public function test_only_owner_can_save_keys_and_they_are_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->staff('manager'))->get('/staff/settings')->assertForbidden();

        $this->actingAs($this->owner());
        $this->get('/staff/settings')->assertOk()->assertSee('Cashfree');
        $this->post('/staff/settings', ['services_cashfree_app_id' => 'TEST123456', 'services_cashfree_secret_key' => 'cfsk_super_secret', 'services_cashfree_env' => 'sandbox'])->assertSessionHas('ok');

        $this->assertSame('cfsk_super_secret', config('services.cashfree.secret_key'));
        $row = Setting::where('key', 'services.cashfree.secret_key')->first();
        $this->assertStringNotContainsString('cfsk_super_secret', $row->getRawOriginal('value'));
        $this->get('/staff/settings')->assertDontSee('cfsk_super_secret')->assertDontSee('TEST123456')->assertSee('Saved');
        $this->assertStringNotContainsString('cfsk_super_secret', json_encode(AuditLog::pluck('after')));

        // Empty box keeps the saved secret
        $this->post('/staff/settings', ['services_cashfree_secret_key' => '']);
        $this->assertSame('cfsk_super_secret', Setting::where('key', 'services.cashfree.secret_key')->first()->value);

        // Applied again on the next request (boot)
        config(['services.cashfree.secret_key' => null]);
        Setting::applyToConfig();
        $this->assertSame('cfsk_super_secret', config('services.cashfree.secret_key'));
    }

    public function test_key_check_reports_good_and_bad_keys(): void
    {
        $this->actingAs($this->owner());
        Http::fake(['sandbox.cashfree.com/*' => Http::sequence()->push(['message' => 'order not found'], 404)->push(['message' => 'authentication Failed'], 401)]);

        $this->post('/staff/settings/test-cashfree')->assertSessionHas('ok');
        $this->post('/staff/settings/test-cashfree')->assertSessionHasErrors('cashfree');
    }
}
