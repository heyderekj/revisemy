<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The feedback widget on a site. Its key is public: anyone can read it in the
 * page's source, so all it can do is leave a guest's suggestion.
 */
class Widget extends Model
{
    /** The widget on /widget: it works like any other but sends nothing. */
    public const DEMO_KEY = 'demo';

    public const MAX_HOSTS = 10;

    protected $fillable = ['workspace_id', 'review_id', 'key', 'hosts', 'last_used_at'];

    protected function casts(): array
    {
        return [
            'hosts' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Widget $widget): void {
            $widget->key ??= 'w_'.Str::random(24);
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Where new feedback goes until it's full or decided. */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * The addresses in what someone typed: "https://www.example.com/, my-site-*.vercel.app"
     * is example.com and my-site-*.vercel.app. Null when one isn't an address.
     *
     * @return list<string>|null
     */
    public static function hostsFrom(string $typed): ?array
    {
        $hosts = [];

        foreach (preg_split('/[\s,]+/', Str::lower($typed), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $host) {
            $host = preg_replace(['#^[a-z]+://#', '#[/?\#:].*$#', '#^www\.#'], '', $host);

            // A star stands for anything in the first part, as preview addresses need.
            if (! preg_match('/^(?=.{3,253}$)[a-z0-9*]([a-z0-9*-]*[a-z0-9*])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/D', (string) $host)) {
                return null;
            }

            $hosts[] = $host;
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Whether a page at this origin may send: one of the addresses, anything
     * under one, or somebody's own machine.
     */
    public function allowsOrigin(?string $origin): bool
    {
        $host = Str::lower((string) parse_url((string) $origin, PHP_URL_HOST));

        if ($host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || Str::endsWith($host, ['.localhost', '.test'])) {
            return true;
        }

        return collect($this->hosts)->contains(
            fn (string $allowed) => $host === $allowed || Str::endsWith($host, '.'.$allowed) || Str::is($allowed, $host),
        );
    }

    /** The tag to paste into the site. */
    public function snippet(bool $linkOnly = false): string
    {
        return '<script src="'.url('/widget.js').'" data-key="'.$this->key.'"'.($linkOnly ? ' data-show="link"' : '').' async></script>';
    }
}
