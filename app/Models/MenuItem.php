<?php
/**
 * 菜单项模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class MenuItem
{
    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO menu_items (menu_id, parent_id, title, url, type, target, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $data['menu_id'],
                $data['parent_id'] ?? 0,
                $data['title'],
                $data['url'],
                $data['type'] ?? 'custom',
                $data['target'] ?? '_self',
                $data['sort_order'] ?? 0,
            ]
        );
    }

    public static function update(int $id, array $data): int
    {
        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            $sets[] = "`$key` = ?";
            $params[] = $value;
        }
        $params[] = $id;
        return Database::execute('UPDATE menu_items SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM menu_items WHERE id = ? LIMIT 1', [$id]);
    }

    /** 将旧的顶栏系统入口迁移为主导航中的真实菜单项，可参与排序与显隐管理 */
    public static function ensureSystemItems(int $menuId): void
    {
        if ($menuId <= 0) {
            return;
        }
        $db = Database::getInstance();
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }
        try {
            $menu = Database::fetch('SELECT id, slug FROM menus WHERE id = ? FOR UPDATE', [$menuId]);
            if (!$menu || $menu['slug'] !== 'primary') {
                if ($ownTransaction) {
                    $db->commit();
                }
                return;
            }
            $existing = Database::fetchAll('SELECT type FROM menu_items WHERE menu_id = ?', [$menuId]);
            $types = array_column($existing, 'type');
            $defaults = [
                ['title' => '商店', 'url' => 'store', 'type' => 'store'],
                ['title' => '友情链接', 'url' => 'links', 'type' => 'links'],
            ];
            $missing = array_values(array_filter($defaults, fn($item) => !in_array($item['type'], $types, true)));
            if ($missing) {
                Database::execute('UPDATE menu_items SET sort_order = sort_order + ? WHERE menu_id = ?', [count($missing), $menuId]);
                foreach ($missing as $index => $item) {
                    self::create([
                        'menu_id' => $menuId,
                        'parent_id' => 0,
                        'title' => $item['title'],
                        'url' => $item['url'],
                        'type' => $item['type'],
                        'target' => '_self',
                        'sort_order' => $index,
                    ]);
                }
            }
            if ($ownTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** 附加用户显隐与系统开关状态，不改变保存的菜单结构 */
    public static function withVisibility(array $items): array
    {
        $hidden = json_decode((string)\setting('menu_hidden_items', '{}'), true);
        if (!is_array($hidden)) {
            $hidden = [];
        }
        $storeEnabled = \setting('store_enabled', '0') === '1';
        $storeNav = \setting('store_show_nav', '1') === '1';
        $linksNav = \setting('links_show_nav', '1') === '1';
        foreach ($items as &$item) {
            $type = (string)($item['type'] ?? 'custom');
            $item['url'] = self::normalizeUrl((string)($item['url'] ?? ''));
            $item['hidden_by_user'] = !empty($hidden[(int)$item['id']]);
            $item['hidden_by_system'] = ($type === 'store' && (!$storeEnabled || !$storeNav))
                || ($type === 'links' && !$linksNav);
            $item['is_visible'] = !$item['hidden_by_user'] && !$item['hidden_by_system'];
        }
        unset($item);
        return $items;
    }

    public static function filterVisible(array $items): array
    {
        return array_values(array_filter(self::withVisibility($items), fn($item) => !empty($item['is_visible'])));
    }

    /**
     * 菜单链接规范化：
     * 安装时写入的 http://localhost/... 会随域名更换失效，这里统一换成当前站点地址。
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return \url();
        }
        if ($url[0] === '#') {
            return $url;
        }
        // 站内相对路径补全为绝对地址
        if ($url[0] !== '/' && !preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url)) {
            return \url($url);
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return $url;
        }
        $host = strtolower((string)$parts['host']);
        $current = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $localHosts = ['localhost', '127.0.0.1', '::1'];
        if (!in_array($host, $localHosts, true) && $host !== $current) {
            return $url; // 真正的外部链接保持原样
        }
        $path = ltrim((string)($parts['path'] ?? '/'), '/');
        $query = !empty($parts['query']) ? '?' . $parts['query'] : '';
        return $path === '' ? \url() . $query : \url($path . $query);
    }

    public static function delete(int $id): int
    {
        // 删除子项
        Database::execute('DELETE FROM menu_items WHERE parent_id = ?', [$id]);
        return Database::execute('DELETE FROM menu_items WHERE id = ?', [$id]);
    }

    /** 批量更新菜单项顺序与层级（用于拖拽排序） */
    public static function reorder(array $items): void
    {
        foreach ($items as $item) {
            if (!isset($item['id'])) {
                continue;
            }
            Database::execute(
                'UPDATE menu_items SET parent_id = ?, sort_order = ? WHERE id = ?',
                [
                    (int)($item['parent_id'] ?? 0),
                    (int)($item['sort_order'] ?? 0),
                    (int)$item['id'],
                ]
            );
        }
    }

    /** 获取某菜单下的所有菜单项（含层级，供拖拽排序展示） */
    public static function tree(int $menuId): array
    {
        $items = Database::fetchAll(
            'SELECT * FROM menu_items WHERE menu_id = ? ORDER BY sort_order ASC, id ASC',
            [$menuId]
        );
        $byParent = [];
        foreach ($items as $item) {
            $byParent[(int)$item['parent_id']][] = $item;
        }
        $result = [];
        self::build($byParent, 0, $result, 0);
        return $result;
    }

    private static function build(array $byParent, int $parentId, array &$result, int $depth): void
    {
        if (!isset($byParent[$parentId])) {
            return;
        }
        foreach ($byParent[$parentId] as $item) {
            $item['depth'] = $depth;
            $result[] = $item;
            self::build($byParent, (int)$item['id'], $result, $depth + 1);
        }
    }
}
