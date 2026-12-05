<?php

namespace WindingDuke77\DutcStatus\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Http\OwnDomain;

/**
 * A status page: the panel's own main page (no user), or a user's.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $slug
 * @property string $title
 * @property ?string $intro
 * @property ?string $footer
 * @property ?string $footer_url
 * @property string $logo panel, own or none
 * @property ?string $logo_file
 * @property ?string $accent
 * @property ?string $background
 * @property string $scheme auto, light or dark
 * @property ?list<string> $parts what it shows besides the rows; null is everything
 * @property bool $locked
 * @property ?string $pin a hash
 * @property ?string $domain
 * @property ?string $verified_domain
 * @property ?string $domain_token
 * @property ?array<string, mixed> $domain_state
 * @property bool $disabled turned off by an admin
 * @property ?array{discord?: ?string, emails?: list<string>, email?: bool, panel?: bool, wait?: int|string} $alerts where problems are told
 * @property ?User $user
 */
class Page extends Model
{
    protected $table = 'dutc_status_pages';

    protected $guarded = ['id', 'pin'];

    protected $hidden = ['pin', 'alerts'];

    protected $attributes = ['logo' => 'panel', 'scheme' => 'auto', 'locked' => true, 'disabled' => false];

    public const DISK = 'local';

    public const SLUG = '[a-z0-9](?:[a-z0-9-]{1,30}[a-z0-9])';

    /** Short names that mean something else in an address, or that would look official. */
    public const RESERVED = [
        'main', 'api', 'app', 'assets', 'theme', 'logo', 'icon', 'favicon', 'feed', 'badge', 'ask', 'here', 'login', 'logout',
        'admin', 'panel', 'server', 'servers', 'account', 'settings', 'status', 'static', 'public', 'private', 'www', 'mail',
        'help', 'support', 'security', 'abuse', 'root', 'system', 'null', 'undefined', 'robots', 'well-known',
    ];

    protected function casts(): array
    {
        // A Discord webhook address is a key to post with, so it is encrypted.
        return ['parts' => 'array', 'domain_state' => 'array', 'alerts' => 'encrypted:array', 'locked' => 'boolean', 'disabled' => 'boolean', 'user_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Page $page): void {
            // An admin set the main page's domain, so it is trusted as it is.
            if ($page->isMain()) {
                $page->slug = 'main';
                $page->verified_domain = $page->domain;
            }
            if ($page->isDirty('domain')) {
                $page->domain_state = null;
                $page->domain_token = $page->domain ? Str::lower(Str::random(24)) : null;
                // A person's new name has to be proven again.
                if (!$page->isMain()) {
                    $page->verified_domain = null;
                }
            }
        });
        static::saved(fn (Page $page) => $page->forget());
        static::updated(function (Page $page): void {
            $old = $page->getOriginal('logo_file');
            if ($old && $old !== $page->logo_file) {
                Storage::disk(self::DISK)->delete($old);
            }
        });
        static::deleted(function (Page $page): void {
            Item::query()->where('page_id', $page->id)->delete();
            Post::query()->where('page_id', $page->id)->delete();
            Storage::disk(self::DISK)->deleteDirectory($page->logoFolder());
            $page->forget();
        });
    }

    public static function main(): self
    {
        return static::query()->whereNull('user_id')->orderBy('id')->first() ?? static::query()->create(['slug' => 'main', 'title' => 'Status']);
    }

    /** Pages whose own domain is proven and may be used now. */
    public static function onOwnDomain(): Builder
    {
        return static::query()->whereNotNull('verified_domain')->where('disabled', false)
            ->when(!config('dutc-status.own_domains'), fn (Builder $query) => $query->whereNull('user_id'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function isMain(): bool
    {
        return $this->user_id === null;
    }

    public function shows(string $part): bool
    {
        return $this->parts === null || in_array($part, $this->parts, true);
    }

    /** A new PIN signs every device out, because the mark in their cookie no longer matches. */
    public function setPin(string $pin): void
    {
        $this->forceFill(['pin' => Hash::make($pin)])->save();
    }

    public function logoFolder(): string
    {
        return "dutc-status/{$this->id}";
    }

    /** Whether visitors may have it at all. The main page has its own switch in the settings; a person's goes when they may no longer have pages. */
    public function served(): bool
    {
        return !$this->disabled && ($this->isMain() ? (bool) config('dutc-status.main') : Access::mayHave($this->user));
    }

    /** On the panel's own address. */
    public function path(): string
    {
        return $this->isMain() ? '/status' : "/status/$this->slug";
    }

    /** Where visitors find it. */
    public function url(): string
    {
        if ($this->verified_domain && ($this->isMain() || config('dutc-status.own_domains'))) {
            return "https://$this->verified_domain/";
        }
        $main = $this->isMain() ? null : static::main()->verified_domain;

        return $main ? "https://$main/$this->slug" : url($this->path());
    }

    /** Where a page's data is kept for a few seconds. */
    public static function dataKey(int $id): string
    {
        return "dutc-status.page.$id";
    }

    public function forget(): void
    {
        cache()->forget(OwnDomain::CACHE);
        cache()->forget(self::dataKey($this->id));
    }
}
