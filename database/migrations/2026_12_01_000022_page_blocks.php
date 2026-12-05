<?php
/**
 * Home and Store pages become one ordered list in the page builder (position 'main'):
 * the built-in parts (slider, categories, product rows, brands …) are added as 'block' rows, and sections that
 * were placed "after the slider" / "after the categories" move into the list right behind those blocks,
 * so the page looks the same as before. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $hasBlocks = static function (string $page) use ($pdo): bool {
        $st = $pdo->prepare("SELECT COUNT(*) FROM page_sections WHERE page_key = ? AND type = 'block'");
        $st->execute([$page]);
        return (int) $st->fetchColumn() > 0;
    };
    $ins = $pdo->prepare("INSERT INTO page_sections (page_key, position, type, settings, style, sort_order, is_active) VALUES (?, 'main', 'block', ?, '{\"show_on\":\"all\"}', ?, 1)");
    foreach (PageBlocks::BLOCKS as $page => $blocks) {
        if ($hasBlocks($page)) {
            continue;
        }
        $sort = [];
        $i = 0;
        foreach (array_keys($blocks) as $key) {
            $sort[$key] = ($i + 1) * 100;
            $ins->execute([$page, json_encode(['block' => $key]), $sort[$key]]);
            $i++;
        }
        if ($page === 'home') { // old fixed spots → behind the matching block, keeping their own order
            // home "bottom" sections were the last thing before the footer: put them at the end of the list
            $st = $pdo->query("SELECT id FROM page_sections WHERE page_key = 'home' AND position = 'bottom' ORDER BY sort_order, id");
            $n = 1;
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $pdo->prepare("UPDATE page_sections SET position = 'main', sort_order = ? WHERE id = ?")->execute([($i + $n) * 100, $id]);
                $n++;
            }
            foreach (['after_slider' => 'hero', 'after_categories' => 'categories'] as $old => $after) {
                $st = $pdo->prepare("SELECT id FROM page_sections WHERE page_key = 'home' AND position = ? ORDER BY sort_order, id");
                $st->execute([$old]);
                $n = 1;
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $pdo->prepare("UPDATE page_sections SET position = 'main', sort_order = ? WHERE id = ?")->execute([$sort[$after] + $n, $id]);
                    $n++;
                }
            }
        }
    }
};
