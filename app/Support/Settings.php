<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Settings an admin changes on the Settings page. Each one has a default
 * here, so a fresh install works with no rows saved. Values are cached until
 * the next save.
 */
class Settings
{
    private const CACHE = 'stockr.settings';

    private static ?array $loaded = null;

    /**
     * Every setting: its type, default and the rules that check it.
     *
     * @return array<string, array{type: string, default: mixed, rules: array}>
     */
    public static function definitions(): array
    {
        return [
            // Email
            'mail_from_name' => ['type' => 'string', 'default' => config('mail.from.name') ?: 'StockR', 'rules' => ['required', 'string', 'max:80']],
            'mail_reply_to' => ['type' => 'string', 'default' => null, 'rules' => ['nullable', 'email', 'max:160']],
            'mail_footer' => ['type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:300']],
            'alerts_enabled' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'digests_enabled' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'invite_days' => ['type' => 'int', 'default' => 7, 'rules' => ['required', 'integer', 'min:1', 'max:30']],

            // Items
            'sku_prefix' => ['type' => 'string', 'default' => config('stockr.sku_prefix'), 'rules' => ['required', 'string', 'max:20', 'regex:/^[^\s%_]+$/']],
            'default_low_stock_at' => ['type' => 'int', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:100000']],
            'page_size' => ['type' => 'int', 'default' => 25, 'rules' => ['required', 'integer', 'in:10,25,50,100']],

            // Stock controls
            'move_requires_ticket' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'move_requires_reason' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'check_in_requires_reference' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            'check_out_requires_reference' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            'draft_days' => ['type' => 'int', 'default' => 14, 'rules' => ['required', 'integer', 'min:1', 'max:90']],
        ];
    }

    public static function get(string $key): mixed
    {
        $definition = self::definitions()[$key] ?? throw new \InvalidArgumentException("Unknown setting {$key}.");
        $stored = self::all();

        if (! array_key_exists($key, $stored) || $stored[$key] === null) {
            return $definition['default'];
        }

        return match ($definition['type']) {
            'bool' => (bool) $stored[$key],
            'int' => (int) $stored[$key],
            default => $stored[$key],
        };
    }

    /** Every setting with its current value, for the form. */
    public static function values(): array
    {
        return collect(self::definitions())->mapWithKeys(fn ($definition, $key) => [$key => self::get($key)])->all();
    }

    /** @param  array<string, mixed>  $values */
    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, self::definitions()) as $key => $value) {
            $value = match (self::definitions()[$key]['type']) {
                'bool' => $value ? '1' : '0',
                default => $value === '' || $value === null ? null : (string) $value,
            };

            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        self::forget();
    }

    public static function forget(): void
    {
        self::$loaded = null;
        Cache::forget(self::CACHE);
    }

    /** @return array<string, ?string> */
    private static function all(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        try {
            return self::$loaded = Cache::rememberForever(self::CACHE, fn () => Schema::hasTable('settings')
                ? Setting::pluck('value', 'key')->all()
                : []);
        } catch (Throwable $e) {
            // Before the first migration, or with the cache down, defaults stand in.
            report($e);

            return self::$loaded = [];
        }
    }
}
