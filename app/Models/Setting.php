<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Owner-entered settings that override config/services.php at runtime. Values are stored encrypted. */
class Setting extends Model
{
    /** The only keys the Settings screen may write, with whether they are secret. */
    public const ALLOWED = [
        'services.payments.gateway' => false,
        'services.cashfree.env' => false,
        'services.cashfree.app_id' => false,
        'services.cashfree.secret_key' => true,
        'services.wati.url' => false,
        'services.wati.token' => true,
        'services.wati.owner_phone' => false,
        'services.sms.provider' => false,
        'services.sms.api_key' => true,
        'services.sms.sender' => false,
        'services.sms.dlt_entity_id' => false,
    ];

    protected $guarded = ['id'];

    protected $casts = ['value' => 'encrypted'];

    public static function put(string $key, ?string $value): void
    {
        abort_unless(array_key_exists($key, self::ALLOWED), 422);
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        config([$key => $value]);
    }

    /** Called on boot: settings saved on screen win over .env. */
    public static function applyToConfig(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }
            foreach (static::all() as $s) {
                if (array_key_exists($s->key, self::ALLOWED) && $s->value !== null && $s->value !== '') {
                    config([$s->key => $s->value]);
                }
            }
        } catch (Throwable) {
            // No database yet (first install): keep .env values
        }
    }
}
