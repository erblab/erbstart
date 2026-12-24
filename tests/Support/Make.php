<?php

namespace Tests\Support;

use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Unit;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Invented records for the tests. They are made without a logged-in user, so call them before actingAs().
 */
class Make
{
    public static function admin(array $attributes = []): User
    {
        return UserFactory::new()->admin()->create($attributes);
    }

    public static function editor(Unit ...$units): User
    {
        $user = UserFactory::new()->create();
        $user->units()->attach(array_map(fn (Unit $unit): int => $unit->id, $units));

        return $user;
    }

    public static function unit(string $slug, string ...$networks): Unit
    {
        $unit = Unit::create(['name' => "Unit {$slug}", 'slug' => $slug]);

        foreach ($networks as $network) {
            $unit->networks()->create(['cidr' => $network]);
        }

        return $unit;
    }

    public static function category(string $title = 'Tools'): Category
    {
        return Category::create(['title' => $title]);
    }

    /**
     * @param  list<Unit>  $units  empty: shared by every unit
     */
    public static function link(array $units = [], array $attributes = []): Link
    {
        return self::content(Link::class, $units, ['category_id' => $attributes['category_id'] ?? self::category()->id, 'name' => 'Wiki', 'url' => 'https://wiki.example.com', ...$attributes]);
    }

    /**
     * @param  list<Unit>  $units
     */
    public static function badge(Link $link, array $units = [], array $attributes = []): Badge
    {
        return self::content(Badge::class, $units, ['link_id' => $link->id, 'label' => 'Guide', ...$attributes]);
    }

    /**
     * One of every kind of content that belongs to units, except badges.
     *
     * @param  list<Unit>  $units
     * @return array<class-string, Model>
     */
    public static function contents(array $units = []): array
    {
        return [
            Link::class => self::link($units),
            QuickLink::class => self::content(QuickLink::class, $units, ['label' => 'Mail', 'url' => 'https://mail.example.com']),
            FooterLink::class => self::content(FooterLink::class, $units, ['label' => 'About', 'url' => 'https://about.example.com']),
            Message::class => self::content(Message::class, $units, ['title' => 'Maintenance']),
        ];
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @param  list<Unit>  $units
     * @return T
     */
    public static function content(string $class, array $units, array $attributes): Model
    {
        $item = $class::create(['is_shared' => $units === [], ...$attributes]);
        $item->units()->attach(array_map(fn (Unit $unit): int => $unit->id, $units));

        return $item->fresh();
    }
}
