<?php
declare(strict_types=1);

/**
 * Named sliders. Each slider has its own slides (banners with position = 'slider', slider_id = id), maintained on its own
 * page (admin/sliders/{id}). show_on = home / store makes it that page's main slider (only one slider per page).
 * Any slider can also be placed on any page with the page builder's Slider section ("Which slider").
 */
class Slider extends Model
{
    protected static string $table = 'sliders';

    public const SHOW_ON = ['none', 'home', 'store'];

    /** @return list<array> all sliders with slide counts, in order */
    public static function allWithCounts(): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT s.*, COUNT(b.id) AS slides, SUM(b.is_active = 1) AS active_slides,
                    (SELECT image FROM banners WHERE slider_id = s.id AND position = 'slider' ORDER BY sort_order, id LIMIT 1) AS cover
               FROM sliders s LEFT JOIN banners b ON b.slider_id = s.id AND b.position = 'slider'
           GROUP BY s.id ORDER BY s.sort_order, s.id"
        );
    }

    /** @return list<array{0: int, 1: string}> [id, name] for dropdowns */
    public static function options(): array
    {
        try {
            return array_map(static fn($r) => [(int) $r['id'], (string) $r['name']],
                Database::getInstance()->fetchAll('SELECT id, name FROM sliders ORDER BY sort_order, id'));
        } catch (Throwable $e) {
            return []; // not migrated yet
        }
    }

    /** Slides of a slider, all of them (admin). */
    public static function slides(int $id): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT * FROM banners WHERE position = 'slider' AND slider_id = :s ORDER BY sort_order, id",
            ['s' => $id]
        );
    }

    /** Slides visitors see now: slider on, slide on, inside its schedule, right language. */
    public static function liveSlides(int $id, int $limit = 12): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT b.* FROM banners b JOIN sliders s ON s.id = b.slider_id AND s.is_active = 1
              WHERE b.position = 'slider' AND b.slider_id = :s AND b.is_active = 1 AND b.lang IN ('all', :lang)
                AND (b.starts_at IS NULL OR b.starts_at <= NOW()) AND (b.ends_at IS NULL OR b.ends_at > NOW())
           ORDER BY b.sort_order, b.id LIMIT " . max(1, $limit),
            ['s' => $id, 'lang' => lang()]
        );
    }

    /** The active slider chosen as the main slider of 'home' or 'store', or null. */
    public static function mainFor(string $page): ?int
    {
        try {
            $id = Database::getInstance()->fetchColumn(
                'SELECT id FROM sliders WHERE show_on = :p AND is_active = 1 ORDER BY id LIMIT 1', ['p' => $page]
            );
        } catch (Throwable $e) {
            return null;
        }
        return $id ? (int) $id : null;
    }
}
